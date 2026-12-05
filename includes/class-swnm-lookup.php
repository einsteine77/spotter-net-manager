<?php
/**
 * Call sign lookup for the SKYWARN report form.
 *
 * Order: QRZ XML (if a QRZ XML subscription login is set in SKYWARN settings),
 * then the FCC ULS license database via callook.info, then HamDB (also covers
 * Canada). County comes from QRZ when available, otherwise from the license ZIP
 * code using a bundled Census Bureau ZIP-to-county table (no outside service), then
 * the Census geocoder by coordinates, then the FCC Census Block API as a last resort.
 * Results are cached for a week.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWNM_Lookup {

	const TTL     = WEEK_IN_SECONDS;
	const MISS_TTL = DAY_IN_SECONDS;

	public static function init() {
		add_action( 'wp_ajax_swnm_lookup', array( __CLASS__, 'ajax' ) );
	}

	public static function ajax() {
		if ( ! current_user_can( SWNM::CAP ) ) {
			wp_send_json_error( array( 'msg' => 'No permission.' ), 403 );
		}
		check_ajax_referer( 'swnm_lookup', 'nonce' );
		if ( empty( SWNM::settings()['lookup_on'] ) ) {
			wp_send_json_error( array( 'msg' => 'Call sign lookup is turned off in Settings.' ), 403 );
		}
		$call = isset( $_GET['call'] ) ? sanitize_text_field( wp_unslash( $_GET['call'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
		if ( isset( $_GET['step'] ) && 'county' === $_GET['step'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			// Second, slower step: the FCC county service can take 10+ seconds.
			wp_send_json_success( array( 'county' => self::fill_county( $call ) ) );
		}
		$r    = self::lookup( $call );
		if ( ! $r ) {
			wp_send_json_error( array( 'msg' => 'Not found in ' . ( self::qrz_ready() ? 'QRZ, ' : '' ) . 'the FCC database or HamDB. Check the call sign.' ) );
		}
		wp_send_json_success( $r );
	}

	/** Base call from portable forms: W2XYZ/M, VE3/W2XYZ, W2XYZ/3 → W2XYZ. */
	public static function base_call( $call ) {
		$call = strtoupper( preg_replace( '/[^A-Za-z0-9\/]/', '', (string) $call ) );
		$best = '';
		foreach ( explode( '/', $call ) as $part ) {
			if ( preg_match( '/^[A-Z0-9]{1,3}[0-9][A-Z0-9]{0,3}[A-Z]$/', $part ) && strlen( $part ) > strlen( $best ) ) {
				$best = $part;
			}
		}
		return $best;
	}

	public static function lookup( $call ) {
		$call = self::base_call( $call );
		if ( ! $call ) {
			return null;
		}
		$key = 'swnm_cs2_' . strtolower( $call );
		$hit = get_transient( $key );
		if ( false !== $hit ) {
			return $hit ? $hit : null;
		}
		$r = null;
		if ( self::qrz_ready() ) {
			$r = self::from_qrz( $call );
		}
		if ( ! $r ) {
			$r = self::from_fcc( $call );
		}
		if ( ! $r ) {
			$r = self::from_hamdb( $call );
		}
		if ( $r && '' === $r['county'] && in_array( $r['country'], array( '', 'United States', 'USA' ), true ) ) {
			// 1. Bundled ZIP table: instant, no network.
			$z = self::zip_county( $r['zip'] );
			if ( $z && ( '' === $r['state'] || $z['state'] === $r['state'] ) ) {
				$r['county']     = $z['name'];
				$r['county_src'] = 'ZIP';
			} elseif ( $r['lat'] && $r['lon'] ) {
				// 2. Coordinates: cached, else the fast Census geocoder, else finish in the background.
				$c = get_transient( self::county_key( $r['lat'], $r['lon'] ) );
				if ( ! $c ) {
					$c = self::county_census( $r['lat'], $r['lon'] );
					if ( $c ) {
						set_transient( self::county_key( $r['lat'], $r['lon'] ), $c, 30 * DAY_IN_SECONDS );
					}
				}
				if ( $c ) {
					$r['county']     = $c;
					$r['county_src'] = 'Census';
				} else {
					$r['county_pending'] = 1;
				}
			}
		}
		if ( $r && $r['expires'] ) {
			$exp = strtotime( str_replace( '/', '-', preg_match( '#^\d{2}/\d{2}/\d{4}$#', $r['expires'] ) ? preg_replace( '#^(\d{2})/(\d{2})/(\d{4})$#', '$3-$1-$2', $r['expires'] ) : $r['expires'] ) );
			if ( $exp && $exp < time() ) {
				$r['status'] = 'Expired';
			}
		}
		if ( $r ) {
			$r['call'] = $call;
		}
		set_transient( $key, $r ? $r : 0, $r ? self::TTL : self::MISS_TTL );
		if ( $r ) {
			unset( $r['lat'], $r['lon'] );
		}
		return $r;
	}

	private static function county_key( $lat, $lon ) {
		return 'swnm_cty_' . md5( round( (float) $lat, 3 ) . ',' . round( (float) $lon, 3 ) );
	}

	/** Look up the county for a cached call and store it with the call. */
	public static function fill_county( $call ) {
		$call = self::base_call( $call );
		$key  = 'swnm_cs2_' . strtolower( $call );
		$r    = $call ? get_transient( $key ) : null;
		if ( ! is_array( $r ) || empty( $r['lat'] ) || empty( $r['lon'] ) ) {
			return '';
		}
		if ( '' !== $r['county'] ) {
			return $r['county'];
		}
		$c = self::county_census( $r['lat'], $r['lon'], 12 );
		if ( ! $c ) {
			$c = self::county( $r['lat'], $r['lon'] );
		}
		if ( $c ) {
			set_transient( self::county_key( $r['lat'], $r['lon'] ), $c, 30 * DAY_IN_SECONDS );
			$r['county'] = $c;
			unset( $r['county_pending'] );
			set_transient( $key, $r, self::TTL );
		}
		return $c;
	}

	/* ---------------- Sources ---------------- */

	private static function get( $url, $accept = 'application/json', $timeout = 8 ) {
		$res = wp_remote_get(
			$url,
			array(
				'timeout'    => $timeout,
				'user-agent' => 'Spotter-Net-Manager/' . SWNM_VERSION . ' (' . home_url() . ')',
				'headers'    => array( 'Accept' => $accept ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		return wp_remote_retrieve_body( $res );
	}

	private static function blank() {
		return array( 'name' => '', 'first' => '', 'city' => '', 'county' => '', 'zip' => '', 'state' => '', 'country' => '', 'grid' => '', 'class' => '', 'expires' => '', 'status' => '', 'source' => '', 'lat' => '', 'lon' => '' );
	}

	/** "SMITH, JOHN Q" or "JOHN Q SMITH" → "John Q Smith" */
	private static function nice_name( $s ) {
		$s = trim( preg_replace( '/\s+/', ' ', (string) $s ) );
		if ( false !== strpos( $s, ',' ) ) {
			list( $last, $rest ) = array_map( 'trim', explode( ',', $s, 2 ) );
			$s = $rest . ' ' . $last;
		}
		return self::title( $s );
	}

	private static function title( $s ) {
		$s = ucwords( strtolower( trim( (string) $s ) ), " -'" );
		$s = preg_replace_callback( '/\b[a-z0-9]*\d[a-z0-9]*\b/i', function ( $m ) { return strtoupper( $m[0] ); }, $s ); // Call signs stay in caps.
		return preg_replace_callback( '/\b(Mc|O\')([a-z])/', function ( $m ) { return $m[1] . strtoupper( $m[2] ); }, $s );
	}

	private static function classes( $c ) {
		$m = array( 'T' => 'Technician', 'G' => 'General', 'E' => 'Amateur Extra', 'A' => 'Advanced', 'N' => 'Novice', 'P' => 'Technician Plus' );
		$c = strtoupper( trim( (string) $c ) );
		if ( isset( $m[ $c ] ) ) {
			return $m[ $c ];
		}
		return $c ? self::title( $c ) : '';
	}

	/** FCC ULS data via callook.info. */
	private static function from_fcc( $call ) {
		$body = self::get( 'https://callook.info/' . rawurlencode( $call ) . '/json' );
		$j    = $body ? json_decode( $body, true ) : null;
		if ( ! is_array( $j ) || 'VALID' !== ( $j['status'] ?? '' ) ) {
			return null;
		}
		$r          = self::blank();
		$club       = 'CLUB' === ( $j['type'] ?? '' );
		$r['name']  = $club ? preg_replace_callback( '/\b(Arrl|Hq|Ares|Races|Arc|Ara|Rc|Wx|Nws|Usa|Ny)\b/', function ( $m ) { return strtoupper( $m[1] ); }, self::title( $j['name'] ?? '' ) ) : self::nice_name( $j['name'] ?? '' );
		$r['first'] = $club ? '' : strtok( $r['name'], ' ' );
		if ( preg_match( '/^(.*),\s*([A-Z]{2})\s+(\d{5})(?:-\d{4})?$/', trim( (string) ( $j['address']['line2'] ?? '' ) ), $m ) ) {
			$r['city']  = self::title( $m[1] );
			$r['state'] = $m[2];
			$r['zip']   = $m[3];
		}
		$r['country'] = 'United States';
		$r['grid']    = (string) ( $j['location']['gridsquare'] ?? '' );
		$r['lat']     = (string) ( $j['location']['latitude'] ?? '' );
		$r['lon']     = (string) ( $j['location']['longitude'] ?? '' );
		$r['class']   = $club ? 'Club station' : self::title( $j['current']['operClass'] ?? '' );
		$r['expires'] = (string) ( $j['otherInfo']['expiryDate'] ?? '' );
		$r['status']  = 'Active';
		$r['source']  = 'FCC';
		return $r;
	}

	private static function from_hamdb( $call ) {
		$body = self::get( 'https://api.hamdb.org/v1/' . rawurlencode( $call ) . '/json/spotter-net-manager' );
		$j    = $body ? json_decode( $body, true ) : null;
		$c    = is_array( $j ) ? (array) ( $j['hamdb']['callsign'] ?? array() ) : array();
		if ( empty( $c['call'] ) || 'NOT_FOUND' === strtoupper( (string) $c['call'] ) || 'OK' !== ( $j['hamdb']['messages']['status'] ?? '' ) ) {
			return null;
		}
		$r            = self::blank();
		$r['first']   = self::title( $c['fname'] ?? '' );
		$r['name']    = trim( $r['first'] . ' ' . self::title( $c['name'] ?? '' ) );
		$r['city']    = self::title( $c['addr2'] ?? '' );
		$r['state']   = strtoupper( (string) ( $c['state'] ?? '' ) );
		$r['country'] = (string) ( $c['country'] ?? '' );
		$r['zip']     = 'United States' === $r['country'] ? substr( preg_replace( '/\D/', '', (string) ( $c['zip'] ?? '' ) ), 0, 5 ) : '';
		$r['grid']    = (string) ( $c['grid'] ?? '' );
		$r['lat']     = (string) ( $c['lat'] ?? '' );
		$r['lon']     = (string) ( $c['lon'] ?? '' );
		$r['class']   = self::classes( $c['class'] ?? '' );
		$r['expires'] = (string) ( $c['expires'] ?? '' );
		$r['status']  = 'A' === ( $c['status'] ?? '' ) ? 'Active' : ( ! empty( $c['status'] ) ? 'Expired' : '' );
		$r['source']  = 'HamDB';
		return $r;
	}

	/* ---------------- QRZ XML ---------------- */

	public static function qrz_ready() {
		$s = SWNM::settings();
		return '' !== trim( (string) $s['qrz_user'] ) && '' !== (string) $s['qrz_pass'];
	}

	private static function qrz_xml( $url ) {
		$body = self::get( $url, 'text/xml' );
		if ( ! $body ) {
			return null;
		}
		$prev = libxml_use_internal_errors( true );
		$x    = simplexml_load_string( $body, 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $prev );
		return $x ? $x : null;
	}

	private static function qrz_key( $fresh = false ) {
		$k = get_transient( 'swnm_qrz_key' );
		if ( $k && ! $fresh ) {
			return $k;
		}
		$s = SWNM::settings();
		$x = self::qrz_xml( 'https://xmldata.qrz.com/xml/current/?username=' . rawurlencode( $s['qrz_user'] ) . ';password=' . rawurlencode( $s['qrz_pass'] ) . ';agent=' . rawurlencode( 'Spotter-Net-Manager-' . SWNM_VERSION ) );
		if ( ! $x || empty( $x->Session->Key ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- QRZ XML element names.
			update_option( 'swnm_qrz_error', $x && ! empty( $x->Session->Error ) ? (string) $x->Session->Error : 'No response from QRZ', false ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- QRZ XML element names.
			return '';
		}
		delete_option( 'swnm_qrz_error' );
		$k = (string) $x->Session->Key; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- QRZ XML element names.
		set_transient( 'swnm_qrz_key', $k, 12 * HOUR_IN_SECONDS );
		return $k;
	}

	private static function from_qrz( $call ) {
		for ( $try = 0; $try < 2; $try++ ) {
			$key = self::qrz_key( $try > 0 );
			if ( ! $key ) {
				return null;
			}
			$x = self::qrz_xml( 'https://xmldata.qrz.com/xml/current/?s=' . rawurlencode( $key ) . ';callsign=' . rawurlencode( $call ) );
			if ( ! $x ) {
				return null;
			}
			$err = (string) ( $x->Session->Error ?? '' ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- QRZ XML element names.
			if ( $err && false !== stripos( $err, 'session' ) ) {
				delete_transient( 'swnm_qrz_key' );
				continue; // Expired session: log in again once.
			}
			if ( empty( $x->Callsign->call ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- QRZ XML element names.
				return null;
			}
			$c            = $x->Callsign; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- QRZ XML element names.
			$r            = self::blank();
			$r['first']   = self::title( (string) $c->fname );
			$r['name']    = trim( $r['first'] . ' ' . self::title( (string) $c->name ) );
			$r['city']    = self::title( (string) $c->addr2 );
			$r['state']   = strtoupper( (string) $c->state );
			$r['zip']     = substr( preg_replace( '/\D/', '', (string) $c->zip ), 0, 5 );
			$r['county']  = trim( preg_replace( '/\s+county$/i', '', (string) $c->county ) );
			$r['country'] = (string) $c->country;
			$r['grid']    = (string) $c->grid;
			$r['lat']     = (string) $c->lat;
			$r['lon']     = (string) $c->lon;
			$r['class']   = self::classes( (string) $c->class );
			$r['expires'] = (string) $c->expdate;
			$r['status']  = 'Active';
			$r['source']  = 'QRZ';
			if ( '' === $r['name'] ) {
				return null; // Non-subscriber sessions return almost nothing; fall through to FCC.
			}
			return $r;
		}
		return null;
	}

	/**
	 * County for a 5-digit ZIP from the bundled Census table (binary search over
	 * a packed 10-character-per-ZIP string). Returns array( name, state ) or null.
	 */
	public static function zip_county( $zip ) {
		$zip = substr( preg_replace( '/\D/', '', (string) $zip ), 0, 5 );
		if ( 5 !== strlen( $zip ) ) {
			return null;
		}
		static $data = null, $names = null;
		if ( null === $data ) {
			$data  = (string) include SWNM_DIR . 'assets/data/zip-county.php';
			$names = (array) include SWNM_DIR . 'assets/data/counties.php';
		}
		$lo   = 0;
		$hi   = (int) ( strlen( $data ) / 10 ) - 1;
		$fips = '';
		while ( $lo <= $hi ) {
			$mid = ( $lo + $hi ) >> 1;
			$z   = substr( $data, $mid * 10, 5 );
			if ( $z === $zip ) {
				$fips = substr( $data, $mid * 10 + 5, 5 );
				break;
			}
			if ( strcmp( $z, $zip ) < 0 ) {
				$lo = $mid + 1;
			} else {
				$hi = $mid - 1;
			}
		}
		if ( ! $fips || ! isset( $names[ $fips ] ) ) {
			return null;
		}
		return array( 'name' => $names[ $fips ][0], 'state' => $names[ $fips ][1] );
	}

	/** County from coordinates via the Census geocoder (usually well under a second). */
	private static function county_census( $lat, $lon, $timeout = 5 ) {
		$body = self::get( 'https://geocoding.geo.census.gov/geocoder/geographies/coordinates?benchmark=Public_AR_Current&vintage=Current_Current&layers=Counties&format=json&x=' . rawurlencode( $lon ) . '&y=' . rawurlencode( $lat ), 'application/json', $timeout );
		$j    = $body ? json_decode( $body, true ) : null;
		$c    = is_array( $j ) ? ( $j['result']['geographies']['Counties'][0] ?? null ) : null;
		if ( ! $c ) {
			return '';
		}
		return (string) ( $c['BASENAME'] ?? trim( preg_replace( '/\s+(County|Parish|Borough|Census Area)$/i', '', (string) ( $c['NAME'] ?? '' ) ) ) );
	}

	/** County name from coordinates (FCC Census Block API, slow: last resort). */
	private static function county( $lat, $lon ) {
		$body = self::get( 'https://geo.fcc.gov/api/census/block/find?format=json&latitude=' . rawurlencode( $lat ) . '&longitude=' . rawurlencode( $lon ), 'application/json', 25 );
		$j    = $body ? json_decode( $body, true ) : null;
		$name = is_array( $j ) ? (string) ( $j['County']['name'] ?? '' ) : '';
		return trim( preg_replace( '/\s+(County|Parish|Borough|Census Area)$/i', '', $name ) );
	}
}

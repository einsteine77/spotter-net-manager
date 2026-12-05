<?php
/**
 * SKYWARN spotter net: state, storage, criteria, public banner and homepage card.
 *
 * SKYWARN admins (role "SKYWARN Admin") sign in at /skywarn-admin and activate the
 * net from SKYWARN in the dashboard. While it is active, a banner runs across the top
 * of every page and a SKYWARN card takes the first spot on the homepage.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWNM {

	const DB_VER = '1.0.0';
	const CAP    = 'swnm_state';
	const CAP_SETTINGS = 'swnm_settings';
	const ROLE   = 'swnm_skywarn_admin';

	public static function init() {
		self::maybe_install();
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 40 );
		add_action( 'wp_body_open', array( __CLASS__, 'body_open_banner' ), 5 );
		add_shortcode( 'skywarn_net', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'skywarn_banner', array( __CLASS__, 'banner_shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'auto_card' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'footer_banner' ), 1 );
		add_action( 'wp_footer', array( __CLASS__, 'footer_card' ), 2 );
	}

	/* =========================================================
	 * Install: tables, role, capabilities
	 * ======================================================= */

	public static function table( $which ) {
		global $wpdb;
		return $wpdb->prefix . ( 'nets' === $which ? 'swnm_nets' : 'swnm_reports' );
	}

	public static function maybe_install() {
		if ( get_option( 'swnm_db' ) === self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs   = $wpdb->get_charset_collate();
		$nets = self::table( 'nets' );
		$reps = self::table( 'reports' );
		dbDelta(
			"CREATE TABLE $nets (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(40) NOT NULL DEFAULT '',
				hazard varchar(120) NOT NULL DEFAULT '',
				ncs_call varchar(20) NOT NULL DEFAULT '',
				ncs_name varchar(80) NOT NULL DEFAULT '',
				started_gmt datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				ended_gmt datetime NULL DEFAULT NULL,
				meta longtext NULL,
				PRIMARY KEY  (id)
			) $cs;"
		);
		dbDelta(
			"CREATE TABLE $reps (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				net_id bigint(20) unsigned NOT NULL DEFAULT 0,
				obs_gmt datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				created_gmt datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				entered_by bigint(20) unsigned NOT NULL DEFAULT 0,
				callsign varchar(20) NOT NULL DEFAULT '',
				name varchar(80) NOT NULL DEFAULT '',
				spotter_id varchar(40) NOT NULL DEFAULT '',
				location varchar(120) NOT NULL DEFAULT '',
				county varchar(60) NOT NULL DEFAULT '',
				method varchar(20) NOT NULL DEFAULT '',
				temp_f decimal(5,1) NULL DEFAULT NULL,
				baro_in decimal(5,2) NULL DEFAULT NULL,
				baro_trend varchar(8) NOT NULL DEFAULT '',
				conditions varchar(60) NOT NULL DEFAULT '',
				wind_mph decimal(5,1) NULL DEFAULT NULL,
				gust_mph decimal(5,1) NULL DEFAULT NULL,
				wind_dir varchar(8) NOT NULL DEFAULT '',
				wind_est tinyint(1) NOT NULL DEFAULT 0,
				snow_total decimal(5,1) NULL DEFAULT NULL,
				snow_rate decimal(4,1) NULL DEFAULT NULL,
				snow_depth decimal(5,1) NULL DEFAULT NULL,
				ice_in decimal(4,2) NULL DEFAULT NULL,
				rain_in decimal(5,2) NULL DEFAULT NULL,
				hail_in decimal(4,2) NULL DEFAULT NULL,
				vis_mi decimal(5,2) NULL DEFAULT NULL,
				wind_chill decimal(5,1) NULL DEFAULT NULL,
				damage text NULL,
				notes text NULL,
				flags varchar(200) NOT NULL DEFAULT '',
				relayed tinyint(1) NOT NULL DEFAULT 0,
				relayed_gmt datetime NULL DEFAULT NULL,
				hidden tinyint(1) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY net_id (net_id),
				KEY callsign (callsign)
			) $cs;"
		);

		if ( ! get_role( self::ROLE ) ) {
			add_role( self::ROLE, 'SKYWARN Admin', array( 'read' => true, self::CAP => true, self::CAP_SETTINGS => true, 'upload_files' => true ) );
		}
		// Access is decided per user by SWNM_Users (allowed / paused / none), so
		// the administrator role no longer carries the SKYWARN capabilities itself.
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->remove_cap( self::CAP );
			$admin->remove_cap( self::CAP_SETTINGS );
		}
		update_option( 'swnm_db', self::DB_VER );
	}

	/* =========================================================
	 * Options
	 * ======================================================= */

	public static function hazards() {
		return array(
			'Lake Effect Snow Warning' => 'winter',
			'Winter Storm Warning'     => 'winter',
			'Blizzard Warning'         => 'winter',
			'Snow Squall Warning'      => 'winter',
			'Ice Storm Warning'        => 'winter',
			'Winter Weather Advisory'  => 'winter',
			'Extreme Cold Warning'     => 'winter',
			'Severe Thunderstorm Watch'   => 'severe',
			'Severe Thunderstorm Warning' => 'severe',
			'Tornado Watch'            => 'severe',
			'Tornado Warning'          => 'severe',
			'High Wind Warning'        => 'wind',
			'Wind Advisory'            => 'wind',
			'Flood Warning'            => 'flood',
			'Flash Flood Warning'      => 'flood',
			'NWS spotter activation'   => 'general',
			'Training / drill'         => 'general',
		);
	}

	public static function report_guidance( $group ) {
		$g = array(
			'winter'  => "Snowfall rate of 1\" per hour or more\nStorm total snowfall (measure on a snowboard, then clear it)\nAny freezing rain or ice accumulation\nVisibility 1/4 mile or less in snow or blowing snow\nThundersnow, snow squalls or sudden whiteouts\nWind gusts of 40 mph or more\nDamage from snow or ice: downed trees, wires, roofs",
			'severe'  => "Tornado, funnel cloud or rotating wall cloud\nHail of any size (1/2\" approaching severe, 1\" or larger severe)\nWind gusts of 40 mph or more (58 mph or more is severe)\nWind damage to trees, wires or structures\nFlooding or water over roads\nRainfall of 1\" per hour or more",
			'wind'    => "Wind gusts of 40 mph or more, measured or estimated\nDowned trees, limbs or power lines\nDamage to buildings, roofs or vehicles",
			'flood'   => "Water over roads or road closures\nCreeks or streams out of their banks\nRainfall amounts and rates\nBasement or structure flooding",
			'general' => "Current temperature, pressure, wind and sky conditions\nSnowfall or rainfall since the last report\nAny hazardous or unusual weather\nAny damage",
		);
		return isset( $g[ $group ] ) ? $g[ $group ] : $g['general'];
	}

	public static function defaults() {
		return array(
			'status'        => 'off', // off | standby | active
			'net_id'        => 0,
			'type'          => 'Activation',
			'hazard'        => 'Lake Effect Snow Warning',
			'hazard_custom' => '',
			'area'          => '',
			'ncs_call'      => '',
			'ncs_name'      => '',
			'ncs_alt'       => '',
			'liaison'       => '',
			'freq'          => '',
			'modes'         => '',
			// Time conditions.
			'collect_start' => '',   // Y-m-d H:i, Eastern
			'collect_end'   => '',
			'sched_mode'    => 'interval', // interval | times | continuous
			'sched_every'   => 30,         // minutes
			'sched_times'   => '19:00, 20:00, 21:00, 22:00',
			'sched_window'  => 10,         // minutes a check-in round stays open
			'auto_secure'   => 0,          // hours after collection end, 0 = never
			'report_what'   => self::report_guidance( 'winter' ),
			'public_note'   => '',
			'show_banner'   => 1,
			'show_card'     => 1,
			'banner_text'   => '',
			'activated_at'  => 0,
			'activated_by'  => '',
			'updated_at'    => 0,
		);
	}

	public static function settings_defaults() {
		return array(
			'logo'          => '',
			'org_name'      => '',
			'org_freq'      => '',
			'org_modes'     => '',
			'listen_url'    => '',
			'login_slug'    => 'skywarn-admin',
			'card_auto'     => 'front',
			'card_selector' => '',
			'counties'      => '',
			'wx_station'    => '',
			'delete_data'   => 0,
			'nws_office'    => '',
			'nws_email'     => '',
			'nws_phone'     => '',
			'nws_url'       => 'https://www.weather.gov/',
			'training_url'  => 'https://www.weather.gov/skywarn/',
			'alert_zones'   => '',
			'show_alerts'   => 1,
			'public_names'  => 0,
			'admins_allowed' => 1,
			'lookup_on'     => 0,
			'qrz_user'      => '',
			'qrz_pass'      => '',
			'th_snow_rate'  => 1.0,
			'th_snow_total' => 6.0,
			'th_gust_app'   => 40,
			'th_gust_sev'   => 58,
			'th_hail_app'   => 0.5,
			'th_hail_sev'   => 1.0,
			'th_vis'        => 0.25,
			'th_rain_rate'  => 1.0,
			'th_cold_chill' => -15,
		);
	}

	public static function state() {
		$s = wp_parse_args( (array) get_option( 'swnm_state', array() ), self::defaults() );
		// Auto-secure a set number of hours after collection ends.
		if ( 'off' !== $s['status'] && (int) $s['auto_secure'] > 0 ) {
			$end = self::local_ts( $s['collect_end'] );
			if ( $end && time() > $end + (int) $s['auto_secure'] * HOUR_IN_SECONDS ) {
				self::set_status( 'off', 'auto' );
				$s = wp_parse_args( (array) get_option( 'swnm_state', array() ), self::defaults() );
			}
		}
		return $s;
	}

	public static function settings() {
		return wp_parse_args( (array) get_option( 'swnm_settings', array() ), self::settings_defaults() );
	}

	public static function save_state( $s ) {
		$s['updated_at'] = time();
		update_option( 'swnm_state', $s, false );
		self::purge_caches();
	}

	public static function hazard_name( $s = null ) {
		$s = $s ? $s : self::state();
		return 'Other' === $s['hazard'] ? trim( (string) $s['hazard_custom'] ) : (string) $s['hazard'];
	}

	public static function is_on( $s = null ) {
		$s = $s ? $s : self::state();
		return in_array( $s['status'], array( 'active', 'standby' ), true );
	}

	/**
	 * Change status. Activating or standing up from off opens a new net in the log;
	 * securing closes it.
	 */
	public static function set_status( $status, $by = '' ) {
		global $wpdb;
		$s    = wp_parse_args( (array) get_option( 'swnm_state', array() ), self::defaults() );
		$was  = $s['status'];
		$now  = gmdate( 'Y-m-d H:i:s' );
		if ( 'off' === $was && 'off' !== $status ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin's own table.
				self::table( 'nets' ),
				array(
					'type'        => $s['type'],
					'hazard'      => self::hazard_name( $s ),
					'ncs_call'    => $s['ncs_call'],
					'ncs_name'    => $s['ncs_name'],
					'started_gmt' => $now,
					'meta'        => wp_json_encode( $s ),
				)
			);
			$s['net_id']       = (int) $wpdb->insert_id;
			$s['activated_at'] = time();
			$s['activated_by'] = $by;
		}
		if ( 'off' === $status && $s['net_id'] ) {
			$wpdb->update( self::table( 'nets' ), array( 'ended_gmt' => $now, 'meta' => wp_json_encode( $s ) ), array( 'id' => (int) $s['net_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table.
		}
		$s['status'] = $status;
		if ( 'off' === $status ) {
			$s['net_id'] = 0;
		}
		self::save_state( $s );
		return $s;
	}

	/** Keep the net log row in step with edits to the net details. */
	public static function sync_net_row( $s ) {
		global $wpdb;
		if ( ! $s['net_id'] ) {
			return;
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table.
			self::table( 'nets' ),
			array( 'type' => $s['type'], 'hazard' => self::hazard_name( $s ), 'ncs_call' => $s['ncs_call'], 'ncs_name' => $s['ncs_name'], 'meta' => wp_json_encode( $s ) ),
			array( 'id' => (int) $s['net_id'] )
		);
	}

	/* =========================================================
	 * Time conditions
	 * ======================================================= */

	/** "2026-12-05 19:00" Eastern → epoch, or 0. */
	public static function local_ts( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return 0;
		}
		$v = str_replace( 'T', ' ', $v );
		$d = DateTime::createFromFormat( 'Y-m-d H:i', substr( $v, 0, 16 ), wp_timezone() );
		return $d ? $d->getTimestamp() : 0;
	}

	public static function fmt( $ts, $f = 'g:i A' ) {
		return $ts ? wp_date( $f, $ts, wp_timezone() ) : '';
	}

	/**
	 * Check-in rounds (epoch seconds) inside the collection window. With no start
	 * time, rounds run from activation for the next 24 hours.
	 */
	public static function schedule( $s = null ) {
		$s     = $s ? $s : self::state();
		$start = self::local_ts( $s['collect_start'] );
		$end   = self::local_ts( $s['collect_end'] );
		if ( ! $start ) {
			$start = (int) $s['activated_at'] ? (int) $s['activated_at'] : time();
		}
		if ( ! $end || $end <= $start ) {
			$end = $start + DAY_IN_SECONDS;
		}
		$end   = min( $end, $start + 7 * DAY_IN_SECONDS );
		$times = array();
		if ( 'interval' === $s['sched_mode'] ) {
			$step = max( 5, (int) $s['sched_every'] ) * MINUTE_IN_SECONDS;
			for ( $t = $start; $t <= $end && count( $times ) < 400; $t += $step ) {
				$times[] = $t;
			}
		} elseif ( 'times' === $s['sched_mode'] ) {
			$clock = array();
			foreach ( preg_split( '/[\s,;]+/', (string) $s['sched_times'] ) as $hm ) {
				if ( preg_match( '/^(\d{1,2}):(\d{2})$/', $hm, $m ) && (int) $m[1] < 24 && (int) $m[2] < 60 ) {
					$clock[] = array( (int) $m[1], (int) $m[2] );
				}
			}
			$day = new DateTime( '@' . $start );
			$day->setTimezone( wp_timezone() );
			$day->setTime( 0, 0 );
			for ( $i = 0; $i < 8; $i++ ) {
				foreach ( $clock as $c ) {
					$d = clone $day;
					$d->modify( "+{$i} days" )->setTime( $c[0], $c[1] );
					$t = $d->getTimestamp();
					if ( $t >= $start && $t <= $end ) {
						$times[] = $t;
					}
				}
			}
			sort( $times );
		}
		return array(
			'mode'   => $s['sched_mode'],
			'start'  => $start,
			'end'    => $end,
			'window' => max( 1, (int) $s['sched_window'] ) * MINUTE_IN_SECONDS,
			'times'  => array_values( array_unique( $times ) ),
		);
	}

	/** Where we are in the schedule right now (server view; the browser recomputes). */
	public static function schedule_now( $sched, $now = null ) {
		$now = $now ? $now : time();
		if ( $now < $sched['start'] ) {
			return array( 'phase' => 'before', 'next' => $sched['times'] ? $sched['times'][0] : $sched['start'] );
		}
		if ( $now > $sched['end'] + $sched['window'] ) {
			return array( 'phase' => 'ended', 'next' => 0 );
		}
		if ( 'continuous' === $sched['mode'] ) {
			return array( 'phase' => 'open', 'next' => 0, 'until' => $sched['end'] );
		}
		foreach ( $sched['times'] as $t ) {
			if ( $now >= $t && $now < $t + $sched['window'] ) {
				return array( 'phase' => 'open', 'next' => $t, 'until' => $t + $sched['window'] );
			}
			if ( $t > $now ) {
				return array( 'phase' => 'waiting', 'next' => $t );
			}
		}
		return array( 'phase' => 'ended', 'next' => 0 );
	}

	public static function schedule_label( $s = null ) {
		$s = $s ? $s : self::state();
		if ( 'continuous' === $s['sched_mode'] ) {
			return 'Reports taken any time during collection';
		}
		if ( 'times' === $s['sched_mode'] ) {
			$out = array();
			foreach ( preg_split( '/[\s,;]+/', (string) $s['sched_times'] ) as $hm ) {
				$d = DateTime::createFromFormat( 'H:i', $hm, wp_timezone() );
				if ( $d ) {
					$out[] = $d->format( 'g:i A' );
				}
			}
			return $out ? 'Check-ins at ' . implode( ', ', $out ) : '';
		}
		$e = max( 5, (int) $s['sched_every'] );
		return 60 === $e ? 'Check-ins every hour' : ( 0 === $e % 60 ? 'Check-ins every ' . ( $e / 60 ) . ' hours' : 'Check-ins every ' . $e . ' minutes' );
	}

	/* =========================================================
	 * Reports
	 * ======================================================= */

	public static function conditions_list() {
		return array( 'Clear', 'Partly cloudy', 'Cloudy', 'Light snow', 'Moderate snow', 'Heavy snow', 'Snow squall', 'Blowing snow', 'Whiteout', 'Thundersnow', 'Freezing rain', 'Freezing drizzle', 'Sleet', 'Wintry mix', 'Rain', 'Heavy rain', 'Drizzle', 'Fog', 'Thunderstorm', 'Hail', 'Funnel cloud', 'Tornado', 'Flooding', 'High wind' );
	}

	public static function dirs() {
		return array( 'N', 'NNE', 'NE', 'ENE', 'E', 'ESE', 'SE', 'SSE', 'S', 'SSW', 'SW', 'WSW', 'W', 'WNW', 'NW', 'NNW', 'VRB', 'CALM' );
	}

	public static function methods() {
		return array( 'RF', 'AllStar', 'EchoLink', 'DMR', 'Phone', 'Online', 'Discord' );
	}

	public static function dir_deg( $d ) {
		$i = array_search( $d, array_slice( self::dirs(), 0, 16 ), true );
		return false === $i ? null : $i * 22.5;
	}

	/**
	 * NWS criteria met by a report. Returns codes => label.
	 */
	public static function criteria( $r, $set = null ) {
		$set = $set ? $set : self::settings();
		$r   = (array) $r;
		$f   = array();
		$n   = function ( $k ) use ( $r ) {
			return isset( $r[ $k ] ) && '' !== $r[ $k ] && null !== $r[ $k ] ? (float) $r[ $k ] : null;
		};
		$c   = strtolower( (string) ( $r['conditions'] ?? '' ) );
		if ( null !== $n( 'snow_rate' ) && $n( 'snow_rate' ) >= (float) $set['th_snow_rate'] ) {
			$f['rate'] = 'Heavy snow rate';
		}
		if ( null !== $n( 'snow_total' ) && $n( 'snow_total' ) >= (float) $set['th_snow_total'] ) {
			$f['total'] = 'Snowfall total';
		}
		$gust = max( (float) $n( 'gust_mph' ), (float) $n( 'wind_mph' ) );
		if ( $gust >= (float) $set['th_gust_sev'] ) {
			$f['gust_sev'] = 'Severe wind';
		} elseif ( $gust >= (float) $set['th_gust_app'] ) {
			$f['gust'] = 'Strong wind';
		}
		if ( null !== $n( 'hail_in' ) && $n( 'hail_in' ) > 0 ) {
			$f['hail'] = $n( 'hail_in' ) >= (float) $set['th_hail_sev'] ? 'Severe hail' : 'Hail';
		}
		if ( ( null !== $n( 'ice_in' ) && $n( 'ice_in' ) > 0 ) || false !== strpos( $c, 'freezing' ) ) {
			$f['ice'] = 'Freezing rain/ice';
		}
		if ( null !== $n( 'vis_mi' ) && $n( 'vis_mi' ) <= (float) $set['th_vis'] ) {
			$f['vis'] = 'Low visibility';
		} elseif ( 'whiteout' === $c ) {
			$f['vis'] = 'Low visibility';
		}
		if ( in_array( $c, array( 'tornado', 'funnel cloud' ), true ) ) {
			$f['tor'] = ucfirst( $c );
		}
		if ( 'thundersnow' === $c || 'snow squall' === $c ) {
			$f['conv'] = ucfirst( $c );
		}
		if ( 'flooding' === $c ) {
			$f['flood'] = 'Flooding';
		}
		if ( null !== $n( 'wind_chill' ) && $n( 'wind_chill' ) <= (float) $set['th_cold_chill'] ) {
			$f['cold'] = 'Dangerous cold';
		}
		if ( trim( (string) ( $r['damage'] ?? '' ) ) ) {
			$f['damage'] = 'Damage';
		}
		return $f;
	}

	public static function severe_codes() {
		return array( 'gust_sev', 'tor', 'damage', 'ice', 'flood' );
	}

	public static function reports( $net_id, $include_hidden = true ) {
		global $wpdb;
		if ( ! $net_id ) {
			return array();
		}
		$t   = self::table( 'reports' );
		$sql = $include_hidden
			? $wpdb->prepare( "SELECT * FROM %i WHERE net_id = %d ORDER BY obs_gmt DESC, id DESC", $t, $net_id )
			: $wpdb->prepare( "SELECT * FROM %i WHERE net_id = %d AND hidden = 0 ORDER BY obs_gmt DESC, id DESC", $t, $net_id );
		return (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared above; plugin's own table, live data.
	}

	/** Newest report per station (first row per call in time-desc order). */
	public static function latest_by_station( $reports ) {
		$out = array();
		foreach ( $reports as $r ) {
			$k = strtoupper( $r['callsign'] );
			if ( ! isset( $out[ $k ] ) ) {
				$r['_count'] = 0;
				$out[ $k ]   = $r;
			}
			$out[ $k ]['_count']++;
		}
		return array_values( $out );
	}

	public static function stats( $reports ) {
		$st = array(
			'stations' => 0, 'reports' => count( $reports ), 'relayed' => 0,
			'snow' => null, 'rate' => null, 'gust' => null, 'baro' => null, 'temp_lo' => null,
		);
		$st['stations'] = count( self::latest_by_station( $reports ) );
		foreach ( $reports as $r ) {
			if ( $r['relayed'] ) {
				$st['relayed']++;
			}
			$pick = function ( $key, $field, $cmp ) use ( &$st, $r ) {
				if ( null === $r[ $field ] || '' === $r[ $field ] ) {
					return;
				}
				$v = (float) $r[ $field ];
				if ( null === $st[ $key ] || ( 'max' === $cmp ? $v > $st[ $key ]['v'] : $v < $st[ $key ]['v'] ) ) {
					$st[ $key ] = array( 'v' => $v, 'call' => $r['callsign'], 'loc' => $r['location'] );
				}
			};
			$pick( 'snow', 'snow_total', 'max' );
			$pick( 'rate', 'snow_rate', 'max' );
			$pick( 'baro', 'baro_in', 'min' );
			$pick( 'temp_lo', 'temp_f', 'min' );
			$g = max( (float) $r['gust_mph'], (float) $r['wind_mph'] );
			if ( $g > 0 && ( null === $st['gust'] || $g > $st['gust']['v'] ) ) {
				$st['gust'] = array( 'v' => $g, 'call' => $r['callsign'], 'loc' => $r['location'] );
			}
		}
		return $st;
	}

	/** Plain-text report for NWS (email body / clipboard). */
	public static function nws_text( $r, $s = null ) {
		$s   = $s ? $s : self::state();
		$set = self::settings();
		$ts  = strtotime( $r['obs_gmt'] . ' UTC' );
		$L   = array();
		$L[] = 'SKYWARN spotter report via the ' . self::org() . ' SKYWARN net' . ( $s['ncs_call'] ? ' (NCS ' . $s['ncs_call'] . ')' : '' );
		$L[] = 'Time: ' . self::fmt( $ts, 'M j, Y g:i A T' );
		$L[] = 'Spotter: ' . $r['callsign'] . ( $r['name'] ? ' (' . $r['name'] . ')' : '' ) . ( $r['spotter_id'] ? ', Spotter ID ' . $r['spotter_id'] : '' );
		$L[] = 'Location: ' . $r['location'] . ( $r['county'] ? ', ' . $r['county'] . ' County' : '' ) . ', NY';
		if ( null !== $r['snow_total'] || null !== $r['snow_rate'] ) {
			$L[] = 'Snowfall: ' . trim( ( null !== $r['snow_total'] ? (float) $r['snow_total'] . ' in storm total' : '' ) . ( null !== $r['snow_rate'] ? ', ' . (float) $r['snow_rate'] . ' in/hr' : '' ), ', ' ) . ( null !== $r['snow_depth'] ? ', depth ' . (float) $r['snow_depth'] . ' in' : '' );
		}
		if ( null !== $r['wind_mph'] || null !== $r['gust_mph'] ) {
			$L[] = 'Wind: ' . trim( $r['wind_dir'] . ' ' . ( null !== $r['wind_mph'] ? (float) $r['wind_mph'] . ' mph' : '' ) ) . ( null !== $r['gust_mph'] ? ' gusting ' . (float) $r['gust_mph'] . ' mph' : '' ) . ( $r['wind_est'] ? ' (estimated)' : ' (measured)' );
		}
		$wx = array();
		if ( null !== $r['temp_f'] ) {
			$wx[] = 'Temp ' . (float) $r['temp_f'] . 'F';
		}
		if ( null !== $r['wind_chill'] ) {
			$wx[] = 'Wind chill ' . (float) $r['wind_chill'] . 'F';
		}
		if ( null !== $r['baro_in'] ) {
			$wx[] = 'Pressure ' . number_format( (float) $r['baro_in'], 2 ) . ' in' . ( $r['baro_trend'] ? ' ' . strtolower( $r['baro_trend'] ) : '' );
		}
		if ( $wx ) {
			$L[] = implode( ', ', $wx );
		}
		if ( $r['conditions'] ) {
			$L[] = 'Conditions: ' . $r['conditions'];
		}
		if ( null !== $r['vis_mi'] ) {
			$L[] = 'Visibility: ' . (float) $r['vis_mi'] . ' mi';
		}
		if ( null !== $r['ice_in'] ) {
			$L[] = 'Ice accumulation: ' . (float) $r['ice_in'] . ' in';
		}
		if ( null !== $r['hail_in'] ) {
			$L[] = 'Hail: ' . (float) $r['hail_in'] . ' in';
		}
		if ( null !== $r['rain_in'] ) {
			$L[] = 'Rainfall: ' . (float) $r['rain_in'] . ' in';
		}
		if ( $r['damage'] ) {
			$L[] = 'Damage: ' . $r['damage'];
		}
		if ( $r['notes'] ) {
			$L[] = 'Remarks: ' . $r['notes'];
		}
		return implode( "\n", $L );
	}

	public static function nws_mailto( $r, $s = null ) {
		$set   = self::settings();
		$flags = self::criteria( $r, $set );
		$subj  = 'SKYWARN report: ' . $r['location'] . ( $r['county'] ? ', ' . $r['county'] . ' Co' : '' ) . ( $flags ? ' - ' . implode( ', ', $flags ) : '' );
		return 'mailto:' . rawurlencode( $set['nws_email'] ) . '?subject=' . rawurlencode( $subj ) . '&body=' . rawurlencode( self::nws_text( $r, $s ) );
	}

	/* =========================================================
	 * NWS alerts for the area
	 * ======================================================= */

	public static function alerts() {
		$set = self::settings();
		$z   = strtoupper( preg_replace( '/[^A-Za-z0-9,]/', '', (string) $set['alert_zones'] ) );
		if ( ! $z ) {
			return array();
		}
		$key = 'swnm_alerts_' . md5( $z );
		$hit = get_transient( $key );
		if ( false !== $hit ) {
			return $hit;
		}
		$res = wp_remote_get(
			'https://api.weather.gov/alerts/active?zone=' . rawurlencode( $z ),
			array( 'timeout' => 8, 'headers' => array( 'Accept' => 'application/geo+json', 'User-Agent' => 'Spotter-Net-Manager/' . SWNM_VERSION . ' (' . home_url() . ')' ) )
		);
		$out = array();
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$j = json_decode( wp_remote_retrieve_body( $res ), true );
			foreach ( (array) ( $j['features'] ?? array() ) as $f ) {
				$p = (array) ( $f['properties'] ?? array() );
				if ( empty( $p['event'] ) ) {
					continue;
				}
				$k = $p['event'];
				if ( isset( $out[ $k ] ) ) {
					continue; // One line per alert type.
				}
				$out[ $k ] = array(
					'event'    => (string) $p['event'],
					'severity' => (string) ( $p['severity'] ?? '' ),
					'areas'    => (string) ( $p['areaDesc'] ?? '' ),
					'ends'     => strtotime( (string) ( $p['ends'] ?? $p['expires'] ?? '' ) ),
					'url'      => 'https://alerts.weather.gov/search?zone=' . rawurlencode( strtok( $z, ',' ) ),
				);
			}
			$out = array_values( $out );
			set_transient( $key, $out, 5 * MINUTE_IN_SECONDS );
			update_option( $key . '_last', $out, false );
			return $out;
		}
		$last = get_option( $key . '_last', array() );
		set_transient( $key, $last, MINUTE_IN_SECONDS );
		return $last;
	}

	/* =========================================================
	 * Front end
	 * ======================================================= */

	public static function logo_url() {
		$l = trim( (string) self::settings()['logo'] );
		return $l ? $l : SWNM_URL . 'assets/img/emblem.svg';
	}

	public static function assets() {
		if ( is_admin() ) {
			return;
		}
		wp_enqueue_style( 'swnm', SWNM_URL . 'assets/css/swnm.css', array(), SWNM_VERSION );
		wp_enqueue_script( 'swnm', SWNM_URL . 'assets/js/swnm.js', array(), SWNM_VERSION, true );
		wp_localize_script(
			'swnm',
			'SWNM_CFG',
			array(
				'url' => esc_url_raw( rest_url( 'skywarn-net/v1/status' ) ),
			)
		);
	}

	/** Data the browser needs to run the check-in countdown. */
	public static function clock_data( $s = null ) {
		$s     = $s ? $s : self::state();
		$sched = self::schedule( $s );
		return array(
			'mode'   => $sched['mode'],
			'start'  => $sched['start'] * 1000,
			'end'    => $sched['end'] * 1000,
			'window' => $sched['window'] * 1000,
			'times'  => array_map( function ( $t ) { return $t * 1000; }, $sched['times'] ),
		);
	}

	public static function banner_html( $s = null ) {
		$s = $s ? $s : self::state();
		if ( ! self::is_on( $s ) || ! $s['show_banner'] ) {
			return '';
		}
		$standby = 'standby' === $s['status'];
		$haz     = self::hazard_name( $s );
		$text    = trim( (string) $s['banner_text'] );
		$freq    = self::freq( $s );
		$now     = self::schedule_now( self::schedule( $s ) );
		ob_start();
		?>
		<div class="swnm-b__inner">
			<img class="swnm-b__logo" src="<?php echo esc_url( self::logo_url() ); ?>" alt="" width="40" height="40">
			<p class="swnm-b__state">
				<span class="swnm-b__led" aria-hidden="true"></span>
				<strong>SKYWARN <?php echo $standby ? 'net on standby' : 'net activated'; ?></strong>
			</p>
			<p class="swnm-b__msg">
				<?php if ( $text ) : ?>
					<?php echo esc_html( $text ); ?>
				<?php else : ?>
					<?php echo esc_html( implode( ' · ', array_filter( array( $haz, $s['ncs_call'] ? 'Net control ' . $s['ncs_call'] : '', $freq ) ) ) ); ?>
				<?php endif; ?>
			</p>
			<p class="swnm-b__clock" data-swnm-clock aria-live="off">
				<span class="swnm-b__clocklabel" data-sw-label><?php echo esc_html( self::phase_label( $now['phase'] ) ); ?></span>
				<span class="swnm-b__time" data-sw-time><?php echo esc_html( $now['next'] && 'waiting' === $now['phase'] ? self::fmt( $now['next'] ) : '' ); ?></span>
			</p>
			<p class="swnm-b__links">
				<a href="<?php echo esc_url( home_url( '/#skywarn' ) ); ?>">Spotter reports</a>
				<?php if ( self::listen_url() ) : ?><a href="<?php echo esc_url( self::listen_url() ); ?>" target="_blank" rel="noopener">Listen live</a><?php endif; ?>
			</p>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function phase_label( $phase ) {
		$m = array(
			'before'  => 'Collection starts in',
			'waiting' => 'Next check-in in',
			'open'    => 'Check-ins open now',
			'ended'   => 'Report collection has ended',
		);
		return isset( $m[ $phase ] ) ? $m[ $phase ] : '';
	}

	/** Wrapper always printed so cached pages can be switched on by the browser. */
	public static function banner_wrap() {
		$s    = self::state();
		$html = self::banner_html( $s );
		printf(
			'<div class="swnm-b%s" data-swnm-banner data-sw-clock=\'%s\' role="region" aria-label="SKYWARN net status"%s>%s</div>',
			'standby' === $s['status'] ? ' is-standby' : '',
			esc_attr( wp_json_encode( self::clock_data( $s ) ) ),
			$html ? '' : ' hidden',
			self::kses( $html ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered through wp_kses() in self::kses().
		);
	}

	private static $banner_done = false;

	/** Banner at the top of the page on themes that support wp_body_open. */
	public static function body_open_banner() {
		if ( is_admin() || self::$banner_done || ! apply_filters( 'swnm_show_banner', true ) ) {
			return;
		}
		self::$banner_done = true;
		self::banner_wrap();
	}

	/** Older themes without wp_body_open: print in the footer and move it to the top of <body>. */
	public static function footer_banner() {
		if ( is_admin() || self::$banner_done || ! apply_filters( 'swnm_show_banner', true ) ) {
			return;
		}
		self::$banner_done = true;
		echo '<div id="swnm-banner-slot">';
		self::banner_wrap();
		echo '</div>'; // swnm.js moves #swnm-banner-slot to the top of <body>.
	}

	public static function banner_shortcode() {
		self::$banner_done = true;
		ob_start();
		self::banner_wrap();
		return ob_get_clean();
	}

	public static function shortcode() {
		return '<div class="swnm-embed" data-swnm-card>' . self::card_html() . '</div>';
	}

	/** Put the card first on the front page (Settings → Where the card goes). */
	private static $card_done = false;

	private static function wants_auto_card() {
		return ! is_admin() && 'front' === self::settings()['card_auto'] && ( is_front_page() || ( is_home() && 'posts' === get_option( 'show_on_front' ) ) );
	}

	public static function auto_card( $content ) {
		$done = self::$card_done;
		if ( $done || is_admin() || ! in_the_loop() || ! is_main_query() || 'front' !== self::settings()['card_auto'] ) {
			return $content;
		}
		if ( ! ( is_front_page() || ( is_home() && 'posts' === get_option( 'show_on_front' ) ) ) || has_shortcode( $content, 'skywarn_net' ) ) {
			return $content;
		}
		self::$card_done = true;
		ob_start();
		self::home_section();
		return ob_get_clean() . $content;
	}

	/**
	 * Block themes and page builders often skip the_content on the front page.
	 * Print the card in the footer and move it to the top of the main content area.
	 */
	public static function footer_card() {
		if ( self::$card_done || ! self::wants_auto_card() ) {
			return;
		}
		self::$card_done = true;
		$sel = trim( (string) self::settings()['card_selector'] );
		$sel = $sel ? $sel : 'main, #main, .site-main, #primary, #content, .wp-site-blocks';
		// swnm.js moves this into the selector's element.
		echo '<div id="swnm-card-slot" data-swnm-target="' . esc_attr( $sel ) . '">';
		self::home_section();
		echo '</div>';
	}

	/** Allowed markup for the banner and card when echoing pre-built HTML. */
	public static function kses( $html ) {
		static $allowed = null;
		if ( null === $allowed ) {
			$allowed = wp_kses_allowed_html( 'post' );
			$extra   = array( 'aria-live' => true, 'tabindex' => true, 'hidden' => true );
			foreach ( array( 'div', 'p', 'span', 'section', 'article', 'header', 'footer', 'ul', 'li', 'dl', 'dt', 'dd', 'table', 'thead', 'tbody', 'tr', 'th', 'td', 'details', 'summary', 'a', 'img', 'h2', 'b', 'i', 'small', 'strong' ) as $t ) {
				$allowed[ $t ] = array_merge( isset( $allowed[ $t ] ) ? $allowed[ $t ] : array(), $extra );
			}
			$allowed['svg']  = array( 'class' => true, 'viewbox' => true, 'width' => true, 'height' => true, 'aria-hidden' => true, 'role' => true, 'focusable' => true );
			$allowed['g']    = array( 'transform' => true );
			$allowed['path'] = array( 'd' => true, 'fill' => true );
		}
		return wp_kses( $html, $allowed );
	}

	/* ---------------- Organization helpers ---------------- */

	public static function org() {
		$o = trim( (string) self::settings()['org_name'] );
		return $o ? $o : get_bloginfo( 'name' );
	}

	public static function freq( $s, $with_modes = false ) {
		$set = self::settings();
		return trim( (string) ( $s['freq'] ? $s['freq'] : $set['org_freq'] ) );
	}

	public static function modes( $s ) {
		return trim( (string) ( $s['modes'] ? $s['modes'] : self::settings()['org_modes'] ) );
	}

	public static function listen_url() {
		return trim( (string) self::settings()['listen_url'] );
	}

	public static function office() {
		$o = trim( (string) self::settings()['nws_office'] );
		return $o ? $o : 'the National Weather Service';
	}

	public static function login_slug() {
		$s = sanitize_title( (string) self::settings()['login_slug'] );
		return $s ? $s : 'skywarn-admin';
	}

	public static function card_html( $s = null ) {
		$s = $s ? $s : self::state();
		if ( ! self::is_on( $s ) || ! $s['show_card'] ) {
			return '';
		}
		$set      = self::settings();
		$all      = self::reports( (int) $s['net_id'], false );
		$stations = self::latest_by_station( $all );
		$stats    = self::stats( $all );
		$haz      = self::hazard_name( $s );
		$sched    = self::schedule( $s );
		$alerts   = $set['show_alerts'] ? self::alerts() : array();
		$freq     = self::freq( $s );
		$modes    = self::modes( $s );
		$cstart   = self::local_ts( $s['collect_start'] );
		$cend     = self::local_ts( $s['collect_end'] );
		$window   = $cstart ? self::fmt( $cstart, 'D g:i A' ) . ( $cend ? ' – ' . self::fmt( $cend, wp_date( 'Ymd', $cstart, wp_timezone() ) === wp_date( 'Ymd', $cend, wp_timezone() ) ? 'g:i A' : 'D g:i A' ) : '' ) : 'From activation until the net is secured';
		$standby  = 'standby' === $s['status'];
		$sev      = self::severe_codes();
		ob_start();
		?>
		<article class="swnm<?php echo $standby ? ' is-standby' : ''; ?>" aria-labelledby="swnm-h" data-sw-clock='<?php echo esc_attr( wp_json_encode( self::clock_data( $s ) ) ); ?>'>
			<header class="swnm__head">
				<img class="swnm__logo" src="<?php echo esc_url( self::logo_url() ); ?>" alt="SKYWARN" width="88" height="88">
				<div class="swnm__titles">
					<p class="swnm__kicker"><span class="swnm__led" aria-hidden="true"></span> <?php echo $standby ? 'Spotter net on standby' : 'Spotter net activated'; ?> · <?php echo esc_html( $s['type'] ); ?></p>
					<h2 class="swnm__title" id="swnm-h"><span>SKYWARN</span> <?php echo esc_html( $haz ); ?></h2>
					<?php if ( $s['area'] ) : ?>
						<p class="swnm__area"><?php echo esc_html( $s['area'] ); ?></p>
					<?php endif; ?>
				</div>
				<div class="swnm__clock" data-swnm-clock>
					<p class="swnm__clocklabel" data-sw-label>Next check-in in</p>
					<p class="swnm__clocktime" data-sw-time>--:--</p>
					<p class="swnm__clocksub"><?php echo esc_html( self::schedule_label( $s ) ); ?></p>
				</div>
			</header>
			<div class="swnm__hazard" aria-hidden="true"></div>

			<dl class="swnm__facts">
				<div><dt>Net control</dt><dd><strong><?php echo esc_html( $s['ncs_call'] ? $s['ncs_call'] : 'TBA' ); ?></strong><?php echo $s['ncs_name'] ? ' ' . esc_html( $s['ncs_name'] ) : ''; ?></dd></div>
				<?php if ( $s['ncs_alt'] ) : ?>
					<div><dt>Alternate</dt><dd><?php echo esc_html( $s['ncs_alt'] ); ?></dd></div>
				<?php endif; ?>
				<div><dt>Collecting reports</dt><dd><?php echo esc_html( $window ); ?></dd></div>
				<?php if ( $freq || $modes ) : ?><div><dt>Frequency</dt><dd><?php echo esc_html( $freq ? $freq : $modes ); ?><?php echo $freq && $modes ? '<small>' . esc_html( $modes ) . '</small>' : ''; ?></dd></div><?php endif; ?>
				<div><dt>Reports go to</dt><dd><?php echo esc_html( $set['nws_office'] ? $set['nws_office'] : 'National Weather Service' ); ?><?php echo $s['liaison'] ? '<small>Liaison ' . esc_html( $s['liaison'] ) . '</small>' : ''; ?></dd></div>
			</dl>

			<?php if ( $s['public_note'] ) : ?>
				<p class="swnm__note"><?php echo esc_html( $s['public_note'] ); ?></p>
			<?php endif; ?>

			<?php if ( $alerts ) : ?>
				<ul class="swnm__alerts" aria-label="Active National Weather Service alerts">
					<?php foreach ( $alerts as $a ) : ?>
						<li class="sev-<?php echo esc_attr( strtolower( $a['severity'] ) ); ?>">
							<a href="<?php echo esc_url( $a['url'] ); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html( $a['event'] ); ?></strong></a>
							<?php if ( $a['ends'] ) : ?><span>until <?php echo esc_html( self::fmt( $a['ends'], 'D g:i A' ) ); ?></span><?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<div class="swnm__stats">
				<div><b><?php echo (int) $stats['stations']; ?></b><span>Stations checked in</span></div>
				<div><b><?php echo $stats['snow'] ? esc_html( (float) $stats['snow']['v'] ) . '<i>in</i>' : '–'; ?></b><span>Top snowfall<?php echo $stats['snow'] ? ' · ' . esc_html( $stats['snow']['loc'] ) : ''; ?></span></div>
				<div><b><?php echo $stats['rate'] ? esc_html( (float) $stats['rate']['v'] ) . '<i>in/hr</i>' : '–'; ?></b><span>Peak snow rate<?php echo $stats['rate'] ? ' · ' . esc_html( $stats['rate']['loc'] ) : ''; ?></span></div>
				<div><b><?php echo $stats['gust'] ? esc_html( (float) $stats['gust']['v'] ) . '<i>mph</i>' : '–'; ?></b><span>Peak wind<?php echo $stats['gust'] ? ' · ' . esc_html( $stats['gust']['loc'] ) : ''; ?></span></div>
				<div><b><?php echo $stats['baro'] ? esc_html( number_format( $stats['baro']['v'], 2 ) ) . '<i>in</i>' : '–'; ?></b><span>Lowest pressure</span></div>
				<div><b><?php echo (int) $stats['relayed']; ?></b><span>Relayed to NWS</span></div>
			</div>

			<div class="swnm__tablewrap" tabindex="0" aria-label="Check-ins and current conditions">
				<table class="swnm__table">
					<thead>
						<tr>
							<th scope="col">Station</th>
							<th scope="col">Location</th>
							<th scope="col">Time</th>
							<th scope="col">Temp</th>
							<th scope="col">Baro</th>
							<th scope="col">Conditions</th>
							<th scope="col">Wind</th>
							<th scope="col">Snow total</th>
							<th scope="col">Snow / hr</th>
						</tr>
					</thead>
					<tbody>
					<?php if ( ! $stations ) : ?>
						<tr class="swnm__empty"><td colspan="9">No check-ins yet. Spotters, listen for net control to call for reports.</td></tr>
					<?php endif; ?>
					<?php foreach ( $stations as $r ) : ?>
						<?php
						$fl   = self::criteria( $r, $set );
						$isev = (bool) array_intersect( array_keys( $fl ), $sev );
						$ts   = strtotime( $r['obs_gmt'] . ' UTC' );
						$deg  = self::dir_deg( $r['wind_dir'] );
						$trend = array( 'Rising' => '▲', 'Falling' => '▼', 'Steady' => '–' );
						?>
						<tr class="<?php echo $fl ? ( $isev ? 'is-severe' : 'is-flag' ) : ''; ?>">
							<th scope="row">
								<span class="swnm__call"><?php echo esc_html( $r['callsign'] ); ?></span>
								<?php if ( $set['public_names'] && $r['name'] ) : ?><span class="swnm__name"><?php echo esc_html( strtok( $r['name'], ' ' ) ); ?></span><?php endif; ?>
								<?php if ( $r['relayed'] ) : ?><span class="swnm__tag swnm__tag--nws" title="Relayed to the National Weather Service">NWS</span><?php endif; ?>
							</th>
							<td><?php echo esc_html( $r['location'] ); ?><?php echo $r['county'] ? '<small>' . esc_html( $r['county'] ) . ' Co.</small>' : ''; ?></td>
							<td class="swnm__num"><?php echo esc_html( self::fmt( $ts ) ); ?><?php echo $r['_count'] > 1 ? '<small>' . (int) $r['_count'] . ' reports</small>' : ''; ?></td>
							<td class="swnm__num"><?php echo null !== $r['temp_f'] ? esc_html( round( (float) $r['temp_f'] ) ) . '°' : '–'; ?><?php echo null !== $r['wind_chill'] ? '<small>WC ' . esc_html( round( (float) $r['wind_chill'] ) ) . '°</small>' : ''; ?></td>
							<td class="swnm__num"><?php echo null !== $r['baro_in'] ? esc_html( number_format( (float) $r['baro_in'], 2 ) ) . ( isset( $trend[ $r['baro_trend'] ] ) ? ' <span class="swnm__trend" title="' . esc_attr( $r['baro_trend'] ) . '">' . esc_html( $trend[ $r['baro_trend'] ] ) . '</span>' : '' ) : '–'; ?></td>
							<td>
								<?php echo esc_html( $r['conditions'] ? $r['conditions'] : '–' ); ?>
								<?php if ( $fl ) : ?>
									<span class="swnm__flags">
										<?php foreach ( $fl as $code => $label ) : ?>
											<span class="swnm__tag<?php echo in_array( $code, $sev, true ) ? ' swnm__tag--sev' : ''; ?>"><?php echo esc_html( $label ); ?></span>
										<?php endforeach; ?>
									</span>
								<?php endif; ?>
								<?php
								$extra = array();
								if ( null !== $r['vis_mi'] ) {
									$extra[] = 'Vis ' . (float) $r['vis_mi'] . ' mi';
								}
								if ( null !== $r['ice_in'] ) {
									$extra[] = 'Ice ' . (float) $r['ice_in'] . '"';
								}
								if ( null !== $r['hail_in'] ) {
									$extra[] = 'Hail ' . (float) $r['hail_in'] . '"';
								}
								if ( $extra ) {
									echo '<small>' . esc_html( implode( ' · ', $extra ) ) . '</small>';
								}
								?>
							</td>
							<td class="swnm__wind">
								<?php if ( null !== $deg ) : ?>
									<svg class="swnm__arrow" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><g transform="rotate(<?php echo esc_attr( $deg + 180 ); ?> 12 12)"><path d="M12 3l5 14-5-3-5 3z" fill="currentColor"/></g></svg>
								<?php endif; ?>
								<span><?php echo esc_html( 'CALM' === $r['wind_dir'] ? 'Calm' : trim( $r['wind_dir'] . ' ' . ( null !== $r['wind_mph'] ? round( (float) $r['wind_mph'] ) : '' ) ) ); ?><?php echo null !== $r['gust_mph'] ? ' <b>G' . esc_html( round( (float) $r['gust_mph'] ) ) . '</b>' : ''; ?><?php echo null !== $r['wind_mph'] || null !== $r['gust_mph'] ? ' <small>mph</small>' : ''; ?></span>
							</td>
							<td class="swnm__num swnm__snow<?php echo isset( $fl['total'] ) ? ' is-hit' : ''; ?>"><?php echo null !== $r['snow_total'] ? esc_html( (float) $r['snow_total'] ) . '"' : '–'; ?></td>
							<td class="swnm__num swnm__snow<?php echo isset( $fl['rate'] ) ? ' is-hit' : ''; ?>"><?php echo null !== $r['snow_rate'] ? esc_html( (float) $r['snow_rate'] ) . '"' : '–'; ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>

			<details class="swnm__what">
				<summary>What spotters should report</summary>
				<ul>
					<?php foreach ( preg_split( '/\r\n|\r|\n/', (string) $s['report_what'] ) as $line ) : ?>
						<?php if ( trim( $line ) ) : ?><li><?php echo esc_html( trim( $line ) ); ?></li><?php endif; ?>
					<?php endforeach; ?>
				</ul>
				<p>Give your call sign, location (town and county), the time of your observation and what you measured. Only report when it is safe to do so.</p>
			</details>

			<footer class="swnm__foot">
				<p>Updated <span data-sw-updated><?php echo esc_html( self::fmt( (int) $s['updated_at'] ? max( (int) $s['updated_at'], self::last_report_ts( $all ) ) : time(), 'g:i A' ) ); ?></span> · Refreshes every minute.<?php if ( $set['training_url'] ) : ?> Not a spotter yet? <a href="<?php echo esc_url( $set['training_url'] ); ?>" target="_blank" rel="noopener">Free SKYWARN spotter training from the National Weather Service</a>.<?php endif; ?></p>
				<div class="swnm__actions">
					<?php if ( self::listen_url() ) : ?><a class="swnm__btn" href="<?php echo esc_url( self::listen_url() ); ?>" target="_blank" rel="noopener">Listen to the net</a><?php endif; ?>
					<a class="swnm__login" href="<?php echo esc_url( home_url( '/' . self::login_slug() . '/' ) ); ?>">Net control login</a>
				</div>
			</footer>
		</article>
		<?php
		return ob_get_clean();
	}

	private static function last_report_ts( $reports ) {
		$m = 0;
		foreach ( $reports as $r ) {
			$m = max( $m, (int) strtotime( $r['created_gmt'] . ' UTC' ) );
		}
		return $m;
	}

	/** Homepage section wrapper (always printed; hidden when the net is off). */
	public static function home_section() {
		$html = self::card_html();
		printf(
			'<section class="swnm-section alignwide" id="skywarn" data-swnm-card%s aria-label="SKYWARN spotter net"><div class="swnm-wrap">%s</div></section>',
			$html ? '' : ' hidden',
			self::kses( $html ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Filtered through wp_kses() in self::kses().
		);
	}

	/* =========================================================
	 * REST + cache
	 * ======================================================= */

	public static function routes() {
		register_rest_route(
			'skywarn-net/v1',
			'/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'rest' ),
			)
		);
	}

	public static function rest() {
		$s    = self::state();
		$card = self::card_html( $s );
		$ban  = self::banner_html( $s );
		$r    = new WP_REST_Response(
			array(
				'status'  => $s['status'],
				'rev'     => md5( $card . $ban ),
				'banner'  => $ban,
				'card'    => $card,
				'standby' => 'standby' === $s['status'],
				'clock'   => self::clock_data( $s ),
			)
		);
		$r->header( 'Cache-Control', 'no-cache, max-age=0' );
		return $r;
	}

	/** Clear common page caches so visitors see the change right away. */
	public static function purge_caches() {
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Another plugin's cache-clear hook.
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			autoptimizeCache::clearall();
		}
		do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Another plugin's cache-clear hook.
		do_action( 'wpfc_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Another plugin's cache-clear hook.
		if ( function_exists( 'et_core_page_resource_auto_clear' ) ) {
			et_core_page_resource_auto_clear();
		}
	}
}

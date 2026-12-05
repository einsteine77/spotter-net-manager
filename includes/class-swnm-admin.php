<?php
/**
 * SKYWARN admin: Net control, Check-ins & reports, Net log, Settings, Team.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWNM_Admin {

	const SLUG = 'skywarn-net';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		foreach ( array( 'net', 'status', 'report', 'report_delete', 'report_relayed', 'settings', 'team_add', 'team_remove', 'team_pause', 'csv', 'net_delete' ) as $a ) {
			add_action( 'admin_post_swnm_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 20, 3 );
		add_action( 'admin_menu', array( __CLASS__, 'trim_menu' ), 999 );
		add_action( 'load-index.php', array( __CLASS__, 'dashboard_redirect' ) );
		add_action( 'admin_bar_menu', array( __CLASS__, 'admin_bar' ), 70 );
	}

	/* ---------------- Access ---------------- */

	private static function only_skywarn() {
		return current_user_can( SWNM::CAP ) && ! current_user_can( 'edit_posts' );
	}

	public static function login_redirect( $to, $requested, $user ) {
		if ( $user instanceof WP_User && $user->has_cap( SWNM::CAP ) && ! $user->has_cap( 'edit_posts' ) ) {
			return admin_url( 'admin.php?page=' . self::SLUG );
		}
		return $to;
	}

	public static function dashboard_redirect() {
		if ( self::only_skywarn() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
			exit;
		}
	}

	/** SKYWARN-only users see just SKYWARN and their profile. */
	public static function trim_menu() {
		if ( ! self::only_skywarn() ) {
			return;
		}
		global $menu;
		foreach ( (array) $menu as $item ) {
			if ( isset( $item[2] ) && ! in_array( $item[2], array( self::SLUG, 'profile.php' ), true ) ) {
				remove_menu_page( $item[2] );
			}
		}
	}

	public static function admin_bar( $bar ) {
		if ( ! current_user_can( SWNM::CAP ) ) {
			return;
		}
		$s = SWNM::state();
		if ( ! SWNM::is_on( $s ) ) {
			return; // Only show the status badge while a net is up.
		}
		$bar->add_node(
			array(
				'id'    => 'swnm',
				'title' => 'SKYWARN: ' . ( 'active' === $s['status'] ? 'ACTIVE' : ( 'standby' === $s['status'] ? 'Standby' : 'Off' ) ),
				'href'  => admin_url( 'admin.php?page=' . self::SLUG ),
				'meta'  => array( 'class' => 'swnm-ab is-' . $s['status'] ),
			)
		);
	}

	/* ---------------- Menu & assets ---------------- */

	public static function menu() {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M15.5 8.2A5 5 0 0 0 6 6.6 3.8 3.8 0 0 0 5.8 14h3.1l-1.6 4 5-5.6H9.9l1.4-2.6h4.4a2.8 2.8 0 0 0-.2-1.6z"/></svg>' );
		add_menu_page( 'SKYWARN Net', 'SKYWARN', SWNM::CAP, self::SLUG, array( __CLASS__, 'page_net' ), $icon, 3 );
		add_submenu_page( self::SLUG, 'SKYWARN Net Control', 'Net control', SWNM::CAP, self::SLUG, array( __CLASS__, 'page_net' ) );
		add_submenu_page( self::SLUG, 'Check-ins & Reports', 'Check-ins & reports', SWNM::CAP, self::SLUG . '-reports', array( __CLASS__, 'page_reports' ) );
		add_submenu_page( self::SLUG, 'SKYWARN Net Log', 'Net log', SWNM::CAP, self::SLUG . '-log', array( __CLASS__, 'page_log' ) );
		add_submenu_page( self::SLUG, 'SKYWARN Settings', 'Settings', SWNM::CAP_SETTINGS, self::SLUG . '-settings', array( __CLASS__, 'page_settings' ) );
		add_submenu_page( self::SLUG, 'SKYWARN Team', 'Team', 'promote_users', self::SLUG . '-team', array( __CLASS__, 'page_team' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			wp_add_inline_style( 'admin-bar', '#wpadminbar .swnm-ab.is-active > a{background:#c8102e!important;color:#fff!important;font-weight:700}#wpadminbar .swnm-ab.is-standby > a{background:#ffb000!important;color:#1a2230!important}' );
			return;
		}
		wp_enqueue_style( 'swnm-admin', SWNM_URL . 'assets/css/swnm-admin.css', array(), SWNM_VERSION );
		wp_enqueue_script( 'swnm-admin', SWNM_URL . 'assets/js/swnm-admin.js', array(), SWNM_VERSION, true );
		wp_add_inline_style( 'admin-bar', '#wpadminbar .swnm-ab.is-active > a{background:#c8102e!important;color:#fff!important;font-weight:700}#wpadminbar .swnm-ab.is-standby > a{background:#ffb000!important;color:#1a2230!important}' );
		if ( false !== strpos( $hook, 'settings' ) ) {
			wp_enqueue_media();
		}
		$station = false !== strpos( $hook, 'reports' ) ? self::station_obs() : null;
		wp_localize_script(
			'swnm-admin',
			'SWNMA',
			array(
				'th'       => SWNM::settings(),
				'station'  => $station,
				'clock'    => SWNM::clock_data(),
				'guidance' => array_map( array( 'SWNM', 'report_guidance' ), array( 'winter' => 'winter', 'severe' => 'severe', 'wind' => 'wind', 'flood' => 'flood', 'general' => 'general' ) ),
				'hazards'  => SWNM::hazards(),
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'lookup'   => SWNM::settings()['lookup_on'] ? wp_create_nonce( 'swnm_lookup' ) : '',
				'qrz'      => SWNM_Lookup::qrz_ready(),
			)
		);
	}

	/** Latest observation from the NWS station in Settings, for the "Fill from station" button. */
	public static function station_obs() {
		$id = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) SWNM::settings()['wx_station'] ) );
		if ( ! $id ) {
			return null;
		}
		$key = 'swnm_obs_' . $id;
		$hit = get_transient( $key );
		if ( false !== $hit ) {
			return $hit ? $hit : null;
		}
		$res = wp_remote_get( 'https://api.weather.gov/stations/' . rawurlencode( $id ) . '/observations/latest', array( 'timeout' => 6, 'headers' => array( 'Accept' => 'application/geo+json', 'User-Agent' => 'Spotter-Net-Manager/' . SWNM_VERSION . ' (' . home_url() . ')' ) ) );
		$p   = null;
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$j = json_decode( wp_remote_retrieve_body( $res ), true );
			$p = is_array( $j ) ? ( $j['properties'] ?? null ) : null;
		}
		if ( ! $p ) {
			set_transient( $key, 0, 5 * MINUTE_IN_SECONDS );
			return null;
		}
		$v   = function ( $k ) use ( $p ) {
			return isset( $p[ $k ]['value'] ) && null !== $p[ $k ]['value'] ? (float) $p[ $k ]['value'] : null;
		};
		$kmh = function ( $x ) {
			return null === $x ? null : round( $x * 0.621371 );
		};
		$dir = $v( 'windDirection' );
		$out = array(
			'id'   => $id,
			'temp' => null === $v( 'temperature' ) ? null : round( $v( 'temperature' ) * 9 / 5 + 32, 1 ),
			'wind' => $kmh( $v( 'windSpeed' ) ),
			'gust' => $kmh( $v( 'windGust' ) ),
			'dir'  => null === $dir ? '' : array_slice( SWNM::dirs(), 0, 16 )[ (int) round( ( (int) $dir % 360 ) / 22.5 ) % 16 ],
			'baro' => null === $v( 'barometricPressure' ) ? null : round( $v( 'barometricPressure' ) / 3386.389, 2 ),
		);
		set_transient( $key, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/* ---------------- Shared bits ---------------- */

	private static function head( $title ) {
		$s    = SWNM::state();
		$tabs = array(
			self::SLUG              => 'Net control',
			self::SLUG . '-reports' => 'Check-ins & reports',
			self::SLUG . '-log'     => 'Net log',
		);
		if ( current_user_can( SWNM::CAP_SETTINGS ) ) {
			$tabs[ self::SLUG . '-settings' ] = 'Settings';
		}
		if ( current_user_can( 'promote_users' ) ) {
			$tabs[ self::SLUG . '-team' ] = 'Team';
		}
		$cur = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : self::SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
		?>
		<div class="wrap swnm-a">
			<div class="swnm-a__top is-<?php echo esc_attr( $s['status'] ); ?>">
				<img src="<?php echo esc_url( SWNM::logo_url() ); ?>" alt="" width="56" height="56">
				<div>
					<h1><?php echo esc_html( $title ); ?></h1>
					<p class="swnm-a__status"><span class="swnm-a__led"></span>
						<?php
						if ( 'active' === $s['status'] ) {
							echo 'Net ACTIVE · ' . esc_html( SWNM::hazard_name( $s ) ) . ( $s['ncs_call'] ? ' · NCS ' . esc_html( $s['ncs_call'] ) : '' );
						} elseif ( 'standby' === $s['status'] ) {
							echo 'Net on STANDBY · ' . esc_html( SWNM::hazard_name( $s ) );
						} else {
							echo 'Net is off. The website shows no SKYWARN banner or card.';
						}
						?>
					</p>
				</div>
				<?php if ( SWNM::is_on( $s ) ) : ?>
					<div class="swnm-a__clock" data-swa-clock>
						<span data-sw-label>Next check-in in</span>
						<b data-sw-time>--:--</b>
					</div>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( home_url( '/#skywarn' ) ); ?>" target="_blank">View site</a>
				<a class="button swnm-a__out" href="<?php echo esc_url( wp_logout_url() ); ?>">Sign out</a>
			</div>
			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a class="nav-tab<?php echo $cur === $slug ? ' nav-tab-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			if ( isset( $_GET['msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['msg'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			}
			if ( isset( $_GET['err'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
				echo '<div class="notice notice-error"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['err'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			}
	}

	private static function foot() {
		echo '</div>';
	}

	private static function back( $page, $msg = '', $err = '', $extra = array() ) {
		$args = array_merge( array( 'page' => $page ), $extra );
		if ( $msg ) {
			$args['msg'] = $msg;
		}
		if ( $err ) {
			$args['err'] = $err;
		}
		wp_safe_redirect( add_query_arg( array_map( 'rawurlencode', $args ), admin_url( 'admin.php' ) ) );
		exit;
	}

	private static function guard( $action, $cap = null ) {
		if ( ! current_user_can( $cap ? $cap : SWNM::CAP ) ) {
			wp_die( 'You do not have permission to do that.', 403 );
		}
		check_admin_referer( 'swnm_' . $action );
	}

	private static function txt( $k, $max = 200 ) {
		return isset( $_POST[ $k ] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ), 0, $max ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
	}

	private static function area( $k, $max = 4000 ) {
		return isset( $_POST[ $k ] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ), 0, $max ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
	}

	private static function numf( $k ) {
		if ( ! isset( $_POST[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
			return null;
		}
		$v = trim( str_replace( ',', '.', sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in guard() by every caller.
		if ( '' === $v ) {
			return null;
		}
		if ( preg_match( '/^(\d+)\s*\/\s*(\d+)$/', $v, $m ) && (int) $m[2] ) { // 1/4
			return round( (int) $m[1] / (int) $m[2], 2 );
		}
		return is_numeric( $v ) ? (float) $v : null;
	}

	private static function call( $v ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9\/\-]/', '', (string) $v ) );
	}

	private static function dt_input( $v ) {
		return str_replace( ' ', 'T', (string) $v );
	}

	/* =========================================================
	 * Net control page
	 * ======================================================= */

	public static function page_net() {
		$s   = SWNM::state();
		$set = SWNM::settings();
		self::head( 'SKYWARN Net Control' );
		$now   = new DateTime( 'now', wp_timezone() );
		$sched = SWNM::schedule( $s );
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swnm-a__grid" data-swa-netform>
			<?php wp_nonce_field( 'swnm_net' ); ?>
			<input type="hidden" name="action" value="swnm_net">

			<div class="swnm-a__main">
				<section class="swnm-a__card swnm-a__switch">
					<h2>Net status</h2>
					<p>Activating shows the SKYWARN banner across the top of every page and shows the SKYWARN card on your site (first on the front page, or wherever you placed it). Standby shows them in amber. Securing the net removes both and closes the log.</p>
					<div class="swnm-a__switches">
						<button class="swnm-a__sw is-active<?php echo 'active' === $s['status'] ? ' is-current' : ''; ?>" name="set_status" value="active" type="submit">
							<b>Activate net</b><span>Banner and card go live</span>
						</button>
						<button class="swnm-a__sw is-standby<?php echo 'standby' === $s['status'] ? ' is-current' : ''; ?>" name="set_status" value="standby" type="submit">
							<b>Standby</b><span>Net is staffed and waiting</span>
						</button>
						<button class="swnm-a__sw is-off<?php echo 'off' === $s['status'] ? ' is-current' : ''; ?>" name="set_status" value="off" type="submit" <?php echo 'off' === $s['status'] ? 'disabled' : 'data-swa-confirm="Secure the SKYWARN net? The banner and card come down and the log for this net is closed."'; ?>>
							<b>Secure net</b><span>Banner and card come down</span>
						</button>
					</div>
					<p class="description">These buttons also save everything else on this page.</p>
				</section>

				<section class="swnm-a__card">
					<h2>Net details</h2>
					<table class="form-table" role="presentation">
						<tr><th><label for="sw-type">Net type</label></th><td>
							<select id="sw-type" name="type">
								<?php foreach ( array( 'Activation', 'NWS requested activation', 'Standby / monitoring', 'Training / drill' ) as $o ) : ?>
									<option <?php selected( $s['type'], $o ); ?>><?php echo esc_html( $o ); ?></option>
								<?php endforeach; ?>
							</select></td></tr>
						<tr><th><label for="sw-haz">Hazard</label></th><td>
							<select id="sw-haz" name="hazard" data-swa-hazard>
								<?php foreach ( SWNM::hazards() as $h => $g ) : ?>
									<option value="<?php echo esc_attr( $h ); ?>" data-group="<?php echo esc_attr( $g ); ?>" <?php selected( $s['hazard'], $h ); ?>><?php echo esc_html( $h ); ?></option>
								<?php endforeach; ?>
								<option value="Other" data-group="general" <?php selected( $s['hazard'], 'Other' ); ?>>Other…</option>
							</select>
							<input type="text" name="hazard_custom" value="<?php echo esc_attr( $s['hazard_custom'] ); ?>" placeholder="Hazard name" class="regular-text" data-swa-hazard-custom>
						</td></tr>
						<tr><th><label for="sw-area">Area covered</label></th><td><input id="sw-area" type="text" name="area" class="large-text" value="<?php echo esc_attr( $s['area'] ); ?>"></td></tr>
						<tr><th><label for="sw-ncs">Net control station</label></th><td>
							<input id="sw-ncs" type="text" name="ncs_call" value="<?php echo esc_attr( $s['ncs_call'] ); ?>" placeholder="Call sign" class="swnm-a__callin" required>
							<input type="text" name="ncs_name" value="<?php echo esc_attr( $s['ncs_name'] ); ?>" placeholder="Name">
						</td></tr>
						<tr><th><label for="sw-alt">Alternate net control</label></th><td><input id="sw-alt" type="text" name="ncs_alt" value="<?php echo esc_attr( $s['ncs_alt'] ); ?>" placeholder="Call and name" class="regular-text"></td></tr>
						<tr><th><label for="sw-liaison">NWS liaison / relay</label></th><td><input id="sw-liaison" type="text" name="liaison" value="<?php echo esc_attr( $s['liaison'] ); ?>" placeholder="Station passing reports to <?php echo esc_attr( SWNM::office() ); ?>" class="regular-text"></td></tr>
						<tr><th><label for="sw-freq">Net frequency</label></th><td><input id="sw-freq" type="text" name="freq" value="<?php echo esc_attr( $s['freq'] ); ?>" placeholder="<?php echo esc_attr( SWNM::settings()['org_freq'] ? SWNM::settings()['org_freq'] : '146.940 MHz, PL 88.5' ); ?>" class="regular-text"><p class="description">Leave empty to use the default frequency from Settings.</p></td></tr>
						<tr><th><label for="sw-modes">Linked modes</label></th><td><input id="sw-modes" type="text" name="modes" value="<?php echo esc_attr( $s['modes'] ); ?>" placeholder="<?php echo esc_attr( SWNM::settings()['org_modes'] ? SWNM::settings()['org_modes'] : 'AllStar, EchoLink, DMR talkgroup…' ); ?>" class="large-text"></td></tr>
					</table>
				</section>

				<section class="swnm-a__card">
					<h2>Time conditions</h2>
					<p>When reports are collected and when net control calls for check-ins. The banner and the homepage card count down to the next check-in from these settings. All times are Eastern.</p>
					<table class="form-table" role="presentation">
						<tr><th><label for="sw-cs">Collect reports from</label></th><td>
							<input id="sw-cs" type="datetime-local" name="collect_start" value="<?php echo esc_attr( self::dt_input( $s['collect_start'] ) ); ?>" data-swa-sched>
							<button type="button" class="button button-small" data-swa-now="sw-cs">Now</button>
							<label for="sw-ce" class="swnm-a__inl">until</label>
							<input id="sw-ce" type="datetime-local" name="collect_end" value="<?php echo esc_attr( self::dt_input( $s['collect_end'] ) ); ?>" data-swa-sched>
							<span class="swnm-a__quick">
								<button type="button" class="button button-small" data-swa-plus="4">+4 h</button>
								<button type="button" class="button button-small" data-swa-plus="8">+8 h</button>
								<button type="button" class="button button-small" data-swa-plus="12">+12 h</button>
								<button type="button" class="button button-small" data-swa-plus="24">+24 h</button>
							</span>
							<p class="description">Leave “from” empty to start at activation. Leave “until” empty for 24 hours.</p>
						</td></tr>
						<tr><th>Check-in schedule</th><td>
							<fieldset class="swnm-a__sched">
								<label><input type="radio" name="sched_mode" value="interval" <?php checked( $s['sched_mode'], 'interval' ); ?> data-swa-sched> Every
									<select name="sched_every" data-swa-sched>
										<?php foreach ( array( 10, 15, 20, 30, 45, 60, 90, 120, 180, 240 ) as $m ) : ?>
											<option value="<?php echo (int) $m; ?>" <?php selected( (int) $s['sched_every'], $m ); ?>><?php echo $m < 60 ? (int) $m . ' minutes' : esc_html( ( $m / 60 ) . ( 60 === $m ? ' hour' : ' hours' ) ); ?></option>
										<?php endforeach; ?>
									</select>
									starting when collection starts</label>
								<label><input type="radio" name="sched_mode" value="times" <?php checked( $s['sched_mode'], 'times' ); ?> data-swa-sched> At these times
									<input type="text" name="sched_times" value="<?php echo esc_attr( $s['sched_times'] ); ?>" placeholder="19:00, 20:00, 21:30" class="regular-text" data-swa-sched></label>
								<label><input type="radio" name="sched_mode" value="continuous" <?php checked( $s['sched_mode'], 'continuous' ); ?> data-swa-sched> Open net, reports any time (no countdown)</label>
							</fieldset>
						</td></tr>
						<tr><th><label for="sw-win">Each check-in stays open for</label></th><td>
							<input id="sw-win" type="number" min="1" max="120" name="sched_window" value="<?php echo (int) $s['sched_window']; ?>" class="small-text" data-swa-sched> minutes
							<p class="description">While a round is open the banner reads “Check-ins open now”.</p>
						</td></tr>
						<tr><th><label for="sw-auto">Secure automatically</label></th><td>
							<select id="sw-auto" name="auto_secure">
								<option value="0" <?php selected( (int) $s['auto_secure'], 0 ); ?>>No, net control secures the net</option>
								<?php foreach ( array( 1, 2, 4, 8 ) as $h ) : ?>
									<option value="<?php echo (int) $h; ?>" <?php selected( (int) $s['auto_secure'], $h ); ?>><?php echo (int) $h; ?> hour<?php echo $h > 1 ? 's' : ''; ?> after collection ends</option>
								<?php endforeach; ?>
							</select>
						</td></tr>
					</table>
					<div class="swnm-a__rounds">
						<h3>Upcoming check-ins <small>(saved schedule)</small></h3>
						<?php
						$up = array_values( array_filter( $sched['times'], function ( $t ) { return $t + 60 > time(); } ) );
						if ( 'continuous' === $sched['mode'] ) {
							echo '<p>Open net: reports any time from ' . esc_html( SWNM::fmt( $sched['start'], 'D g:i A' ) ) . ' to ' . esc_html( SWNM::fmt( $sched['end'], 'D g:i A' ) ) . '.</p>';
						} elseif ( ! $up ) {
							echo '<p>No check-ins left in this window.</p>';
						} else {
							echo '<ol>';
							foreach ( array_slice( $up, 0, 12 ) as $t ) {
								echo '<li>' . esc_html( SWNM::fmt( $t, 'D g:i A' ) ) . '</li>';
							}
							echo '</ol>';
							if ( count( $up ) > 12 ) {
								echo '<p class="description">and ' . ( count( $up ) - 12 ) . ' more until ' . esc_html( SWNM::fmt( $sched['end'], 'D g:i A' ) ) . '.</p>';
							}
						}
						?>
					</div>
				</section>

				<section class="swnm-a__card">
					<h2>What spotters should report</h2>
					<p>Shown on the homepage card. Choosing a hazard above fills this in with NWS reporting criteria; edit it as needed.</p>
					<textarea name="report_what" rows="8" class="large-text" data-swa-guidance><?php echo esc_textarea( $s['report_what'] ); ?></textarea>
					<h2>Public bulletin</h2>
					<p>A short note for visitors, e.g. “Lake effect band over the Southtowns. Spotters south of Route 20A, please check in.”</p>
					<textarea name="public_note" rows="3" class="large-text"><?php echo esc_textarea( $s['public_note'] ); ?></textarea>
				</section>
			</div>

			<aside class="swnm-a__side">
				<section class="swnm-a__card">
					<h2>On the website</h2>
					<label class="swnm-a__check"><input type="checkbox" name="show_banner" value="1" <?php checked( $s['show_banner'] ); ?>> Banner across the top of every page</label>
					<label class="swnm-a__check"><input type="checkbox" name="show_card" value="1" <?php checked( $s['show_card'] ); ?>> SKYWARN card on the site</label>
					<p><label for="sw-bt"><strong>Banner text</strong> (optional)</label><br>
					<input id="sw-bt" type="text" name="banner_text" value="<?php echo esc_attr( $s['banner_text'] ); ?>" class="widefat" placeholder="Hazard · Net control · Frequency"></p>
					<p class="description">The check-in countdown always shows on the banner.</p>
					<p><button type="submit" class="button button-primary button-large" name="set_status" value="">Save net details</button></p>
				</section>
				<section class="swnm-a__card">
					<h2>This net</h2>
					<?php
					$reps = SWNM::reports( (int) $s['net_id'] );
					$st   = SWNM::stats( $reps );
					?>
					<ul class="swnm-a__mini">
						<li><b><?php echo (int) $st['stations']; ?></b> stations</li>
						<li><b><?php echo (int) $st['reports']; ?></b> reports</li>
						<li><b><?php echo (int) $st['relayed']; ?></b> relayed to NWS</li>
					</ul>
					<?php if ( $s['activated_at'] && SWNM::is_on( $s ) ) : ?>
						<p class="description">Opened <?php echo esc_html( SWNM::fmt( (int) $s['activated_at'], 'D M j, g:i A' ) ); ?><?php echo $s['activated_by'] ? ' by ' . esc_html( $s['activated_by'] ) : ''; ?>.</p>
					<?php endif; ?>
					<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-reports' ) ); ?>">Log check-ins</a></p>
				</section>
				<?php $alerts = SWNM::alerts(); ?>
				<section class="swnm-a__card">
					<h2>Active NWS alerts</h2>
					<?php if ( ! $alerts ) : ?>
						<p>None for the configured counties right now.</p>
					<?php else : ?>
						<ul class="swnm-a__alerts">
							<?php foreach ( $alerts as $a ) : ?>
								<li class="sev-<?php echo esc_attr( strtolower( $a['severity'] ) ); ?>"><strong><?php echo esc_html( $a['event'] ); ?></strong><?php echo $a['ends'] ? ' until ' . esc_html( SWNM::fmt( $a['ends'], 'D g:i A' ) ) : ''; ?><br><small><?php echo esc_html( wp_trim_words( $a['areas'], 18 ) ); ?></small></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</section>
			</aside>
		</form>
		<?php
		self::foot();
	}

	public static function handle_net() {
		self::guard( 'net' );
		$s    = SWNM::state();
		$haz  = self::txt( 'hazard', 120 );
		$mode = self::txt( 'sched_mode', 20 );
		$s    = array_merge(
			$s,
			array(
				'type'          => self::txt( 'type', 40 ),
				'hazard'        => ( isset( SWNM::hazards()[ $haz ] ) || 'Other' === $haz ) ? $haz : 'NWS spotter activation',
				'hazard_custom' => self::txt( 'hazard_custom', 120 ),
				'area'          => self::txt( 'area', 300 ),
				'ncs_call'      => self::call( self::txt( 'ncs_call', 20 ) ),
				'ncs_name'      => self::txt( 'ncs_name', 80 ),
				'ncs_alt'       => self::txt( 'ncs_alt', 120 ),
				'liaison'       => self::txt( 'liaison', 120 ),
				'freq'          => self::txt( 'freq', 120 ),
				'modes'         => self::txt( 'modes', 200 ),
				'collect_start' => self::clean_dt( self::txt( 'collect_start', 20 ) ),
				'collect_end'   => self::clean_dt( self::txt( 'collect_end', 20 ) ),
				'sched_mode'    => in_array( $mode, array( 'interval', 'times', 'continuous' ), true ) ? $mode : 'interval',
				'sched_every'   => max( 5, min( 720, (int) self::txt( 'sched_every', 5 ) ) ),
				'sched_times'   => self::clean_times( self::txt( 'sched_times', 300 ) ),
				'sched_window'  => max( 1, min( 120, (int) self::txt( 'sched_window', 5 ) ) ),
				'auto_secure'   => max( 0, min( 48, (int) self::txt( 'auto_secure', 3 ) ) ),
				'report_what'   => self::area( 'report_what' ),
				'public_note'   => self::area( 'public_note', 600 ),
				'show_banner'   => empty( $_POST['show_banner'] ) ? 0 : 1, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
				'show_card'     => empty( $_POST['show_card'] ) ? 0 : 1, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
				'banner_text'   => self::txt( 'banner_text', 200 ),
			)
		);
		$err = '';
		if ( $s['collect_start'] && $s['collect_end'] && SWNM::local_ts( $s['collect_end'] ) <= SWNM::local_ts( $s['collect_start'] ) ) {
			$err = 'The collection end time is before the start time, so check-ins run for 24 hours from the start. Fix the end time to shorten it.';
		}
		if ( 'times' === $s['sched_mode'] && '' === $s['sched_times'] ) {
			$err = 'No valid check-in times were entered. Use 24-hour times like 19:00, 20:30.';
		}
		update_option( 'swnm_state', $s, false );
		SWNM::sync_net_row( $s );

		$set = isset( $_POST['set_status'] ) ? sanitize_key( wp_unslash( $_POST['set_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		$msg = 'Net details saved.';
		if ( in_array( $set, array( 'active', 'standby', 'off' ), true ) && $set !== $s['status'] ) {
			$u = wp_get_current_user();
			SWNM::set_status( $set, $u->display_name );
			$msg = 'active' === $set ? 'SKYWARN net ACTIVATED. The banner and homepage card are live.' : ( 'standby' === $set ? 'SKYWARN net set to standby.' : 'SKYWARN net secured. The banner and card are down.' );
		} else {
			SWNM::save_state( SWNM::state() );
		}
		self::back( self::SLUG, $msg, $err );
	}

	private static function clean_dt( $v ) {
		$v = str_replace( 'T', ' ', trim( $v ) );
		return preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $v ) ? $v : '';
	}

	private static function clean_times( $v ) {
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', $v ) as $t ) {
			if ( preg_match( '/^(\d{1,2}):?(\d{2})$/', $t, $m ) && (int) $m[1] < 24 && (int) $m[2] < 60 ) {
				$out[] = sprintf( '%02d:%02d', $m[1], $m[2] );
			}
		}
		$out = array_unique( $out );
		sort( $out );
		return implode( ', ', $out );
	}

	public static function handle_status() {
		self::guard( 'status' );
		$st = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		if ( in_array( $st, array( 'active', 'standby', 'off' ), true ) ) {
			SWNM::set_status( $st, wp_get_current_user()->display_name );
		}
		self::back( self::SLUG, 'Status updated.' );
	}

	/* =========================================================
	 * Reports page
	 * ======================================================= */

	public static function page_reports() {
		global $wpdb;
		$s   = SWNM::state();
		$set = SWNM::settings();
		self::head( 'Check-ins & Reports' );
		if ( ! SWNM::is_on( $s ) ) {
			echo '<div class="swnm-a__card"><h2>The net is off</h2><p>Activate the net or set it to standby on <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">Net control</a> to start logging check-ins. Past nets are in the <a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-log' ) ) . '">Net log</a>.</p></div>';
			self::foot();
			return;
		}
		$edit = null;
		if ( isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			$edit = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', SWNM::table( 'reports' ), absint( wp_unslash( $_GET['edit'] ) ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.Security.NonceVerification.Recommended -- Plugin's own table, live data.
		}
		$reps     = SWNM::reports( (int) $s['net_id'] );
		$stations = SWNM::latest_by_station( $reps );
		// Known spotters from every past net, for autofill.
		$known = array();
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT callsign, name, spotter_id, location, county, method FROM %i ORDER BY id DESC LIMIT %d', SWNM::table( 'reports' ), 3000 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table, live data.
		foreach ( (array) $rows as $r ) {
			if ( ! isset( $known[ $r['callsign'] ] ) ) {
				$known[ $r['callsign'] ] = $r;
			}
		}
		$v = function ( $k, $def = '' ) use ( $edit ) {
			return $edit && null !== $edit[ $k ] ? $edit[ $k ] : $def;
		};
		$obs = $edit ? SWNM::fmt( strtotime( $edit['obs_gmt'] . ' UTC' ), 'Y-m-d\TH:i' ) : wp_date( 'Y-m-d\TH:i', time(), wp_timezone() );
		?>
		<?php wp_add_inline_script( 'swnm-admin', 'window.SWNM_KNOWN = ' . wp_json_encode( $known ) . ';', 'before' ); ?>
		<datalist id="swnm-a-calls"><?php foreach ( array_keys( $known ) as $c ) { echo '<option value="' . esc_attr( $c ) . '">'; } ?></datalist>
		<datalist id="swnm-a-counties"><?php foreach ( array_filter( array_map( 'trim', explode( ',', (string) $set['counties'] ) ) ) as $c ) { echo '<option value="' . esc_attr( $c ) . '">'; } ?></datalist>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="swnm-a__card swnm-a__entry" data-swa-entry autocomplete="off">
			<?php wp_nonce_field( 'swnm_report' ); ?>
			<input type="hidden" name="action" value="swnm_report">
			<input type="hidden" name="id" value="<?php echo $edit ? (int) $edit['id'] : 0; ?>">
			<div class="swnm-a__entryhead">
				<h2><?php echo $edit ? 'Edit report #' . (int) $edit['id'] : 'Log a check-in or report'; ?></h2>
				<div class="swnm-a__flagsprev" data-swa-flags aria-live="polite"></div>
				<?php if ( $edit ) : ?><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-reports' ) ); ?>">Cancel edit</a><?php endif; ?>
			</div>

			<fieldset class="swnm-a__fs">
				<legend>Station</legend>
				<label class="w-call">Call sign<input type="text" name="callsign" list="swnm-a-calls" value="<?php echo esc_attr( $v( 'callsign' ) ); ?>" required autofocus data-swa-call></label>
				<label class="w-name">Name<input type="text" name="name" value="<?php echo esc_attr( $v( 'name' ) ); ?>"></label>
				<label class="w-sid">Spotter ID<input type="text" name="spotter_id" value="<?php echo esc_attr( $v( 'spotter_id' ) ); ?>"></label>
				<label class="w-loc">Location (town)<input type="text" name="location" value="<?php echo esc_attr( $v( 'location' ) ); ?>" required></label>
				<label class="w-county">County<input type="text" name="county" list="swnm-a-counties" value="<?php echo esc_attr( $v( 'county' ) ); ?>"></label>
				<label class="w-time">Observation time<input type="datetime-local" name="obs" value="<?php echo esc_attr( $obs ); ?>" data-swa-obs></label>
				<label class="w-meth">Via<select name="method"><?php foreach ( SWNM::methods() as $m ) : ?><option <?php selected( $v( 'method', 'RF' ), $m ); ?>><?php echo esc_html( $m ); ?></option><?php endforeach; ?></select></label>
				<p class="swnm-a__lookup" data-swa-lookup aria-live="polite"><?php
				if ( ! $set['lookup_on'] ) {
					echo esc_html__( 'Call sign lookup is off.', 'spotter-net-manager' ) . ' ';
					if ( current_user_can( SWNM::CAP_SETTINGS ) ) {
						echo '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-settings#sws-lookup_on' ) ) . '">' . esc_html__( 'Turn it on in Settings', 'spotter-net-manager' ) . '</a> ' . esc_html__( 'to fill in name, town and county automatically.', 'spotter-net-manager' );
					}
				}
				?></p>
			</fieldset>

			<fieldset class="swnm-a__fs">
				<legend>Conditions
					<button type="button" class="button button-small" data-swa-station hidden>Fill from club weather station</button>
				</legend>
				<label class="w-n">Temp °F<input type="text" inputmode="decimal" name="temp_f" value="<?php echo esc_attr( $v( 'temp_f' ) ); ?>" data-swa-wx></label>
				<label class="w-n">Wind chill °F<input type="text" inputmode="decimal" name="wind_chill" value="<?php echo esc_attr( $v( 'wind_chill' ) ); ?>" data-swa-wx></label>
				<label class="w-n">Baro inHg<input type="text" inputmode="decimal" name="baro_in" value="<?php echo esc_attr( $v( 'baro_in' ) ); ?>" placeholder="29.92" data-swa-wx></label>
				<label class="w-s">Trend<select name="baro_trend"><option value=""></option><?php foreach ( array( 'Rising', 'Steady', 'Falling' ) as $t ) : ?><option <?php selected( $v( 'baro_trend' ), $t ); ?>><?php echo esc_html( $t ); ?></option><?php endforeach; ?></select></label>
				<label class="w-cond">Conditions<select name="conditions" data-swa-wx><option value=""></option><?php foreach ( SWNM::conditions_list() as $c ) : ?><option <?php selected( $v( 'conditions' ), $c ); ?>><?php echo esc_html( $c ); ?></option><?php endforeach; ?></select></label>
				<label class="w-n">Wind mph<input type="text" inputmode="decimal" name="wind_mph" value="<?php echo esc_attr( $v( 'wind_mph' ) ); ?>" data-swa-wx></label>
				<label class="w-n">Gust mph<input type="text" inputmode="decimal" name="gust_mph" value="<?php echo esc_attr( $v( 'gust_mph' ) ); ?>" data-swa-wx></label>
				<label class="w-s">Direction<select name="wind_dir"><option value=""></option><?php foreach ( SWNM::dirs() as $d ) : ?><option <?php selected( $v( 'wind_dir' ), $d ); ?>><?php echo esc_html( $d ); ?></option><?php endforeach; ?></select></label>
				<label class="w-s">Wind is<select name="wind_est"><option value="0" <?php selected( (int) $v( 'wind_est', 0 ), 0 ); ?>>Measured</option><option value="1" <?php selected( (int) $v( 'wind_est', 0 ), 1 ); ?>>Estimated</option></select></label>
			</fieldset>

			<fieldset class="swnm-a__fs">
				<legend>Precipitation &amp; hazards</legend>
				<label class="w-n">Snow total in<input type="text" inputmode="decimal" name="snow_total" value="<?php echo esc_attr( $v( 'snow_total' ) ); ?>" data-swa-wx></label>
				<label class="w-n">Snow / hr in<input type="text" inputmode="decimal" name="snow_rate" value="<?php echo esc_attr( $v( 'snow_rate' ) ); ?>" data-swa-wx></label>
				<label class="w-n">Snow depth in<input type="text" inputmode="decimal" name="snow_depth" value="<?php echo esc_attr( $v( 'snow_depth' ) ); ?>"></label>
				<label class="w-n">Ice in<input type="text" inputmode="decimal" name="ice_in" value="<?php echo esc_attr( $v( 'ice_in' ) ); ?>" data-swa-wx></label>
				<label class="w-n">Rain in<input type="text" inputmode="decimal" name="rain_in" value="<?php echo esc_attr( $v( 'rain_in' ) ); ?>"></label>
				<label class="w-n">Hail in<input type="text" inputmode="decimal" name="hail_in" value="<?php echo esc_attr( $v( 'hail_in' ) ); ?>" data-swa-wx></label>
				<label class="w-n">Visibility mi<input type="text" inputmode="decimal" name="vis_mi" value="<?php echo esc_attr( $v( 'vis_mi' ) ); ?>" placeholder="1/4" data-swa-wx></label>
				<label class="w-wide">Damage<input type="text" name="damage" value="<?php echo esc_attr( $v( 'damage' ) ); ?>" placeholder="Trees, wires, structures…" data-swa-wx></label>
				<label class="w-wide">Remarks<input type="text" name="notes" value="<?php echo esc_attr( $v( 'notes' ) ); ?>"></label>
			</fieldset>

			<div class="swnm-a__entryfoot">
				<label class="swnm-a__check"><input type="checkbox" name="relayed" value="1" <?php checked( (int) $v( 'relayed', 0 ) ); ?>> Relayed to <?php echo esc_html( $set['nws_office'] ? $set['nws_office'] : 'NWS' ); ?></label>
				<label class="swnm-a__check"><input type="checkbox" name="hidden" value="1" <?php checked( (int) $v( 'hidden', 0 ) ); ?>> Keep off the public card</label>
				<span class="swnm-a__spacer"></span>
				<button type="button" class="button" data-swa-clear>Clear</button>
				<button type="submit" class="button button-primary button-hero"><?php echo $edit ? 'Save changes' : 'Log report'; ?></button>
			</div>
		</form>

		<section class="swnm-a__card">
			<div class="swnm-a__tablehead">
				<h2>Stations checked in <span class="count">(<?php echo count( $stations ); ?>)</span></h2>
				<p>Newest report from each station. This is what the homepage card shows.</p>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-reports' ) ); ?>">Refresh</a>
			</div>
			<?php self::report_table( $stations, $s, true ); ?>
		</section>

		<section class="swnm-a__card">
			<div class="swnm-a__tablehead">
				<h2>Every report, newest first <span class="count">(<?php echo count( $reps ); ?>)</span></h2>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=swnm_csv&net=' . (int) $s['net_id'] ), 'swnm_csv' ) ); ?>">Export CSV</a>
			</div>
			<?php self::report_table( $reps, $s, false ); ?>
		</section>
		<?php
		self::foot();
	}

	private static function report_table( $rows, $s, $stations ) {
		$sev = SWNM::severe_codes();
		$set = SWNM::settings();
		if ( ! $rows ) {
			echo '<p>No reports yet.</p>';
			return;
		}
		?>
		<div class="swnm-a__tablewrap">
		<table class="widefat striped swnm-a__table">
			<thead><tr>
				<th>Station</th><th>Location</th><th>Time</th><th>Temp</th><th>Baro</th><th>Conditions</th><th>Wind</th><th>Snow</th><th>/hr</th><th>Other</th><th>NWS criteria</th><th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $rows as $r ) : ?>
				<?php
				$fl  = SWNM::criteria( $r, $set );
				$ts  = strtotime( $r['obs_gmt'] . ' UTC' );
				$oth = array();
				foreach ( array( 'snow_depth' => 'Depth %s"', 'ice_in' => 'Ice %s"', 'rain_in' => 'Rain %s"', 'hail_in' => 'Hail %s"', 'vis_mi' => 'Vis %s mi', 'wind_chill' => 'WC %s°' ) as $k => $f ) {
					if ( null !== $r[ $k ] ) {
						$oth[] = sprintf( $f, (float) $r[ $k ] );
					}
				}
				$prefill = array_intersect_key( $r, array_flip( array( 'callsign', 'name', 'spotter_id', 'location', 'county', 'method', 'temp_f', 'baro_in', 'baro_trend', 'conditions', 'wind_mph', 'gust_mph', 'wind_dir', 'wind_est', 'snow_total', 'snow_rate', 'snow_depth', 'ice_in', 'rain_in', 'hail_in', 'vis_mi', 'wind_chill' ) ) );
				?>
				<tr class="<?php echo $fl ? ( array_intersect( array_keys( $fl ), $sev ) ? 'is-severe' : 'is-flag' ) : ''; ?><?php echo $r['hidden'] ? ' is-hidden' : ''; ?>">
					<td><strong><?php echo esc_html( $r['callsign'] ); ?></strong><br><small><?php echo esc_html( trim( $r['name'] . ( $r['spotter_id'] ? ' · ID ' . $r['spotter_id'] : '' ) ) ); ?></small><?php echo $stations && $r['_count'] > 1 ? '<br><small>' . (int) $r['_count'] . ' reports</small>' : ''; ?></td>
					<td><?php echo esc_html( $r['location'] ); ?><br><small><?php echo esc_html( $r['county'] ? $r['county'] . ' Co.' : '' ); ?> <?php echo esc_html( $r['method'] ); ?></small></td>
					<td><?php echo esc_html( SWNM::fmt( $ts, 'g:i A' ) ); ?></td>
					<td><?php echo null !== $r['temp_f'] ? esc_html( (float) $r['temp_f'] ) . '°' : '–'; ?></td>
					<td><?php echo null !== $r['baro_in'] ? esc_html( number_format( (float) $r['baro_in'], 2 ) ) . ' <small>' . esc_html( $r['baro_trend'] ) . '</small>' : '–'; ?></td>
					<td><?php echo esc_html( $r['conditions'] ? $r['conditions'] : '–' ); ?></td>
					<td><?php echo esc_html( trim( $r['wind_dir'] . ' ' . ( null !== $r['wind_mph'] ? (float) $r['wind_mph'] : '' ) . ( null !== $r['gust_mph'] ? ' G' . (float) $r['gust_mph'] : '' ) ) ); ?><?php echo $r['wind_est'] ? ' <small>est.</small>' : ''; ?></td>
					<td><?php echo null !== $r['snow_total'] ? esc_html( (float) $r['snow_total'] ) . '"' : '–'; ?></td>
					<td><?php echo null !== $r['snow_rate'] ? esc_html( (float) $r['snow_rate'] ) . '"' : '–'; ?></td>
					<td><small><?php echo esc_html( implode( ' · ', $oth ) ); ?><?php echo $r['damage'] ? '<br><b>Damage:</b> ' . esc_html( $r['damage'] ) : ''; ?><?php echo $r['notes'] ? '<br>' . esc_html( $r['notes'] ) : ''; ?></small></td>
					<td>
						<?php foreach ( $fl as $code => $label ) : ?><span class="swnm-a__tag<?php echo in_array( $code, $sev, true ) ? ' is-sev' : ''; ?>"><?php echo esc_html( $label ); ?></span><?php endforeach; ?>
						<?php if ( $r['relayed'] ) : ?><span class="swnm-a__tag is-ok">Relayed <?php echo $r['relayed_gmt'] ? esc_html( SWNM::fmt( strtotime( $r['relayed_gmt'] . ' UTC' ) ) ) : ''; ?></span><?php endif; ?>
						<?php if ( $r['hidden'] ) : ?><span class="swnm-a__tag">Not public</span><?php endif; ?>
					</td>
					<td class="swnm-a__acts">
						<?php if ( $stations ) : ?>
							<button type="button" class="button button-small button-primary" data-swa-update='<?php echo esc_attr( wp_json_encode( $prefill ) ); ?>'>New report</button>
						<?php endif; ?>
						<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-reports&edit=' . (int) $r['id'] ) ); ?>">Edit</a>
						<a class="button button-small" href="<?php echo esc_url( SWNM::nws_mailto( $r, $s ) ); ?>" title="Opens your email with the report addressed to <?php echo esc_attr( $set['nws_email'] ); ?>">Email NWS</a>
						<button type="button" class="button button-small" data-swa-copy="<?php echo esc_attr( SWNM::nws_text( $r, $s ) ); ?>">Copy</button>
						<?php if ( ! $r['relayed'] ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'swnm_report_relayed' ); ?><input type="hidden" name="action" value="swnm_report_relayed"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><button class="button button-small">Mark relayed</button></form>
						<?php endif; ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-swa-confirm="Delete this report from <?php echo esc_attr( $r['callsign'] ); ?>?"><?php wp_nonce_field( 'swnm_report_delete' ); ?><input type="hidden" name="action" value="swnm_report_delete"><input type="hidden" name="id" value="<?php echo (int) $r['id']; ?>"><button class="button button-small button-link-delete">Delete</button></form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<?php
	}

	public static function handle_report() {
		global $wpdb;
		self::guard( 'report' );
		$s = SWNM::state();
		if ( ! SWNM::is_on( $s ) ) {
			self::back( self::SLUG . '-reports', '', 'The net is off. Activate it first.' );
		}
		$id  = absint( wp_unslash( $_POST['id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		$obs = SWNM::local_ts( self::txt( 'obs', 20 ) );
		$row = array(
			'obs_gmt'    => gmdate( 'Y-m-d H:i:s', $obs ? $obs : time() ),
			'callsign'   => self::call( self::txt( 'callsign', 20 ) ),
			'name'       => self::txt( 'name', 80 ),
			'spotter_id' => self::txt( 'spotter_id', 40 ),
			'location'   => self::txt( 'location', 120 ),
			'county'     => preg_replace( '/\s+county$/i', '', self::txt( 'county', 60 ) ),
			'method'     => in_array( self::txt( 'method' ), SWNM::methods(), true ) ? self::txt( 'method' ) : 'RF',
			'temp_f'     => self::numf( 'temp_f' ),
			'wind_chill' => self::numf( 'wind_chill' ),
			'baro_in'    => self::numf( 'baro_in' ),
			'baro_trend' => in_array( self::txt( 'baro_trend' ), array( 'Rising', 'Steady', 'Falling' ), true ) ? self::txt( 'baro_trend' ) : '',
			'conditions' => in_array( self::txt( 'conditions' ), SWNM::conditions_list(), true ) ? self::txt( 'conditions' ) : '',
			'wind_mph'   => self::numf( 'wind_mph' ),
			'gust_mph'   => self::numf( 'gust_mph' ),
			'wind_dir'   => in_array( self::txt( 'wind_dir' ), SWNM::dirs(), true ) ? self::txt( 'wind_dir' ) : '',
			'wind_est'   => '1' === self::txt( 'wind_est' ) ? 1 : 0,
			'snow_total' => self::numf( 'snow_total' ),
			'snow_rate'  => self::numf( 'snow_rate' ),
			'snow_depth' => self::numf( 'snow_depth' ),
			'ice_in'     => self::numf( 'ice_in' ),
			'rain_in'    => self::numf( 'rain_in' ),
			'hail_in'    => self::numf( 'hail_in' ),
			'vis_mi'     => self::numf( 'vis_mi' ),
			'damage'     => self::txt( 'damage', 500 ),
			'notes'      => self::txt( 'notes', 500 ),
			'hidden'     => empty( $_POST['hidden'] ) ? 0 : 1, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		);
		if ( '' === $row['callsign'] || '' === $row['location'] ) {
			self::back( self::SLUG . '-reports', '', 'Call sign and location are required.' );
		}
		// Sanity limits, so a typo like 2992 for 29.92 doesn't land on the public card.
		if ( null !== $row['baro_in'] && $row['baro_in'] > 900 && $row['baro_in'] < 1100 ) {
			$row['baro_in'] = round( $row['baro_in'] * 0.02953, 2 ); // Entered in hPa/mb.
		} elseif ( null !== $row['baro_in'] && $row['baro_in'] > 2500 && $row['baro_in'] < 3200 ) {
			$row['baro_in'] = $row['baro_in'] / 100;
		}
		$row['flags'] = implode( ',', array_keys( SWNM::criteria( $row ) ) );
		$relayed      = empty( $_POST['relayed'] ) ? 0 : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).

		$t = SWNM::table( 'reports' );
		if ( $id ) {
			$old = $wpdb->get_row( $wpdb->prepare( 'SELECT relayed, relayed_gmt FROM %i WHERE id = %d', $t, $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table, live data.
			$row['relayed']     = $relayed;
			$row['relayed_gmt'] = $relayed ? ( $old && $old['relayed_gmt'] ? $old['relayed_gmt'] : gmdate( 'Y-m-d H:i:s' ) ) : null;
			$wpdb->update( $t, $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification -- Plugin's own tables; table names are not user input.
			$msg = 'Report from ' . $row['callsign'] . ' updated.';
		} else {
			$row['net_id']      = (int) $s['net_id'];
			$row['created_gmt'] = gmdate( 'Y-m-d H:i:s' );
			$row['entered_by']  = get_current_user_id();
			$row['relayed']     = $relayed;
			$row['relayed_gmt'] = $relayed ? gmdate( 'Y-m-d H:i:s' ) : null;
			$wpdb->insert( $t, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification -- Plugin's own tables; table names are not user input.
			$msg = 'Logged ' . $row['callsign'] . ' in ' . $row['location'] . '.';
		}
		$fl = SWNM::criteria( $row );
		if ( $fl && ! $relayed ) {
			$msg .= ' Meets NWS criteria (' . implode( ', ', $fl ) . '): relay it to ' . SWNM::office() . '.';
		}
		SWNM::save_state( SWNM::state() );
		self::back( self::SLUG . '-reports', $msg );
	}

	public static function handle_report_delete() {
		global $wpdb;
		self::guard( 'report_delete' );
		$wpdb->delete( SWNM::table( 'reports' ), array( 'id' => absint( wp_unslash( $_POST['id'] ?? 0 ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification -- Plugin's own tables; table names are not user input.
		SWNM::save_state( SWNM::state() );
		self::back( self::SLUG . '-reports', 'Report deleted.' );
	}

	public static function handle_report_relayed() {
		global $wpdb;
		self::guard( 'report_relayed' );
		$wpdb->update( SWNM::table( 'reports' ), array( 'relayed' => 1, 'relayed_gmt' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => absint( wp_unslash( $_POST['id'] ?? 0 ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification -- Plugin's own tables; table names are not user input.
		SWNM::save_state( SWNM::state() );
		self::back( self::SLUG . '-reports', 'Marked as relayed to NWS.' );
	}

	/* =========================================================
	 * Net log
	 * ======================================================= */

	public static function page_log() {
		global $wpdb;
		$nt = SWNM::table( 'nets' );
		$rt = SWNM::table( 'reports' );
		if ( isset( $_GET['net'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			self::page_log_view( absint( wp_unslash( $_GET['net'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			return;
		}
		self::head( 'SKYWARN Net Log' );
		$nets = $wpdb->get_results( $wpdb->prepare( 'SELECT n.*, (SELECT COUNT(*) FROM %i r WHERE r.net_id = n.id) AS reports, (SELECT COUNT(DISTINCT r.callsign) FROM %i r WHERE r.net_id = n.id) AS stations FROM %i n ORDER BY n.id DESC LIMIT %d', $rt, $rt, $nt, 200 ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table, live data.
		?>
		<div class="swnm-a__card">
			<?php if ( ! $nets ) : ?>
				<p>No SKYWARN nets logged yet. Each activation starts a new log here.</p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th>#</th><th>Opened</th><th>Secured</th><th>Hazard</th><th>Type</th><th>Net control</th><th>Stations</th><th>Reports</th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $nets as $n ) : ?>
						<tr>
							<td><?php echo (int) $n['id']; ?></td>
							<td><?php echo esc_html( SWNM::fmt( strtotime( $n['started_gmt'] . ' UTC' ), 'D M j, Y g:i A' ) ); ?></td>
							<td><?php echo $n['ended_gmt'] ? esc_html( SWNM::fmt( strtotime( $n['ended_gmt'] . ' UTC' ), 'D M j g:i A' ) ) : '<strong>Open</strong>'; ?></td>
							<td><?php echo esc_html( $n['hazard'] ); ?></td>
							<td><?php echo esc_html( $n['type'] ); ?></td>
							<td><?php echo esc_html( trim( $n['ncs_call'] . ' ' . $n['ncs_name'] ) ); ?></td>
							<td><?php echo (int) $n['stations']; ?></td>
							<td><?php echo (int) $n['reports']; ?></td>
							<td class="swnm-a__acts">
								<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-log&net=' . (int) $n['id'] ) ); ?>">View log</a>
								<a class="button button-small" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=swnm_csv&net=' . (int) $n['id'] ), 'swnm_csv' ) ); ?>">CSV</a>
								<?php if ( current_user_can( SWNM::CAP_SETTINGS ) && $n['ended_gmt'] ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-swa-confirm="Delete net #<?php echo (int) $n['id']; ?> and all of its reports? This can’t be undone."><?php wp_nonce_field( 'swnm_net_delete' ); ?><input type="hidden" name="action" value="swnm_net_delete"><input type="hidden" name="id" value="<?php echo (int) $n['id']; ?>"><button class="button button-small button-link-delete">Delete</button></form>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
		self::foot();
	}

	private static function page_log_view( $id ) {
		global $wpdb;
		$n = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', SWNM::table( 'nets' ), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin's own table, live data.
		self::head( 'SKYWARN Net Log #' . $id );
		if ( ! $n ) {
			echo '<p>Net not found.</p>';
			self::foot();
			return;
		}
		$meta = json_decode( (string) $n['meta'], true );
		$meta = is_array( $meta ) ? wp_parse_args( $meta, SWNM::defaults() ) : SWNM::defaults();
		$reps = array_reverse( SWNM::reports( $id ) );
		$st   = SWNM::stats( $reps );
		?>
		<div class="swnm-a__card swnm-a__print">
			<p class="swnm-a__noprint"><button type="button" class="button button-primary" data-swa-print>Print log</button> <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG . '-log' ) ); ?>">All nets</a></p>
			<h2><?php echo esc_html( SWNM::org() ); ?> SKYWARN Net Log #<?php echo (int) $id; ?>: <?php echo esc_html( $n['hazard'] ); ?></h2>
			<p>
				<strong>Type:</strong> <?php echo esc_html( $n['type'] ); ?> ·
				<strong>Net control:</strong> <?php echo esc_html( trim( $n['ncs_call'] . ' ' . $n['ncs_name'] ) ); ?><?php echo $meta['ncs_alt'] ? ' · <strong>Alternate:</strong> ' . esc_html( $meta['ncs_alt'] ) : ''; ?><?php echo $meta['liaison'] ? ' · <strong>NWS liaison:</strong> ' . esc_html( $meta['liaison'] ) : ''; ?><br>
				<strong>Opened:</strong> <?php echo esc_html( SWNM::fmt( strtotime( $n['started_gmt'] . ' UTC' ), 'D M j, Y g:i A T' ) ); ?> ·
				<strong>Secured:</strong> <?php echo $n['ended_gmt'] ? esc_html( SWNM::fmt( strtotime( $n['ended_gmt'] . ' UTC' ), 'D M j, Y g:i A T' ) ) : 'still open'; ?><br>
				<strong>Area:</strong> <?php echo esc_html( $meta['area'] ); ?> · <strong>Schedule:</strong> <?php echo esc_html( SWNM::schedule_label( $meta ) ); ?><br>
				<strong>Totals:</strong> <?php echo (int) $st['stations']; ?> stations, <?php echo (int) $st['reports']; ?> reports, <?php echo (int) $st['relayed']; ?> relayed to NWS<?php echo $st['snow'] ? '; top snowfall ' . esc_html( $st['snow']['v'] . '" at ' . $st['snow']['loc'] . ' (' . $st['snow']['call'] . ')' ) : ''; ?><?php echo $st['gust'] ? '; peak wind ' . esc_html( $st['gust']['v'] . ' mph at ' . $st['gust']['loc'] ) : ''; ?>.
			</p>
			<?php self::report_table( $reps, $meta, false ); ?>
		</div>
		<?php
		self::foot();
	}

	public static function handle_csv() {
		global $wpdb;
		if ( ! current_user_can( SWNM::CAP ) ) {
			wp_die( 'No permission.', 403 );
		}
		check_admin_referer( 'swnm_csv' );
		$id   = absint( wp_unslash( $_GET['net'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
		$reps = array_reverse( SWNM::reports( $id ) );
		$cols = array( 'id', 'obs_local', 'callsign', 'name', 'spotter_id', 'location', 'county', 'method', 'temp_f', 'wind_chill', 'baro_in', 'baro_trend', 'conditions', 'wind_dir', 'wind_mph', 'gust_mph', 'wind_est', 'snow_total', 'snow_rate', 'snow_depth', 'ice_in', 'rain_in', 'hail_in', 'vis_mi', 'damage', 'notes', 'flags', 'relayed', 'relayed_local', 'hidden' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=skywarn-net-' . $id . '.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, $cols );
		foreach ( $reps as $r ) {
			$r['obs_local']     = SWNM::fmt( strtotime( $r['obs_gmt'] . ' UTC' ), 'Y-m-d H:i' );
			$r['relayed_local'] = $r['relayed_gmt'] ? SWNM::fmt( strtotime( $r['relayed_gmt'] . ' UTC' ), 'Y-m-d H:i' ) : '';
			$line = array();
			foreach ( $cols as $c ) {
				$val = isset( $r[ $c ] ) ? (string) $r[ $c ] : '';
				$line[] = preg_match( '/^[=+\-@]/', $val ) && ! is_numeric( $val ) ? "'" . $val : $val; // No spreadsheet formulas.
			}
			fputcsv( $out, $line );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the php://output stream for CSV export.
		exit;
	}

	public static function handle_net_delete() {
		global $wpdb;
		self::guard( 'net_delete', SWNM::CAP_SETTINGS );
		$id = absint( wp_unslash( $_POST['id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		if ( $id && $id !== (int) SWNM::state()['net_id'] ) {
			$wpdb->delete( SWNM::table( 'reports' ), array( 'net_id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification -- Plugin's own tables; table names are not user input.
			$wpdb->delete( SWNM::table( 'nets' ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification -- Plugin's own tables; table names are not user input.
		}
		self::back( self::SLUG . '-log', 'Net #' . $id . ' deleted.' );
	}

	/* =========================================================
	 * Settings
	 * ======================================================= */

	public static function page_settings() {
		$set = SWNM::settings();
		self::head( 'SKYWARN Settings' );
		$f = function ( $k, $label, $type = 'text', $desc = '', $attrs = '' ) use ( $set ) {
			echo '<tr><th><label for="sws-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'checkbox' === $type ) {
				echo '<label><input id="sws-' . esc_attr( $k ) . '" type="checkbox" name="' . esc_attr( $k ) . '" value="1" ' . checked( $set[ $k ], 1, false ) . '> ' . esc_html( $desc ) . '</label>';
			} else {
				echo '<input id="sws-' . esc_attr( $k ) . '" type="' . esc_attr( $type ) . '" name="' . esc_attr( $k ) . '" value="' . esc_attr( $set[ $k ] ) . '" class="' . esc_attr( 'number' === $type ? 'small-text' : 'regular-text' ) . '"';
				if ( preg_match_all( '/([a-z]+)="([^"]*)"/', $attrs, $am, PREG_SET_ORDER ) ) {
					foreach ( $am as $pair ) {
						echo ' ' . esc_attr( $pair[1] ) . '="' . esc_attr( $pair[2] ) . '"';
					}
				}
				echo '>';
				if ( $desc ) {
					echo '<p class="description">' . esc_html( $desc ) . '</p>';
				}
			}
			echo '</td></tr>';
		};
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'swnm_settings' ); ?>
			<input type="hidden" name="action" value="swnm_settings">
			<div class="swnm-a__card">
				<h2>Your group</h2>
				<table class="form-table" role="presentation">
					<?php
					$f( 'org_name', 'Club or group name', 'text', 'Shown in NWS reports and logs. Empty uses the site title.' );
					$f( 'org_freq', 'Default net frequency', 'text', 'e.g. 146.940 MHz, PL 88.5. Net control can change it per net.' );
					$f( 'org_modes', 'Linked modes', 'text', 'Optional, e.g. AllStar 12345 · EchoLink N0CALL-R · DMR TG 3100' );
					$f( 'listen_url', 'Listen live link', 'url', 'Optional stream (Broadcastify, AllStar web, etc.). Adds Listen buttons to the banner and card.' );
					$f( 'counties', 'Counties you cover', 'text', 'Comma-separated, for the report form’s county suggestions.' );
					$f( 'wx_station', 'Weather station for “Fill from station”', 'text', 'Optional NWS/ASOS station ID, e.g. KBUF. Fills temperature, wind and pressure on the report form.' );
					?>
				</table>
			</div>
			<div class="swnm-a__card">
				<h2>On your website</h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="sws-card_auto">SKYWARN card</label></th><td>
						<select id="sws-card_auto" name="card_auto">
							<option value="front" <?php selected( $set['card_auto'], 'front' ); ?>>First thing on the front page</option>
							<option value="none" <?php selected( $set['card_auto'], 'none' ); ?>>Only where I put the [skywarn_net] shortcode</option>
						</select>
						<p class="description">The card only shows while the net is active or on standby. Use the <code>[skywarn_net]</code> shortcode (or a Shortcode block) to place it anywhere. The banner appears at the top of every page automatically; <code>[skywarn_banner]</code> places it by hand.</p>
					</td></tr>
					<?php $f( 'card_selector', 'Card position (advanced)', 'text', 'Optional CSS selector of the element the card goes at the top of, e.g. #main-content. Empty finds your theme’s main content area automatically.' ); ?>
					<tr><th><label for="sws-login_slug">Net control login address</label></th><td>
						<code><?php echo esc_html( home_url( '/' ) ); ?></code><input id="sws-login_slug" type="text" name="login_slug" value="<?php echo esc_attr( $set['login_slug'] ); ?>" class="regular-text" style="width:12rem"><code>/</code>
					</td></tr>
					<?php $f( 'delete_data', 'When the plugin is deleted', 'checkbox', 'Also delete all SKYWARN nets, reports and settings' ); ?>
				</table>
			</div>
			<div class="swnm-a__card">
				<h2>SKYWARN graphics</h2>
				<table class="form-table" role="presentation">
					<tr><th><label for="sws-logo">Card and banner emblem</label></th><td>
						<img src="<?php echo esc_url( SWNM::logo_url() ); ?>" alt="" width="72" height="72" class="swnm-a__logoprev" data-swa-logoprev>
						<input id="sws-logo" type="text" name="logo" value="<?php echo esc_attr( $set['logo'] ); ?>" class="regular-text" data-swa-logo>
						<button type="button" class="button" data-swa-media>Choose image</button>
						<p class="description">Empty uses the built-in SKYWARN storm emblem. If your group is cleared to use the official NWS SKYWARN logo, upload it here and it replaces the emblem on the card, the banner and these admin pages.</p>
					</td></tr>
				</table>
			</div>
			<div class="swnm-a__card">
				<h2>National Weather Service</h2>
				<table class="form-table" role="presentation">
					<?php
					$f( 'nws_office', 'Forecast office', 'text', 'e.g. NWS Buffalo' );
					$f( 'nws_email', 'Storm report email', 'email', 'Used by the Email NWS button on each report. Your local NWS office’s storm report page lists the address it takes spotter reports at.' );
					$f( 'nws_phone', 'Spotter hotline', 'text', 'Optional. Shown only on these admin pages, never on the public site.' );
					$f( 'nws_url', 'Storm report page', 'url' );
					$f( 'training_url', 'Spotter training page', 'url', 'Linked from the public card. Leave empty for no link.' );
					$f( 'alert_zones', 'Alert counties / zones', 'text', 'NWS county or forecast zone codes, comma-separated, e.g. NYC029,NYC063. Find yours at alerts.weather.gov. Leave empty for no alerts.' );
					$f( 'show_alerts', 'Alerts on the card', 'checkbox', 'Show active NWS alerts for these counties on the homepage card' );
					?>
				</table>
			</div>
			<div class="swnm-a__card">
				<h2>Reporting criteria</h2>
				<p>Reports at or above these values are flagged in yellow (red for severe), counted on the card and marked “relay to NWS” in the log. The defaults follow common NWS criteria: 40 mph is approaching severe, 58 mph or 1" hail is severe. Check with your local office.</p>
				<table class="form-table" role="presentation">
					<?php
					$f( 'th_snow_rate', 'Snowfall rate (in/hr)', 'number', '', 'step="0.1" min="0"' );
					$f( 'th_snow_total', 'Storm total snowfall (in)', 'number', '', 'step="0.5" min="0"' );
					$f( 'th_gust_app', 'Wind gust, approaching severe (mph)', 'number', '', 'min="0"' );
					$f( 'th_gust_sev', 'Wind gust, severe (mph)', 'number', '', 'min="0"' );
					$f( 'th_hail_app', 'Hail, approaching severe (in)', 'number', '', 'step="0.25" min="0"' );
					$f( 'th_hail_sev', 'Hail, severe (in)', 'number', '', 'step="0.25" min="0"' );
					$f( 'th_vis', 'Visibility at or below (mi)', 'number', '', 'step="0.05" min="0"' );
					$f( 'th_cold_chill', 'Wind chill at or below (°F)', 'number' );
					?>
				</table>
			</div>
			<div class="swnm-a__card">
				<h2>Call sign lookup</h2>
				<p>When net control types a call sign, the report form fills in the operator’s name, town and county. It uses the free FCC license database (through callook.info) and HamDB, which also covers Canada. If you have a QRZ XML Logbook Data subscription, add the login below and QRZ is checked first. Past check-ins on this site always win for spotter ID and reporting location.</p>
				<table class="form-table" role="presentation">
					<?php
					$f( 'lookup_on', 'Look up call signs', 'checkbox', 'Fill in name, town and county from the license databases. When on, call signs typed on the report form are sent to callook.info and HamDB (and QRZ if set up below).' );
					$f( 'qrz_user', 'QRZ username', 'text', 'Optional. Needs a QRZ XML subscription; a free QRZ account only returns names for some calls.' );
					?>
					<tr><th><label for="sws-qrz_pass">QRZ password</label></th><td>
						<input id="sws-qrz_pass" type="password" name="qrz_pass" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo $set['qrz_pass'] ? 'Saved. Leave empty to keep it' : ''; ?>">
						<?php if ( $set['qrz_pass'] ) : ?><label style="margin-left:.6rem"><input type="checkbox" name="qrz_clear" value="1"> Remove saved password</label><?php endif; ?>
						<?php $qe = get_option( 'swnm_qrz_error' ); ?>
						<p class="description"><?php echo $qe ? '<strong style="color:#b32d2e">QRZ said: ' . esc_html( $qe ) . '</strong> ' : ''; ?>Stored in the WordPress database and only sent to xmldata.qrz.com.</p>
					</td></tr>
				</table>
			</div>
			<div class="swnm-a__card">
				<h2>Privacy</h2>
				<table class="form-table" role="presentation">
					<?php $f( 'public_names', 'Spotter names', 'checkbox', 'Show spotters’ first names on the public card. Call sign, town and county are always shown; spotter IDs and remarks never are.' ); ?>
				</table>
			</div>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
			<div class="swnm-a__card">
				<h2>Who can enter</h2>
				<p>Only users in the <strong>SKYWARN Admin</strong> category with access set to Allowed can sign in. Set it for each person under Users (the SKYWARN column, the SKYWARN access section of their profile, or the bulk actions), or on the Team tab.</p>
				<table class="form-table" role="presentation">
					<?php $f( 'admins_allowed', 'Site administrators', 'checkbox', 'Site administrators can always use SKYWARN. Untick to require them to be added to the SKYWARN Admin category like everyone else.' ); ?>
				</table>
			</div>
			<?php endif; ?>
			<?php submit_button( 'Save SKYWARN settings' ); ?>
		</form>
		<?php
		self::foot();
	}

	public static function handle_settings() {
		self::guard( 'settings', SWNM::CAP_SETTINGS );
		$d   = SWNM::settings_defaults();
		$out = array();
		foreach ( $d as $k => $def ) {
			if ( is_int( $def ) && in_array( $k, array( 'show_alerts', 'public_names', 'admins_allowed', 'lookup_on', 'delete_data' ), true ) ) {
				$out[ $k ] = empty( $_POST[ $k ] ) ? 0 : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
			} elseif ( is_int( $def ) || is_float( $def ) ) {
				$n         = self::numf( $k );
				$out[ $k ] = null === $n ? $def : $n;
			} elseif ( 'nws_email' === $k ) {
				$out[ $k ] = sanitize_email( self::txt( $k ) );
			} elseif ( in_array( $k, array( 'logo', 'nws_url', 'listen_url', 'training_url' ), true ) ) {
				$out[ $k ] = esc_url_raw( self::txt( $k, 500 ) );
			} else {
				$out[ $k ] = self::txt( $k, 300 );
			}
		}
		$old = SWNM::settings();
		if ( ! current_user_can( 'manage_options' ) ) {
			$out['admins_allowed'] = $old['admins_allowed'];
		}
		$out['qrz_pass'] = isset( $_POST['qrz_pass'] ) && '' !== $_POST['qrz_pass'] ? (string) wp_unslash( $_POST['qrz_pass'] ) : $old['qrz_pass']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Password stored exactly as entered; nonce checked in guard().
		if ( ! empty( $_POST['qrz_clear'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
			$out['qrz_pass'] = '';
		}
		if ( $out['qrz_user'] !== $old['qrz_user'] || $out['qrz_pass'] !== $old['qrz_pass'] ) {
			delete_transient( 'swnm_qrz_key' );
			delete_option( 'swnm_qrz_error' );
		}
		// Don't let an administrator lock themselves out of the settings they're saving.
		if ( empty( $out['admins_allowed'] ) && 'admin' === SWNM_Users::status( wp_get_current_user() ) ) {
			SWNM_Users::set_status( get_current_user_id(), 'allowed' );
		}
		$out['login_slug'] = sanitize_title( $out['login_slug'] ) ? sanitize_title( $out['login_slug'] ) : 'skywarn-admin';
		$out['card_auto']  = in_array( $out['card_auto'], array( 'front', 'none' ), true ) ? $out['card_auto'] : 'front';
		$out['wx_station'] = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $out['wx_station'] ) );
		update_option( 'swnm_settings', $out, false );
		SWNM::purge_caches();
		self::back( self::SLUG . '-settings', 'Settings saved.' );
	}

	/* =========================================================
	 * Team
	 * ======================================================= */

	public static function page_team() {
		self::head( 'SKYWARN Team' );
		$users = get_users( array( 'role' => SWNM::ROLE, 'orderby' => 'display_name' ) );
		?>
		<div class="swnm-a__grid">
			<div class="swnm-a__main">
				<div class="swnm-a__card">
					<h2>SKYWARN admins</h2>
					<p>This is everyone in the <strong>SKYWARN Admin</strong> user category. Allowed people can sign in at <code><?php echo esc_html( home_url( '/' . SWNM::login_slug() . '/' ) ); ?></code> to activate the net, log check-ins and change SKYWARN settings. They see only the SKYWARN pages and their own profile, nothing else on the site. Paused people stay on the team but can’t sign in until you allow them again. <?php echo SWNM_Users::admins_allowed() ? 'Site administrators are also allowed (change this in Settings).' : 'Site administrators need to be added here like everyone else.'; ?></p>
					<?php if ( ! $users ) : ?>
						<p>No SKYWARN admins yet.</p>
					<?php else : ?>
						<table class="widefat striped">
							<thead><tr><th>Name</th><th>Username</th><th>Email</th><th>Access</th><th></th></tr></thead>
							<tbody>
							<?php foreach ( $users as $u ) : ?>
								<tr>
									<td><?php echo esc_html( $u->display_name ); ?></td>
									<td><?php echo esc_html( $u->user_login ); ?></td>
									<td><?php echo esc_html( $u->user_email ); ?></td>
									<td><?php echo SWNM_Users::is_paused( $u ) ? '<span class="swnm-a__tag is-sev">Paused</span>' : '<span class="swnm-a__tag is-ok">Allowed</span>'; ?></td>
									<td class="swnm-a__acts">
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><?php wp_nonce_field( 'swnm_team_pause' ); ?><input type="hidden" name="action" value="swnm_team_pause"><input type="hidden" name="user" value="<?php echo (int) $u->ID; ?>"><input type="hidden" name="to" value="<?php echo SWNM_Users::is_paused( $u ) ? 'allowed' : 'paused'; ?>"><button class="button button-small"><?php echo SWNM_Users::is_paused( $u ) ? 'Allow again' : 'Pause'; ?></button></form>
										<a class="button button-small" href="<?php echo esc_url( get_edit_user_link( $u->ID ) . '#skywarn' ); ?>">Profile</a>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-swa-confirm="Remove SKYWARN access for <?php echo esc_attr( $u->display_name ); ?>?"><?php wp_nonce_field( 'swnm_team_remove' ); ?><input type="hidden" name="action" value="swnm_team_remove"><input type="hidden" name="user" value="<?php echo (int) $u->ID; ?>"><button class="button button-small button-link-delete">Remove access</button></form>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>
			<aside class="swnm-a__side">
				<form class="swnm-a__card" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'swnm_team_add' ); ?>
					<input type="hidden" name="action" value="swnm_team_add">
					<h2>Add a SKYWARN admin</h2>
					<p><label>Call sign (becomes the username)<br><input type="text" name="call" class="widefat" required></label></p>
					<p><label>Name<br><input type="text" name="name" class="widefat"></label></p>
					<p><label>Email<br><input type="email" name="email" class="widefat" required></label></p>
					<p class="description">They get an email with a link to set their password. If the email already has an account on the site, that account gets SKYWARN access instead and keeps its current role.</p>
					<p><button class="button button-primary">Add SKYWARN admin</button></p>
				</form>
			</aside>
		</div>
		<?php
		self::foot();
	}

	public static function handle_team_add() {
		self::guard( 'team_add', 'create_users' );
		$call  = strtolower( self::call( self::txt( 'call', 20 ) ) );
		$email = sanitize_email( self::txt( 'email' ) );
		$name  = self::txt( 'name', 80 );
		if ( ! $call || ! is_email( $email ) ) {
			self::back( self::SLUG . '-team', '', 'A call sign and a valid email are required.' );
		}
		$u = get_user_by( 'email', $email );
		if ( $u ) {
			SWNM_Users::set_status( $u->ID, 'allowed' );
			self::back( self::SLUG . '-team', $u->display_name . ' now has SKYWARN access.' );
		}
		if ( username_exists( $call ) ) {
			self::back( self::SLUG . '-team', '', 'The username ' . $call . ' is already taken by another email address.' );
		}
		$id = wp_insert_user(
			array(
				'user_login'   => $call,
				'user_email'   => $email,
				'user_pass'    => wp_generate_password( 24 ),
				'display_name' => trim( strtoupper( $call ) . ( $name ? ' ' . $name : '' ) ),
				'first_name'   => $name,
				'nickname'     => strtoupper( $call ),
				'role'         => SWNM::ROLE,
			)
		);
		if ( is_wp_error( $id ) ) {
			self::back( self::SLUG . '-team', '', $id->get_error_message() );
		}
		wp_new_user_notification( $id, null, 'user' );
		self::back( self::SLUG . '-team', strtoupper( $call ) . ' added. A set-password email is on its way to ' . $email . '.' );
	}

	public static function handle_team_remove() {
		self::guard( 'team_remove', 'create_users' );
		$u = get_user_by( 'id', absint( wp_unslash( $_POST['user'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		if ( $u && current_user_can( 'promote_user', $u->ID ) ) {
			SWNM_Users::set_status( $u->ID, 'none' );
		}
		self::back( self::SLUG . '-team', 'SKYWARN access removed.' );
	}

	public static function handle_team_pause() {
		self::guard( 'team_pause', 'promote_users' );
		$u  = get_user_by( 'id', absint( wp_unslash( $_POST['user'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		$to = isset( $_POST['to'] ) && 'allowed' === sanitize_key( wp_unslash( $_POST['to'] ) ) ? 'allowed' : 'paused'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		if ( $u && current_user_can( 'promote_user', $u->ID ) ) {
			SWNM_Users::set_status( $u->ID, $to );
			self::back( self::SLUG . '-team', $u->display_name . ( 'paused' === $to ? '’s SKYWARN access is paused. They’ve been signed out.' : ' can sign in to SKYWARN again.' ) );
		}
		self::back( self::SLUG . '-team' );
	}
}

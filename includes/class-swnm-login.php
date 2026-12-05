<?php
/**
 * SKYWARN sign-in page at /skywarn-admin (the address can be changed in Settings).
 *
 * A standalone, SKYWARN-branded login just for net control operators. It signs in
 * with normal WordPress accounts, sends SKYWARN admins straight to Net control, and
 * WordPress sends logged-out visitors to SKYWARN admin pages here instead of wp-login.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWNM_Login {

	const MAX_TRIES = 6;
	const LOCK_MIN  = 15;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 0 );
		add_filter( 'login_url', array( __CLASS__, 'login_url' ), 20, 2 );
		add_filter( 'logout_redirect', array( __CLASS__, 'logout_redirect' ), 20, 3 );
	}

	public static function url( $args = array() ) {
		return add_query_arg( $args, home_url( '/' . SWNM::login_slug() . '/' ) );
	}

	public static function admin_url() {
		return admin_url( 'admin.php?page=' . SWNM_Admin::SLUG );
	}

	/** Is this request for the SKYWARN login address? */
	private static function is_login_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
		$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = trim( substr( $path, strlen( $home ) ), '/' );
		}
		return SWNM::login_slug() === $path;
	}

	/** Logged-out visits to SKYWARN admin pages come here instead of wp-login.php. */
	public static function login_url( $url, $redirect ) {
		if ( $redirect && false !== strpos( $redirect, 'page=' . SWNM_Admin::SLUG ) ) {
			return self::url( array( 'redirect_to' => rawurlencode( $redirect ) ) );
		}
		return $url;
	}

	public static function logout_redirect( $to, $requested, $user ) {
		if ( $user instanceof WP_User && $user->has_cap( SWNM::CAP ) && ! $user->has_cap( 'edit_posts' ) ) {
			return self::url( array( 'loggedout' => 1 ) );
		}
		return $to;
	}

	/** Only send people back to SKYWARN admin pages. */
	private static function target() {
		$r = isset( $_REQUEST['redirect_to'] ) ? esc_url_raw( wp_unslash( $_REQUEST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Where to go after sign-in; only SKYWARN admin URLs are accepted below.
		$r = $r ? esc_url_raw( rawurldecode( $r ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
		if ( $r && 0 === strpos( $r, admin_url() ) && false !== strpos( $r, 'page=' . SWNM_Admin::SLUG ) ) {
			return $r;
		}
		return self::admin_url();
	}

	private static function ip_key() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '0';
		return 'swnm_login_' . md5( $ip );
	}

	public static function route() {
		if ( ! self::is_login_path() ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'X-Frame-Options: SAMEORIGIN' );

		$error  = '';
		$notice = '';
		$user   = wp_get_current_user();

		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) {
			$tries = (int) get_transient( self::ip_key() );
			if ( $tries >= self::MAX_TRIES ) {
				$error = 'Too many sign-in attempts. Wait ' . self::LOCK_MIN . ' minutes and try again, or reset your password.';
			} elseif ( ! isset( $_POST['swnm_login_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['swnm_login_nonce'] ), 'swnm_login' ) ) {
				$error = 'This page timed out. Please sign in again.';
			} else {
				$login = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : '';
				// Call signs are entered in any case; usernames are stored lowercase.
				if ( $login && ! is_email( $login ) && ! username_exists( $login ) && username_exists( strtolower( $login ) ) ) {
					$login = strtolower( $login );
				}
				$signed = wp_signon(
					array(
						'user_login'    => $login,
						'user_password' => isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Passwords are checked as typed, like wp-login.php.
						'remember'      => ! empty( $_POST['rememberme'] ),
					),
					is_ssl()
				);
				if ( is_wp_error( $signed ) && 'swnm_paused' === $signed->get_error_code() ) {
					$error = $signed->get_error_message();
				} elseif ( is_wp_error( $signed ) ) {
					set_transient( self::ip_key(), $tries + 1, self::LOCK_MIN * MINUTE_IN_SECONDS );
					$error = 'That call sign, email or password isn’t right.';
				} elseif ( ! $signed->has_cap( SWNM::CAP ) ) {
					wp_logout();
					$error = SWNM_Users::is_paused( $signed )
						? 'Your SKYWARN access is paused. Ask a site administrator to turn it back on.'
						: 'This account isn’t in the SKYWARN Admin group. Ask a site administrator to allow you.';
				} else {
					delete_transient( self::ip_key() );
					wp_safe_redirect( self::target() );
					exit;
				}
			}
		} elseif ( $user->exists() && $user->has_cap( SWNM::CAP ) && empty( $_GET['loggedout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			wp_safe_redirect( self::target() );
			exit;
		}

		if ( isset( $_GET['loggedout'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			$notice = 'You’re signed out. 73!';
		} elseif ( isset( $_GET['checkemail'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			$notice = 'Check your email for a link to set a new password.';
		}
		if ( $user->exists() && ! $user->has_cap( SWNM::CAP ) && ! $error ) {
			$error = 'You’re signed in as ' . $user->display_name . ', but that account doesn’t have SKYWARN access.';
		}
		status_header( 200 );
		self::render( $error, $notice );
		exit;
	}

	private static function render( $error, $notice ) {
		wp_register_style( 'swnm-login', SWNM_URL . 'assets/css/swnm-login.css', array(), SWNM_VERSION );
		wp_register_script( 'swnm-login', SWNM_URL . 'assets/js/swnm-login.js', array(), SWNM_VERSION, true );
		$s      = SWNM::state();
		$on     = SWNM::is_on( $s );
		$logo   = SWNM::logo_url();
		$club   = has_site_icon() ? get_site_icon_url( 64 ) : '';
		$last   = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		$lost   = wp_lostpassword_url( self::url( array( 'checkemail' => 1 ) ) );
		$status = 'active' === $s['status'] ? 'Net active' : ( 'standby' === $s['status'] ? 'Net on standby' : 'Net off' );
		?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>SKYWARN Net Control sign in · <?php echo esc_html( get_bloginfo( 'name' ) ); ?></title>
<link rel="icon" href="<?php echo esc_url( $logo ); ?>">
<?php wp_print_styles( 'swnm-login' ); ?>
</head>
<body>
<div class="radar" aria-hidden="true"></div>
<div class="hazard" aria-hidden="true"></div>
<header class="top">
	<a href="<?php echo esc_url( home_url( '/' ) ); ?>">
		<?php if ( $club ) : ?><img src="<?php echo esc_url( $club ); ?>" alt="" onerror="this.remove()"><?php endif; ?>
		← Back to <?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?>
	</a>
	<span class="pill is-<?php echo esc_attr( $s['status'] ); ?>"><i></i><?php echo esc_html( $status ); ?></span>
</header>
<main>
	<div class="card">
		<div class="card__head">
			<img src="<?php echo esc_url( $logo ); ?>" alt="SKYWARN">
			<h1><span>SKYWARN</span>Net Control</h1>
			<p><?php echo $on ? esc_html( SWNM::hazard_name( $s ) . ( $s['ncs_call'] ? ' · NCS ' . $s['ncs_call'] : '' ) ) : 'Sign in to activate the net and log spotter reports.'; ?></p>
		</div>
		<div class="hazard" aria-hidden="true"></div>
		<form method="post" action="<?php echo esc_url( self::url() ); ?>" novalidate>
			<?php if ( $error ) : ?><p class="msg msg--err" role="alert"><?php echo esc_html( $error ); ?></p><?php endif; ?>
			<?php if ( $notice ) : ?><p class="msg msg--ok" role="status"><?php echo esc_html( $notice ); ?></p><?php endif; ?>
			<?php wp_nonce_field( 'swnm_login', 'swnm_login_nonce' ); ?>
			<input type="hidden" name="redirect_to" value="<?php echo esc_attr( self::target() ); ?>">
			<div class="field">
				<label for="sw-log">Call sign or email</label>
				<input id="sw-log" type="text" name="log" value="<?php echo esc_attr( $last ); ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
			</div>
			<div class="field">
				<label for="sw-pwd">Password</label>
				<div class="pw">
					<input id="sw-pwd" type="password" name="pwd" autocomplete="current-password" required>
					<button type="button" aria-controls="sw-pwd" aria-pressed="false" data-swnm-showpw>Show</button>
				</div>
			</div>
			<div class="row">
				<label><input type="checkbox" name="rememberme" value="1"> Keep me signed in</label>
				<a href="<?php echo esc_url( $lost ); ?>">Forgot password?</a>
			</div>
			<button class="go" type="submit">Sign in</button>
			<p class="note">For <?php echo esc_html( SWNM::org() ); ?> SKYWARN net control operators. Spotters don’t need an account: check in with net control on the air.<?php echo $on ? ' <a href="' . esc_url( home_url( '/#skywarn' ) ) . '">See live spotter reports</a>.' : ''; ?></p>
		</form>
	</div>
</main>
<footer><?php echo esc_html( SWNM::org() ); ?> · SKYWARN™ spotter reports go to <?php echo esc_html( SWNM::office() ); ?></footer>
<?php wp_print_scripts( 'swnm-login' ); ?>
</body>
</html>
		<?php
	}
}

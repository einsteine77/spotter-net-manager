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
		$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore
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
		$r = isset( $_REQUEST['redirect_to'] ) ? rawurldecode( wp_unslash( $_REQUEST['redirect_to'] ) ) : ''; // phpcs:ignore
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

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore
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
						'user_password' => isset( $_POST['pwd'] ) ? (string) wp_unslash( $_POST['pwd'] ) : '', // phpcs:ignore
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
		} elseif ( $user->exists() && $user->has_cap( SWNM::CAP ) && empty( $_GET['loggedout'] ) ) { // phpcs:ignore
			wp_safe_redirect( self::target() );
			exit;
		}

		if ( isset( $_GET['loggedout'] ) ) { // phpcs:ignore
			$notice = 'You’re signed out. 73!';
		} elseif ( isset( $_GET['checkemail'] ) ) { // phpcs:ignore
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
		$s      = SWNM::state();
		$on     = SWNM::is_on( $s );
		$logo   = SWNM::logo_url();
		$club   = has_site_icon() ? get_site_icon_url( 64 ) : '';
		$fonts  = SWNM_URL . 'assets/fonts/';
		$last   = isset( $_POST['log'] ) ? sanitize_text_field( wp_unslash( $_POST['log'] ) ) : ''; // phpcs:ignore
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
<style>
@font-face { font-family: "Big Shoulders Display"; src: url("<?php echo esc_url( $fonts . 'BigShouldersDisplay.woff2' ); ?>") format("woff2"); font-weight: 100 900; font-display: swap; }
@font-face { font-family: "Public Sans"; src: url("<?php echo esc_url( $fonts . 'PublicSans.woff2' ); ?>") format("woff2"); font-weight: 100 900; font-display: swap; }
:root { --n: #0B1F36; --n2: #12304F; --n3: #1D4670; --a: #FFB000; --r: #D3132F; --ink: #1A2230; --d: "Big Shoulders Display", "Arial Narrow", sans-serif; --b: "Public Sans", system-ui, -apple-system, "Segoe UI", sans-serif; }
* { box-sizing: border-box; }
html, body { margin: 0; min-height: 100%; }
body {
	min-height: 100vh; display: flex; flex-direction: column; font: 400 16px/1.5 var(--b); color: #fff;
	background: radial-gradient(ellipse 80% 60% at 50% 0%, #1E4A78 0%, var(--n) 62%) fixed, var(--n);
	position: relative; overflow-x: hidden;
}
/* Radar scope behind the card */
.radar { position: fixed; left: 50%; top: 46%; width: min(1100px, 160vw); aspect-ratio: 1; transform: translate(-50%, -50%); border-radius: 50%; pointer-events: none; opacity: .5;
	background: repeating-radial-gradient(circle, transparent 0 59px, rgba(140, 190, 240, .16) 59px 60px); }
.radar::before { content: ""; position: absolute; inset: 0; border-radius: 50%; background: conic-gradient(from 0deg, rgba(255, 176, 0, .28), rgba(255, 176, 0, 0) 14%, transparent 100%); animation: sweep 6s linear infinite; }
.radar::after { content: ""; position: absolute; inset: 0; border-radius: 50%; background: linear-gradient(transparent 49.9%, rgba(140, 190, 240, .14) 50%, transparent 50.1%), linear-gradient(90deg, transparent 49.9%, rgba(140, 190, 240, .14) 50%, transparent 50.1%); }
@keyframes sweep { to { transform: rotate(360deg); } }
.hazard { height: 8px; background: repeating-linear-gradient(-45deg, var(--a) 0 16px, var(--n) 16px 32px); position: relative; z-index: 1; }
.top { position: relative; z-index: 1; display: flex; align-items: center; justify-content: space-between; gap: 1rem; padding: .9rem clamp(1rem, 4vw, 2rem); }
.top a { color: #C9D7E5; text-decoration: none; font-weight: 600; font-size: .9rem; display: inline-flex; align-items: center; gap: .55rem; }
.top a:hover { color: #fff; }
.top img { width: 34px; height: 34px; object-fit: contain; }
.pill { display: inline-flex; align-items: center; gap: .5rem; padding: .35rem .8rem; border-radius: 999px; font: 700 .78rem/1 var(--b); letter-spacing: .08em; text-transform: uppercase; background: rgba(255, 255, 255, .08); border: 1px solid rgba(255, 255, 255, .18); color: #C9D7E5; }
.pill i { width: 9px; height: 9px; border-radius: 50%; background: #8c96a3; }
.pill.is-active { background: rgba(211, 19, 47, .18); border-color: rgba(211, 19, 47, .7); color: #fff; }
.pill.is-active i { background: var(--r); box-shadow: 0 0 10px var(--r); animation: blink 1.2s steps(2, jump-none) infinite; }
.pill.is-standby { background: rgba(255, 176, 0, .15); border-color: var(--a); color: var(--a); }
.pill.is-standby i { background: var(--a); }
@keyframes blink { 50% { opacity: .25; } }
main { position: relative; z-index: 1; flex: 1; display: grid; place-items: center; padding: 1rem clamp(1rem, 4vw, 2rem) 3rem; }
.card { width: 100%; max-width: 430px; background: #fff; color: var(--ink); border-radius: 12px; overflow: hidden; box-shadow: 0 30px 70px -20px rgba(0, 0, 0, .7), 0 0 0 1px rgba(255, 255, 255, .06); }
.card__head { position: relative; text-align: center; padding: 1.6rem 1.5rem 1.3rem; color: #fff; background: radial-gradient(ellipse 70% 120% at 50% 0%, rgba(62, 124, 184, .6), transparent 70%), linear-gradient(170deg, var(--n2), var(--n)); }
.card__head img { width: 104px; height: 104px; border-radius: 50%; filter: drop-shadow(0 8px 18px rgba(0, 0, 0, .5)); }
.card__head h1 { margin: .7rem 0 0; font: 800 2.3rem/.95 var(--d); letter-spacing: .02em; }
.card__head h1 span { display: block; font-size: .46em; letter-spacing: .34em; color: #BFD4EA; margin-bottom: .3rem; }
.card__head p { margin: .5rem 0 0; color: #C9D7E5; font-size: .9rem; }
.card .hazard { height: 7px; }
form { padding: 1.4rem 1.5rem 1.5rem; }
.msg { margin: 0 0 1rem; padding: .7rem .9rem; border-radius: 6px; font-size: .9rem; line-height: 1.4; }
.msg--err { background: #FDE7EA; border-left: 4px solid var(--r); color: #7A0B1C; }
.msg--ok { background: #E6F4EA; border-left: 4px solid #2BB673; color: #145A32; }
label { display: block; font-weight: 700; font-size: .85rem; margin: 0 0 .35rem; color: #2A3646; }
.field { margin-bottom: 1rem; }
input[type=text], input[type=password] { width: 100%; padding: .75rem .85rem; font: 500 1rem var(--b); color: var(--ink); background: #F5F8FB; border: 1.5px solid #C8D3DF; border-radius: 6px; }
input[type=text]:focus, input[type=password]:focus { outline: none; border-color: var(--n3); background: #fff; box-shadow: 0 0 0 3px rgba(255, 176, 0, .45); }
#sw-log { text-transform: none; font-weight: 700; letter-spacing: .02em; }
.pw { position: relative; }
.pw input { padding-right: 4.5rem; }
.pw button { position: absolute; right: .4rem; top: 50%; transform: translateY(-50%); border: 0; background: transparent; color: var(--n3); font: 700 .8rem var(--b); padding: .4rem .5rem; cursor: pointer; border-radius: 4px; }
.pw button:focus-visible { outline: 2px solid var(--a); }
.row { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin: .2rem 0 1.2rem; font-size: .88rem; }
.row label { display: inline-flex; align-items: center; gap: .45rem; margin: 0; font-weight: 500; }
.row a { color: var(--n3); font-weight: 600; }
.go { width: 100%; padding: .9rem 1rem; border: 0; border-radius: 6px; cursor: pointer; background: var(--r); color: #fff; font: 800 1.35rem/1 var(--d); letter-spacing: .08em; text-transform: uppercase; box-shadow: 0 6px 16px -6px rgba(211, 19, 47, .7); }
.go:hover { background: #AF0E26; }
.go:focus-visible { outline: 3px solid var(--a); outline-offset: 2px; }
.note { margin: 1.1rem 0 0; padding-top: 1rem; border-top: 1px solid #E3E9F0; font-size: .82rem; color: #5B6B7E; text-align: center; }
.note a { color: var(--n3); }
footer { position: relative; z-index: 1; text-align: center; padding: 0 1rem 1.4rem; font-size: .8rem; color: #8FA6BE; }
footer a { color: #C9D7E5; }
@media (prefers-reduced-motion: reduce) { .radar::before, .pill i { animation: none !important; } }
</style>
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
					<button type="button" aria-controls="sw-pwd" aria-pressed="false" onclick="var p=document.getElementById('sw-pwd'),s=p.type==='password';p.type=s?'text':'password';this.textContent=s?'Hide':'Show';this.setAttribute('aria-pressed',s);">Show</button>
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
</body>
</html>
		<?php
	}
}

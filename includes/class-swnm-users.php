<?php
/**
 * SKYWARN Admin user category in WordPress Users.
 *
 * Every user has a SKYWARN access setting: No access, Allowed or Paused.
 *   Allowed  = the user is in the "SKYWARN Admin" category (role) and can sign in.
 *   Paused   = still in the category, but sign-in and SKYWARN pages are blocked.
 *   No access = not in the category.
 * Only people in the category with access allowed can enter SKYWARN. Site
 * administrators are allowed too unless that's switched off in SKYWARN settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWNM_Users {

	const PAUSED = 'swnm_paused';

	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'caps' ), 20, 4 );
		add_filter( 'wp_authenticate_user', array( __CLASS__, 'block_paused_login' ), 20 );

		// Users screen: column, filter links, bulk actions.
		add_filter( 'manage_users_columns', array( __CLASS__, 'column' ) );
		add_filter( 'manage_users_custom_column', array( __CLASS__, 'column_value' ), 10, 3 );
		add_filter( 'views_users', array( __CLASS__, 'views' ) );
		add_action( 'pre_get_users', array( __CLASS__, 'filter_query' ) );
		add_filter( 'bulk_actions-users', array( __CLASS__, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-users', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'list_css' ) );

		// Profile and Add New User screens.
		add_action( 'show_user_profile', array( __CLASS__, 'profile_field' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'profile_field' ) );
		add_action( 'user_new_form', array( __CLASS__, 'profile_field' ) );
		// profile_update fires after WordPress has applied the role dropdown.
		add_action( 'profile_update', array( __CLASS__, 'profile_save' ), 50 );
		add_action( 'user_register', array( __CLASS__, 'profile_save_new' ) );
	}

	/* ---------------- Access state ---------------- */

	public static function in_category( $user ) {
		return $user instanceof WP_User && in_array( SWNM::ROLE, (array) $user->roles, true );
	}

	public static function is_paused( $user ) {
		return $user instanceof WP_User && (bool) get_user_meta( $user->ID, self::PAUSED, true );
	}

	public static function admins_allowed() {
		return ! empty( SWNM::settings()['admins_allowed'] );
	}

	/** 'allowed' | 'paused' | 'none' | 'admin' (allowed as a site administrator) */
	public static function status( $user ) {
		if ( ! $user instanceof WP_User ) {
			return 'none';
		}
		if ( self::is_paused( $user ) ) {
			return 'paused';
		}
		if ( self::in_category( $user ) ) {
			return 'allowed';
		}
		if ( in_array( 'administrator', (array) $user->roles, true ) && self::admins_allowed() ) {
			return 'admin';
		}
		return 'none';
	}

	public static function set_status( $user_id, $status ) {
		$u = get_user_by( 'id', (int) $user_id );
		if ( ! $u ) {
			return;
		}
		if ( 'allowed' === $status ) {
			$u->add_role( SWNM::ROLE );
			delete_user_meta( $u->ID, self::PAUSED );
		} elseif ( 'paused' === $status ) {
			$u->add_role( SWNM::ROLE );
			update_user_meta( $u->ID, self::PAUSED, 1 );
			self::end_sessions_if_skywarn_only( $u );
		} else {
			delete_user_meta( $u->ID, self::PAUSED );
			$u->remove_role( SWNM::ROLE );
			if ( ! $u->roles ) {
				$u->set_role( 'subscriber' );
			}
			self::end_sessions_if_skywarn_only( $u );
		}
		clean_user_cache( $u->ID );
	}

	/** Paused or removed SKYWARN-only users are signed out everywhere right away. */
	private static function end_sessions_if_skywarn_only( $u ) {
		$u = get_user_by( 'id', $u->ID );
		$others = array_diff( (array) $u->roles, array( SWNM::ROLE, 'subscriber' ) );
		if ( ! $others && $u->ID !== get_current_user_id() ) {
			WP_Session_Tokens::get_instance( $u->ID )->destroy_all();
		}
	}

	/**
	 * The gate: SKYWARN capabilities only for allowed users.
	 */
	public static function caps( $allcaps, $caps, $args, $user ) {
		if ( ! $user instanceof WP_User ) {
			return $allcaps;
		}
		$st = self::status( $user );
		$ok = in_array( $st, array( 'allowed', 'admin' ), true );
		$allcaps[ SWNM::CAP ]          = $ok;
		$allcaps[ SWNM::CAP_SETTINGS ] = $ok;
		return $allcaps;
	}

	/** Paused users who only have SKYWARN can't sign in anywhere (wp-login.php too). */
	public static function block_paused_login( $user ) {
		if ( $user instanceof WP_User && self::is_paused( $user ) ) {
			$others = array_diff( (array) $user->roles, array( SWNM::ROLE, 'subscriber' ) );
			if ( ! $others ) {
				return new WP_Error( 'swnm_paused', 'Your SKYWARN access is paused. Ask a site administrator to turn it back on.' );
			}
		}
		return $user;
	}

	/* ---------------- Users list ---------------- */

	public static function column( $cols ) {
		if ( current_user_can( 'list_users' ) ) {
			$cols['swnm_access'] = 'SKYWARN';
		}
		return $cols;
	}

	public static function column_value( $out, $col, $user_id ) {
		if ( 'swnm_access' !== $col ) {
			return $out;
		}
		$labels = array(
			'allowed' => '<span class="swnm-pill is-allowed">Allowed</span>',
			'paused'  => '<span class="swnm-pill is-paused">Paused</span>',
			'admin'   => '<span class="swnm-pill is-admin" title="Allowed because they are a site administrator">Admin</span>',
			'none'    => '<span class="swnm-pill">No access</span>',
		);
		return $labels[ self::status( get_user_by( 'id', $user_id ) ) ];
	}

	/** Extra filter links: SKYWARN Admin (allowed) and SKYWARN paused. */
	public static function views( $views ) {
		$allowed = count( get_users( array( 'role' => SWNM::ROLE, 'meta_key' => self::PAUSED, 'meta_compare' => 'NOT EXISTS', 'fields' => 'ID' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Small set: only SKYWARN team members.
		$paused  = count( get_users( array( 'meta_key' => self::PAUSED, 'meta_value' => '1', 'fields' => 'ID' ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Small set: only paused team members.
		$cur     = isset( $_GET['swnm'] ) ? sanitize_key( $_GET['swnm'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
		// WordPress already lists the role as "SKYWARN Admin (n)". Replace it with clearer links.
		unset( $views[ SWNM::ROLE ] );
		$views['swnm_allowed'] = sprintf( '<a href="%s"%s>SKYWARN Admin <span class="count">(%d)</span></a>', esc_url( admin_url( 'users.php?swnm=allowed' ) ), 'allowed' === $cur ? ' class="current" aria-current="page"' : '', $allowed );
		if ( $paused ) {
			$views['swnm_paused'] = sprintf( '<a href="%s"%s>SKYWARN paused <span class="count">(%d)</span></a>', esc_url( admin_url( 'users.php?swnm=paused' ) ), 'paused' === $cur ? ' class="current" aria-current="page"' : '', $paused );
		}
		return $views;
	}

	public static function filter_query( $q ) {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'users' !== $screen->id || empty( $_GET['swnm'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			return;
		}
		$f = sanitize_key( $_GET['swnm'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
		if ( 'allowed' === $f ) {
			$q->set( 'role', SWNM::ROLE );
			$q->set( 'meta_key', self::PAUSED );
			$q->set( 'meta_compare', 'NOT EXISTS' );
		} elseif ( 'paused' === $f ) {
			$q->set( 'meta_key', self::PAUSED );
			$q->set( 'meta_value', '1' );
		}
	}

	public static function bulk_actions( $actions ) {
		if ( current_user_can( 'promote_users' ) ) {
			$actions['swnm_allow']  = 'SKYWARN: allow access';
			$actions['swnm_pause']  = 'SKYWARN: pause access';
			$actions['swnm_remove'] = 'SKYWARN: remove access';
		}
		return $actions;
	}

	public static function handle_bulk( $redirect, $action, $ids ) {
		$map = array( 'swnm_allow' => 'allowed', 'swnm_pause' => 'paused', 'swnm_remove' => 'none' );
		if ( ! isset( $map[ $action ] ) || ! current_user_can( 'promote_users' ) ) {
			return $redirect;
		}
		$n = 0;
		foreach ( (array) $ids as $id ) {
			if ( current_user_can( 'promote_user', $id ) ) {
				self::set_status( $id, $map[ $action ] );
				$n++;
			}
		}
		return add_query_arg( array( 'swnm_done' => $map[ $action ], 'swnm_n' => $n ), remove_query_arg( array( 'swnm_done', 'swnm_n' ), $redirect ) );
	}

	public static function bulk_notice() {
		if ( empty( $_GET['swnm_done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
			return;
		}
		$what = array( 'allowed' => 'now have SKYWARN access', 'paused' => 'had SKYWARN access paused', 'none' => 'had SKYWARN access removed' );
		$k    = sanitize_key( $_GET['swnm_done'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
		$n    = isset( $_GET['swnm_n'] ) ? absint( wp_unslash( $_GET['swnm_n'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display or navigation parameter, sanitized.
		if ( isset( $what[ $k ] ) ) {
			printf( '<div class="notice notice-success is-dismissible"><p>%s %s %s.</p></div>', esc_html( number_format_i18n( $n ) ), 1 === $n ? 'user' : 'users', esc_html( $what[ $k ] ) );
		}
	}

	public static function list_css( $hook ) {
		if ( 'users.php' !== $hook ) {
			return;
		}
		wp_register_style( 'swnm-users', false, array(), SWNM_VERSION );
		wp_enqueue_style( 'swnm-users' );
		wp_add_inline_style( 'swnm-users', '.column-swnm_access{width:110px}.swnm-pill{display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;background:#f0f0f1;color:#646970}.swnm-pill.is-allowed{background:#0b1f36;color:#ffb000}.swnm-pill.is-paused{background:#fcf0f1;color:#b32d2e;box-shadow:inset 0 0 0 1px #f1aeb5}.swnm-pill.is-admin{background:#e7eef6;color:#1d4670}' );
	}

	/* ---------------- Profile / Add New User ---------------- */

	public static function profile_field( $user ) {
		if ( ! current_user_can( 'promote_users' ) ) {
			return;
		}
		$is_new = ! $user instanceof WP_User;
		$st     = $is_new ? 'none' : self::status( $user );
		$sel    = 'admin' === $st ? 'none' : $st;
		wp_nonce_field( 'swnm_user', 'swnm_user_nonce' );
		?>
		<h2 id="skywarn">SKYWARN access</h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label for="swnm-access">SKYWARN Admin</label></th>
				<td>
					<select name="swnm_access" id="swnm-access">
						<option value="none" <?php selected( $sel, 'none' ); ?>>No access</option>
						<option value="allowed" <?php selected( $sel, 'allowed' ); ?>>Allowed: can sign in at /skywarn-admin</option>
						<option value="paused" <?php selected( $sel, 'paused' ); ?>>Paused: stays on the team, can’t sign in</option>
					</select>
					<p class="description">
						Allowed users can activate the SKYWARN net, log check-ins and change SKYWARN settings. If SKYWARN is all they have, they see only the SKYWARN pages.
						<?php if ( 'admin' === $st ) : ?>
							<br><strong>This user already has access because they are a site administrator.</strong> Choose Paused to block it anyway, or switch off administrator access in SKYWARN → Settings.
						<?php endif; ?>
					</p>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function profile_save( $user_id ) {
		if ( ! isset( $_POST['swnm_access'], $_POST['swnm_user_nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['swnm_user_nonce'] ), 'swnm_user' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
			return;
		}
		if ( ! current_user_can( 'promote_users' ) || ! current_user_can( 'edit_user', $user_id ) ) {
			return;
		}
		$v  = sanitize_key( wp_unslash( $_POST['swnm_access'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
		$u  = get_user_by( 'id', $user_id );
		$st = self::status( $u );
		if ( 'none' === $v && 'admin' === $st ) {
			return; // Leaving an administrator on "No access" doesn't change their admin access.
		}
		if ( in_array( $v, array( 'allowed', 'paused', 'none' ), true ) && $v !== $st ) {
			// The role dropdown on the same form saves first; re-apply SKYWARN after it.
			self::set_status( $user_id, $v );
		}
	}

	public static function profile_save_new( $user_id ) {
		if ( is_admin() && isset( $_POST['swnm_access'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified before this point (guard(), check_admin_referer or wp_verify_nonce).
			self::profile_save( $user_id );
		}
	}
}

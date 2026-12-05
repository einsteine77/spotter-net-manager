<?php
/**
 * Plugin Name:       Spotter Net Manager for SKYWARN
 * Plugin URI:        https://github.com/einsteine77/spotter-net-manager
 * Description:       Run a SKYWARN weather spotter net from your club's WordPress site: a site-wide activation banner with a check-in countdown, a live spotter-report card, fast check-in logging with call sign lookup and NWS criteria flags, net logs with CSV export, and a separate sign-in page for net control.
 * Version:           1.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Jeremy Medinac, N2UGS
 * Author URI:        https://github.com/einsteine77
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       spotter-net-manager
 *
 * SKYWARN® is a registered service mark of the National Oceanic and Atmospheric
 * Administration. This plugin is an independent amateur radio project and is not
 * affiliated with or endorsed by NOAA or the National Weather Service.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SWNM_VERSION', '1.1.0' );
define( 'SWNM_FILE', __FILE__ );
define( 'SWNM_DIR', plugin_dir_path( __FILE__ ) );
define( 'SWNM_URL', plugin_dir_url( __FILE__ ) );

require_once SWNM_DIR . 'includes/class-swnm.php';
require_once SWNM_DIR . 'includes/class-swnm-admin.php';
require_once SWNM_DIR . 'includes/class-swnm-login.php';
require_once SWNM_DIR . 'includes/class-swnm-users.php';
require_once SWNM_DIR . 'includes/class-swnm-lookup.php';

add_action(
	'plugins_loaded',
	function () {
		SWNM::init();
		SWNM_Admin::init();
		SWNM_Login::init();
		SWNM_Users::init();
		SWNM_Lookup::init();
	}
);

register_activation_hook(
	__FILE__,
	function () {
		SWNM::maybe_install();
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . SWNM_Admin::SLUG ) ) . '">Net control</a>',
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . SWNM_Admin::SLUG . '-settings' ) ) . '">Settings</a>'
		);
		return $links;
	}
);

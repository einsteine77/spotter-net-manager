<?php
/**
 * Removes SKYWARN Net Manager data only if "Also delete all SKYWARN nets, reports
 * and settings" was ticked in SKYWARN → Settings. Otherwise everything is kept.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$swnm_settings = (array) get_option( 'swnm_settings', array() );
if ( empty( $swnm_settings['delete_data'] ) ) {
	return;
}

global $wpdb;
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}swnm_reports" ); // phpcs:ignore
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}swnm_nets" ); // phpcs:ignore
foreach ( array( 'swnm_state', 'swnm_settings', 'swnm_db', 'swnm_qrz_error' ) as $swnm_opt ) {
	delete_option( $swnm_opt );
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_swnm\\_%' OR option_name LIKE '\\_transient\\_timeout\\_swnm\\_%' OR option_name LIKE 'swnm\\_alerts\\_%'" ); // phpcs:ignore
delete_metadata( 'user', 0, 'swnm_paused', '', true );
remove_role( 'skywarn_admin' );

<?php
/**
 * Offline ZIP code to county lookup for the report form.
 *
 * Uses the bundled U.S. Census Bureau ZIP (ZCTA) to county table in assets/data.
 * Nothing is sent outside the site.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWNM_Lookup {

	public static function init() {
		add_action( 'wp_ajax_swnm_zip', array( __CLASS__, 'ajax' ) );
	}

	/** Admin-ajax: county for a 5-digit ZIP, for SKYWARN admins only. */
	public static function ajax() {
		check_ajax_referer( 'swnm_zip', 'nonce' );
		if ( ! current_user_can( SWNM::CAP ) ) {
			wp_send_json_error( array( 'msg' => 'No permission.' ), 403 );
		}
		$zip = isset( $_GET['zip'] ) ? sanitize_text_field( wp_unslash( $_GET['zip'] ) ) : '';
		$r   = self::zip_county( $zip );
		if ( ! $r ) {
			wp_send_json_error( array( 'msg' => 'ZIP code not found. Enter the county by hand.' ) );
		}
		wp_send_json_success( $r );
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
}

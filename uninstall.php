<?php
/**
 * Removes what the plugin itself stored: its settings and the errors it caught.
 * Orders and what the buyers entered in them are never touched.
 *
 * @package StarfinitiCheckout
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'sfco_settings' );
delete_option( 'sfco_guard' );
delete_site_transient( 'sfco_release' );

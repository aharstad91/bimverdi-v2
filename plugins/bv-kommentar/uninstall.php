<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$bvk_settings = (array) get_option( 'bvk_settings', array() );
if ( ! empty( $bvk_settings['delete_on_uninstall'] ) ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}bv_kommentar" ); // phpcs:ignore
	delete_option( 'bvk_settings' );
	delete_option( 'bvk_db_version' );
}

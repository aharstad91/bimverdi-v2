<?php
/**
 * Rydder opp i wp_options når plugin avinstalleres.
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'bae_kalender_feeds' );
delete_option( 'bae_kalender_settings' );

global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_bae_kalender_feed_%' OR option_name LIKE '_transient_timeout_bae_kalender_feed_%'" );

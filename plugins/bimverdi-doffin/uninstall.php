<?php
/**
 * Avinstallasjon: rydd opp alle options, transients og user_meta.
 *
 * @package BIMverdi_Doffin
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'bimverdi_doffin_settings' );
delete_option( 'bimverdi_doffin_selected_cpv' );
delete_option( 'bimverdi_doffin_custom_cpv' );

global $wpdb;
$wpdb->query(
	"DELETE FROM {$wpdb->options}
	 WHERE option_name LIKE '_transient_bimverdi_doffin_%'
	    OR option_name LIKE '_transient_timeout_bimverdi_doffin_%'"
);

$wpdb->query(
	"DELETE FROM {$wpdb->usermeta}
	 WHERE meta_key = 'bimverdi_doffin_fylker'"
);

<?php
/**
 * Plugin Name:       BAE anbudskunngjøringer - Doffin
 * Plugin URI:        https://www.bimverdi.no/
 * Description:       Administrer CPV-koder, fylker, og vis anbudsutlysninger fra Doffin.no. Inkluderer Gutenberg-blokk og per-bruker filter paa fagomraade og fylke.
 * Version:           1.1.23
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            BIMverdi
 * Author URI:        https://www.bimverdi.no/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bimverdi-doffin
 * Domain Path:       /languages
 *
 * @package BIMverdi_Doffin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BIMVERDI_DOFFIN_VERSION', '1.1.23' );
define( 'BIMVERDI_DOFFIN_FILE', __FILE__ );
define( 'BIMVERDI_DOFFIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BIMVERDI_DOFFIN_URL', plugin_dir_url( __FILE__ ) );
define( 'BIMVERDI_DOFFIN_API_BASE', 'https://betaapi.doffin.no/public/v2' );
define( 'BIMVERDI_DOFFIN_USERMETA_FYLKER', 'bimverdi_doffin_fylker' );

require_once BIMVERDI_DOFFIN_DIR . 'includes/data-fylker.php';
require_once BIMVERDI_DOFFIN_DIR . 'includes/class-cpv-codes.php';
require_once BIMVERDI_DOFFIN_DIR . 'includes/class-doffin-api.php';
require_once BIMVERDI_DOFFIN_DIR . 'includes/class-admin.php';
require_once BIMVERDI_DOFFIN_DIR . 'includes/class-block.php';
require_once BIMVERDI_DOFFIN_DIR . 'includes/class-user-profile.php';
require_once BIMVERDI_DOFFIN_DIR . 'includes/class-rest-api.php';

function bimverdi_doffin_init() {
	load_plugin_textdomain( 'bimverdi-doffin', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );

	if ( is_admin() ) {
		new BIMverdi_Doffin_Admin();
	}

	$block = new BIMverdi_Doffin_Block();
	$block->register();

	BIMverdi_Doffin_User_Profile::init();
	BIMverdi_Doffin_Rest_Api::init();

	add_action( 'wp_enqueue_scripts', 'bimverdi_doffin_register_frontend_assets' );
}
add_action( 'plugins_loaded', 'bimverdi_doffin_init' );

function bimverdi_doffin_register_frontend_assets() {
	wp_register_style(
		'bimverdi-doffin-filter',
		BIMVERDI_DOFFIN_URL . 'assets/css/frontend-filter.css',
		array(),
		BIMVERDI_DOFFIN_VERSION
	);
	wp_register_script(
		'bimverdi-doffin-filter',
		BIMVERDI_DOFFIN_URL . 'assets/js/frontend-filter.js',
		array(),
		BIMVERDI_DOFFIN_VERSION,
		true
	);
}

function bimverdi_doffin_activate() {
	if ( false === get_option( 'bimverdi_doffin_selected_cpv' ) ) {
		$defaults = array(
			'45000000',
			'71000000',
			'70000000',
			'72000000',
		);
		add_option( 'bimverdi_doffin_selected_cpv', $defaults );
	}

	if ( false === get_option( 'bimverdi_doffin_settings' ) ) {
		add_option(
			'bimverdi_doffin_settings',
			array(
				'api_key'        => '',
				'cache_minutes'  => 60,
				'default_status' => 'ACTIVE',
				'results_limit'  => 10,
			)
		);
	}
}
register_activation_hook( __FILE__, 'bimverdi_doffin_activate' );

function bimverdi_doffin_deactivate() {
	global $wpdb;
	$wpdb->query(
		"DELETE FROM {$wpdb->options}
		 WHERE option_name LIKE '_transient_bimverdi_doffin_%'
		    OR option_name LIKE '_transient_timeout_bimverdi_doffin_%'"
	);
}
register_deactivation_hook( __FILE__, 'bimverdi_doffin_deactivate' );

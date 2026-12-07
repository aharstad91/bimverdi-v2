<?php
/**
 * Plugin Name:       BAE Kalender – Bygg, Anlegg & Eiendom
 * Plugin URI:        https://example.com/bae-kalender
 * Description:       Viser en oppdatert månedskalender over fremtidige arrangementer, webinarer og konferanser innen bygg, anlegg og eiendom. Henter data fra eksterne iCal-feeds og lar deg filtrere på bransje, type, sted og søk.
 * Version:           1.9.6
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Bob
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bae-kalender
 * Domain Path:       /languages
 *
 * @package BAE_Kalender
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'BAE_KALENDER_VERSION', '1.9.6' );
define( 'BAE_KALENDER_FILE', __FILE__ );
define( 'BAE_KALENDER_DIR', plugin_dir_path( __FILE__ ) );
define( 'BAE_KALENDER_URL', plugin_dir_url( __FILE__ ) );

require_once BAE_KALENDER_DIR . 'includes/class-bae-ical-parser.php';
require_once BAE_KALENDER_DIR . 'includes/class-bae-feed-repository.php';
require_once BAE_KALENDER_DIR . 'includes/class-bae-settings.php';
require_once BAE_KALENDER_DIR . 'includes/class-bae-rest.php';
require_once BAE_KALENDER_DIR . 'includes/class-bae-shortcode.php';
require_once BAE_KALENDER_DIR . 'includes/class-bae-arrangement-cpt.php';
require_once BAE_KALENDER_DIR . 'includes/class-bae-events-scanner.php';
require_once BAE_KALENDER_DIR . 'includes/class-bae-plugin.php';

/**
 * Returnerer plugin-singleton.
 *
 * @return BAE_Kalender_Plugin
 */
function bae_kalender() {
    return BAE_Kalender_Plugin::instance();
}

// Boot pluginen.
add_action( 'plugins_loaded', 'bae_kalender' );

/**
 * Registrer Gutenberg-blokken.
 */
add_action( 'init', 'bae_kalender_register_block' );
function bae_kalender_register_block() {
    if ( ! function_exists( 'register_block_type' ) ) {
        return;
    }

    wp_register_script(
        'bae-kalender-block-editor',
        BAE_KALENDER_URL . 'blocks/kalender/index.js',
        array(
            'wp-blocks',
            'wp-element',
            'wp-block-editor',
            'wp-components',
            'wp-server-side-render',
            'wp-i18n',
        ),
        BAE_KALENDER_VERSION,
        true
    );

    register_block_type( BAE_KALENDER_DIR . 'blocks/kalender' );
}

// Aktivering / deaktivering.
register_activation_hook( __FILE__, array( 'BAE_Kalender_Plugin', 'on_activate' ) );
register_deactivation_hook( __FILE__, array( 'BAE_Kalender_Plugin', 'on_deactivate' ) );

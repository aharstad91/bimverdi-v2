<?php
/**
 * Plugin Name: BV-begrep v0.6.0
 * Description: Begrepsbibliotek for bimverdi.no. Forkortelser og tekniske begrep lenkes automatisk til forklaringer. Inkluderer kildeoversikten «BV-begrepskilder».
 * Version:     0.6.0
 * Author:      BIM Verdi
 * Text Domain: bv-begrep
 * Requires PHP: 7.4
 * Requires at least: 6.0
 */

defined( 'ABSPATH' ) || exit;

define( 'BVB_VERSION', '0.6.0' );
define( 'BVB_FILE', __FILE__ );
define( 'BVB_DIR', plugin_dir_path( __FILE__ ) );
define( 'BVB_URL', plugin_dir_url( __FILE__ ) );

require_once BVB_DIR . 'includes/class-bvb-cpt.php';
require_once BVB_DIR . 'includes/class-bvb-sources.php';
require_once BVB_DIR . 'includes/class-bvb-fetcher.php';
require_once BVB_DIR . 'includes/class-bvb-linker.php';
require_once BVB_DIR . 'includes/class-bvb-frontend.php';
require_once BVB_DIR . 'includes/class-bvb-seed.php';
require_once BVB_DIR . 'includes/class-bvb-admin.php';
require_once BVB_DIR . 'includes/class-bvb-skanner.php';

/**
 * Innstillinger med standardverdier.
 */
function bvb_settings() {
	$std = [
		'post_types' => [ 'post', 'page', 'artikkel', 'arrangement', 'verktoy', 'kunnskapskilde', 'bv_pilot_prosjekt', 'bv_begrep' ],
		'forste'     => 0,   // 0 = lenk alle forekomster (1 = bare første per side)
		'maks'       => 0,   // maks antall begrepslenker per side (0 = ubegrenset)
		'tooltip'    => 1,   // hjelpeboble med kort forklaring
		'css'        => 1,   // last pluginens stilark
		'hele_siden' => 1,   // lenk i hele hovedinnholdet (<main>), uavhengig av temaets maler
		'auto_publiser' => 'trygg', // 'trygg' = publiser kladder med trygge treff automatisk, 'av' = aldri
		'unntak'     => [ 'BIM Verdi' ], // fraser som aldri lenkes
		'forslag'    => '',  // e-post eller URL for «Foreslå forbedring»
	];
	$o = get_option( 'bvb_settings', [] );
	$s = wp_parse_args( is_array( $o ) ? $o : [], $std );
	if ( ! is_array( $s['unntak'] ) ) {
		$s['unntak'] = explode( "\n", (string) $s['unntak'] );
	}
	$s['unntak'] = array_values( array_filter( array_map( 'trim', $s['unntak'] ), function ( $u ) {
		return '' !== $u && 'Array' !== $u; // «Array» kom fra en feil i 0.5.0–0.5.2
	} ) );
	$s['post_types'] = (array) apply_filters( 'bvb_post_types', (array) $s['post_types'] );
	return $s;
}

/**
 * Offentlig API: legg begrepslenker i vilkårlig HTML (f.eks. ACF-felt i temaet).
 */
function bvb_lenk( $html, $self_id = 0 ) {
	return BVB_Linker::link( (string) $html, BVB_Linker::terms(), bvb_settings(), (int) $self_id );
}

/** Offentlig API: adressen til begrepsbiblioteket. */
function bvb_begrep_url() {
	return get_post_type_archive_link( BVB_CPT::BEGREP );
}

add_action( 'plugins_loaded', function () {
	BVB_CPT::init();
	BVB_Linker::init();
	BVB_Frontend::init();
	BVB_Skanner::init();
	if ( is_admin() ) {
		BVB_Admin::init();
	}
} );

// Oppgradering av eksisterende installasjoner (kjøres én gang per versjon).
add_action( 'init', function () {
	$fra = (string) get_option( 'bvb_db', '0' );
	if ( version_compare( $fra, BVB_VERSION, '<' ) ) {
		BVB_Seed::oppgrader( $fra );
		update_option( 'bvb_db', BVB_VERSION, false );
	}
}, 20 );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once BVB_DIR . 'includes/class-bvb-cli.php';
}

register_activation_hook( __FILE__, function () {
	BVB_CPT::register();
	BVB_Seed::run();
	flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'bvb_ukentlig_skann' );
	flush_rewrite_rules();
} );

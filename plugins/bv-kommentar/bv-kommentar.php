<?php
/**
 * Plugin Name:       BV-kommentar v0.5.0
 * Description:       Marker ord og avsnitt på publiserte sider og innlegg, og legg inn kommentarer med svar i tråder – for innloggede brukere, omtrent som i Word.
 * Version:           0.5.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Verdinettverk AS
 * Text Domain:       bv-kommentar
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'BVK_VERSION', '0.5.0' );
define( 'BVK_FILE', __FILE__ );
define( 'BVK_DIR', plugin_dir_path( __FILE__ ) );
define( 'BVK_URL', plugin_dir_url( __FILE__ ) );

require_once BVK_DIR . 'includes/class-bvk-settings.php';
require_once BVK_DIR . 'includes/class-bvk-db.php';
require_once BVK_DIR . 'includes/class-bvk-perm.php';
require_once BVK_DIR . 'includes/class-bvk-notify.php';
require_once BVK_DIR . 'includes/class-bvk-rest.php';
require_once BVK_DIR . 'includes/class-bvk-return.php';
require_once BVK_DIR . 'includes/class-bvk-frontend.php';
require_once BVK_DIR . 'includes/class-bvk-admin.php';

register_activation_hook( __FILE__, array( 'BVK_DB', 'install' ) );

add_action(
	'plugins_loaded',
	function () {
		BVK_DB::maybe_upgrade();
		BVK_Rest::init();
		BVK_Return::init();
		BVK_Frontend::init();
		BVK_Admin::init();
		add_action( 'deleted_post', array( 'BVK_DB', 'delete_for_post' ) );
		add_action( 'init', array( 'BVK_Settings', 'maybe_migrate' ), 99 );
	}
);

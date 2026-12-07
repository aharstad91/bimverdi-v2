<?php
/**
 * Enkeltside for et begrep. Overstyr ved å lage single-bv_begrep.php i temaet.
 */
defined( 'ABSPATH' ) || exit;
get_header();
while ( have_posts() ) {
	the_post();
	echo BVB_Frontend::render_enkelt( get_post() ); // phpcs:ignore
}
get_footer();

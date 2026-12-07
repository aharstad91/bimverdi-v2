<?php
defined( 'ABSPATH' ) || exit;

/**
 * WP-CLI: wp bv-begrep hent [--alle]
 */
class BVB_CLI {

	/**
	 * Henter forklaringer for begrep som mangler forklaring.
	 *
	 * ## OPTIONS
	 *
	 * [--alle]
	 * : Hent på nytt også for begrep som har forklaring.
	 */
	public function hent( $args, $assoc ) {
		$alle = ! empty( $assoc['alle'] );
		$ids  = get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => [ 'publish', 'draft', 'pending' ], 'numberposts' => -1, 'fields' => 'ids' ] );
		foreach ( $ids as $id ) {
			$r = BVB_Fetcher::apply( $id, $alle );
			if ( false === $r ) {
				continue;
			}
			if ( is_wp_error( $r ) ) {
				WP_CLI::warning( get_the_title( $id ) . ': ' . $r->get_error_message() );
			} else {
				WP_CLI::log( get_the_title( $id ) . ' ← ' . $r['kilde'] . ' (' . $r['tittel'] . ')' );
			}
			usleep( 200000 ); // vær snill mot API-ene
		}
		WP_CLI::success( 'Ferdig. Les over og publiser begrepene i wp-admin.' );
	}
}
WP_CLI::add_command( 'bv-begrep', 'BVB_CLI' );

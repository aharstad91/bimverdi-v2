<?php
defined( 'ABSPATH' ) || exit;

/**
 * Leser kildeoversikten (bv-begrepskilder).
 */
class BVB_Sources {

	/**
	 * @param string|string[]|null $metoder Filtrer på metode (wikipedia, snl, manuell).
	 * @return array[] Sortert etter prioritet (lavest først).
	 */
	public static function all( $metoder = null ) {
		$poster = get_posts( [
			'post_type'   => BVB_CPT::KILDE,
			'post_status' => 'publish',
			'numberposts' => -1,
		] );
		$ut = [];
		foreach ( $poster as $p ) {
			$m = function ( $k ) use ( $p ) {
				return get_post_meta( $p->ID, $k, true );
			};
			$ut[] = [
				'id'          => $p->ID,
				'navn'        => $p->post_title,
				'beskrivelse' => wp_strip_all_tags( $p->post_content ),
				'url'         => $m( 'bvb_url' ),
				'omraade'     => $m( 'bvb_omraade' ),
				'type'        => $m( 'bvb_type' ) ?: 'sekundær',
				'metode'      => $m( 'bvb_metode' ) ?: 'manuell',
				'lang'        => $m( 'bvb_wiki_lang' ),
				'prioritet'   => (int) ( $m( 'bvb_prioritet' ) ?: 99 ),
				'lisens'      => $m( 'bvb_lisens' ),
			];
		}
		usort( $ut, function ( $a, $b ) {
			return $a['prioritet'] <=> $b['prioritet'];
		} );
		if ( $metoder ) {
			$metoder = (array) $metoder;
			$ut      = array_values( array_filter( $ut, function ( $s ) use ( $metoder ) {
				return in_array( $s['metode'], $metoder, true );
			} ) );
		}
		return $ut;
	}

	public static function get( $id ) {
		foreach ( self::all() as $s ) {
			if ( (int) $s['id'] === (int) $id ) {
				return $s;
			}
		}
		return null;
	}
}

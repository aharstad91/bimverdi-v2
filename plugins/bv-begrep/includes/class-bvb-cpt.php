<?php
defined( 'ABSPATH' ) || exit;

/**
 * Innholdstyper: bv_begrep (begrep), bv_begrepskilde (kilder) og kategori.
 */
class BVB_CPT {
	const BEGREP = 'bv_begrep';
	const KILDE  = 'bv_begrepskilde';
	const KAT    = 'bv_begrep_kategori';

	public static function begrep_meta() {
		return [
			'bvb_fullt_navn'   => 'string',  // f.eks. «Industry Foundation Classes»
			'bvb_kort'         => 'string',  // kort forklaring (hjelpeboble)
			'bvb_varianter'    => 'string',  // kommaseparerte skrivemåter som også lenkes
			'bvb_oppslag'      => 'string',  // søkeord ved automatisk henting
			'bvb_kilde_id'     => 'integer',
			'bvb_kilde_url'    => 'string',
			'bvb_kilde_tittel' => 'string',
			'bvb_lisens'       => 'string',
			'bvb_hentet'       => 'string',
			'bvb_autolenke'    => 'string',  // '1' / '0'
			'bvb_skill_store'  => 'string',  // '1' = skill mellom store/små bokstaver
		];
	}

	public static function kilde_meta() {
		return [
			'bvb_url'       => 'string',
			'bvb_omraade'   => 'string',
			'bvb_type'      => 'string',   // primær / sekundær
			'bvb_metode'    => 'string',   // wikipedia / snl / manuell
			'bvb_wiki_lang' => 'string',   // no / nn / en
			'bvb_prioritet' => 'integer',
			'bvb_lisens'    => 'string',
		];
	}

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register' ] );
		add_filter( 'use_block_editor_for_post_type', [ __CLASS__, 'classic' ], 10, 2 );
	}

	public static function classic( $use, $pt ) {
		return in_array( $pt, [ self::BEGREP, self::KILDE ], true ) ? false : $use;
	}

	public static function register() {
		register_post_type( self::BEGREP, [
			'labels'        => [
				'name'          => 'BV-begrep',
				'singular_name' => 'Begrep',
				'add_new'       => 'Nytt begrep',
				'add_new_item'  => 'Legg til begrep',
				'edit_item'     => 'Rediger begrep',
				'all_items'     => 'Alle begrep',
				'search_items'  => 'Søk i begrep',
				'not_found'     => 'Ingen begrep funnet',
				'menu_name'     => 'BV-begrep',
			],
			'public'        => true,
			'has_archive'   => 'begrep',
			'rewrite'       => [ 'slug' => 'begrep', 'with_front' => false ],
			'menu_icon'     => 'dashicons-book-alt',
			'menu_position' => 25,
			'supports'      => [ 'title', 'editor', 'revisions' ],
			'show_in_rest'  => true,
		] );

		register_taxonomy( self::KAT, self::BEGREP, [
			'labels'            => [ 'name' => 'Kategorier', 'singular_name' => 'Kategori' ],
			'hierarchical'      => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'rewrite'           => [ 'slug' => 'begrep-kategori' ],
		] );

		register_post_type( self::KILDE, [
			'labels'       => [
				'name'          => 'BV-begrepskilder',
				'singular_name' => 'Begrepskilde',
				'add_new'       => 'Ny kilde',
				'add_new_item'  => 'Legg til kilde',
				'edit_item'     => 'Rediger kilde',
				'all_items'     => 'Begrepskilder',
				'menu_name'     => 'Begrepskilder',
			],
			'public'       => false,
			'show_ui'      => true,
			'show_in_menu' => 'edit.php?post_type=' . self::BEGREP,
			'supports'     => [ 'title', 'editor' ],
			'show_in_rest' => true,
		] );

		$auth = function () {
			return current_user_can( 'edit_posts' );
		};
		foreach ( self::begrep_meta() as $k => $t ) {
			register_post_meta( self::BEGREP, $k, [ 'type' => $t, 'single' => true, 'show_in_rest' => true, 'auth_callback' => $auth ] );
		}
		foreach ( self::kilde_meta() as $k => $t ) {
			register_post_meta( self::KILDE, $k, [ 'type' => $t, 'single' => true, 'show_in_rest' => true, 'auth_callback' => $auth ] );
		}
	}
}

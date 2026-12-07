<?php
defined( 'ABSPATH' ) || exit;

/**
 * Innstillinger lagret i én option: bvk_settings.
 */
class BVK_Settings {

	const OPTION = 'bvk_settings';
	const VERSION = 2; // Øk når standardverdier skal flettes inn i lagrede innstillinger.

	/** Innholdstyper på bimverdi.no som slås på automatisk (når de finnes). */
	const BV_TYPES = array( 'bv_pilot_prosjekt', 'verktoy', 'arrangement', 'kunnskapskilde' );

	/**
	 * Hvor innholdet står i malene til bimverdi-theme (hovedkolonnen, uten sidekolonnen).
	 * Tom verdi = automatisk.
	 */
	const DEFAULT_ROOTS = array(
		'verktoy'        => '.lg\:col-span-2',
		'kunnskapskilde' => '.lg\:col-span-2',
		'arrangement'    => '.md\:col-span-2',
	);

	public static function defaults() {
		return array(
			'post_types'          => array_merge( array( 'page', 'post' ), self::BV_TYPES ),
			'root_selectors'      => self::DEFAULT_ROOTS, // Per innholdstype: post_type => CSS-selektor.
			'capability'          => 'read',
			'visibility'          => 'all',   // all = alle med tilgang ser alle tråder, own = bare egne (redaktører ser alt).
			'notify_author'       => 1,       // Varsle forfatteren av siden ved ny kommentar.
			'notify_thread'       => 1,       // Varsle deltakerne i tråden ved nytt svar.
			'root_selector'       => '',      // CSS-selektor for innholdsområdet. Tom = automatisk.
			'delete_on_uninstall' => 0,
			'require_company'     => 1,       // Krev at brukeren er koblet til et foretak (bimverdi_user_has_company).
			'show_teaser'         => 1,       // Vis alle at det finnes kommentarer, med beskjed om innlogging/foretak.
			'connect_url'         => '',      // Tom = /min-side/foretak/
			'register_url'        => '',      // Tom = /registrer/
			'mention_no_company'  => 1,       // Kan nevne brukere uten foretak; de får beskjed om å koble seg til.
		);
	}

	public static function get( $key = null ) {
		$s = wp_parse_args( (array) get_option( self::OPTION, array() ), self::defaults() );
		return null === $key ? $s : ( isset( $s[ $key ] ) ? $s[ $key ] : null );
	}

	/** CSS-selektor for innholdsområdet på en gitt innholdstype. */
	public static function root_selector_for( $post_type ) {
		$map = (array) self::get( 'root_selectors' );
		$sel = ! empty( $map[ $post_type ] ) ? $map[ $post_type ] : self::get( 'root_selector' );
		return (string) apply_filters( 'bvk_root_selector', $sel, $post_type );
	}

	/**
	 * Engangsoppgradering av lagrede innstillinger: slår på BIM Verdi-typene og
	 * legger inn standard-selektorer. Kjøres på init (etter at typene er registrert).
	 */
	public static function maybe_migrate() {
		if ( (int) get_option( 'bvk_settings_ver', 0 ) >= self::VERSION ) {
			return;
		}
		$saved = get_option( self::OPTION, null );
		if ( is_array( $saved ) ) {
			$types = isset( $saved['post_types'] ) ? (array) $saved['post_types'] : array( 'page', 'post' );
			foreach ( self::BV_TYPES as $pt ) {
				if ( post_type_exists( $pt ) && ! in_array( $pt, $types, true ) ) {
					$types[] = $pt;
				}
			}
			$saved['post_types']     = $types;
			$saved['root_selectors'] = array_merge( self::DEFAULT_ROOTS, isset( $saved['root_selectors'] ) ? (array) $saved['root_selectors'] : array() );
			update_option( self::OPTION, $saved );
		}
		update_option( 'bvk_settings_ver', self::VERSION, false );
	}

	/** «post_type = selektor» per linje → array. */
	public static function parse_roots( $text ) {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( false === strpos( $line, '=' ) ) {
				continue;
			}
			list( $pt, $sel ) = array_map( 'trim', explode( '=', $line, 2 ) );
			$pt  = sanitize_key( $pt );
			$sel = trim( str_replace( array( '<', '>', '{', '}', ';' ), '', wp_strip_all_tags( $sel ) ) );
			if ( $pt && '' !== $sel ) {
				$out[ $pt ] = $sel;
			}
		}
		return $out;
	}

	public static function connect_url() {
		$u = self::get( 'connect_url' );
		return $u ? $u : home_url( '/min-side/foretak/' );
	}

	public static function register_url() {
		$u = self::get( 'register_url' );
		return $u ? $u : home_url( '/registrer/' );
	}

	public static function sanitize( $in ) {
		$in  = (array) $in;
		$out = self::defaults();

		$public            = get_post_types( array( 'public' => true ) );
		$types             = isset( $in['post_types'] ) ? array_map( 'sanitize_key', (array) $in['post_types'] ) : array();
		$out['post_types'] = array_values( array_intersect( $types, $public ) );

		$cap               = isset( $in['capability'] ) ? sanitize_key( $in['capability'] ) : 'read';
		$out['capability'] = $cap ? $cap : 'read';

		$out['visibility']          = ( isset( $in['visibility'] ) && 'own' === $in['visibility'] ) ? 'own' : 'all';
		$out['notify_author']       = empty( $in['notify_author'] ) ? 0 : 1;
		$out['notify_thread']       = empty( $in['notify_thread'] ) ? 0 : 1;
		$out['root_selector']       = isset( $in['root_selector'] ) ? trim( str_replace( array( '<', '>', '{', '}', ';' ), '', wp_strip_all_tags( $in['root_selector'] ) ) ) : '';
		$out['root_selectors']      = isset( $in['root_selectors'] ) ? self::parse_roots( $in['root_selectors'] ) : array();
		$out['delete_on_uninstall'] = empty( $in['delete_on_uninstall'] ) ? 0 : 1;
		$out['require_company']     = empty( $in['require_company'] ) ? 0 : 1;
		$out['show_teaser']         = empty( $in['show_teaser'] ) ? 0 : 1;
		$out['mention_no_company']  = empty( $in['mention_no_company'] ) ? 0 : 1;
		$out['connect_url']         = isset( $in['connect_url'] ) ? esc_url_raw( trim( $in['connect_url'] ) ) : '';
		$out['register_url']        = isset( $in['register_url'] ) ? esc_url_raw( trim( $in['register_url'] ) ) : '';

		return $out;
	}
}

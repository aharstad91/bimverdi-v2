<?php
/**
 * Standardlenker: finn betegnelser som «NS 3451» i et svar, og lenk til siden om standarden på BIM Verdi.
 *
 * Kilden til lenkene er begrepene (bv_begrep, med aliasfeltet bvb_varianter) og kunnskapskildene
 * som har standardbetegnelsen først i tittelen. Bare eksakte treff lenkes. Standarder vi ikke har
 * en side om, får ingen lenke.
 *
 * @package Bumblebee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BBEE_Standards
 */
class BBEE_Standards {

	const CACHE_KEY = 'bbee_standard_map_v2';

	/**
	 * Betegnelse: prefiks (NS, NS-EN, NS-EN ISO, ISO, EN, IEC, NEK), nummer, deler og år.
	 * Eksempler: NS 3451, NS3451:2022, NS-EN 13501-1:2018, NS-EN ISO 19650-2, ISO 16739-1:2024.
	 */
	const PATTERN = '(?:NS|ISO|EN|IEC|NEK)(?:[ \-\x{2010}-\x{2013}]?(?:EN|ISO|IEC))*[ \-\x{2010}-\x{2013}]?\d{3,5}(?:-\d{1,3})*(?::\d{4})?';

	/**
	 * Tillegg og rettelser etter betegnelsen, for eksempel «+A2:2026», «+AC:2020» og «+NA:2024».
	 * De er en del av navnet i lenketeksten, men oppslaget bruker betegnelsen uten dem.
	 */
	const AMENDMENTS = '(?:\+(?:A|AC|NA)\d{0,2}(?::\d{4})?)*';

	/**
	 * Koble opp tømming av mellomlageret når begreper eller kunnskapskilder endres.
	 */
	public static function register_hooks() {
		$flush = array( __CLASS__, 'flush' );
		add_action( 'save_post_bv_begrep', $flush );
		add_action( 'save_post_kunnskapskilde', $flush );
		add_action( 'deleted_post', $flush );
		add_action( 'trashed_post', $flush );
	}

	/**
	 * Tøm mellomlageret.
	 */
	public static function flush() {
		delete_transient( self::CACHE_KEY );
	}

	/**
	 * Normaliser en betegnelse til en nøkkel: «NS-EN 13501-1:2018» blir «NSEN13501-1:2018».
	 *
	 * @param string $text Betegnelse.
	 * @return string
	 */
	public static function key( $text ) {
		$k = strtoupper( (string) $text );
		$k = preg_replace( '/[\x{2010}-\x{2013}]/u', '-', $k );
		$k = preg_replace( '/\s+/u', '', $k );
		// Bindestrek mellom bokstaver, og mellom bokstaver og tall, er skrivemåte. Bindestrek mellom tall er del.
		$k = preg_replace( '/(?<=[A-Z])-|-(?=[A-Z])/', '', $k );
		return (string) $k;
	}

	/**
	 * Nøkkelen uten årstall: «NS3451:2022» blir «NS3451». Delnummeret blir stående.
	 *
	 * @param string $key Nøkkel.
	 * @return string
	 */
	public static function without_year( $key ) {
		return (string) preg_replace( '/:\d{4}$/', '', $key );
	}

	/**
	 * Betegnelsen først i en tittel, eller tom streng.
	 *
	 * @param string $title Tittel.
	 * @return string
	 */
	public static function designation_at_start( $title ) {
		if ( preg_match( '/^\s*(' . self::PATTERN . ')(?![\p{N}\p{L}]|-[\p{L}\p{N}])/u', (string) $title, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Er hele teksten én betegnelse?
	 *
	 * @param string $text Tekst.
	 * @return bool
	 */
	public static function is_designation( $text ) {
		return (bool) preg_match( '/^\s*' . self::PATTERN . '\s*$/u', (string) $text );
	}

	/**
	 * Oppslagstabell fra nøkkel til side. Mellomlagres i 12 timer, og tømmes når innholdet endres.
	 *
	 * @return array array( 'begrep' => key => side, 'kilde' => key => [sider], 'kilde_base' => key => [sider] ).
	 */
	public static function map() {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$map = array(
			'begrep'     => array(),
			'kilde'      => array(),
			'kilde_base' => array(),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			"SELECT ID, post_title, post_type FROM {$wpdb->posts}
			WHERE post_status = 'publish' AND post_password = ''
			AND post_type IN ('bv_begrep','kunnskapskilde')"
		);

		// Metadata for alle postene i én spørring, ikke én per begrep.
		$ids = array_map( 'intval', wp_list_pluck( (array) $rows, 'ID' ) );
		if ( ! empty( $ids ) ) {
			update_meta_cache( 'post', $ids );
		}

		foreach ( (array) $rows as $row ) {
			$title = html_entity_decode( (string) $row->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$id    = (int) $row->ID;

			if ( 'bv_begrep' === $row->post_type ) {
				$names = array();
				if ( self::is_designation( $title ) ) {
					$names[] = $title;
				}
				$varianter = (string) get_post_meta( $id, 'bvb_varianter', true );
				foreach ( preg_split( '/[,;\n]+/u', $varianter ) as $variant ) {
					if ( self::is_designation( $variant ) ) {
						$names[] = $variant;
					}
				}
				foreach ( $names as $name ) {
					$key = self::key( $name );
					if ( ! isset( $map['begrep'][ $key ] ) ) {
						$map['begrep'][ $key ] = array(
							'id'    => $id,
							'title' => $title,
						);
					}
				}
				continue;
			}

			// Bare kunnskapskilder i kategorien Standard. «ISO 9001-sertifisert bedrift» er ikke standarden.
			$cats = function_exists( 'bimverdi_get_kildekategorier' ) ? bimverdi_get_kildekategorier( $id ) : array( 'standard' );
			if ( ! in_array( 'standard', $cats, true ) ) {
				continue;
			}
			$designation = self::designation_at_start( $title );
			if ( '' === $designation ) {
				continue;
			}
			$key  = self::key( $designation );
			$page = array(
				'id'    => $id,
				'title' => $title,
			);
			$map['kilde'][ $key ][]                            = $page;
			$map['kilde_base'][ self::without_year( $key ) ][] = $page;
		}

		set_transient( self::CACHE_KEY, $map, 12 * HOUR_IN_SECONDS );
		return $map;
	}

	/**
	 * Finn siden for én betegnelse.
	 *
	 * Med årstall: kunnskapskilden for akkurat den utgaven, ellers begrepet.
	 * Uten årstall: begrepet, ellers kunnskapskilden hvis det bare finnes én.
	 *
	 * @param string $designation Betegnelse slik den står i svaret.
	 * @param array  $map         Fra map().
	 * @return array|null array( id, title, kind ) eller null.
	 */
	public static function lookup( $designation, $map ) {
		$key  = self::key( $designation );
		$base = self::without_year( $key );

		if ( $key !== $base ) {
			if ( isset( $map['kilde'][ $key ] ) && 1 === count( $map['kilde'][ $key ] ) ) {
				return $map['kilde'][ $key ][0] + array( 'kind' => 'kilde' );
			}
			if ( isset( $map['begrep'][ $base ] ) ) {
				return $map['begrep'][ $base ] + array( 'kind' => 'begrep' );
			}
			return null;
		}

		if ( isset( $map['begrep'][ $key ] ) ) {
			return $map['begrep'][ $key ] + array( 'kind' => 'begrep' );
		}
		if ( isset( $map['kilde_base'][ $key ] ) && 1 === count( $map['kilde_base'][ $key ] ) ) {
			return $map['kilde_base'][ $key ][0] + array( 'kind' => 'kilde' );
		}
		return null;
	}

	/**
	 * Lenker for standardene som er nevnt i svaret. Én lenke per skrivemåte.
	 *
	 * @param string $answer Svaret, etter opprydning.
	 * @return array Liste med array( text, url, title, kind ).
	 */
	public static function links_for( $answer ) {
		if ( ! preg_match_all( '/(?<![\p{L}\p{N}])(' . self::PATTERN . ')(' . self::AMENDMENTS . ')(?![\p{N}\p{L}]|-[\p{L}\p{N}])/u', (string) $answer, $m, PREG_SET_ORDER ) ) {
			return array();
		}
		$map  = self::map();
		$out  = array();
		$seen = array();
		foreach ( $m as $match ) {
			$text = $match[1] . $match[2];
			if ( isset( $seen[ $text ] ) ) {
				continue;
			}
			$seen[ $text ] = true;
			$hit           = self::lookup( $match[1], $map );
			if ( ! $hit ) {
				continue;
			}
			$url = get_permalink( $hit['id'] );
			if ( ! $url ) {
				continue;
			}
			$out[] = array(
				'text'  => $text,
				'url'   => $url,
				'title' => $hit['title'],
				'kind'  => $hit['kind'],
			);
		}
		return $out;
	}
}

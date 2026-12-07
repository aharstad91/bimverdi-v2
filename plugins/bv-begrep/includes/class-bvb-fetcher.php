<?php
defined( 'ABSPATH' ) || exit;

/**
 * Henter forklaringer fra kilder med åpne API-er (Wikipedia, Store norske leksikon).
 * Resultatet lagres alltid som forslag – redaktør leser over og publiserer.
 */
class BVB_Fetcher {

	/**
	 * @return array|WP_Error [tekst, tekst_lang, url, tittel, lisens, kilde, kilde_id]
	 */
	public static function fetch( $query, $kilde_id = 0 ) {
		$query = trim( (string) $query );
		if ( '' === $query ) {
			return new WP_Error( 'bvb_tom', 'Mangler søkeord.' );
		}
		$kilder = $kilde_id ? array_filter( [ BVB_Sources::get( $kilde_id ) ] ) : BVB_Sources::all( [ 'wikipedia', 'snl', 'bsdd', 'datakatalog' ] );

		foreach ( $kilder as $k ) {
			$res = null;
			if ( 'wikipedia' === $k['metode'] ) {
				$res = self::wikipedia( $query, $k['lang'] ?: 'no' );
			} elseif ( 'snl' === $k['metode'] ) {
				$res = self::snl( $query );
			} elseif ( 'bsdd' === $k['metode'] ) {
				$res = self::bsdd( $query );
			} elseif ( 'datakatalog' === $k['metode'] ) {
				$res = self::datakatalog( $query );
			}
			if ( $res ) {
				$res['kilde_id'] = $k['id'];
				$res['kilde']    = $k['navn'];
				if ( empty( $res['lisens'] ) ) {
					$res['lisens'] = $k['lisens'];
				}
				return $res;
			}
		}
		return new WP_Error( 'bvb_ingen', 'Fant ingen forklaring i kildene som har automatisk henting. Skriv forklaringen selv og oppgi kilde.' );
	}

	/** Wikipedia: prøv eksakt tittel, deretter første søketreff. */
	public static function wikipedia( $q, $lang ) {
		$lang = preg_replace( '/[^a-z\-]/', '', strtolower( (string) $lang ) ) ?: 'no';
		$base = "https://{$lang}.wikipedia.org";
		$sum  = self::summary( $base, $q );
		if ( ! $sum ) {
			$s = self::get( $base . '/w/api.php?' . http_build_query( [
				'action'   => 'query',
				'list'     => 'search',
				'srsearch' => $q,
				'srlimit'  => 1,
				'format'   => 'json',
				'utf8'     => 1,
			] ) );
			$t = $s['query']['search'][0]['title'] ?? '';
			if ( $t ) {
				$sum = self::summary( $base, $t );
			}
		}
		return $sum;
	}

	private static function summary( $base, $title ) {
		$d = self::get( $base . '/api/rest_v1/page/summary/' . rawurlencode( str_replace( ' ', '_', $title ) ) );
		if ( ! $d || empty( $d['extract'] ) || 'disambiguation' === ( $d['type'] ?? '' ) ) {
			return null;
		}
		return [
			'tekst'      => self::kort( $d['extract'] ),
			'tekst_lang' => $d['extract'],
			'url'        => $d['content_urls']['desktop']['page'] ?? ( $base . '/wiki/' . rawurlencode( $title ) ),
			'tittel'     => $d['title'] ?? $title,
			'lisens'     => 'CC BY-SA 4.0',
		];
	}

	/** Store norske leksikon – åpent søke-API. Feltnavn håndteres defensivt. */
	public static function snl( $q ) {
		$d = self::get( 'https://snl.no/api/v1/search?' . http_build_query( [ 'query' => $q, 'limit' => 3 ] ) );
		if ( ! is_array( $d ) || empty( $d ) ) {
			return null;
		}
		foreach ( $d as $hit ) {
			if ( ! is_array( $hit ) ) {
				continue;
			}
			$tekst = wp_strip_all_tags( (string) ( $hit['first_two_sentences'] ?? $hit['snippet'] ?? '' ) );
			$url   = (string) ( $hit['article_url'] ?? $hit['permalink'] ?? '' );
			if ( '' === trim( $tekst ) || '' === $url ) {
				continue;
			}
			$lis = $hit['license'] ?? '';
			if ( is_array( $lis ) ) {
				$lis = $lis['name'] ?? '';
			}
			return [
				'tekst'      => self::kort( $tekst ),
				'tekst_lang' => $tekst,
				'url'        => $url,
				'tittel'     => (string) ( $hit['headword'] ?? $hit['title'] ?? $q ),
				'lisens'     => (string) $lis,
			];
		}
		return null;
	}

	/* ---------- bSDD (buildingSMART Data Dictionary) ---------- */

	const BSDD = 'https://api.bsdd.buildingsmart.org';

	/** Beste bSDD-treff med definisjon. */
	public static function bsdd( $q ) {
		foreach ( self::bsdd_kandidater( $q, 6 ) as $k ) {
			if ( '' !== $k['tekst'] ) {
				return $k;
			}
		}
		return null;
	}

	/**
	 * Søker i alle ordbøker i bSDD og returnerer kandidater (klasser og egenskaper),
	 * med definisjon. Eksakte navnetreff og treff med definisjon sorteres først.
	 */
	public static function bsdd_kandidater( $q, $maks = 8 ) {
		$q = trim( (string) $q );
		if ( '' === $q ) {
			return [];
		}
		$cache = 'bvb_bsdd_' . md5( $q . '|' . $maks );
		$c     = get_transient( $cache );
		if ( is_array( $c ) ) {
			return $c;
		}

		$liste = [];
		$d     = self::get( self::BSDD . '/api/TextSearch/v2?' . http_build_query( [ 'SearchText' => $q ] ) );
		if ( $d ) {
			foreach ( [ 'classes', 'Classes' ] as $n ) {
				foreach ( (array) ( $d[ $n ] ?? [] ) as $x ) {
					if ( is_array( $x ) ) {
						$liste[] = [ '_bvb' => 'class' ] + $x;
					}
				}
			}
			foreach ( [ 'properties', 'Properties' ] as $n ) {
				foreach ( (array) ( $d[ $n ] ?? [] ) as $x ) {
					if ( is_array( $x ) ) {
						$liste[] = [ '_bvb' => 'property' ] + $x;
					}
				}
			}
		}
		if ( ! $liste ) {
			$d = self::get( self::BSDD . '/api/Class/Search/v1?' . http_build_query( [ 'SearchText' => $q ] ) );
			foreach ( (array) ( $d['classes'] ?? $d['Classes'] ?? [] ) as $x ) {
				if ( is_array( $x ) ) {
					$liste[] = [ '_bvb' => 'class' ] + $x;
				}
			}
		}

		$ut = [];
		foreach ( array_slice( $liste, 0, $maks ) as $x ) {
			$uri  = self::felt( $x, [ 'uri', 'Uri' ] );
			$navn = self::felt( $x, [ 'name', 'Name' ] );
			if ( '' === $uri || '' === $navn ) {
				continue;
			}
			$def    = self::felt( $x, [ 'definition', 'Definition', 'description', 'Description' ] );
			$ordbok = self::felt( $x, [ 'dictionaryName', 'DictionaryName' ] );
			if ( '' === $def || '' === $ordbok ) {
				// Søket gir ikke alltid definisjon – hent detaljene.
				$sti = 'class' === $x['_bvb'] ? '/api/Class/v1?' : '/api/Property/v5?';
				$det = self::get( self::BSDD . $sti . http_build_query( [ 'Uri' => $uri ] ) );
				if ( $det ) {
					$def    = $def ?: self::felt( $det, [ 'definition', 'Definition', 'description', 'Description' ] );
					$ordbok = $ordbok ?: self::felt( $det, [ 'dictionaryName', 'DictionaryName' ] );
				}
			}
			$def   = trim( wp_strip_all_tags( $def ) );
			$ut[] = [
				'navn'       => $navn,
				'ordbok'     => $ordbok,
				'type'       => 'class' === $x['_bvb'] ? 'Klasse' : 'Egenskap',
				'tekst'      => self::kort( $def ),
				'tekst_lang' => $def,
				'url'        => $uri,
				'tittel'     => $navn . ( $ordbok ? ' (' . $ordbok . ')' : '' ),
				'lisens'     => 'Tilhører utgiveren av ordboken' . ( $ordbok ? ' «' . $ordbok . '»' : '' ) . ' i bSDD',
			];
		}
		self::sorter( $ut, $q );
		set_transient( $cache, $ut, DAY_IN_SECONDS );
		return $ut;
	}

	/** Eksakte navnetreff og treff med definisjon først. */
	private static function sorter( array &$ut, $q ) {
		$ql = mb_strtolower( $q );
		usort( $ut, function ( $a, $b ) use ( $ql ) {
			$sa = ( mb_strtolower( $a['navn'] ) === $ql ? 2 : 0 ) + ( '' !== $a['tekst'] ? 1 : 0 );
			$sb = ( mb_strtolower( $b['navn'] ) === $ql ? 2 : 0 ) + ( '' !== $b['tekst'] ? 1 : 0 );
			return $sb <=> $sa;
		} );
	}

	/* ---------- Felles datakatalog (data.norge.no) ---------- */

	const FDK_SOK      = 'https://search.api.fellesdatakatalog.digdir.no/search/concepts';
	const FDK_RESSURS  = 'https://resource.api.fellesdatakatalog.digdir.no/v1/concepts/';

	public static function datakatalog( $q ) {
		foreach ( self::datakatalog_kandidater( $q, 6 ) as $k ) {
			if ( '' !== $k['tekst'] ) {
				return $k;
			}
		}
		return null;
	}

	/**
	 * Søker i begrepskatalogen på data.norge.no. API-et tillater 10 kall per minutt,
	 * så svar caches i ett døgn, og feil (f.eks. 429) caches ikke.
	 */
	public static function datakatalog_kandidater( $q, $maks = 10 ) {
		$q = trim( (string) $q );
		if ( '' === $q ) {
			return [];
		}
		$cache = 'bvb_fdk_' . md5( $q . '|' . $maks );
		$c     = get_transient( $cache );
		if ( is_array( $c ) ) {
			return $c;
		}
		$d = self::post_json( self::FDK_SOK, [ 'query' => $q, 'pagination' => [ 'size' => (int) $maks, 'page' => 0 ] ] );
		if ( null === $d ) {
			return [];
		}
		$treff  = $d['hits'] ?? $d['content'] ?? [];
		$ut     = [];
		$detalj = 0;
		foreach ( (array) $treff as $h ) {
			if ( ! is_array( $h ) ) {
				continue;
			}
			$navn = self::lokal( $h['title'] ?? $h['prefLabel'] ?? '' );
			$id   = self::felt( $h, [ 'id' ] );
			$url  = $id ? 'https://data.norge.no/concepts/' . rawurlencode( $id ) : self::felt( $h, [ 'uri' ] );
			if ( '' === $navn || '' === $url ) {
				continue;
			}
			$def = self::lokal( $h['description'] ?? $h['definition'] ?? '' );
			if ( '' === $def && $id && $detalj < 3 ) {
				$detalj++;
				$r   = self::get( self::FDK_RESSURS . rawurlencode( $id ) );
				$def = $r ? self::lokal( $r['definition'] ?? $r['description'] ?? '' ) : '';
			}
			$org     = $h['organization'] ?? $h['publisher'] ?? [];
			$orgnavn = is_array( $org ) ? ( self::lokal( $org['prefLabel'] ?? '' ) ?: self::felt( $org, [ 'name', 'navn' ] ) ) : '';
			$def     = trim( wp_strip_all_tags( $def ) );
			$ut[]    = [
				'navn'       => $navn,
				'ordbok'     => $orgnavn,
				'type'       => 'Begrep',
				'tekst'      => self::kort( $def ),
				'tekst_lang' => $def,
				'url'        => $url,
				'tittel'     => $navn . ( $orgnavn ? ' (' . $orgnavn . ')' : '' ),
				'lisens'     => 'Definert av ' . ( $orgnavn ?: 'offentlig virksomhet' ) . ' – Felles datakatalog',
			];
		}
		self::sorter( $ut, $q );
		set_transient( $cache, $ut, DAY_IN_SECONDS );
		return $ut;
	}

	/** Henter tekst fra språkkart som {"nb": "...", "en": "..."} eller {"text": {...}}. */
	private static function lokal( $v ) {
		if ( is_string( $v ) ) {
			return trim( $v );
		}
		if ( ! is_array( $v ) ) {
			return '';
		}
		foreach ( [ 'nb', 'no', 'nn', 'en' ] as $l ) {
			if ( ! empty( $v[ $l ] ) && is_string( $v[ $l ] ) ) {
				return trim( $v[ $l ] );
			}
		}
		if ( isset( $v['text'] ) ) {
			return self::lokal( $v['text'] );
		}
		foreach ( $v as $x ) {
			$t = self::lokal( $x );
			if ( '' !== $t ) {
				return $t;
			}
		}
		return '';
	}

	private static function post_json( $url, $body ) {
		$r = wp_remote_post( $url, [
			'timeout' => 8,
			'headers' => [
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
				'User-Agent'   => 'BV-begrep/' . BVB_VERSION . ' (+' . home_url( '/' ) . ')',
			],
			'body'    => wp_json_encode( $body ),
		] );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return null;
		}
		$d = json_decode( wp_remote_retrieve_body( $r ), true );
		return is_array( $d ) ? $d : null;
	}

	private static function felt( $a, $nokler ) {
		foreach ( $nokler as $k ) {
			if ( isset( $a[ $k ] ) && is_scalar( $a[ $k ] ) && '' !== trim( (string) $a[ $k ] ) ) {
				return trim( (string) $a[ $k ] );
			}
		}
		return '';
	}

	/** Henter og lagrer forklaring på ett begrep. false = hadde forklaring fra før. */
	public static function apply( $post_id, $overwrite = false ) {
		$p = get_post( $post_id );
		if ( ! $p || BVB_CPT::BEGREP !== $p->post_type ) {
			return new WP_Error( 'bvb_ugyldig', 'Ugyldig begrep.' );
		}
		if ( ! $overwrite && get_post_meta( $post_id, 'bvb_kort', true ) ) {
			return false;
		}
		// Bruk foretrukket kilde hvis den har automatisk henting (f.eks. bSDD for «Branndør»).
		$kid = (int) get_post_meta( $post_id, 'bvb_kilde_id', true );
		$k   = $kid ? BVB_Sources::get( $kid ) : null;
		$res = new WP_Error( 'bvb_ingen', 'Ingen treff.' );
		foreach ( self::sokeord( $post_id, $p->post_title ) as $q ) {
			$res = self::fetch( $q, ( $k && 'manuell' !== $k['metode'] ) ? $kid : 0 );
			if ( ! is_wp_error( $res ) ) {
				break;
			}
		}
		if ( is_wp_error( $res ) ) {
			update_post_meta( $post_id, 'bvb_hent_feil', current_time( 'Y-m-d' ) );
			return $res;
		}
		if ( ! self::tittel_stemmer( $post_id, $res['tittel'] ) ) {
			// F.eks. FDV → «Bane NOR»: lagres bare som forslag, aldri som forklaring.
			update_post_meta( $post_id, 'bvb_forslag', wp_json_encode( [ 'tittel' => $res['tittel'], 'kilde' => $res['kilde'] ?? '', 'url' => $res['url'], 'tekst' => $res['tekst'] ] ) );
			update_post_meta( $post_id, 'bvb_hent_feil', 'usikker' );
			return new WP_Error( 'bvb_usikker', 'Usikkert treff: «' . $res['tittel'] . '». Ikke brukt.' );
		}
		self::save( $post_id, $res );
		delete_post_meta( $post_id, 'bvb_forslag' );
		if ( 'trygg' === bvb_settings()['auto_publiser'] ) {
			$res['publisert'] = self::publiser_hvis_trygg( $post_id );
		}
		return $res;
	}

	/* ---------- Automatisk publisering av trygge treff ---------- */

	/**
	 * Trygt = har forklaring, og enten
	 *  - er et utkast skrevet av BIM Verdi, eller
	 *  - kildens tittel er lik et av begrepets søkeord (tittel, fullt navn, teksten i
	 *    parentes eller eget søkeord). Parentes i kildetittelen («Fire door (Uniclass)»,
	 *    «Byggesak (DiBK)») teller ikke med.
	 * Wikipedia-treff som «PDT» → en annen artikkel blir derfor ikke publisert.
	 */
	public static function er_trygg( $post_id ) {
		if ( '' === trim( (string) get_post_meta( $post_id, 'bvb_kort', true ) ) ) {
			// Uten forklaring: trygt hvis BIM Verdi har skrevet fullt navn og ingen
			// hentet kilde er lagret (f.eks. UE = «Underentreprenør»). Hjelpeboblen viser da det fulle navnet.
			$full = trim( (string) get_post_meta( $post_id, 'bvb_fullt_navn', true ) );
			return '' !== $full && '' === trim( (string) get_post_meta( $post_id, 'bvb_kilde_url', true ) );
		}
		if ( false !== strpos( (string) get_post_meta( $post_id, 'bvb_lisens', true ), 'Egen tekst fra BIM Verdi' ) ) {
			return true;
		}
		return self::tittel_stemmer( $post_id, (string) get_post_meta( $post_id, 'bvb_kilde_tittel', true ) );
	}

	/** Er kildens tittel (uten parentes) lik begrepet, det fulle navnet, parentesteksten, søkeordet eller en variant? */
	public static function tittel_stemmer( $post_id, $kildetittel ) {
		$kt = self::norm_tittel( preg_replace( '/\s*\(.*$/u', '', (string) $kildetittel ) );
		if ( '' === $kt ) {
			return false;
		}
		$former = self::sokeord( $post_id, get_the_title( $post_id ) );
		foreach ( explode( ',', (string) get_post_meta( $post_id, 'bvb_varianter', true ) ) as $v ) {
			$former[] = $v;
		}
		foreach ( $former as $q ) {
			if ( self::norm_tittel( $q ) === $kt ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Går gjennom ALLE begrep. Hentede forklaringer der kildens tittel ikke stemmer
	 * (f.eks. FDV → Bane NOR) fjernes og lagres som forslag. Egne tekster røres ikke.
	 * Returnerer titlene som ble renset.
	 */
	public static function rens_usikre() {
		$rensket = [];
		foreach ( get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => [ 'publish', 'draft', 'pending' ], 'numberposts' => -1 ] ) as $p ) {
			$kort = (string) get_post_meta( $p->ID, 'bvb_kort', true );
			$url  = (string) get_post_meta( $p->ID, 'bvb_kilde_url', true );
			if ( '' === trim( $kort ) || '' === $url || false !== strpos( (string) get_post_meta( $p->ID, 'bvb_lisens', true ), 'Egen tekst fra BIM Verdi' ) ) {
				continue;
			}
			$kt = (string) get_post_meta( $p->ID, 'bvb_kilde_tittel', true );
			if ( self::tittel_stemmer( $p->ID, $kt ) ) {
				continue;
			}
			$kid = BVB_Sources::get( (int) get_post_meta( $p->ID, 'bvb_kilde_id', true ) );
			update_post_meta( $p->ID, 'bvb_forslag', wp_json_encode( [ 'tittel' => $kt, 'kilde' => $kid['navn'] ?? '', 'url' => $url, 'tekst' => $kort ] ) );
			update_post_meta( $p->ID, 'bvb_hent_feil', 'usikker' );
			foreach ( [ 'bvb_kort', 'bvb_kilde_id', 'bvb_kilde_url', 'bvb_kilde_tittel', 'bvb_lisens', 'bvb_hentet' ] as $k ) {
				delete_post_meta( $p->ID, $k );
			}
			// Innhold som ble fylt automatisk fra samme kilde, fjernes også.
			$inn = trim( wp_strip_all_tags( $p->post_content ) );
			if ( '' !== $inn && 0 === strpos( preg_replace( '/\s+/u', ' ', $inn ), mb_substr( preg_replace( '/\s+/u', ' ', rtrim( $kort, '…' ) ), 0, 40 ) ) ) {
				wp_update_post( [ 'ID' => $p->ID, 'post_content' => '' ] );
			}
			$rensket[] = $p->post_title;
		}
		BVB_Linker::flush();
		return $rensket;
	}

	private static function norm_tittel( $s ) {
		$s = mb_strtolower( html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' ) );
		return trim( preg_replace( '/[\s_\-–]+/u', ' ', $s ) );
	}

	/** Publiserer kladden hvis treffet er trygt. Returnerer true hvis publisert. */
	public static function publiser_hvis_trygg( $post_id ) {
		if ( 'draft' !== get_post_status( $post_id ) || ! self::er_trygg( $post_id ) ) {
			return false;
		}
		$r = wp_update_post( [ 'ID' => $post_id, 'post_status' => 'publish' ], true );
		return ! is_wp_error( $r ) && $r;
	}

	/** Går gjennom alle kladder og publiserer de trygge. Returnerer antall. */
	public static function publiser_trygge() {
		$n = 0;
		foreach ( get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'draft', 'numberposts' => -1, 'fields' => 'ids' ] ) as $id ) {
			if ( self::publiser_hvis_trygg( $id ) ) {
				$n++;
			}
		}
		BVB_Linker::flush();
		return $n;
	}

	/**
	 * Søkeord i prioritert rekkefølge: eget søkeord, fullt navn uten parentes,
	 * teksten i parentesen og tittelen. «Bygningsinformasjonsmodellering (Building
	 * Information Modelling)» gir da to søk i stedet for ett som aldri treffer.
	 */
	public static function sokeord( $post_id, $tittel ) {
		$ut   = [ (string) get_post_meta( $post_id, 'bvb_oppslag', true ) ];
		$full = (string) get_post_meta( $post_id, 'bvb_fullt_navn', true );
		$ut[] = trim( preg_replace( '/\s*\(.*?\)\s*/u', ' ', $full ) );
		if ( preg_match( '/\(([^)]+)\)/u', $full, $m ) ) {
			$ut[] = trim( $m[1] );
		}
		$ut[] = $tittel;
		return array_values( array_unique( array_filter( array_map( 'trim', $ut ) ) ) );
	}

	public static function save( $post_id, $res ) {
		update_post_meta( $post_id, 'bvb_kort', $res['tekst'] );
		update_post_meta( $post_id, 'bvb_kilde_id', (int) $res['kilde_id'] );
		update_post_meta( $post_id, 'bvb_kilde_url', esc_url_raw( $res['url'] ) );
		update_post_meta( $post_id, 'bvb_kilde_tittel', $res['tittel'] );
		update_post_meta( $post_id, 'bvb_lisens', $res['lisens'] );
		update_post_meta( $post_id, 'bvb_hentet', current_time( 'Y-m-d' ) );
		delete_post_meta( $post_id, 'bvb_hent_feil' );
		if ( '' === trim( (string) get_post_field( 'post_content', $post_id ) ) && ! empty( $res['tekst_lang'] ) ) {
			wp_update_post( [ 'ID' => $post_id, 'post_content' => wpautop( esc_html( $res['tekst_lang'] ) ) ] );
		}
		BVB_Linker::flush();
	}

	/** Kort tekst til hjelpeboble: hele setninger, maks ca. $max tegn. */
	public static function kort( $t, $max = 280 ) {
		$t = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $t ) ) );
		if ( mb_strlen( $t ) <= $max ) {
			return $t;
		}
		$kutt = mb_substr( $t, 0, $max );
		$p    = mb_strrpos( $kutt, '. ' );
		return ( false !== $p && $p > 80 ) ? mb_substr( $kutt, 0, $p + 1 ) : rtrim( $kutt ) . '…';
	}

	private static function get( $url ) {
		$r = wp_remote_get( $url, [
			'timeout' => 8,
			'headers' => [
				'Accept'     => 'application/json',
				// Wikimedia krever identifiserende User-Agent.
				'User-Agent' => 'BV-begrep/' . BVB_VERSION . ' (+' . home_url( '/' ) . ')',
			],
		] );
		if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
			return null;
		}
		$d = json_decode( wp_remote_retrieve_body( $r ), true );
		return is_array( $d ) ? $d : null;
	}
}

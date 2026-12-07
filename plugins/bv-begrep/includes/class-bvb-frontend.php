<?php
defined( 'ABSPATH' ) || exit;

/**
 * Visning: egne sidemaler for begrep, kortkoder, hjelpeboble og stilark.
 * Temaet kan overstyre malene med single-bv_begrep.php / archive-bv_begrep.php.
 */
class BVB_Frontend {

	/** true når pluginens egen mal brukes (da legger ikke the_content-filteret til noe). */
	public static $egen_mal = false;

	public static function init() {
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'assets' ] );
		add_filter( 'template_include', [ __CLASS__, 'mal' ], 99 );
		add_filter( 'the_content', [ __CLASS__, 'enkelt' ], 25 );
		add_filter( 'post_type_archive_title', [ __CLASS__, 'arkivtittel' ], 10, 2 );
		add_shortcode( 'bv_begrepsliste', [ __CLASS__, 'liste' ] );
		add_shortcode( 'bv_begrepskilder', [ __CLASS__, 'kilder' ] );
	}

	public static function assets() {
		if ( bvb_settings()['css'] ) {
			wp_enqueue_style( 'bvb', BVB_URL . 'assets/css/bvb.css', [], BVB_VERSION );
		}
		wp_enqueue_script( 'bvb', BVB_URL . 'assets/js/bvb.js', [], BVB_VERSION, true );
	}

	/* ---------- Maler ---------- */

	public static function mal( $template ) {
		if ( is_singular( BVB_CPT::BEGREP ) ) {
			$tema = locate_template( [ 'single-bv_begrep.php' ] );
			$egen = BVB_DIR . 'templates/single-bv_begrep.php';
		} elseif ( is_post_type_archive( BVB_CPT::BEGREP ) || is_tax( BVB_CPT::KAT ) ) {
			$tema = locate_template( [ is_tax() ? 'taxonomy-' . BVB_CPT::KAT . '.php' : '', 'archive-bv_begrep.php' ] );
			$egen = BVB_DIR . 'templates/archive-bv_begrep.php';
		} else {
			return $template;
		}
		if ( $tema ) {
			return $tema;
		}
		self::$egen_mal = true;
		return $egen;
	}

	public static function arkivtittel( $tittel, $pt ) {
		return BVB_CPT::BEGREP === $pt ? 'Begrep og forkortelser' : $tittel;
	}

	/** Brukes bare når temaet har egen mal: legger fullt navn og kilde rundt innholdet. */
	public static function enkelt( $content ) {
		if ( self::$egen_mal || ! is_singular( BVB_CPT::BEGREP ) || ! in_the_loop() || ! is_main_query() || doing_filter( 'get_the_excerpt' ) ) {
			return $content;
		}
		$id   = get_the_ID();
		$full = (string) get_post_meta( $id, 'bvb_fullt_navn', true );
		$topp = ( $full && 0 !== strcasecmp( $full, get_the_title( $id ) ) ) ? '<p class="bvb-fullt-navn">' . esc_html( $full ) . '</p>' : '';
		return $topp . $content . self::kildelinje( $id );
	}

	/* ---------- Enkeltside ---------- */

	public static function render_enkelt( $post ) {
		$id     = $post->ID;
		$m      = function ( $k ) use ( $id ) {
			return (string) get_post_meta( $id, $k, true );
		};
		$tittel = get_the_title( $post );
		$full   = $m( 'bvb_fullt_navn' );
		$url    = $m( 'bvb_kilde_url' );
		$arkiv  = bvb_begrep_url();
		$kats   = get_the_terms( $id, BVB_CPT::KAT );
		$kats   = is_array( $kats ) ? $kats : [];

		$innhold = apply_filters( 'the_content', $post->post_content );
		if ( '' === trim( wp_strip_all_tags( $innhold ) ) ) {
			$innhold = $m( 'bvb_kort' ) ? '<p>' . esc_html( $m( 'bvb_kort' ) ) . '</p>' : '<p class="bvb-mangler">Forklaring kommer.</p>';
		}

		ob_start();
		echo '<div class="bvb-side bvb-enkelt">';
		echo '<nav class="bvb-sti" aria-label="Brødsmuler"><a href="' . esc_url( $arkiv ) . '">Begrep</a> <span aria-hidden="true">›</span> <span aria-current="page">' . esc_html( $tittel ) . '</span></nav>';
		echo '<article class="bvb-kort-boks">';

		echo '<header class="bvb-hode">';
		if ( $kats ) {
			echo '<div class="bvb-chips">';
			foreach ( $kats as $k ) {
				echo '<a class="bvb-chip" href="' . esc_url( get_term_link( $k ) ) . '">' . esc_html( $k->name ) . '</a>';
			}
			echo '</div>';
		}
		echo '<h1 class="bvb-tittel">' . esc_html( $tittel ) . '</h1>';
		if ( $full && 0 !== strcasecmp( $full, $tittel ) ) {
			echo '<p class="bvb-fullt-navn">' . esc_html( $full ) . '</p>';
		}
		echo '</header>';

		echo '<div class="bvb-forklaring">' . $innhold . '</div>'; // phpcs:ignore -- filtrert innhold

		if ( $m( 'bvb_varianter' ) ) {
			echo '<p class="bvb-varianter"><strong>Skrives også:</strong> ' . esc_html( $m( 'bvb_varianter' ) ) . '</p>';
		}

		echo '<div class="bvb-knapper">';
		if ( self::er_direktelenke( $url ) ) {
			$kk      = BVB_Sources::get( (int) $m( 'bvb_kilde_id' ) );
			$metode  = $kk['metode'] ?? '';
			if ( 'bsdd' === $metode ) {
				$etikett = 'Se definisjonen i bSDD';
			} elseif ( 'datakatalog' === $metode ) {
				$etikett = 'Se definisjonen på data.norge.no';
			} elseif ( false !== strpos( $m( 'bvb_lisens' ), 'Egen tekst fra BIM Verdi' ) ) {
				$etikett = 'Les mer hos ' . self::kildenavn( $id, $url );
			} else {
				$etikett = 'Les hele artikkelen hos ' . self::kildenavn( $id, $url );
			}
			echo '<a class="bvb-knapp bvb-knapp--hoved" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $etikett ) . ' <span aria-hidden="true">↗</span></a>';
		}
		echo '<a class="bvb-knapp" href="' . esc_url( $arkiv ) . '"><span aria-hidden="true">←</span> Alle begrep</a>';
		echo '<button type="button" class="bvb-knapp" data-bvb-kopier="' . esc_url( get_permalink( $post ) ) . '">Kopier lenke</button>';
		$forslag = self::forslag_url( $tittel );
		if ( $forslag ) {
			echo '<a class="bvb-knapp bvb-knapp--tekst" href="' . esc_url( $forslag ) . '">Foreslå forbedring</a>';
		}
		echo '</div>';

		echo self::kildelinje( $id ); // phpcs:ignore
		echo '</article>';

		$brukt = self::brukt_i( $post );
		if ( $brukt ) {
			echo '<section class="bvb-seksjon"><h2>Brukt i</h2><ul class="bvb-brukt">';
			foreach ( $brukt as $bid ) {
				$pto = get_post_type_object( get_post_type( $bid ) );
				echo '<li><a href="' . esc_url( get_permalink( $bid ) ) . '">' . esc_html( get_the_title( $bid ) ) . '</a> <span class="bvb-meta">' . esc_html( $pto ? $pto->labels->singular_name : '' ) . ' · ' . esc_html( get_the_date( 'j.n.Y', $bid ) ) . '</span></li>';
			}
			echo '</ul></section>';
		}

		$rel = self::relaterte( $post, $kats );
		if ( $rel ) {
			echo '<section class="bvb-seksjon"><h2>Relaterte begrep</h2><div class="bvb-chips bvb-chips--store">';
			foreach ( $rel as $r ) {
				$rf = (string) get_post_meta( $r->ID, 'bvb_fullt_navn', true );
				echo '<a class="bvb-chip" href="' . esc_url( get_permalink( $r ) ) . '"' . ( $rf ? ' title="' . esc_attr( $rf ) . '"' : '' ) . '>' . esc_html( $r->post_title ) . '</a>';
			}
			echo '</div></section>';
		}

		echo '<form class="bvb-sokeskjema" role="search" action="' . esc_url( $arkiv ) . '" method="get"><label for="bvb-sok-enkelt">Finn et annet begrep</label><div class="bvb-sokerad"><input id="bvb-sok-enkelt" type="search" name="sok" placeholder="F.eks. IFC eller digital tvilling"><button class="bvb-knapp bvb-knapp--hoved" type="submit">Søk</button></div></form>';
		echo '</div>';
		return ob_get_clean();
	}

	private static function kildenavn( $id, $url ) {
		$k = BVB_Sources::get( (int) get_post_meta( $id, 'bvb_kilde_id', true ) );
		$n = $k['navn'] ?? (string) wp_parse_url( $url, PHP_URL_HOST );
		return trim( preg_replace( '/\s*\(.*\)\s*$/u', '', $n ) ); // «Wikipedia (bokmål)» → «Wikipedia»
	}

	/** Bare lenker til en bestemt side teller – ikke forsider eller generelle søkesider. */
	public static function er_direktelenke( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return false;
		}
		$sti = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' === $sti || in_array( strtolower( $sti ), [ 'obp', 'en', 'nb', 'no', 'concepts' ], true ) ) {
			return false;
		}
		return true;
	}

	private static function dato( $ymd ) {
		$mnd = [ 1 => 'januar', 'februar', 'mars', 'april', 'mai', 'juni', 'juli', 'august', 'september', 'oktober', 'november', 'desember' ];
		$t   = strtotime( $ymd );
		return $t ? (int) gmdate( 'j', $t ) . '. ' . $mnd[ (int) gmdate( 'n', $t ) ] . ' ' . gmdate( 'Y', $t ) : '';
	}

	public static function kildelinje( $id ) {
		$url    = (string) get_post_meta( $id, 'bvb_kilde_url', true );
		$kilde  = BVB_Sources::get( (int) get_post_meta( $id, 'bvb_kilde_id', true ) );
		$tittel = (string) get_post_meta( $id, 'bvb_kilde_tittel', true );
		$lisens = (string) get_post_meta( $id, 'bvb_lisens', true );
		$hentet = (string) get_post_meta( $id, 'bvb_hentet', true );
		$navn   = $url ? self::kildenavn( $id, $url ) : trim( preg_replace( '/\s*\(.*\)\s*$/u', '', (string) ( $kilde['navn'] ?? '' ) ) );
		if ( '' === $navn && '' === $tittel ) {
			return '';
		}
		$visning = esc_html( $tittel ?: $navn );
		if ( self::er_direktelenke( $url ) ) {
			$visning = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $visning . '</a>';
		}
		$egen = false !== strpos( $lisens, 'Egen tekst fra BIM Verdi' );
		return '<p class="bvb-kilde bvb-ingen">' . ( $egen ? 'Skrevet av BIM Verdi, basert på: ' : 'Kilde: ' ) . $visning
			. ( $navn && $tittel && $navn !== $tittel ? ' (' . esc_html( $navn ) . ')' : '' )
			. ( ! $egen && $lisens ? '. Lisens: ' . esc_html( $lisens ) : '' )
			. ( $hentet ? '. ' . ( $egen ? 'Oppdatert ' : 'Hentet ' ) . esc_html( self::dato( $hentet ) ) : '' ) . '.</p>';
	}

	public static function forslag_url( $tittel = '' ) {
		$f = trim( (string) bvb_settings()['forslag'] );
		if ( '' === $f ) {
			return '';
		}
		if ( is_email( $f ) ) {
			$emne = $tittel ? 'Forslag til begrepet ' . $tittel : 'Forslag til nytt begrep';
			return 'mailto:' . $f . '?subject=' . rawurlencode( $emne );
		}
		return $f;
	}

	/** Innlegg/sider der begrepet faktisk står (sjekket med samme regel som lenkingen). */
	public static function brukt_i( $post ) {
		$nokkel = 'bvb_brukt_' . $post->ID;
		$c      = get_transient( $nokkel );
		if ( is_array( $c ) ) {
			return $c;
		}
		$pts = array_values( array_diff( bvb_settings()['post_types'], [ BVB_CPT::BEGREP ] ) );
		$ids = [];
		if ( $pts ) {
			$former = array_filter( array_merge( [ $post->post_title ], array_map( 'trim', explode( ',', (string) get_post_meta( $post->ID, 'bvb_varianter', true ) ) ) ) );
			$case   = '0' !== get_post_meta( $post->ID, 'bvb_skill_store', true );
			$monster = '/(?<![\p{L}\p{N}])(?:' . implode( '|', array_map( function ( $f ) {
				return str_replace( ' ', '\s+', preg_quote( $f, '/' ) );
			}, $former ) ) . ')(?![\p{L}\p{N}])/u' . ( $case ? '' : 'i' );
			$q = new WP_Query( [
				'post_type'           => $pts,
				'post_status'         => 'publish',
				's'                   => $post->post_title,
				'posts_per_page'      => 25,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			] );
			foreach ( $q->posts as $p ) {
				if ( get_post_meta( $p->ID, '_bvb_av', true ) ) {
					continue;
				}
				if ( preg_match( $monster, wp_strip_all_tags( $p->post_title . ' ' . $p->post_content ) ) ) {
					$ids[] = $p->ID;
				}
				if ( count( $ids ) >= 6 ) {
					break;
				}
			}
		}
		set_transient( $nokkel, $ids, 6 * HOUR_IN_SECONDS );
		return $ids;
	}

	private static function relaterte( $post, $kats ) {
		if ( ! $kats ) {
			return [];
		}
		return get_posts( [
			'post_type'    => BVB_CPT::BEGREP,
			'post_status'  => 'publish',
			'numberposts'  => 10,
			'post__not_in' => [ $post->ID ],
			'orderby'      => 'title',
			'order'        => 'ASC',
			'tax_query'    => [ [ 'taxonomy' => BVB_CPT::KAT, 'field' => 'term_id', 'terms' => wp_list_pluck( $kats, 'term_id' ) ] ],
		] );
	}

	/* ---------- Liste ---------- */

	/** [bv_begrepsliste kategori="openbim" sok="ja" filter="ja"] */
	public static function liste( $atts ) {
		$a    = shortcode_atts( [ 'kategori' => '', 'sok' => 'ja', 'filter' => 'ja', 'start' => '' ], $atts, 'bv_begrepsliste' );
		$args = [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'publish', 'numberposts' => -1 ];
		if ( $a['kategori'] ) {
			$args['tax_query'] = [ [ 'taxonomy' => BVB_CPT::KAT, 'field' => 'slug', 'terms' => array_map( 'trim', explode( ',', $a['kategori'] ) ) ] ];
			$a['filter']       = 'nei';
		}
		$poster = get_posts( $args );
		if ( ! $poster ) {
			return '<p class="bvb-tom">Ingen begrep er publisert ennå.</p>';
		}
		$coll = class_exists( 'Collator' ) ? new Collator( 'nb_NO' ) : null;
		usort( $poster, function ( $x, $y ) use ( $coll ) {
			return $coll ? $coll->compare( $x->post_title, $y->post_title ) : strcasecmp( $x->post_title, $y->post_title );
		} );

		$grupper = [];
		foreach ( $poster as $p ) {
			$b               = mb_strtoupper( mb_substr( $p->post_title, 0, 1 ) );
			$grupper[ preg_match( '/\p{L}/u', $b ) ? $b : '#' ][] = $p;
		}
		$sok   = isset( $_GET['sok'] ) ? sanitize_text_field( wp_unslash( $_GET['sok'] ) ) : ''; // phpcs:ignore
		$total = count( $poster );

		ob_start();
		echo '<div class="bvb-liste bvb-ingen" data-bvb-start="' . esc_attr( $a['start'] ) . '">';
		echo '<div class="bvb-verktoy">';
		if ( 'ja' === $a['sok'] ) {
			echo '<label class="screen-reader-text" for="bvb-sok">Søk i begrep</label><input id="bvb-sok" type="search" class="bvb-sok" data-bvb-sok value="' . esc_attr( $sok ) . '" placeholder="Søk etter forkortelse eller begrep …" autocomplete="off">';
		}
		if ( 'ja' === $a['filter'] ) {
			$terms = get_terms( [ 'taxonomy' => BVB_CPT::KAT, 'hide_empty' => true ] );
			if ( is_array( $terms ) && $terms ) {
				echo '<div class="bvb-chips" role="group" aria-label="Filtrer på kategori"><button type="button" class="bvb-chip" data-bvb-kat-knapp="" aria-pressed="true">Alle</button>';
				foreach ( $terms as $t ) {
					echo '<button type="button" class="bvb-chip" data-bvb-kat-knapp="' . esc_attr( $t->slug ) . '" aria-pressed="false">' . esc_html( $t->name ) . '</button>';
				}
				echo '</div>';
			}
		}
		echo '<p class="bvb-antall" aria-live="polite">' . (int) $total . ' begrep</p></div>';

		echo '<nav class="bvb-bokstaver" aria-label="Hopp til bokstav">';
		foreach ( array_keys( $grupper ) as $b ) {
			echo '<a href="#bvb-' . esc_attr( rawurlencode( $b ) ) . '" data-bvb-bokstav="' . esc_attr( $b ) . '">' . esc_html( $b ) . '</a>';
		}
		echo '</nav>';

		foreach ( $grupper as $b => $liste ) {
			echo '<section class="bvb-gruppe" data-bvb-bokstav="' . esc_attr( $b ) . '"><h2 id="bvb-' . esc_attr( rawurlencode( $b ) ) . '">' . esc_html( $b ) . '</h2><dl>';
			foreach ( $liste as $p ) {
				$full = (string) get_post_meta( $p->ID, 'bvb_fullt_navn', true );
				$kort = (string) get_post_meta( $p->ID, 'bvb_kort', true );
				$ks   = wp_get_post_terms( $p->ID, BVB_CPT::KAT, [ 'fields' => 'slugs' ] );
				$tekst = mb_strtolower( $p->post_title . ' ' . $full . ' ' . get_post_meta( $p->ID, 'bvb_varianter', true ) . ' ' . $kort );
				echo '<div class="bvb-rad" data-bvb-tekst="' . esc_attr( $tekst ) . '" data-bvb-kat="' . esc_attr( is_array( $ks ) ? implode( ' ', $ks ) : '' ) . '">';
				echo '<dt><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( $p->post_title ) . '</a>';
				if ( $full && 0 !== strcasecmp( $full, $p->post_title ) ) {
					echo ' <span class="bvb-fullt">' . esc_html( $full ) . '</span>';
				}
				echo '</dt>';
				if ( $kort ) {
					echo '<dd>' . esc_html( BVB_Fetcher::kort( $kort, 180 ) ) . ' <a class="bvb-les" href="' . esc_url( get_permalink( $p ) ) . '" aria-label="Les mer om ' . esc_attr( $p->post_title ) . '">Les mer →</a></dd>';
				}
				echo '</div>';
			}
			echo '</dl></section>';
		}

		echo '<div class="bvb-ingen-treff" hidden><p>Fant ingen begrep som passer.</p>';
		$forslag = self::forslag_url();
		if ( $forslag ) {
			echo '<a class="bvb-knapp bvb-knapp--hoved" href="' . esc_url( $forslag ) . '">Foreslå et nytt begrep</a>';
		}
		echo '<button type="button" class="bvb-knapp" data-bvb-nullstill>Vis alle begrep</button></div>';
		echo '</div>';
		return ob_get_clean();
	}

	/** [bv_begrepskilder] */
	public static function kilder() {
		$kilder = BVB_Sources::all();
		if ( ! $kilder ) {
			return '';
		}
		$h = '<div class="bvb-kilder bvb-ingen"><div class="bvb-tabell"><table class="bvb-table"><thead><tr><th scope="col">Kilde</th><th scope="col">Område</th><th scope="col">Henting</th><th scope="col">Lisens</th></tr></thead><tbody>';
		foreach ( $kilder as $k ) {
			$navn = $k['url'] ? '<a href="' . esc_url( $k['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $k['navn'] ) . '</a>' : esc_html( $k['navn'] );
			$h   .= '<tr><td>' . $navn . ( 'primær' === $k['type'] ? ' <span class="bvb-merke">Primær</span>' : '' ) . ( $k['beskrivelse'] ? '<br><small>' . esc_html( $k['beskrivelse'] ) . '</small>' : '' ) . '</td>'
				. '<td>' . esc_html( $k['omraade'] ) . '</td>'
				. '<td>' . ( 'manuell' === $k['metode'] ? 'Manuell' : 'Automatisk' ) . '</td>'
				. '<td>' . esc_html( $k['lisens'] ) . '</td></tr>';
		}
		return $h . '</tbody></table></div></div>';
	}
}

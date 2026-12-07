<?php
defined( 'ABSPATH' ) || exit;

/**
 * Lenker begrep automatisk i innhold. Bruker DOM, så lenker legges bare i ren tekst –
 * aldri i eksisterende lenker, overskrifter, kode, knapper eller elementer med klassen .bvb-ingen.
 */
class BVB_Linker {
	const CACHE = 'bvb_terms_v2';

	/**
	 * Standardbetegnelse som én enhet: NS 3456, NS-EN 1090-2, NS-EN ISO 19650-1:2018,
	 * ISO/IEC 27001, NS3457-3 osv.
	 */
	const STD = '(?:NS|ISO|IEC|EN|CEN|DIN|BS|SS|DS|SN)(?:(?:[\\s\\x{00A0}]|&nbsp;|&#160;|-|\\/)+(?:EN|ISO|IEC|TS|TR))*(?:[\\s\\x{00A0}]|&nbsp;|&#160;|-)?\\d{2,5}(?:-\\d{1,3})*(?::\\d{4})?';

	public static function init() {
		// Sent (99), så felt som andre plugins legger inn (f.eks. BV-pilot/prosjekt) også blir med.
		add_filter( 'the_content', [ __CLASS__, 'filter' ], 99 );
		add_action( 'template_redirect', [ __CLASS__, 'start_buffer' ], 1 );
		add_action( 'save_post_' . BVB_CPT::BEGREP, [ __CLASS__, 'flush' ] );
		add_action( 'trashed_post', [ __CLASS__, 'flush' ] );
		add_action( 'deleted_post', [ __CLASS__, 'flush' ] );
		add_action( 'update_option_bvb_settings', [ __CLASS__, 'flush' ] );
	}

	public static function flush() {
		delete_transient( self::CACHE );
	}

	/** Bygger (og cacher) søkemønster og oppslagstabeller for alle publiserte begrep. */
	public static function terms() {
		$c = get_transient( self::CACHE );
		if ( is_array( $c ) ) {
			return $c;
		}
		$std  = [];  // standardnøkkel (NS3456, ISO19650 …) => begrep
		$cs   = [];  // skill store/små: eksakt form => begrep
		$ci   = [];  // ikke skill: små bokstaver => begrep
		$skip = [];  // unntak (små bokstaver)
		$alts = [];  // form => skill store/små?

		$poster = get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'publish', 'numberposts' => -1 ] );
		foreach ( $poster as $p ) {
			if ( '0' === get_post_meta( $p->ID, 'bvb_autolenke', true ) ) {
				continue;
			}
			$full = (string) get_post_meta( $p->ID, 'bvb_fullt_navn', true );
			$kort = (string) get_post_meta( $p->ID, 'bvb_kort', true );
			$tip  = ( $full && 0 !== strcasecmp( $full, $p->post_title ) ? $full . ': ' : '' ) . $kort;
			$e    = [
				'id'  => $p->ID,
				'url' => get_permalink( $p ),
				'tip' => BVB_Fetcher::kort( rtrim( $tip, ': ' ), 240 ),
			];
			$case  = '0' !== get_post_meta( $p->ID, 'bvb_skill_store', true );
			$former = array_merge(
				[ $p->post_title ],
				array_map( 'trim', explode( ',', (string) get_post_meta( $p->ID, 'bvb_varianter', true ) ) )
			);
			foreach ( $former as $f ) {
				$f = self::norm( $f );
				if ( mb_strlen( $f ) < 2 ) {
					continue;
				}
				if ( preg_match( '/^(?:' . self::STD . ')$/u', $f ) ) {
					$std[ self::std_nokkel( $f ) ] = $e;
				}
				if ( $case ) {
					$cs[ $f ] = $e;
				} else {
					$ci[ mb_strtolower( $f ) ] = $e;
				}
				$alts[ $f ] = $case;
			}
		}
		foreach ( bvb_settings()['unntak'] as $u ) {
			$u = self::norm( $u );
			if ( '' === $u ) {
				continue;
			}
			$skip[ mb_strtolower( $u ) ] = true;
			$alts[ $u ]                  = false;
		}

		$regex = '';
		if ( $cs || $ci ) {
			$keys = array_keys( $alts );
			usort( $keys, function ( $a, $b ) {
				return mb_strlen( $b ) <=> mb_strlen( $a ); // lengste først: «ISO 19650» før «ISO»
			} );
			$deler = [ self::STD ]; // først, så hele betegnelsen vinner over «NS» alene
			foreach ( $keys as $k ) {
				$q       = str_replace( ' ', '(?:[\s\x{00A0}]|&nbsp;|&#160;)+', preg_quote( $k, '/' ) );
				$deler[] = $alts[ $k ] ? $q : '(?i:' . $q . ')';
			}
			$regex = '/(?<![\p{L}\p{N}])(?:' . implode( '|', $deler ) . ')(?![\p{L}\p{N}])/u';
		}

		$c = [ 'regex' => $regex, 'cs' => $cs, 'ci' => $ci, 'skip' => $skip, 'std' => $std ];
		set_transient( self::CACHE, $c, 12 * HOUR_IN_SECONDS );
		return $c;
	}

	public static function filter( $content ) {
		if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return $content;
		}
		if ( ! is_singular() || doing_filter( 'get_the_excerpt' ) ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post || (int) $post->ID !== (int) get_queried_object_id() ) {
			return $content; // bare hovedinnholdet, ikke andre innlegg i sidefelt o.l.
		}
		if ( ! $post ) {
			return $content;
		}
		$s = bvb_settings();
		if ( ! in_array( $post->post_type, $s['post_types'], true ) || get_post_meta( $post->ID, '_bvb_av', true ) ) {
			return $content;
		}
		return self::link( $content, self::terms(), $s, $post->ID );
	}

	/**
	 * Lenker begrep i HTML uten å bygge om dokumentet: bare tekst mellom tagger endres.
	 * Hopper over lenker, overskrifter, kode, knapper, skjema, navigasjon, topp/bunn,
	 * sidefelt og elementer med klassen .bvb-ingen. Eksisterende begrepslenker telles med.
	 */
	public static function link( $html, $t, $s, $self_id = 0 ) {
		if ( empty( $t['regex'] ) || '' === trim( (string) $html ) ) {
			return $html;
		}
		if ( ! preg_match( $t['regex'], html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) ) {
			return $html; // rask utgang
		}

		// Blokker med rå tekst tas ut før tokenisering og settes inn igjen etterpå.
		$lager = [];
		$html  = preg_replace_callback( '#<(script|style|textarea|svg|noscript|template)\b.*?</\1\s*>|<!--.*?-->#is', function ( $m ) use ( &$lager ) {
			$lager[] = $m[0];
			return "\x01" . ( count( $lager ) - 1 ) . "\x01";
		}, $html );

		$hopp_over = [ 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'code', 'pre', 'kbd', 'button', 'select', 'option', 'label', 'abbr', 'nav', 'header', 'footer', 'aside', 'form', 'title', 'figcaption' ];

		// Begrep som allerede er lenket, regnes som brukt.
		$brukt  = [];
		$antall = 0;
		$id_for = [];
		foreach ( array_merge( $t['cs'], $t['ci'] ) as $e ) {
			if ( is_array( $e ) ) {
				$id_for[ $e['url'] ] = $e['id'];
			}
		}
		if ( preg_match_all( '#<a\s[^>]*class="[^"]*\bbvb-term\b[^"]*"[^>]*>#i', $html, $mm ) ) {
			foreach ( $mm[0] as $tag ) {
				if ( preg_match( '#href="([^"]+)"#i', $tag, $h ) && isset( $id_for[ html_entity_decode( $h[1] ) ] ) ) {
					$brukt[ $id_for[ html_entity_decode( $h[1] ) ] ] = true;
					$antall++;
				}
			}
		}
		$maks = (int) $s['maks'];

		$deler = preg_split( '#(<[^>]*>)#', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$stakk = []; // åpne elementer vi er inne i og skal hoppe over
		$ut    = '';
		foreach ( $deler as $del ) {
			if ( '' === $del ) {
				continue;
			}
			if ( '<' === $del[0] ) {
				if ( preg_match( '#^<\s*(/)?\s*([a-zA-Z][a-zA-Z0-9\-]*)([^>]*)>#', $del, $m ) ) {
					$navn   = strtolower( $m[2] );
					$lukker = '/' === $m[1];
					$selv   = '/' === substr( rtrim( $m[3] ), -1 );
					if ( $lukker ) {
						if ( $stakk && end( $stakk ) === $navn ) {
							array_pop( $stakk );
						}
					} elseif ( ! $selv ) {
						$ingen = (bool) preg_match( '#class\s*=\s*["\'][^"\']*\bbvb-ingen\b#i', $m[3] );
						if ( $stakk ? end( $stakk ) === $navn : ( in_array( $navn, $hopp_over, true ) || $ingen ) ) {
							$stakk[] = $navn;
						}
					}
				}
				$ut .= $del;
				continue;
			}
			if ( $stakk || ( $maks && $antall >= $maks ) ) {
				$ut .= $del;
				continue;
			}
			$ut .= preg_replace_callback( $t['regex'], function ( $m ) use ( $t, $s, $self_id, &$brukt, &$antall, $maks ) {
				$e = self::entry( $m[0], $t );
				if ( ! $e || (int) $e['id'] === (int) $self_id || ( ! empty( $s['forste'] ) && isset( $brukt[ $e['id'] ] ) ) || ( $maks && $antall >= $maks ) ) {
					return $m[0];
				}
				$brukt[ $e['id'] ] = true;
				$antall++;
				$tip = ( ! empty( $s['tooltip'] ) && '' !== $e['tip'] ) ? ' data-bvb-tip="' . esc_attr( $e['tip'] ) . '"' : '';
				return '<a href="' . esc_url( $e['url'] ) . '" class="bvb-term"' . $tip . '>' . $m[0] . '</a>';
			}, $del );
		}

		return preg_replace_callback( "#\x01(\d+)\x01#", function ( $m ) use ( $lager ) {
			return $lager[ (int) $m[1] ];
		}, $ut );
	}

	/* ---------- Lenking i hele hovedinnholdet (uavhengig av temaets maler) ---------- */

	public static function start_buffer() {
		if ( is_admin() || is_feed() || wp_doing_ajax() || is_customize_preview() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		$s = bvb_settings();
		if ( empty( $s['hele_siden'] ) || ! is_singular( $s['post_types'] ) ) {
			return;
		}
		$id = get_queried_object_id();
		if ( get_post_meta( $id, '_bvb_av', true ) ) {
			return;
		}
		ob_start( function ( $html ) use ( $s, $id ) {
			return self::lenk_hovedinnhold( (string) $html, $s, $id );
		} );
	}

	/** Lenker bare inne i <main> (eller <article> hvis <main> mangler). */
	public static function lenk_hovedinnhold( $html, $s, $id ) {
		foreach ( [ 'main', 'article' ] as $tag ) {
			$a = stripos( $html, '<' . $tag );
			$b = strripos( $html, '</' . $tag . '>' );
			if ( false !== $a && false !== $b && $b > $a ) {
				$a    = strpos( $html, '>', $a ) + 1;
				$midt = self::link( substr( $html, $a, $b - $a ), self::terms(), $s, $id );
				return substr( $html, 0, $a ) . $midt . substr( $html, $b );
			}
		}
		return $html;
	}

	private static function entry( $ord, $t ) {
		if ( preg_match( '/^(?:' . self::STD . ')$/u', $ord ) ) {
			return self::std_entry( $ord, $t );
		}
		$n = self::norm( $ord );
		$l = mb_strtolower( $n );
		if ( isset( $t['skip'][ $l ] ) ) {
			return null; // unntak, f.eks. «BIM Verdi»
		}
		if ( isset( $t['cs'][ $n ] ) ) {
			return $t['cs'][ $n ];
		}
		return $t['ci'][ $l ] ?? null;
	}

	/** «NS-EN ISO 19650-1:2018» → «NSENISO19650-1», «NS 3456» → «NS3456». */
	private static function std_nokkel( $s ) {
		$s = html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' );
		$s = strtoupper( preg_replace( '/[\s\x{00A0}]+/u', '', $s ) );
		$s = preg_replace( '/(?<=[A-Z])-(?=[A-Z0-9])/', '', $s );
		return preg_replace( '/:\d{4}$/', '', $s );
	}

	/**
	 * Mest presise publiserte begrep for en standardbetegnelse:
	 * NS-EN ISO 19650-1 → NSENISO19650-1 → NSENISO19650 → ISO19650 …
	 * Ingen treff → familiebegrepet (NS, ISO, IEC, EN), men da lenkes hele betegnelsen.
	 */
	private static function std_entry( $ord, $t ) {
		$std = $t['std'] ?? [];
		$k   = self::std_nokkel( $ord );
		$kj  = [];
		for ( $x = $k; ; ) {
			$kj[] = $x;
			$y    = preg_replace( '/-\d+$/', '', $x );
			if ( $y === $x ) {
				break;
			}
			$x = $y;
		}
		$alle = [];
		$bytt = [ 'NSENISO' => [ 'ISO', 'ENISO' ], 'NSISO' => [ 'ISO' ], 'ENISO' => [ 'ISO', 'NSENISO' ], 'NSENIEC' => [ 'IEC' ], 'NSIEC' => [ 'IEC' ], 'NSEN' => [ 'EN' ], 'EN' => [ 'NSEN' ], 'ISO' => [ 'NSENISO', 'NSISO' ] ];
		foreach ( $kj as $c ) {
			$alle[] = $c;
			foreach ( $bytt as $fra => $til ) {
				if ( 0 === strpos( $c, $fra ) && preg_match( '/^\d/', substr( $c, strlen( $fra ) ) ) ) {
					foreach ( $til as $ny ) {
						$alle[] = $ny . substr( $c, strlen( $fra ) );
					}
				}
			}
		}
		foreach ( $alle as $c ) {
			if ( isset( $std[ $c ] ) ) {
				return $std[ $c ];
			}
		}
		if ( preg_match( '/^[A-Z]+/', trim( html_entity_decode( $ord ) ), $m ) && isset( $t['cs'][ $m[0] ] ) ) {
			return $t['cs'][ $m[0] ];
		}
		return null;
	}

	private static function norm( $s ) {
		$s = html_entity_decode( (string) $s, ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $s ) );
	}
}

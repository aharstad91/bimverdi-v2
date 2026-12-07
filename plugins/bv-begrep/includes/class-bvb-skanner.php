<?php
defined( 'ABSPATH' ) || exit;

/**
 * Ukentlig sjekk: finner forkortelser med STORE BOKSTAVER i publisert innhold
 * (alle valgte innholdstyper, også feltene i BV-pilot/prosjekt) som ikke finnes i
 * begrepsbiblioteket. Resultatet vises under BV-begrep → Nye forkortelser.
 */
class BVB_Skanner {
	const HOOK = 'bvb_ukentlig_skann';

	/** Vanlige ord og navn som ikke skal foreslås. Utvides med «Ignorer»-knappen. */
	const STOPP = 'AS ASA SA AB AG LLC INC CO GMBH II III IV OK TV PDF URL HTML CEO CTO CFO COO NOK EUR USD EU USA UK NO EN OG DE PS NB TIL FRA MED FOR SOM HVA HVOR HVORFOR HVORDAN NÅR VI DU DET IKKE NY NYTT NYE GRATIS SE LES MER PÅ AV ER EKSTERN DEMO ID IT ALLE FORETAK TJENESTER OM KONTAKT MELD DATO TID STED PRIS OBS MERK INFO FAQ WWW HTTP HTTPS COM ORG APP IOS PC MAC WEB OSLO NORGE NORWAY THE AND OF IN TO KL ST NR CA MIN MAX SUM DIGITAL CASE LIVE CITY BYGG KOMMUNE PILOT KRAV PROFIL FULL VIL FØR VET DINE BRUKER ÅPNE TEKNISK LEVEL SLUTT NTI APX NTNU NMBU IFE SSB SINTEF NCC OBOS JM NVIDIA DNV HRP NND JOS LEGO THON EY SAP KLP NAV OSCAR BRAVO ALFA FRAM BV20 LANDÅS JORDET ASKER KJETIL LØFTEN WKE';

	public static function init() {
		add_action( self::HOOK, [ __CLASS__, 'kjor' ] );
		add_action( 'init', [ __CLASS__, 'planlegg' ] );
		add_action( 'admin_post_bvb_skann_na', [ __CLASS__, 'skann_na' ] );
		add_action( 'admin_post_bvb_kandidat', [ __CLASS__, 'kandidat_handling' ] );
		add_action( 'admin_menu', [ __CLASS__, 'meny' ], 20 );
	}

	public static function planlegg() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::HOOK );
		}
	}

	/** Kjører sjekken og lagrer kandidatene. */
	public static function kjor() {
		global $wpdb;
		$s     = bvb_settings();
		$typer = array_values( array_diff( (array) $s['post_types'], [ BVB_CPT::BEGREP ] ) );
		if ( ! $typer ) {
			return [];
		}
		$kjent = self::kjente();
		$stopp = array_flip( array_merge( explode( ' ', self::STOPP ), (array) get_option( 'bvb_ignorer', [] ) ) );
		$re    = '/(?<![\p{L}\p{N}])[A-ZÆØÅ][A-ZÆØÅ0-9]{1,7}(?![\p{L}\p{N}])/u';
		$funn  = [];

		$plass = implode( ',', array_fill( 0, count( $typer ), '%s' ) );
		$sist  = 0;
		do {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rader = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_content FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($plass) AND ID > %d ORDER BY ID LIMIT 200", array_merge( $typer, [ $sist ] ) ) );
			foreach ( $rader as $r ) {
				$sist  = (int) $r->ID;
				$tekst = $r->post_title . ' ' . $r->post_content;
				if ( 'bv_pilot_prosjekt' === get_post_type( $r->ID ) ) {
					$tekst .= ' ' . implode( ' ', array_filter( (array) $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key NOT LIKE '\\_%%'", $r->ID ) ), 'is_string' ) );
				}
				$tekst = html_entity_decode( wp_strip_all_tags( $tekst ), ENT_QUOTES, 'UTF-8' );
				if ( ! preg_match_all( $re, $tekst, $m, PREG_OFFSET_CAPTURE ) ) {
					continue;
				}
				$sett = [];
				foreach ( $m[0] as $treff ) {
					list( $ord, $pos ) = $treff;
					if ( isset( $stopp[ $ord ] ) || isset( $kjent[ $ord ] ) || isset( $sett[ $ord ] ) || preg_match( '/^[A-Z]\d+$/', $ord ) ) {
						continue;
					}
					$sett[ $ord ] = true;
					if ( ! isset( $funn[ $ord ] ) ) {
						$funn[ $ord ] = [ 'antall' => 0, 'url' => get_permalink( $r->ID ), 'utdrag' => trim( preg_replace( '/\s+/u', ' ', substr( $tekst, max( 0, $pos - 60 ), 140 ) ) ) ];
					}
					$funn[ $ord ]['antall']++;
				}
			}
		} while ( count( $rader ) === 200 );

		uasort( $funn, function ( $a, $b ) {
			return $b['antall'] <=> $a['antall'];
		} );
		$funn = array_slice( $funn, 0, 150, true );
		update_option( 'bvb_kandidater', [ 'dato' => current_time( 'Y-m-d H:i' ), 'liste' => $funn ], false );
		return $funn;
	}

	/** Alle titler og varianter i biblioteket (også kladd), med eksakt skrivemåte. */
	private static function kjente() {
		$k = [];
		foreach ( get_posts( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => [ 'publish', 'draft', 'pending', 'private' ], 'numberposts' => -1 ] ) as $p ) {
			$k[ $p->post_title ] = true;
			foreach ( explode( ',', (string) get_post_meta( $p->ID, 'bvb_varianter', true ) ) as $v ) {
				if ( '' !== trim( $v ) ) {
					$k[ trim( $v ) ] = true;
				}
			}
		}
		foreach ( (array) bvb_settings()['unntak'] as $u ) {
			$k[ $u ] = true;
		}
		return $k;
	}

	/* ---------- Admin ---------- */

	public static function meny() {
		$data  = get_option( 'bvb_kandidater', [] );
		$antall = is_array( $data['liste'] ?? null ) ? count( $data['liste'] ) : 0;
		add_submenu_page( 'edit.php?post_type=' . BVB_CPT::BEGREP, 'Nye forkortelser', 'Nye forkortelser' . ( $antall ? ' <span class="awaiting-mod">' . (int) $antall . '</span>' : '' ), 'edit_others_posts', 'bvb-kandidater', [ __CLASS__, 'side' ] );
	}

	public static function side() {
		$data  = get_option( 'bvb_kandidater', [] );
		$liste = is_array( $data['liste'] ?? null ) ? $data['liste'] : [];
		$neste = wp_next_scheduled( self::HOOK );
		echo '<div class="wrap"><h1>Nye forkortelser</h1>';
		if ( isset( $_GET['bvb_msg'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>' . esc_html( sanitize_text_field( wp_unslash( $_GET['bvb_msg'] ) ) ) . '</p></div>'; // phpcs:ignore
		}
		echo '<p>Forkortelser med STORE BOKSTAVER som står i publisert innhold, men ikke finnes i begrepsbiblioteket. Sjekken kjøres automatisk <strong>hver uke</strong>.';
		echo $data['dato'] ?? '' ? ' Sist kjørt: <strong>' . esc_html( $data['dato'] ) . '</strong>.' : '';
		echo $neste ? ' Neste: <strong>' . esc_html( wp_date( 'Y-m-d H:i', $neste ) ) . '</strong>.' : '';
		echo '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bvb_skann_na">';
		wp_nonce_field( 'bvb_skann_na' );
		submit_button( 'Sjekk nå', 'secondary', 'submit', false );
		echo '</form>';
		if ( ! $liste ) {
			echo '<p>Ingen nye forkortelser funnet.</p></div>';
			return;
		}
		echo '<p><strong>Legg til</strong> lager en kladd med søk etter forklaring. <strong>Ignorer</strong> skjuler den for godt (firmanavn, personnavn o.l.).</p>';
		echo '<table class="widefat striped"><thead><tr><th>Forkortelse</th><th>Sider</th><th>Eksempel</th><th></th></tr></thead><tbody>';
		foreach ( $liste as $ord => $f ) {
			$knapp = function ( $handling, $tekst, $klasse ) use ( $ord ) {
				return '<a class="button ' . $klasse . '" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bvb_kandidat&h=' . $handling . '&ord=' . rawurlencode( $ord ) ), 'bvb_kandidat' ) ) . '">' . esc_html( $tekst ) . '</a>';
			};
			echo '<tr><td><strong>' . esc_html( $ord ) . '</strong></td><td>' . (int) $f['antall'] . '</td><td><a href="' . esc_url( $f['url'] ) . '" target="_blank" rel="noopener">…' . esc_html( $f['utdrag'] ) . '…</a></td><td style="white-space:nowrap">' . $knapp( 'legg', 'Legg til', 'button-primary' ) . ' ' . $knapp( 'ignorer', 'Ignorer', '' ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function skann_na() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( 'Ingen tilgang.' );
		}
		check_admin_referer( 'bvb_skann_na' );
		$n = count( self::kjor() );
		wp_safe_redirect( add_query_arg( 'bvb_msg', rawurlencode( 'Sjekken er kjørt. Fant ' . $n . ' nye forkortelser.' ), admin_url( 'edit.php?post_type=' . BVB_CPT::BEGREP . '&page=bvb-kandidater' ) ) );
		exit;
	}

	public static function kandidat_handling() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( 'Ingen tilgang.' );
		}
		check_admin_referer( 'bvb_kandidat' );
		$ord = sanitize_text_field( wp_unslash( $_GET['ord'] ?? '' ) );
		$h   = sanitize_key( $_GET['h'] ?? '' );
		$msg = '';
		if ( '' !== $ord ) {
			if ( 'ignorer' === $h ) {
				$ign = (array) get_option( 'bvb_ignorer', [] );
				$ign[] = $ord;
				update_option( 'bvb_ignorer', array_values( array_unique( $ign ) ), false );
				$msg = '«' . $ord . '» ignoreres heretter.';
			} elseif ( 'legg' === $h ) {
				$id = wp_insert_post( [ 'post_type' => BVB_CPT::BEGREP, 'post_status' => 'draft', 'post_title' => $ord ] );
				if ( $id && ! is_wp_error( $id ) ) {
					update_post_meta( $id, 'bvb_autolenke', '1' );
					update_post_meta( $id, 'bvb_skill_store', '1' );
					$r   = BVB_Fetcher::apply( $id );
					$msg = '«' . $ord . '» er lagt til som kladd' . ( is_wp_error( $r ) ? ' uten forklaring – skriv fullt navn og forklaring.' : ' med forslag til forklaring.' );
				}
			}
			$data = get_option( 'bvb_kandidater', [] );
			unset( $data['liste'][ $ord ] );
			update_option( 'bvb_kandidater', $data, false );
		}
		$url = 'legg' === $h && ! empty( $id ) ? get_edit_post_link( $id, 'url' ) : add_query_arg( 'bvb_msg', rawurlencode( $msg ), admin_url( 'edit.php?post_type=' . BVB_CPT::BEGREP . '&page=bvb-kandidater' ) );
		wp_safe_redirect( $url );
		exit;
	}
}

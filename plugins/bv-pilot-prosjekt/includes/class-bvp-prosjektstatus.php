<?php
/**
 * Prosjektstatus: hvor langt et BV-pilot/prosjekt har kommet.
 *
 * Fase (Idé, Under avklaring ...), en kort kommentar og når statusen sist
 * ble endret. Bare administrator (manage_options) kan endre den - fra
 * enkeltsiden eller fra metaboksen i wp-admin. Statusen er ikke en del av
 * registreringsskjemaet eller skjemaeditoren, og registrator og
 * medredaktører kan ikke endre den.
 *
 * Meta-nøklene har ikke understrek foran (bvp_ i stedet for _bvp_), så de
 * aldri kan kollidere med et felt fra skjemaeditoren. De er likevel merket
 * som beskyttet, så de ikke dukker opp i «Egendefinerte felt».
 *
 * @package BV_Pilot_Prosjekt
 */

defined( 'ABSPATH' ) || exit;

class BVP_Prosjektstatus {

	const META_FASE      = 'bvp_prosjektfase';
	const META_KOMMENTAR = 'bvp_statuskommentar';
	const META_ENDRET    = 'bvp_status_endret';

	const ACTION      = 'bvp_lagre_prosjektstatus';
	const NONCE       = 'bvp_prosjektstatus';
	const ADMIN_NONCE = 'bvp_prosjektstatus_admin';
	const CAP         = 'manage_options';

	/** Maks antall tegn i kommentaren. */
	const MAKS = 300;

	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( __CLASS__, 'handle_nopriv' ) );
		add_filter( 'is_protected_meta', array( __CLASS__, 'beskyttet' ), 10, 2 );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
			add_action( 'save_post_' . BVP_Post_Type::POST_TYPE, array( __CLASS__, 'save_post' ), 20 );
		}
	}

	/**
	 * Fasene, nøkkel => etikett, i rekkefølge.
	 *
	 * Fargen på pillen settes i bvp-form.css med klassen bvp-fase--{nøkkel}.
	 * Nye faser uten egen farge får en nøytral grå pille.
	 *
	 * @return array
	 */
	public static function faser() {
		$standard = array(
			'ide'       => 'Idé',
			'avklaring' => 'Under avklaring',
			'soknad'    => 'Søknad sendt',
			'pagar'     => 'Pågår',
			'pa_vent'   => 'På vent',
			'avsluttet' => 'Avsluttet',
			'avslatt'   => 'Avslått',
		);

		/**
		 * Filtrer fasene for prosjektstatus.
		 *
		 * @param array $faser Nøkkel => etikett. Nøkkelen lagres i bvp_prosjektfase.
		 */
		$faser = apply_filters( 'bvp_prosjektfaser', $standard );
		$ut    = array();

		foreach ( (array) $faser as $nokkel => $etikett ) {
			$nokkel = sanitize_key( (string) $nokkel );

			if ( '' !== $nokkel && is_scalar( $etikett ) && '' !== trim( (string) $etikett ) ) {
				$ut[ $nokkel ] = (string) $etikett;
			}
		}

		return $ut;
	}

	/** Kan innlogget bruker endre prosjektstatus? */
	public static function kan_endre() {
		return current_user_can( self::CAP );
	}

	/**
	 * Gjeldende status for en registrering.
	 *
	 * En lagret fase som ikke lenger finnes i fase-listen (fjernet med
	 * filteret) regnes som ingen fase, men ligger urørt i databasen.
	 *
	 * @param int $post_id
	 * @return array fase, etikett, kommentar, endret (Unix-tid, 0 = aldri)
	 */
	public static function hent( $post_id ) {
		$post_id = (int) $post_id;
		$faser   = self::faser();
		$fase    = (string) get_post_meta( $post_id, self::META_FASE, true );

		if ( ! isset( $faser[ $fase ] ) ) {
			$fase = '';
		}

		return array(
			'fase'      => $fase,
			'etikett'   => '' !== $fase ? $faser[ $fase ] : '',
			'kommentar' => (string) get_post_meta( $post_id, self::META_KOMMENTAR, true ),
			'endret'    => (int) get_post_meta( $post_id, self::META_ENDRET, true ),
		);
	}

	/** Har registreringen en status (fase eller kommentar)? */
	public static function har_status( $status ) {
		return '' !== $status['fase'] || '' !== trim( $status['kommentar'] );
	}

	/**
	 * Felles lagring for frontend og wp-admin.
	 *
	 * Sjekker ikke tilgang - det gjør den som kaller.
	 *
	 * @param int    $post_id
	 * @param string $fase      Rå verdi fra skjemaet. Tom = ingen fase.
	 * @param string $kommentar Rå verdi fra skjemaet (allerede unslashet).
	 * @return bool|WP_Error true = endret, false = ingenting å endre.
	 */
	public static function lagre( $post_id, $fase, $kommentar ) {
		$post_id = (int) $post_id;

		if ( ! $post_id || BVP_Post_Type::POST_TYPE !== get_post_type( $post_id ) ) {
			return new WP_Error( 'bvp_ukjent', 'Fant ikke registreringen.' );
		}

		$fase = sanitize_key( (string) $fase );

		if ( '' !== $fase && ! array_key_exists( $fase, self::faser() ) ) {
			return new WP_Error( 'bvp_ugyldig_fase', 'Ukjent fase.' );
		}

		$kommentar = trim( sanitize_textarea_field( (string) $kommentar ) );

		if ( function_exists( 'mb_substr' ) ) {
			$kommentar = trim( mb_substr( $kommentar, 0, self::MAKS ) );
		} else {
			$kommentar = trim( substr( $kommentar, 0, self::MAKS ) );
		}

		$gammel_fase      = (string) get_post_meta( $post_id, self::META_FASE, true );
		$gammel_kommentar = (string) get_post_meta( $post_id, self::META_KOMMENTAR, true );

		if ( $fase === $gammel_fase && $kommentar === $gammel_kommentar ) {
			return false;
		}

		if ( '' === $fase ) {
			delete_post_meta( $post_id, self::META_FASE );
		} else {
			update_post_meta( $post_id, self::META_FASE, $fase );
		}

		if ( '' === $kommentar ) {
			delete_post_meta( $post_id, self::META_KOMMENTAR );
		} else {
			update_post_meta( $post_id, self::META_KOMMENTAR, $kommentar );
		}

		update_post_meta( $post_id, self::META_ENDRET, time() );

		/**
		 * Prosjektstatusen er endret.
		 *
		 * @param int    $post_id
		 * @param string $fase
		 * @param string $kommentar
		 */
		do_action( 'bvp_prosjektstatus_endret', $post_id, $fase, $kommentar );

		return true;
	}

	/* ---------------------------------------------------------------------
	 * Visning
	 * ------------------------------------------------------------------ */

	/**
	 * Fasen som farget pille.
	 *
	 * @param int|array $status Post-ID eller resultatet fra hent().
	 * @return string HTML, tom når fasen ikke er satt.
	 */
	public static function pille_html( $status ) {
		if ( ! is_array( $status ) ) {
			$status = self::hent( (int) $status );
		}

		if ( '' === $status['fase'] ) {
			return '';
		}

		return sprintf(
			'<span class="bvp-fase bvp-fase--%1$s">%2$s</span>',
			esc_attr( $status['fase'] ),
			esc_html( $status['etikett'] )
		);
	}

	/**
	 * Datoen på formen «7. desember 2026».
	 *
	 * Nettstedet kjører med engelsk språk, så månedsnavnene oversettes her.
	 *
	 * @param int $tid Unix-tid.
	 * @return string
	 */
	public static function dato( $tid ) {
		if ( ! $tid ) {
			return '';
		}

		$tekst = (string) wp_date( 'j. F Y', (int) $tid );

		$maneder = array(
			'January'   => 'januar',
			'February'  => 'februar',
			'March'     => 'mars',
			'April'     => 'april',
			'May'       => 'mai',
			'June'      => 'juni',
			'July'      => 'juli',
			'August'    => 'august',
			'September' => 'september',
			'October'   => 'oktober',
			'November'  => 'november',
			'December'  => 'desember',
		);

		return strtr( $tekst, $maneder );
	}

	/**
	 * Innsending og synlighet, hentet automatisk fra registreringen.
	 *
	 * Kladd/Innsendt følger innleggsstatusen. Synligheten følger
	 * delingsnivået (kladd er alltid «Ikke delt»).
	 *
	 * @param WP_Post $post
	 * @return string HTML
	 */
	public static function automatisk_html( $post ) {
		$innsendt = 'publish' === $post->post_status;
		$merke    = BVP_Access::visibility_badge( (int) $post->ID );
		$nivaer   = BVP_Access::levels();

		// Hele navnet på nivået, ikke kortformen fra listene.
		$etikett = ( 'kladd' !== $merke['nokkel'] && isset( $nivaer[ $merke['nokkel'] ]['label'] ) )
			? $nivaer[ $merke['nokkel'] ]['label']
			: $merke['etikett'];

		return sprintf(
			'<span class="bvp-status bvp-status--%1$s">%2$s</span> <span class="bvp-synlig bvp-synlig--%3$s" title="%4$s">%5$s</span>',
			esc_attr( $innsendt ? 'innsendt' : 'kladd' ),
			esc_html( BVP_Post_Type::status_label( $post ) ),
			esc_attr( $merke['nokkel'] ),
			esc_attr( $merke['tittel'] ),
			esc_html( $etikett )
		);
	}

	/**
	 * Statusblokka øverst på registreringens side.
	 *
	 * Første linje viser alltid innsending og synlighet (automatisk).
	 * Andre linje viser fasen administrator har satt. Uten fase vises
	 * den ikke for vanlige brukere; administrator ser «Ingen fase satt».
	 *
	 * @param WP_Post $post
	 */
	public static function render_blokk( $post ) {
		$status = self::hent( $post->ID );
		$admin  = self::kan_endre();

		echo '<section class="bvp-prosjektstatus" id="bvp-prosjektstatus" aria-label="Prosjektstatus">';
		echo '<p class="bvp-prosjektstatus__linje"><strong class="bvp-prosjektstatus__ledetekst">Status:</strong> ';
		echo self::automatisk_html( $post ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '</p>';

		if ( ! $admin && ! self::har_status( $status ) ) {
			echo '</section>';
			return;
		}

		echo '<p class="bvp-prosjektstatus__linje"><strong class="bvp-prosjektstatus__ledetekst">Fase:</strong> ';

		if ( self::har_status( $status ) ) {
			echo self::pille_html( $status ); // phpcs:ignore WordPress.Security.EscapeOutput

			if ( '' !== trim( $status['kommentar'] ) ) {
				echo ' <span class="bvp-prosjektstatus__kommentar">' . nl2br( esc_html( $status['kommentar'] ) ) . '</span>';
			}

			if ( $status['endret'] ) {
				echo ' <span class="bvp-prosjektstatus__dato">Oppdatert ' . esc_html( self::dato( $status['endret'] ) ) . '</span>';
			}
		} else {
			echo '<span class="bvp-prosjektstatus__ingen">Ingen fase satt</span>';
		}

		echo '</p>';

		if ( $admin ) {
			self::render_melding();
			self::render_skjema( $post, $status );
		}

		echo '</section>';
	}

	/** «Lagret» o.l. etter lagring fra enkeltsiden. */
	protected static function render_melding() {
		if ( empty( $_GET['bvp_status'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}

		$tekster = array(
			'lagret'  => array( 'success', 'Lagret' ),
			'uendret' => array( 'success', 'Ingen endringer å lagre' ),
			'feil'    => array( 'error', 'Fasen ble ikke lagret: ukjent fase.' ),
		);

		$kode = sanitize_key( wp_unslash( $_GET['bvp_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! isset( $tekster[ $kode ] ) ) {
			return;
		}

		printf(
			'<p class="bvp-prosjektstatus__melding bvp-prosjektstatus__melding--%1$s" role="status">%2$s</p>',
			esc_attr( $tekster[ $kode ][0] ),
			esc_html( $tekster[ $kode ][1] )
		);
	}

	/**
	 * Feltene for fase og kommentar (felles for frontend og metaboksen).
	 *
	 * @param array  $status
	 * @param string $id_prefiks
	 */
	protected static function render_felt( $status, $id_prefiks ) {
		?>
		<p class="bvp-prosjektstatus__felt">
			<label for="<?php echo esc_attr( $id_prefiks ); ?>-fase">Fase</label><br>
			<select id="<?php echo esc_attr( $id_prefiks ); ?>-fase" name="bvp_prosjektfase">
				<option value="" <?php selected( $status['fase'], '' ); ?>>Ingen fase</option>
				<?php foreach ( self::faser() as $nokkel => $etikett ) : ?>
					<option value="<?php echo esc_attr( $nokkel ); ?>" <?php selected( $status['fase'], $nokkel ); ?>><?php echo esc_html( $etikett ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="bvp-prosjektstatus__felt">
			<label for="<?php echo esc_attr( $id_prefiks ); ?>-kommentar">Kommentar (maks <?php echo (int) self::MAKS; ?> tegn)</label><br>
			<textarea id="<?php echo esc_attr( $id_prefiks ); ?>-kommentar" name="bvp_statuskommentar" rows="3" maxlength="<?php echo (int) self::MAKS; ?>"><?php echo esc_textarea( $status['kommentar'] ); ?></textarea>
		</p>
		<?php
	}

	/**
	 * «Endre fase» på enkeltsiden (kun administrator).
	 *
	 * @param WP_Post $post
	 * @param array   $status
	 */
	protected static function render_skjema( $post, $status ) {
		$apen = ! empty( $_GET['bvp_status'] ) && 'feil' === sanitize_key( wp_unslash( $_GET['bvp_status'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<details class="bvp-prosjektstatus__endre"<?php echo $apen ? ' open' : ''; ?>>
			<summary>Endre fase</summary>
			<form class="bvp-prosjektstatus__skjema" method="post" action="<?php echo esc_url( BVP_Form::post_url() ); ?>">
				<?php echo BVP_Form::post_felt(); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<input type="hidden" name="bvp_post_id" value="<?php echo (int) $post->ID; ?>">
				<?php wp_nonce_field( self::NONCE . '_' . (int) $post->ID, 'bvp_prosjektstatus_nonce' ); ?>
				<?php self::render_felt( $status, 'bvp-prosjektstatus' ); ?>
				<p><button type="submit" class="bvp-button">Lagre fase</button></p>
			</form>
		</details>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Lagring fra enkeltsiden
	 * ------------------------------------------------------------------ */

	/** Utlogget: til innlogging. */
	public static function handle_nopriv() {
		$retur = wp_get_referer();
		wp_safe_redirect( wp_login_url( $retur ? $retur : home_url( '/' ) ) );
		exit;
	}

	/** Ta imot «Lagre fase». */
	public static function handle() {
		$post_id = isset( $_POST['bvp_post_id'] ) ? absint( $_POST['bvp_post_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification

		if ( ! self::kan_endre() ) {
			wp_die( 'Bare administrator kan endre prosjektfasen.', 'Ingen tilgang', array( 'response' => 403 ) );
		}

		$nonce = isset( $_POST['bvp_prosjektstatus_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['bvp_prosjektstatus_nonce'] ) ) : '';

		if ( ! $post_id || ! wp_verify_nonce( $nonce, self::NONCE . '_' . $post_id ) ) {
			wp_die( 'Skjemaet var utløpt. Gå tilbake, last siden på nytt og prøv igjen.', 'Utløpt', array( 'response' => 403 ) );
		}

		$fase      = isset( $_POST['bvp_prosjektfase'] ) ? wp_unslash( $_POST['bvp_prosjektfase'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$kommentar = isset( $_POST['bvp_statuskommentar'] ) ? wp_unslash( $_POST['bvp_statuskommentar'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		$resultat = self::lagre( $post_id, $fase, $kommentar );

		if ( is_wp_error( $resultat ) ) {
			$kode = 'feil';
		} else {
			$kode = $resultat ? 'lagret' : 'uendret';
		}

		$retur = wp_get_referer();

		if ( ! $retur ) {
			$retur = BVP_Form::single_url( $post_id );
		}

		$retur = remove_query_arg( array( 'bvp_status', 'bvp_msg' ), $retur );

		wp_safe_redirect( add_query_arg( 'bvp_status', $kode, $retur ) . '#bvp-prosjektstatus' );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * wp-admin
	 * ------------------------------------------------------------------ */

	public static function meta_box() {
		if ( ! self::kan_endre() ) {
			return;
		}

		add_meta_box(
			'bvp-prosjektstatus',
			'Prosjektfase',
			array( __CLASS__, 'render_meta_box' ),
			BVP_Post_Type::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * @param WP_Post $post
	 */
	public static function render_meta_box( $post ) {
		$status = self::hent( $post->ID );

		wp_nonce_field( self::ADMIN_NONCE, 'bvp_prosjektstatus_admin_nonce' );

		echo '<div class="bvp-prosjektstatus bvp-prosjektstatus--admin">';

		if ( '' !== $status['fase'] ) {
			echo '<p>' . self::pille_html( $status ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}

		self::render_felt( $status, 'bvp-prosjektstatus-admin' );

		if ( $status['endret'] ) {
			echo '<p class="description">Oppdatert ' . esc_html( self::dato( $status['endret'] ) ) . '.</p>';
		}

		echo '<p class="description">Vises øverst på prosjektets side. Bare administrator kan endre fasen. Innsending og synlighet vises automatisk ved siden av.</p>';
		echo '</div>';
	}

	/**
	 * Lagre fra metaboksen.
	 *
	 * @param int $post_id
	 */
	public static function save_post( $post_id ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		if ( ! isset( $_POST['bvp_prosjektstatus_admin_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bvp_prosjektstatus_admin_nonce'] ) ), self::ADMIN_NONCE ) ) {
			return;
		}

		if ( ! self::kan_endre() ) {
			return;
		}

		$fase      = isset( $_POST['bvp_prosjektfase'] ) ? wp_unslash( $_POST['bvp_prosjektfase'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$kommentar = isset( $_POST['bvp_statuskommentar'] ) ? wp_unslash( $_POST['bvp_statuskommentar'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput

		self::lagre( $post_id, $fase, $kommentar );
	}

	/**
	 * Skjul nøklene fra «Egendefinerte felt», så statusen bare endres via
	 * lagringsfunksjonen (og tidsstempelet alltid følger med).
	 *
	 * @param bool   $beskyttet
	 * @param string $nokkel
	 * @return bool
	 */
	public static function beskyttet( $beskyttet, $nokkel ) {
		if ( in_array( $nokkel, array( self::META_FASE, self::META_KOMMENTAR, self::META_ENDRET ), true ) ) {
			return true;
		}

		return $beskyttet;
	}

	/**
	 * Tre kolonner til CSV-eksporten.
	 *
	 * @param int $post_id
	 * @return array fase, kommentar, dato
	 */
	public static function csv_verdier( $post_id ) {
		$status = self::hent( $post_id );

		return array(
			$status['etikett'],
			$status['kommentar'],
			$status['endret'] ? wp_date( 'Y-m-d H:i', $status['endret'] ) : '',
		);
	}
}

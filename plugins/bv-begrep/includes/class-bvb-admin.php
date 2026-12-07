<?php
defined( 'ABSPATH' ) || exit;

/**
 * wp-admin: feltbokser, henteknapp, innstillinger, massehenting og kolonner.
 */
class BVB_Admin {

	public static function init() {
		add_action( 'add_meta_boxes', [ __CLASS__, 'boxes' ] );
		add_action( 'save_post', [ __CLASS__, 'save' ], 10, 2 );
		add_action( 'admin_menu', [ __CLASS__, 'menu' ] );
		add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'assets' ] );
		add_action( 'wp_ajax_bvb_hent', [ __CLASS__, 'ajax_hent' ] );
		add_action( 'wp_ajax_bvb_kandidater', [ __CLASS__, 'ajax_kandidater' ] );
		add_action( 'admin_post_bvb_hent_alle', [ __CLASS__, 'hent_alle' ] );
		add_action( 'admin_post_bvb_publiser_trygge', [ __CLASS__, 'publiser_trygge' ] );
		add_filter( 'manage_' . BVB_CPT::BEGREP . '_posts_columns', [ __CLASS__, 'cols' ] );
		add_action( 'manage_' . BVB_CPT::BEGREP . '_posts_custom_column', [ __CLASS__, 'col' ], 10, 2 );
		add_filter( 'manage_' . BVB_CPT::KILDE . '_posts_columns', [ __CLASS__, 'kcols' ] );
		add_action( 'manage_' . BVB_CPT::KILDE . '_posts_custom_column', [ __CLASS__, 'kcol' ], 10, 2 );
	}

	/* ---------- Feltbokser ---------- */

	public static function boxes() {
		add_meta_box( 'bvb_begrep', 'Begrep og forklaring', [ __CLASS__, 'box_begrep' ], BVB_CPT::BEGREP, 'normal', 'high' );
		add_meta_box( 'bvb_kilde', 'Om kilden', [ __CLASS__, 'box_kilde' ], BVB_CPT::KILDE, 'normal', 'high' );
		foreach ( bvb_settings()['post_types'] as $pt ) {
			if ( BVB_CPT::BEGREP !== $pt ) {
				add_meta_box( 'bvb_av', 'BV-begrep', [ __CLASS__, 'box_av' ], $pt, 'side', 'low' );
			}
		}
	}

	private static function felt( $id, $label, $val, $type = 'text', $hjelp = '' ) {
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( 'textarea' === $type ) {
			echo '<textarea class="large-text" rows="3" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '">' . esc_textarea( $val ) . '</textarea>';
		} else {
			echo '<input type="' . esc_attr( $type ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( $val ) . '">';
		}
		if ( $hjelp ) {
			echo '<p class="description">' . esc_html( $hjelp ) . '</p>';
		}
		echo '</td></tr>';
	}

	private static function kildevalg( $id, $valgt, $tom ) {
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '"><option value="0">' . esc_html( $tom ) . '</option>';
		foreach ( BVB_Sources::all() as $k ) {
			echo '<option data-metode="' . esc_attr( $k['metode'] ) . '" value="' . (int) $k['id'] . '"' . selected( (int) $valgt, (int) $k['id'], false ) . '>' . esc_html( $k['navn'] . ( 'manuell' === $k['metode'] ? '' : ' (auto)' ) ) . '</option>';
		}
		echo '</select>';
	}

	public static function box_begrep( $post ) {
		wp_nonce_field( 'bvb_lagre', 'bvb_nonce' );
		$m = function ( $k ) use ( $post ) {
			return (string) get_post_meta( $post->ID, $k, true );
		};
		echo '<table class="form-table" role="presentation">';
		self::felt( 'bvb_fullt_navn', 'Fullt navn', $m( 'bvb_fullt_navn' ), 'text', 'F.eks. «Industry Foundation Classes» for IFC.' );
		self::felt( 'bvb_varianter', 'Andre skrivemåter', $m( 'bvb_varianter' ), 'text', 'Kommaseparert. Lenkes også, f.eks. «IFC-fil, IFC4».' );
		self::felt( 'bvb_oppslag', 'Søkeord for henting', $m( 'bvb_oppslag' ), 'text', 'Valgfritt. Brukes i stedet for fullt navn når forklaring hentes.' );

		echo '<tr><th scope="row">Hent forklaring</th><td>';
		self::kildevalg( 'bvb-hent-kilde', 0, 'Alle automatiske kilder etter prioritet' );
		echo ' <button type="button" class="button" id="bvb-hent">Hent forklaring</button> <span id="bvb-hent-status" class="description"></span><div id="bvb-kandidater"></div>';
		echo '<p class="description">Fyller feltene under. Velger du bSDD eller Felles datakatalog, får du en liste med treff å velge mellom. Tips: bSDD er mest på engelsk – skriv f.eks. «fire door» i «Søkeord for henting». Kontroller treffet før du lagrer.</p></td></tr>';

		$forslag = json_decode( (string) get_post_meta( $post->ID, 'bvb_forslag', true ), true );
		if ( is_array( $forslag ) && ! empty( $forslag['tittel'] ) ) {
			echo '<tr><th scope="row">Forkastet treff</th><td><p class="description">Automatisk henting fant «' . esc_html( $forslag['tittel'] ) . '» (' . esc_html( $forslag['kilde'] ?? '' ) . '). Treffet ble ikke brukt fordi tittelen ikke stemmer med begrepet: «' . esc_html( $forslag['tekst'] ?? '' ) . '»</p></td></tr>';
		}
		self::felt( 'bvb_kort', 'Kort forklaring', $m( 'bvb_kort' ), 'textarea', 'Vises i hjelpeboblen og i begrepslisten. 1–2 setninger.' );
		echo '<tr><th scope="row"><label for="bvb_kilde_id">Kilde</label></th><td>';
		self::kildevalg( 'bvb_kilde_id', $m( 'bvb_kilde_id' ), '— Ingen / egen tekst —' );
		echo '</td></tr>';
		self::felt( 'bvb_kilde_url', 'Lenke til kildeartikkel', $m( 'bvb_kilde_url' ), 'url' );
		self::felt( 'bvb_kilde_tittel', 'Tittel i kilden', $m( 'bvb_kilde_tittel' ) );
		self::felt( 'bvb_lisens', 'Lisens', $m( 'bvb_lisens' ), 'text', 'Wikipedia: CC BY-SA 4.0. Kilden vises alltid på begrepssiden.' );
		self::felt( 'bvb_hentet', 'Hentet dato', $m( 'bvb_hentet' ), 'date' );

		echo '<tr><th scope="row">Lenking</th><td>';
		echo '<label><input type="checkbox" name="bvb_autolenke" value="1"' . checked( '0' !== $m( 'bvb_autolenke' ), true, false ) . '> Lenk automatisk i innhold</label><br>';
		echo '<label><input type="checkbox" name="bvb_skill_store" value="1"' . checked( '0' !== $m( 'bvb_skill_store' ), true, false ) . '> Skill mellom store og små bokstaver (anbefalt for forkortelser)</label>';
		echo '</td></tr></table>';
	}

	public static function box_kilde( $post ) {
		wp_nonce_field( 'bvb_lagre', 'bvb_nonce' );
		$m = function ( $k ) use ( $post ) {
			return (string) get_post_meta( $post->ID, $k, true );
		};
		echo '<table class="form-table" role="presentation">';
		self::felt( 'bvb_url', 'Nettadresse', $m( 'bvb_url' ), 'url' );
		self::felt( 'bvb_omraade', 'Fagområde', $m( 'bvb_omraade' ), 'text', 'F.eks. openBIM, Standarder, Regelverk.' );
		echo '<tr><th scope="row">Type</th><td><select name="bvb_type">';
		foreach ( [ 'primær', 'sekundær' ] as $v ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $m( 'bvb_type' ) ?: 'sekundær', $v, false ) . '>' . esc_html( ucfirst( $v ) ) . '</option>';
		}
		echo '</select></td></tr><tr><th scope="row">Henting</th><td><select name="bvb_metode">';
		foreach ( [ 'manuell' => 'Manuell (lenk til kilden)', 'wikipedia' => 'Automatisk – Wikipedia', 'snl' => 'Automatisk – Store norske leksikon', 'bsdd' => 'Automatisk – bSDD (buildingSMART Data Dictionary)', 'datakatalog' => 'Automatisk – Felles datakatalog (data.norge.no)' ] as $v => $l ) {
			echo '<option value="' . esc_attr( $v ) . '"' . selected( $m( 'bvb_metode' ) ?: 'manuell', $v, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		self::felt( 'bvb_wiki_lang', 'Wikipedia-språk', $m( 'bvb_wiki_lang' ), 'text', 'no, nn eller en. Bare for Wikipedia.' );
		self::felt( 'bvb_prioritet', 'Prioritet', $m( 'bvb_prioritet' ), 'number', 'Lavest tall prøves først ved automatisk henting.' );
		self::felt( 'bvb_lisens', 'Lisens / bruksvilkår', $m( 'bvb_lisens' ) );
		echo '</table><p class="description">Bruk beskrivelsesfeltet over til en kort omtale av kilden.</p>';
	}

	public static function box_av( $post ) {
		wp_nonce_field( 'bvb_lagre', 'bvb_nonce' );
		echo '<label><input type="checkbox" name="bvb_av" value="1"' . checked( (bool) get_post_meta( $post->ID, '_bvb_av', true ), true, false ) . '> Ikke lag begrepslenker her</label>';
	}

	public static function save( $post_id, $post ) {
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! isset( $_POST['bvb_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bvb_nonce'] ) ), 'bvb_lagre' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$p = function ( $k ) {
			return isset( $_POST[ $k ] ) ? wp_unslash( $_POST[ $k ] ) : ''; // phpcs:ignore
		};

		if ( BVB_CPT::BEGREP === $post->post_type ) {
			foreach ( [ 'bvb_fullt_navn', 'bvb_varianter', 'bvb_oppslag', 'bvb_kilde_tittel', 'bvb_lisens', 'bvb_hentet' ] as $k ) {
				update_post_meta( $post_id, $k, sanitize_text_field( $p( $k ) ) );
			}
			update_post_meta( $post_id, 'bvb_kort', sanitize_textarea_field( $p( 'bvb_kort' ) ) );
			update_post_meta( $post_id, 'bvb_kilde_url', esc_url_raw( $p( 'bvb_kilde_url' ) ) );
			update_post_meta( $post_id, 'bvb_kilde_id', absint( $p( 'bvb_kilde_id' ) ) );
			update_post_meta( $post_id, 'bvb_autolenke', $p( 'bvb_autolenke' ) ? '1' : '0' );
			update_post_meta( $post_id, 'bvb_skill_store', $p( 'bvb_skill_store' ) ? '1' : '0' );
			if ( $p( 'bvb_kort' ) ) {
				delete_post_meta( $post_id, 'bvb_hent_feil' );
			}
			BVB_Linker::flush();
		} elseif ( BVB_CPT::KILDE === $post->post_type ) {
			update_post_meta( $post_id, 'bvb_url', esc_url_raw( $p( 'bvb_url' ) ) );
			foreach ( [ 'bvb_omraade', 'bvb_lisens' ] as $k ) {
				update_post_meta( $post_id, $k, sanitize_text_field( $p( $k ) ) );
			}
			update_post_meta( $post_id, 'bvb_type', in_array( $p( 'bvb_type' ), [ 'primær', 'sekundær' ], true ) ? $p( 'bvb_type' ) : 'sekundær' );
			update_post_meta( $post_id, 'bvb_metode', in_array( $p( 'bvb_metode' ), [ 'manuell', 'wikipedia', 'snl', 'bsdd', 'datakatalog' ], true ) ? $p( 'bvb_metode' ) : 'manuell' );
			update_post_meta( $post_id, 'bvb_wiki_lang', sanitize_key( $p( 'bvb_wiki_lang' ) ) );
			update_post_meta( $post_id, 'bvb_prioritet', (int) $p( 'bvb_prioritet' ) );
		} elseif ( $p( 'bvb_av' ) ) {
			update_post_meta( $post_id, '_bvb_av', '1' );
		} else {
			delete_post_meta( $post_id, '_bvb_av' );
		}
	}

	/* ---------- Henting ---------- */

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( ! $screen || BVB_CPT::BEGREP !== $screen->post_type || ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}
		wp_enqueue_script( 'bvb-admin', BVB_URL . 'assets/js/bvb-admin.js', [ 'jquery' ], BVB_VERSION, true );
		wp_add_inline_style( 'common', '.bvb-kand{margin:.5em 0;max-width:760px}.bvb-kand li{border:1px solid #dcdcde;border-radius:6px;padding:.6em .8em;background:#fff}.bvb-kand p{margin:.3em 0 .5em}.bvb-kand-meta{color:#646970;font-size:12px}' );
		wp_localize_script( 'bvb-admin', 'BVB', [ 'nonce' => wp_create_nonce( 'bvb_hent' ), 'post_id' => get_the_ID() ] );
	}

	public static function ajax_hent() {
		check_ajax_referer( 'bvb_hent', 'nonce' );
		$pid = absint( $_POST['post_id'] ?? 0 );
		if ( ! current_user_can( 'edit_post', $pid ) ) {
			wp_send_json_error( 'Ingen tilgang.' );
		}
		$q   = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
		$res = BVB_Fetcher::fetch( $q, absint( $_POST['kilde'] ?? 0 ) );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( $res->get_error_message() );
		}
		$res['hentet'] = current_time( 'Y-m-d' );
		wp_send_json_success( $res );
	}

	/** bSDD: liste med treff som redaktøren velger mellom. */
	public static function ajax_kandidater() {
		check_ajax_referer( 'bvb_hent', 'nonce' );
		$pid = absint( $_POST['post_id'] ?? 0 );
		if ( ! current_user_can( 'edit_post', $pid ) ) {
			wp_send_json_error( 'Ingen tilgang.' );
		}
		$kid = absint( $_POST['kilde'] ?? 0 );
		$k   = BVB_Sources::get( $kid );
		$q   = sanitize_text_field( wp_unslash( $_POST['q'] ?? '' ) );
		$fdk = 'datakatalog' === ( $k['metode'] ?? '' );
		$ut  = $fdk ? BVB_Fetcher::datakatalog_kandidater( $q, 10 ) : BVB_Fetcher::bsdd_kandidater( $q, 10 );
		if ( ! $ut ) {
			wp_send_json_error( $fdk
				? 'Ingen treff på data.norge.no for «' . $q . '». Prøv et annet ord, eller vent ett minutt (maks 10 søk i minuttet).'
				: 'Ingen treff i bSDD for «' . $q . '». Prøv engelsk søkeord, f.eks. «fire door».' );
		}
		foreach ( $ut as &$x ) {
			$x['kilde_id'] = $kid;
			$x['kilde']    = $k['navn'] ?? 'bSDD';
			$x['hentet']   = current_time( 'Y-m-d' );
		}
		unset( $x );
		wp_send_json_success( $ut );
	}

	/** Massehenting: 15 begrep per klikk for å unngå tidsavbrudd. */
	public static function hent_alle() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( 'Ingen tilgang.' );
		}
		check_admin_referer( 'bvb_hent_alle' );
		$ids = get_posts( [
			'post_type'   => BVB_CPT::BEGREP,
			'post_status' => [ 'publish', 'draft', 'pending' ],
			'numberposts' => 15,
			'fields'      => 'ids',
			'meta_query'  => [
				'relation' => 'AND',
				[
					'relation' => 'OR',
					[ 'key' => 'bvb_kort', 'compare' => 'NOT EXISTS' ],
					[ 'key' => 'bvb_kort', 'value' => '' ],
				],
				[ 'key' => 'bvb_hent_feil', 'compare' => 'NOT EXISTS' ],
			],
		] );
		$ok   = 0;
		$feil = 0;
		$pub  = 0;
		foreach ( $ids as $id ) {
			$r = BVB_Fetcher::apply( $id );
			if ( is_wp_error( $r ) ) {
				$feil++;
			} else {
				$ok++;
				$pub += ( is_array( $r ) && ! empty( $r['publisert'] ) ) ? 1 : 0;
			}
		}
		wp_safe_redirect( add_query_arg( [ 'bvb_ok' => $ok, 'bvb_feil' => $feil, 'bvb_pub' => $pub ], admin_url( 'edit.php?post_type=' . BVB_CPT::BEGREP . '&page=bvb-innstillinger' ) ) );
		exit;
	}

	public static function publiser_trygge() {
		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( 'Ingen tilgang.' );
		}
		check_admin_referer( 'bvb_publiser_trygge' );
		$n = BVB_Fetcher::publiser_trygge();
		wp_safe_redirect( add_query_arg( [ 'bvb_pub' => $n, 'bvb_bare_pub' => 1 ], admin_url( 'edit.php?post_type=' . BVB_CPT::BEGREP . '&page=bvb-innstillinger' ) ) );
		exit;
	}

	/* ---------- Innstillinger ---------- */

	public static function menu() {
		add_submenu_page( 'edit.php?post_type=' . BVB_CPT::BEGREP, 'Innstillinger for BV-begrep', 'Innstillinger', 'manage_options', 'bvb-innstillinger', [ __CLASS__, 'page' ] );
	}

	public static function register_settings() {
		register_setting( 'bvb', 'bvb_settings', [ 'sanitize_callback' => [ __CLASS__, 'sanitize' ] ] );
	}

	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : [];
		return [
			'post_types' => array_values( array_filter( array_map( 'sanitize_key', (array) ( $in['post_types'] ?? [] ) ), 'post_type_exists' ) ),
			'forste'     => empty( $in['forste'] ) ? 0 : 1,
			'maks'       => absint( $in['maks'] ?? 0 ),
			'tooltip'    => empty( $in['tooltip'] ) ? 0 : 1,
			'css'        => empty( $in['css'] ) ? 0 : 1,
			'hele_siden' => empty( $in['hele_siden'] ) ? 0 : 1,
			'auto_publiser' => in_array( $in['auto_publiser'] ?? '', [ 'av', 'trygg' ], true ) ? $in['auto_publiser'] : 'trygg',
			'unntak'     => array_values( array_filter( array_map( 'sanitize_text_field', is_array( $in['unntak'] ?? '' ) ? $in['unntak'] : explode( "\n", (string) ( $in['unntak'] ?? '' ) ) ), function ( $u ) {
				return '' !== trim( $u ) && 'Array' !== trim( $u );
			} ) ),
			'forslag'    => is_email( trim( (string) ( $in['forslag'] ?? '' ) ) ) ? sanitize_email( $in['forslag'] ) : esc_url_raw( trim( (string) ( $in['forslag'] ?? '' ) ) ),
		];
	}

	public static function page() {
		$s     = bvb_settings();
		$teller = wp_count_posts( BVB_CPT::BEGREP );
		echo '<div class="wrap"><h1>BV-begrep – innstillinger</h1>';
		if ( isset( $_GET['bvb_bare_pub'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>Publiserte ' . absint( $_GET['bvb_pub'] ?? 0 ) . ' begrep med trygge treff.</p></div>'; // phpcs:ignore
		} elseif ( isset( $_GET['bvb_ok'] ) ) { // phpcs:ignore
			echo '<div class="notice notice-success"><p>Hentet ' . absint( $_GET['bvb_ok'] ) . ' forklaringer, og ' . absint( $_GET['bvb_pub'] ?? 0 ) . ' av dem ble publisert automatisk. ' . absint( $_GET['bvb_feil'] ?? 0 ) . ' ga ingen treff. Resten ligger som kladd til du har lest dem over.</p></div>'; // phpcs:ignore
		}
		$rapport = get_option( 'bvb_rens_rapport' );
		if ( is_array( $rapport ) && $rapport ) {
			echo '<div class="notice notice-warning"><p><strong>Fjernet feil forklaringer</strong> der kilden handlet om noe annet (f.eks. et foretak): ' . esc_html( implode( ', ', $rapport ) ) . '. Disse viser nå fullt navn, eller BIM Verdis egen tekst der vi har den.</p></div>';
		}
		echo '<p>Publiserte begrep: <strong>' . (int) $teller->publish . '</strong>. Kladder: <strong>' . (int) $teller->draft . '</strong>. Bare publiserte begrep lenkes.</p>';

		echo '<form method="post" action="options.php">';
		settings_fields( 'bvb' );
		echo '<table class="form-table" role="presentation"><tr><th scope="row">Lenk begrep i</th><td>';
		$typer = get_post_types( [ 'public' => true ], 'objects' ) + get_post_types( [ 'publicly_queryable' => true ], 'objects' );
		foreach ( $typer as $pt ) {
			if ( 'attachment' === $pt->name ) {
				continue;
			}
			echo '<label style="display:block"><input type="checkbox" name="bvb_settings[post_types][]" value="' . esc_attr( $pt->name ) . '"' . checked( in_array( $pt->name, $s['post_types'], true ), true, false ) . '> ' . esc_html( $pt->labels->name ) . ' <code>' . esc_html( $pt->name ) . '</code></label>';
		}
		echo '</td></tr><tr><th scope="row">Regler</th><td>';
		echo '<label><input type="checkbox" name="bvb_settings[forste]" value="1"' . checked( $s['forste'], 1, false ) . '> Bare første forekomst av hvert begrep per side (av = alle forekomster lenkes)</label><br>';
		echo '<label>Maks lenker per side: <input type="number" min="0" class="small-text" name="bvb_settings[maks]" value="' . (int) $s['maks'] . '"></label> <span class="description">0 = ubegrenset</span><br>';
		echo '<label><input type="checkbox" name="bvb_settings[tooltip]" value="1"' . checked( $s['tooltip'], 1, false ) . '> Vis kort forklaring i hjelpeboble</label><br>';
		echo '<label><input type="checkbox" name="bvb_settings[css]" value="1"' . checked( $s['css'], 1, false ) . '> Last pluginens stilark</label><br>';
		echo '<label><input type="checkbox" name="bvb_settings[hele_siden]" value="1"' . checked( $s['hele_siden'], 1, false ) . '> Lenk i hele hovedinnholdet på siden (anbefalt – fanger også felt og maler som ikke bruker the_content)</label>';
		echo '</td></tr><tr><th scope="row">Publiser automatisk</th><td>';
		echo '<label style="display:block"><input type="radio" name="bvb_settings[auto_publiser]" value="trygg"' . checked( $s['auto_publiser'], 'trygg', false ) . '> Bare trygge treff – utkast fra BIM Verdi, og treff der kildens tittel er lik begrepet, det fulle navnet eller søkeordet</label>';
		echo '<label style="display:block"><input type="radio" name="bvb_settings[auto_publiser]" value="av"' . checked( $s['auto_publiser'], 'av', false ) . '> Av – alt blir liggende som kladd</label>';
		echo '<p class="description">Gjelder massehenting. Henter du for ett og ett begrep, bestemmer du selv når du lagrer.</p>';
		echo '</td></tr><tr><th scope="row"><label for="bvb-unntak">Aldri lenk</label></th><td><textarea id="bvb-unntak" class="large-text" rows="4" name="bvb_settings[unntak]">' . esc_textarea( implode( "\n", $s['unntak'] ) ) . '</textarea><p class="description">Én frase per linje. Hindrer f.eks. at «BIM» i «BIM Verdi» lenkes.</p></td></tr>';
		echo '<tr><th scope="row"><label for="bvb-forslag">Forslag sendes til</label></th><td><input id="bvb-forslag" class="regular-text" name="bvb_settings[forslag]" value="' . esc_attr( $s['forslag'] ) . '" placeholder="post@bimverdi.no eller https://…"><p class="description">E-post eller lenke til skjema. Viser knappene «Foreslå forbedring» og «Foreslå nytt begrep». Tom = skjult.</p></td></tr></table>';
		submit_button( 'Lagre innstillinger' );
		echo '</form><hr><h2>Hent forklaringer</h2><p>Henter for inntil 15 begrep uten forklaring, fra kildene med automatisk henting i prioritert rekkefølge. Begrepene publiseres ikke automatisk.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bvb_hent_alle">';
		wp_nonce_field( 'bvb_hent_alle' );
		submit_button( 'Hent forklaringer nå', 'secondary' );
		echo '</form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="bvb_publiser_trygge">';
		wp_nonce_field( 'bvb_publiser_trygge' );
		submit_button( 'Publiser trygge treff nå', 'secondary', 'submit', false );
		echo ' <span class="description">Går gjennom kladdene som allerede har forklaring.</span></form><hr><h2>Kortkoder</h2><p><code>[bv_begrepsliste]</code> – alle begrep A–Å med søk. Valgfritt: <code>kategori="openbim"</code>, <code>sok="nei"</code>.<br><code>[bv_begrepskilder]</code> – kildeoversikten.</p></div>';
	}

	/* ---------- Kolonner ---------- */

	public static function cols( $c ) {
		$ny = [];
		foreach ( $c as $k => $v ) {
			$ny[ $k ] = $v;
			if ( 'title' === $k ) {
				$ny['bvb_full']  = 'Fullt navn';
				$ny['bvb_kilde'] = 'Kilde';
				$ny['bvb_kort']  = 'Forklaring';
			}
		}
		return $ny;
	}

	public static function col( $col, $id ) {
		if ( 'bvb_full' === $col ) {
			echo esc_html( get_post_meta( $id, 'bvb_fullt_navn', true ) );
		} elseif ( 'bvb_kilde' === $col ) {
			$k = BVB_Sources::get( (int) get_post_meta( $id, 'bvb_kilde_id', true ) );
			echo $k ? esc_html( $k['navn'] ) : '—';
		} elseif ( 'bvb_kort' === $col ) {
			$feil = (string) get_post_meta( $id, 'bvb_hent_feil', true );
			echo get_post_meta( $id, 'bvb_kort', true ) ? '✓' : ( 'usikker' === $feil ? 'Usikkert treff' : ( $feil ? 'Ingen treff' : '—' ) );
		}
	}

	public static function kcols( $c ) {
		return array_merge( $c, [ 'bvb_omraade' => 'Område', 'bvb_metode' => 'Henting', 'bvb_prio' => 'Prioritet' ] );
	}

	public static function kcol( $col, $id ) {
		$map = [ 'bvb_omraade' => 'bvb_omraade', 'bvb_metode' => 'bvb_metode', 'bvb_prio' => 'bvb_prioritet' ];
		if ( isset( $map[ $col ] ) ) {
			echo esc_html( get_post_meta( $id, $map[ $col ], true ) );
		}
	}
}

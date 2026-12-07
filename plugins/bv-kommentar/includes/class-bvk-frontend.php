<?php
defined( 'ABSPATH' ) || exit;

/**
 * - Brukere med tilgang (innlogget + koblet til foretak): full kommentering.
 * - Alle andre: ser hvor det er kommentert og hvor mange kommentarer, men ikke
 *   innholdet, og får beskjed om å logge inn / koble seg til et foretak.
 *   Sider uten åpne kommentarer laster ingenting ekstra.
 */
class BVK_Frontend {

	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue() {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = (int) get_queried_object_id();
		if ( ! BVK_Perm::enabled_for_post( $post_id ) ) {
			return;
		}

		if ( BVK_Perm::can_comment( $post_id ) ) {
			self::assets( self::full_data( $post_id ) );
			return;
		}

		// Uten tilgang: vis at det finnes kommentarer, men ikke innholdet.
		$data = self::teaser_data( $post_id );
		if ( $data ) {
			self::assets( $data );
		}
	}

	private static function assets( array $data ) {
		wp_enqueue_style( 'bv-kommentar', BVK_URL . 'assets/bv-kommentar.css', array(), BVK_VERSION );
		wp_enqueue_script( 'bv-kommentar', BVK_URL . 'assets/bv-kommentar.js', array(), BVK_VERSION, true );
		wp_add_inline_script( 'bv-kommentar', 'window.BVK = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Data for besøkende uten tilgang. Bare den markerte teksten (som allerede står på
	 * siden) og antall kommentarer – aldri kommentarer, navn eller bilder.
	 * Ved synlighet «bare egne» vises ingenting.
	 */
	private static function teaser_data( $post_id ) {
		if ( ! BVK_Settings::get( 'show_teaser' ) || 'all' !== BVK_Settings::get( 'visibility' ) ) {
			return null;
		}
		if ( 'publish' !== get_post_status( $post_id ) || post_password_required( $post_id ) ) {
			return null;
		}
		$markers = array();
		foreach ( BVK_DB::markers_for_post( $post_id ) as $m ) {
			$markers[] = array(
				'id'       => (int) $m->id,
				'quote'    => (string) $m->quote,
				'prefix'   => (string) $m->prefix,
				'suffix'   => (string) $m->suffix,
				'pos_hint' => (int) $m->pos_hint,
				'count'    => (int) $m->cnt,
				'status'   => 'open',
			);
		}
		$reason = BVK_Perm::reason( $post_id );
		// Utloggede får bare visningen når siden har kommentarer (siden bufres for dem).
		// Innloggede uten foretak får den alltid, så de kan starte en kommentar.
		if ( ! $markers && 'company' !== $reason ) {
			return null;
		}
		$permalink = get_permalink( $post_id );
		$resume    = BVK_Return::url( $permalink . '#bvk-resume' ); // innlogging → foretak → tilbake hit
		$data   = array(
			'mode'         => 'teaser',
			'reason'       => $reason,
			'markers'      => $markers,
			'rootSelector' => BVK_Settings::root_selector_for( get_post_type( $post_id ) ),
			'postId'       => $post_id,
			'links'        => array(
				'login'    => wp_login_url( $resume ),
				'register' => BVK_Settings::register_url(),
				'connect'  => $resume,
			),
			'strings'      => array(
				'add'       => 'Kommenter',
				'title'     => 'Kommentarer',
				'toggle'    => 'Vis kommentarer',
				'close'     => 'Lukk',
				'login'     => 'Logg inn',
				'register'  => 'Registrer deg',
				'connect'   => 'Koble til foretak',
				'msgLogin'  => 'Det er lagt inn kommentarer på denne siden. Logg inn og koble kontoen din til et foretak for å se kommentarene og legge inn egne.',
				'msgCompany' => 'Det er lagt inn kommentarer på denne siden. Koble kontoen din til et foretak for å se kommentarene og legge inn egne.',
				'msgCompanyEmpty' => 'Du må koble kontoen din til et foretak for å se og skrive kommentarer. Marker teksten du vil kommentere – du kommer tilbake hit etterpå.',
				'msgAccess' => 'Det er lagt inn kommentarer på denne siden, men kontoen din har ikke tilgang til å se dem.',
				'countOne'  => '1 kommentar',
				'countMany' => '%d kommentarer',
				'placeholder' => 'Skriv kommentaren din …',
				'cancel'      => 'Avbryt',
				'saveLogin'   => 'Logg inn og lagre',
				'saveCompany' => 'Koble til foretak og lagre',
				'draftLogin'  => 'Du må logge inn og være koblet til et foretak for å kommentere. Teksten tas vare på, og du kommer tilbake til avsnittet etterpå.',
				'draftCompany' => 'Du må koble kontoen din til et foretak for å kommentere. Teksten tas vare på, og du kommer tilbake til avsnittet etterpå.',
				'empty'       => 'Ingen kommentarer ennå. Marker tekst på siden for å kommentere.',
			),
		);
		return apply_filters( 'bvk_teaser_data', $data, $post_id );
	}

	private static function full_data( $post_id ) {
		$user = wp_get_current_user();
		$data = array(
			'mode'         => 'full',
			'restUrl'      => esc_url_raw( rest_url( BVK_Rest::NS . '/' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'postId'       => $post_id,
			'userId'       => (int) $user->ID,
			'rootSelector' => BVK_Settings::root_selector_for( get_post_type( $post_id ) ),
			'strings'      => array(
				'add'          => 'Kommenter',
				'title'        => 'Kommentarer',
				'hint'         => 'Marker et ord eller et avsnitt på siden for å legge inn en kommentar.',
				'placeholder'  => 'Skriv en kommentar … Bruk @ for å nevne noen.',
				'replyPh'      => 'Svar … (@ for å nevne noen)',
				'mentionHint'  => 'Skriv navnet på den du vil nevne …',
				'mentionNone'  => 'Fant ingen brukere med det navnet.',
				'save'         => 'Lagre',
				'send'         => 'Send',
				'cancel'       => 'Avbryt',
				'reply'        => 'Svar',
				'resolve'      => 'Merk som løst',
				'reopen'       => 'Gjenåpne',
				'edit'         => 'Rediger',
				'delete'       => 'Slett',
				'edited'       => '(redigert)',
				'confirmDel'   => 'Slette denne kommentaren?',
				'confirmDelT'  => 'Slette hele tråden med alle svar?',
				'showResolved' => 'Vis løste',
				'hideResolved' => 'Skjul løste',
				'orphan'       => 'Teksten finnes ikke lenger på siden (den kan ha blitt endret).',
				'empty'        => 'Ingen kommentarer ennå.',
				'error'        => 'Noe gikk galt:',
				'tooLong'      => 'Markeringen er for lang. Marker maks 2000 tegn.',
				'toggle'       => 'Vis kommentarer',
				'close'        => 'Lukk',
				'needsCompany' => 'ikke koblet til foretak – får beskjed',
				'connected'    => 'Kontoen din er nå koblet til et foretak. Fullfør kommentaren.',
				'connectedT'   => 'Kontoen din er nå koblet til et foretak. Du kan svare i tråden.',
				'draftLost'    => 'Teksten du markerte, finnes ikke lenger på siden. Kommentaren din:',
			),
		);
		return $data;
	}
}

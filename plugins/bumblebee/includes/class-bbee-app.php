<?php
/**
 * Fullskjermside for ByggChat.
 *
 * Registrerer sidemalen «ByggChat – fullskjerm chat». Malen bruker ikke
 * temaets header, footer eller page.php. Den viser bare chatten.
 *
 * @package Bumblebee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BBEE_App
 */
class BBEE_App {

	const TEMPLATE = 'bumblebee-app';

	/**
	 * Koble opp hooks.
	 */
	public static function init() {
		add_filter( 'theme_page_templates', array( __CLASS__, 'add_template' ) );
		add_filter( 'template_include', array( __CLASS__, 'template_include' ), 99 );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_page' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
	}

	/** Send gamle bokmerker til chatten etter at siden har byttet adresse. */
	public static function redirect_old_page() {
		global $wp;
		if ( 'bumblebee' !== trim( $wp->request, '/' ) || ! is_404() ) {
			return;
		}
		$page = get_page_by_path( 'byggchat', OBJECT, array( 'page' ) );
		if ( $page && 'publish' === $page->post_status && self::TEMPLATE === get_page_template_slug( $page ) ) {
			wp_safe_redirect( self::conversation_url( $page ), 301 );
			exit;
		}
	}

	/** Behold valgt samtale i gamle bokmerker og ved innlogging. */
	public static function conversation_url( $page ) {
		$url = get_permalink( $page );
		$id  = filter_input( INPUT_GET, 'samtale', FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		return $id ? add_query_arg( 'samtale', $id, $url ) : $url;
	}

	/**
	 * Gjør malen valgbar under «Sideattributter».
	 *
	 * @param array $templates Maler.
	 * @return array
	 */
	public static function add_template( $templates ) {
		$templates[ self::TEMPLATE ] = __( 'ByggChat – fullskjerm chat', 'bumblebee' );
		return $templates;
	}

	/**
	 * Bruker siden chatmalen?
	 *
	 * @return bool
	 */
	public static function is_app_page() {
		return is_page() && self::TEMPLATE === get_page_template_slug( get_queried_object_id() );
	}

	/**
	 * Bruk pluginens mal i stedet for temaets page.php.
	 *
	 * @param string $template Mal.
	 * @return string
	 */
	public static function template_include( $template ) {
		if ( self::is_app_page() ) {
			return BBEE_PLUGIN_DIR . 'templates/app.php';
		}
		return $template;
	}

	/**
	 * Last inn CSS og JS for chat-siden.
	 */
	public static function enqueue() {
		if ( ! self::is_app_page() ) {
			return;
		}

		$css = BBEE_PLUGIN_DIR . 'assets/css/bumblebee-app.css';
		$js  = BBEE_PLUGIN_DIR . 'assets/js/bumblebee-app.js';

		wp_enqueue_style( 'bbee-app', BBEE_PLUGIN_URL . 'assets/css/bumblebee-app.css', array(), (string) filemtime( $css ) );
		wp_enqueue_script( 'bbee-app', BBEE_PLUGIN_URL . 'assets/js/bumblebee-app.js', array(), (string) filemtime( $js ), true );

		$user = wp_get_current_user();

		wp_localize_script(
			'bbee-app',
			'BBEE_APP',
			array(
				'restUrl'          => esc_url_raw( rest_url( 'bbee/v1/chat' ) ),
				'feedbackUrl'      => esc_url_raw( rest_url( 'bbee/v1/feedback' ) ),
				'conversationsUrl' => esc_url_raw( rest_url( 'bbee/v1/conversations' ) ),
				'nonce'            => wp_create_nonce( 'wp_rest' ),
				'loggedIn'         => is_user_logged_in(),
				'firstName'        => $user && $user->exists() ? (string) $user->first_name : '',
				'homeHost'         => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
				'suggestions'      => array(
					'Kan jeg bruke gamle betongdragere på nytt, og hva krever DiBK?',
					'Hvilke krav stiller FutureBuilt til plast i bygg?',
					'Hvordan regner jeg klimagassutslipp for et bygg i en offentlig anskaffelse?',
					'Hva er forskjellen på IFC og BCF?',
				),
				'i18n'             => array(
					'thinking'         => __( 'Leter i kunnskapskildene', 'bumblebee' ),
					'error'            => __( 'Beklager, noe gikk galt. Prøv igjen om litt.', 'bumblebee' ),
					'sources'          => __( 'Kilder', 'bumblebee' ),
					'resources'        => __( 'Relevante ressurser', 'bumblebee' ),
					'showMore'         => __( 'Vis flere', 'bumblebee' ),
					'showFewer'        => __( 'Vis færre', 'bumblebee' ),
					'copy'             => __( 'Kopier svaret', 'bumblebee' ),
					'copied'           => __( 'Kopiert', 'bumblebee' ),
					'useful'           => __( 'Nyttig svar', 'bumblebee' ),
					'notUseful'        => __( 'Ikke nyttig svar', 'bumblebee' ),
					'thanks'           => __( 'Takk for tilbakemeldingen', 'bumblebee' ),
					'internalHost'     => 'bimverdi.no',
					'loadError'        => __( 'Kunne ikke hente samtalen. Prøv igjen om litt.', 'bumblebee' ),
					'deletedElsewhere' => __( 'Samtalen er slettet, så svaret ble ikke lagret. Neste spørsmål starter en ny samtale.', 'bumblebee' ),
					'deleteConv'       => __( 'Slett samtalen', 'bumblebee' ),
					/* translators: %s: tittelen på samtalen */
					'confirmDelete'    => __( 'Vil du slette samtalen «%s»? Du kan ikke angre.', 'bumblebee' ),
					'showNav'          => __( 'Vis samtalelisten', 'bumblebee' ),
					'hideNav'          => __( 'Skjul samtalelisten', 'bumblebee' ),
					'today'            => __( 'I dag', 'bumblebee' ),
					'yesterday'        => __( 'I går', 'bumblebee' ),
					'week'             => __( 'Siste 7 dager', 'bumblebee' ),
					'month'            => __( 'Siste 30 dager', 'bumblebee' ),
					'older'            => __( 'Eldre', 'bumblebee' ),
				),
			)
		);
	}
}

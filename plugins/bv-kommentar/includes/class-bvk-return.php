<?php
defined( 'ABSPATH' ) || exit;

/**
 * Sender brukeren tilbake til avsnittet etter innlogging og foretakskobling.
 *
 * Lenken /?bvk_connect=1&bvk_return=<adresse> gjør dette:
 *  1. Ikke innlogget → innlogging (redirect_to tilbake hit).
 *  2. Allerede koblet til foretak → rett tilbake til adressen.
 *  3. Ellers → adressen huskes på brukeren, og brukeren sendes til «Koble til foretak».
 *     Når brukeren har koblet seg til et foretak, sendes hen tilbake ved neste
 *     sidevisning (f.eks. /min-side/foretak/?registered=1), med ?bvk_connected=1.
 */
class BVK_Return {

	const META = 'bvk_return';
	const TTL  = 7 * DAY_IN_SECONDS;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 1 );
	}

	/** Lenke som fører brukeren gjennom innlogging/foretakskobling og tilbake til $return. */
	public static function url( $return ) {
		return add_query_arg(
			array(
				'bvk_connect' => 1,
				'bvk_return'  => rawurlencode( $return ),
			),
			home_url( '/' )
		);
	}

	/** Lenke for en bestemt bruker: rett til siden hvis hen har tilgang, ellers via foretakskobling. */
	public static function url_for_user( $user_id, $return ) {
		return BVK_Perm::has_company( $user_id ) ? $return : self::url( $return );
	}

	public static function route() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// 1–3: lenken fra panelet eller e-posten.
		if ( ! empty( $_GET['bvk_connect'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$raw = isset( $_GET['bvk_return'] ) ? esc_url_raw( wp_unslash( $_GET['bvk_return'] ) ) : ''; // phpcs:ignore
			$ret = wp_validate_redirect( $raw, home_url( '/' ) );

			if ( ! is_user_logged_in() ) {
				wp_safe_redirect( wp_login_url( self::url( $ret ) ) );
				exit;
			}
			$uid = get_current_user_id();
			if ( BVK_Perm::has_company( $uid ) ) {
				delete_user_meta( $uid, self::META );
				wp_safe_redirect( $ret );
				exit;
			}
			update_user_meta(
				$uid,
				self::META,
				array(
					'url'  => $ret,
					'time' => time(),
				)
			);
			wp_safe_redirect( add_query_arg( 'bvk_from', 'kommentar', BVK_Settings::connect_url() ) );
			exit;
		}

		// Etter foretakskobling: send tilbake én gang.
		if ( ! is_user_logged_in() || 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? $_SERVER['REQUEST_METHOD'] : 'GET' ) ) { // phpcs:ignore
			return;
		}
		$uid  = get_current_user_id();
		$data = get_user_meta( $uid, self::META, true );
		if ( ! is_array( $data ) || empty( $data['url'] ) ) {
			return;
		}
		if ( time() - (int) $data['time'] > self::TTL ) {
			delete_user_meta( $uid, self::META );
			return;
		}
		if ( ! BVK_Perm::has_company( $uid ) || self::excluded() ) {
			return;
		}
		delete_user_meta( $uid, self::META );
		wp_safe_redirect( add_query_arg( 'bvk_connected', 1, $data['url'] ) );
		exit;
	}

	/** Sider der brukeren ikke skal avbrytes, f.eks. oppgradering til betalende deltaker. */
	private static function excluded() {
		$path     = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : ''; // phpcs:ignore
		$excluded = apply_filters( 'bvk_return_excluded_paths', array( '/min-side/oppgrader', '/logg-inn', '/wp-login.php' ) );
		foreach ( (array) $excluded as $p ) {
			if ( 0 === strpos( $path, $p ) ) {
				return true;
			}
		}
		return false;
	}
}

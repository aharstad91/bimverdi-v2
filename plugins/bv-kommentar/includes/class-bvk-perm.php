<?php
defined( 'ABSPATH' ) || exit;

/**
 * Hvem kan hva.
 *
 * - Kommentere: innlogget, har valgt rettighet (standard «read»), kan lese siden,
 *   og innholdstypen er slått på.
 * - Moderere (løse/slette alle tråder, se alle ved «bare egne»): kan redigere siden,
 *   eller har moderate_comments.
 * - Egen kommentar: kan redigeres og slettes av den som skrev den.
 * - Løse/gjenåpne en tråd: den som startet tråden, eller en moderator.
 */
class BVK_Perm {

	public static function enabled_for_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return false;
		}
		if ( ! in_array( $post->post_type, (array) BVK_Settings::get( 'post_types' ), true ) ) {
			return false;
		}
		if ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post_id ) ) {
			return false;
		}
		return (bool) apply_filters( 'bvk_enabled_for_post', true, $post );
	}

	/**
	 * Er brukeren koblet til et foretak? Bruker bimverdi_user_has_company() fra
	 * BIM Verdi-temaet/mu-plugins når den finnes (gratisforetak teller også).
	 */
	public static function has_company( $user_id ) {
		if ( ! BVK_Settings::get( 'require_company' ) ) {
			return true;
		}
		$ok = function_exists( 'bimverdi_user_has_company' )
			? (bool) bimverdi_user_has_company( (int) $user_id )
			: (bool) get_user_meta( (int) $user_id, 'bimverdi_company_id', true );
		return (bool) apply_filters( 'bvk_user_has_company', $ok, (int) $user_id );
	}

	/**
	 * Hvorfor kan ikke brukeren se kommentarene? '' = kan se dem.
	 * login = ikke innlogget, company = ikke koblet til foretak, access = mangler tilgang.
	 */
	public static function reason( $post_id ) {
		if ( ! is_user_logged_in() ) {
			return 'login';
		}
		if ( self::can_comment( $post_id ) ) {
			return '';
		}
		return self::has_company( get_current_user_id() ) ? 'access' : 'company';
	}

	public static function can_comment( $post_id ) {
		if ( ! is_user_logged_in() || ! $post_id ) {
			return false;
		}
		$cap = BVK_Settings::get( 'capability' );
		$ok  = self::has_company( get_current_user_id() )
			&& current_user_can( $cap ? $cap : 'read' )
			&& current_user_can( 'read_post', $post_id )
			&& self::enabled_for_post( $post_id );
		return (bool) apply_filters( 'bvk_can_comment', $ok, $post_id, get_current_user_id() );
	}

	public static function can_moderate( $post_id ) {
		return current_user_can( 'edit_post', $post_id ) || current_user_can( 'moderate_comments' );
	}

	/**
	 * Ved «bare egne» ser brukeren tråder hen har startet, skrevet i eller er nevnt i.
	 * $involved kan sendes inn for å slippe et ekstra databaseoppslag.
	 */
	public static function can_see_thread( $thread, $involved = null ) {
		if ( 'all' === BVK_Settings::get( 'visibility' ) ) {
			return true;
		}
		$me = get_current_user_id();
		if ( (int) $thread->user_id === $me || self::can_moderate( $thread->post_id ) ) {
			return true;
		}
		if ( null === $involved ) {
			$involved = BVK_DB::involved_users( (int) $thread->id );
		}
		return in_array( $me, array_map( 'intval', (array) $involved ), true );
	}

	/**
	 * Kan en annen bruker nevnes på denne siden? Brukere uten foretak kan nevnes
	 * (innstilling); de får beskjed om å koble seg til et foretak for å svare.
	 */
	public static function user_can_comment( $user_id, $post_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user || ! self::enabled_for_post( $post_id ) ) {
			return false;
		}
		$cap = BVK_Settings::get( 'capability' );
		$ok  = ( BVK_Settings::get( 'mention_no_company' ) || self::has_company( $user->ID ) )
			&& user_can( $user, $cap ? $cap : 'read' ) && user_can( $user, 'read_post', $post_id );
		if ( $ok && 'publish' !== get_post_status( $post_id ) ) {
			$ok = user_can( $user, 'edit_post', $post_id );
		}
		return (bool) apply_filters( 'bvk_user_can_be_mentioned', $ok, $user, $post_id );
	}

	public static function can_edit( $row ) {
		return (int) $row->user_id === get_current_user_id();
	}

	public static function can_delete( $row ) {
		return (int) $row->user_id === get_current_user_id() || self::can_moderate( $row->post_id );
	}

	public static function can_resolve( $thread ) {
		return (int) $thread->user_id === get_current_user_id() || self::can_moderate( $thread->post_id );
	}
}

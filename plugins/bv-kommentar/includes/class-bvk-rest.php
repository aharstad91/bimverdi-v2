<?php
defined( 'ABSPATH' ) || exit;

/**
 * REST: /wp-json/bv-kommentar/v1/
 *
 * GET    posts/{post_id}/threads   – tråder med svar
 * POST   posts/{post_id}/threads   – ny tråd {quote, prefix, suffix, pos_hint, body}
 * POST   threads/{id}/replies      – nytt svar {body}
 * PATCH  comments/{id}             – endre {body} og/eller {status: open|resolved}
 * DELETE comments/{id}             – slett (tråd slettes med svar)
 * GET    posts/{post_id}/users?search= – forslag til @-omtale
 *
 * Ny tråd, svar og endring tar også imot {mentions: [bruker-ID, …]}.
 */
class BVK_Rest {

	const NS        = 'bv-kommentar/v1';
	const MAX_BODY  = 5000;
	const MAX_QUOTE = 2000;
	const MAX_CTX   = 64;

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function routes() {
		register_rest_route(
			self::NS,
			'/posts/(?P<post_id>\d+)/threads',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_threads' ),
					'permission_callback' => array( __CLASS__, 'perm_post' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_thread' ),
					'permission_callback' => array( __CLASS__, 'perm_post' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/posts/(?P<post_id>\d+)/users',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'search_users' ),
				'permission_callback' => array( __CLASS__, 'perm_post' ),
			)
		);
		register_rest_route(
			self::NS,
			'/threads/(?P<id>\d+)/replies',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_reply' ),
				'permission_callback' => array( __CLASS__, 'perm_row' ),
			)
		);
		register_rest_route(
			self::NS,
			'/comments/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'update_comment' ),
					'permission_callback' => array( __CLASS__, 'perm_row' ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_comment' ),
					'permission_callback' => array( __CLASS__, 'perm_row' ),
				),
			)
		);
	}

	/* ---------- Tilgang ---------- */

	public static function perm_post( WP_REST_Request $req ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'bvk_login', 'Du må være innlogget.', array( 'status' => 401 ) );
		}
		if ( ! BVK_Perm::can_comment( (int) $req['post_id'] ) ) {
			$msg = 'company' === BVK_Perm::reason( (int) $req['post_id'] )
				? 'Koble kontoen din til et foretak for å se og skrive kommentarer.'
				: 'Du har ikke tilgang til å kommentere denne siden.';
			return new WP_Error( 'bvk_forbidden', $msg, array( 'status' => 403 ) );
		}
		return true;
	}

	/** Felles for svar/endre/slette: raden må finnes, og brukeren må se tråden. */
	public static function perm_row( WP_REST_Request $req ) {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'bvk_login', 'Du må være innlogget.', array( 'status' => 401 ) );
		}
		$row = BVK_DB::get( (int) $req['id'] );
		if ( ! $row || ! BVK_Perm::can_comment( (int) $row->post_id ) ) {
			return new WP_Error( 'bvk_not_found', 'Fant ikke kommentaren.', array( 'status' => 404 ) );
		}
		$thread = $row->parent_id ? BVK_DB::get( (int) $row->parent_id ) : $row;
		if ( ! $thread || ! BVK_Perm::can_see_thread( $thread ) ) {
			return new WP_Error( 'bvk_not_found', 'Fant ikke kommentaren.', array( 'status' => 404 ) );
		}
		return true;
	}

	/* ---------- Endepunkter ---------- */

	public static function list_threads( WP_REST_Request $req ) {
		$post_id = (int) $req['post_id'];
		$rows    = BVK_DB::rows_for_post( $post_id );
		$threads = array();
		$replies = array();
		foreach ( $rows as $r ) {
			if ( 0 === (int) $r->parent_id ) {
				$threads[ (int) $r->id ] = $r;
			} else {
				$replies[ (int) $r->parent_id ][] = $r;
			}
		}
		$out = array();
		foreach ( $threads as $id => $t ) {
			$involved = array_merge( array( (int) $t->user_id ), BVK_DB::mention_ids( $t ) );
			foreach ( isset( $replies[ $id ] ) ? $replies[ $id ] : array() as $r ) {
				$involved[] = (int) $r->user_id;
				$involved   = array_merge( $involved, BVK_DB::mention_ids( $r ) );
			}
			if ( ! BVK_Perm::can_see_thread( $t, $involved ) ) {
				continue;
			}
			$out[] = self::format_thread( $t, isset( $replies[ $id ] ) ? $replies[ $id ] : array() );
		}
		return rest_ensure_response(
			array(
				'threads'      => $out,
				'can_moderate' => BVK_Perm::can_moderate( $post_id ),
			)
		);
	}

	public static function create_thread( WP_REST_Request $req ) {
		$limited = self::rate_limit();
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$body  = self::clean_body( $req->get_param( 'body' ) );
		$quote = self::clean_text( $req->get_param( 'quote' ), self::MAX_QUOTE );
		if ( '' === $body ) {
			return new WP_Error( 'bvk_empty', 'Kommentaren er tom.', array( 'status' => 400 ) );
		}
		if ( '' === trim( $quote ) ) {
			return new WP_Error( 'bvk_no_quote', 'Marker teksten du vil kommentere.', array( 'status' => 400 ) );
		}
		$mentions = self::clean_mentions( $req->get_param( 'mentions' ), $body, (int) $req['post_id'] );
		$id       = BVK_DB::insert(
			array(
				'post_id'  => (int) $req['post_id'],
				'mentions' => implode( ',', $mentions ),
				'user_id'  => get_current_user_id(),
				'quote'    => $quote,
				'prefix'   => self::clean_text( $req->get_param( 'prefix' ), self::MAX_CTX ),
				'suffix'   => self::clean_text( $req->get_param( 'suffix' ), self::MAX_CTX ),
				'pos_hint' => max( 0, (int) $req->get_param( 'pos_hint' ) ),
				'body'     => $body,
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'bvk_db', 'Kunne ikke lagre kommentaren.', array( 'status' => 500 ) );
		}
		$notified = BVK_Notify::mentions( $id, $mentions );
		BVK_Notify::new_thread( $id, $notified );
		do_action( 'bvk_thread_created', $id );
		$response = rest_ensure_response( self::format_thread( BVK_DB::get( $id ), array() ) );
		$response->set_status( 201 );
		return $response;
	}

	public static function create_reply( WP_REST_Request $req ) {
		$limited = self::rate_limit();
		if ( is_wp_error( $limited ) ) {
			return $limited;
		}
		$thread = BVK_DB::get( (int) $req['id'] );
		if ( 0 !== (int) $thread->parent_id ) {
			return new WP_Error( 'bvk_not_thread', 'Svar må gis på en tråd.', array( 'status' => 400 ) );
		}
		$body = self::clean_body( $req->get_param( 'body' ) );
		if ( '' === $body ) {
			return new WP_Error( 'bvk_empty', 'Svaret er tomt.', array( 'status' => 400 ) );
		}
		$mentions = self::clean_mentions( $req->get_param( 'mentions' ), $body, (int) $thread->post_id );
		$id       = BVK_DB::insert(
			array(
				'post_id'   => (int) $thread->post_id,
				'mentions'  => implode( ',', $mentions ),
				'parent_id' => (int) $thread->id,
				'user_id'   => get_current_user_id(),
				'body'      => $body,
				'status'    => '',
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'bvk_db', 'Kunne ikke lagre svaret.', array( 'status' => 500 ) );
		}
		// Et nytt svar gjenåpner en løst tråd.
		if ( 'resolved' === $thread->status ) {
			BVK_DB::update( $thread->id, array( 'status' => 'open' ) );
		}
		$notified = BVK_Notify::mentions( $id, $mentions );
		BVK_Notify::new_reply( $id, $notified );
		do_action( 'bvk_reply_created', $id );
		$response = rest_ensure_response( self::format_comment( BVK_DB::get( $id ) ) );
		$response->set_status( 201 );
		return $response;
	}

	public static function update_comment( WP_REST_Request $req ) {
		$row          = BVK_DB::get( (int) $req['id'] );
		$data         = array();
		$new_mentions = array();

		if ( null !== $req->get_param( 'body' ) ) {
			if ( ! BVK_Perm::can_edit( $row ) ) {
				return new WP_Error( 'bvk_forbidden', 'Du kan bare endre dine egne kommentarer.', array( 'status' => 403 ) );
			}
			$body = self::clean_body( $req->get_param( 'body' ) );
			if ( '' === $body ) {
				return new WP_Error( 'bvk_empty', 'Kommentaren er tom.', array( 'status' => 400 ) );
			}
			$data['body'] = $body;
			$mentions     = self::clean_mentions( $req->get_param( 'mentions' ), $body, (int) $row->post_id );
			$new_mentions = array_diff( $mentions, BVK_DB::mention_ids( $row ) );
			$data['mentions'] = implode( ',', $mentions );
		}

		$status = $req->get_param( 'status' );
		if ( null !== $status ) {
			if ( 0 !== (int) $row->parent_id || ! in_array( $status, array( 'open', 'resolved' ), true ) ) {
				return new WP_Error( 'bvk_bad_status', 'Ugyldig status.', array( 'status' => 400 ) );
			}
			if ( ! BVK_Perm::can_resolve( $row ) ) {
				return new WP_Error( 'bvk_forbidden', 'Du kan ikke endre status på denne tråden.', array( 'status' => 403 ) );
			}
			$data['status'] = $status;
		}

		if ( ! $data ) {
			return new WP_Error( 'bvk_nothing', 'Ingenting å endre.', array( 'status' => 400 ) );
		}
		BVK_DB::update( $row->id, $data );
		if ( ! empty( $new_mentions ) ) {
			BVK_Notify::mentions( (int) $row->id, $new_mentions ); // Varsle bare dem som er lagt til nå.
		}
		$row = BVK_DB::get( $row->id );
		return rest_ensure_response( $row->parent_id ? self::format_comment( $row ) : self::format_thread( $row, BVK_DB::replies( $row->id ) ) );
	}

	public static function delete_comment( WP_REST_Request $req ) {
		$row = BVK_DB::get( (int) $req['id'] );
		if ( ! BVK_Perm::can_delete( $row ) ) {
			return new WP_Error( 'bvk_forbidden', 'Du kan ikke slette denne kommentaren.', array( 'status' => 403 ) );
		}
		// Bare moderatorer kan slette en tråd som har svar fra andre.
		if ( 0 === (int) $row->parent_id && ! BVK_Perm::can_moderate( $row->post_id ) ) {
			foreach ( BVK_DB::replies( $row->id ) as $r ) {
				if ( (int) $r->user_id !== get_current_user_id() ) {
					return new WP_Error( 'bvk_has_replies', 'Tråden har svar fra andre. Marker den som løst i stedet.', array( 'status' => 409 ) );
				}
			}
		}
		BVK_DB::delete( $row->id );
		do_action( 'bvk_deleted', (int) $row->id );
		return rest_ensure_response( array( 'deleted' => true, 'id' => (int) $row->id ) );
	}

	/* ---------- Hjelpere ---------- */

	public static function format_comment( $r ) {
		$user = get_userdata( (int) $r->user_id );
		return array(
			'id'         => (int) $r->id,
			'parent_id'  => (int) $r->parent_id,
			'user'       => array(
				'id'     => (int) $r->user_id,
				'name'   => $user ? $user->display_name : 'Slettet bruker',
				'avatar' => get_avatar_url( (int) $r->user_id, array( 'size' => 48 ) ),
			),
			'body'       => $r->body,
			'mentions'   => self::format_mentions( $r ),
			'created'    => mysql_to_rfc3339( $r->created_at ),
			'edited'     => $r->updated_at !== $r->created_at && ( strtotime( $r->updated_at ) - strtotime( $r->created_at ) ) > 60,
			'can_edit'   => BVK_Perm::can_edit( $r ),
			'can_delete' => BVK_Perm::can_delete( $r ),
		);
	}

	public static function format_mentions( $r ) {
		$out = array();
		foreach ( BVK_DB::mention_ids( $r ) as $uid ) {
			$u = get_userdata( $uid );
			if ( $u ) {
				$out[] = array(
					'id'   => (int) $uid,
					'name' => $u->display_name,
				);
			}
		}
		return $out;
	}

	/** Forslag til @-omtale: brukere som selv kan kommentere siden. Bare navn og profilbilde. */
	public static function search_users( WP_REST_Request $req ) {
		$post_id = (int) $req['post_id'];
		$q       = trim( sanitize_text_field( (string) $req->get_param( 'search' ) ) );
		$q       = str_replace( array( '*', '%', '_' ), '', $q );
		if ( mb_strlen( $q ) < 2 ) {
			return rest_ensure_response( array() );
		}
		$cap   = BVK_Settings::get( 'capability' );
		$query = new WP_User_Query(
			array(
				'search'         => '*' . $q . '*',
				'search_columns' => array( 'display_name', 'user_nicename' ),
				'capability'     => $cap ? $cap : 'read',
				'exclude'        => array( get_current_user_id() ),
				'orderby'        => 'display_name',
				'order'          => 'ASC',
				'number'         => 25,
			)
		);
		$out = array();
		foreach ( $query->get_results() as $u ) {
			if ( count( $out ) >= 8 ) {
				break;
			}
			if ( ! BVK_Perm::user_can_comment( $u->ID, $post_id ) ) {
				continue;
			}
			$out[] = array(
				'id'            => (int) $u->ID,
				'name'          => $u->display_name,
				'avatar'        => get_avatar_url( $u->ID, array( 'size' => 48 ) ),
				'needs_company' => ! BVK_Perm::has_company( $u->ID ),
			);
		}
		return rest_ensure_response( apply_filters( 'bvk_mention_candidates', $out, $q, $post_id ) );
	}

	/**
	 * Godtar bare brukere som finnes, kan kommentere siden og faktisk står nevnt
	 * som «@Navn» i teksten. Maks 20 per kommentar. Man nevner ikke seg selv.
	 */
	private static function clean_mentions( $ids, $body, $post_id ) {
		$out = array();
		$ids = array_slice( array_unique( array_map( 'intval', (array) $ids ) ), 0, 20 );
		foreach ( $ids as $uid ) {
			if ( $uid <= 0 || get_current_user_id() === $uid ) {
				continue;
			}
			$u = get_userdata( $uid );
			if ( ! $u || false === mb_stripos( $body, '@' . $u->display_name ) ) {
				continue;
			}
			if ( BVK_Perm::user_can_comment( $uid, $post_id ) ) {
				$out[] = $uid;
			}
		}
		return $out;
	}

	public static function format_thread( $t, array $replies ) {
		$out                = self::format_comment( $t );
		$out['quote']       = (string) $t->quote;
		$out['prefix']      = (string) $t->prefix;
		$out['suffix']      = (string) $t->suffix;
		$out['pos_hint']    = (int) $t->pos_hint;
		$out['status']      = 'resolved' === $t->status ? 'resolved' : 'open';
		$out['can_resolve'] = BVK_Perm::can_resolve( $t );
		$out['replies']     = array_map( array( __CLASS__, 'format_comment' ), $replies );
		return $out;
	}

	private static function clean_body( $v ) {
		$v = is_string( $v ) ? $v : '';
		$v = sanitize_textarea_field( $v );
		return trim( mb_substr( $v, 0, self::MAX_BODY ) );
	}

	/** Sitat og kontekst må beholdes tegn for tegn (også mellomrom), ellers finner vi ikke teksten igjen. */
	private static function clean_text( $v, $max ) {
		$v = is_string( $v ) ? $v : '';
		$v = wp_check_invalid_utf8( $v );
		// Lagres som ren tekst og vises alltid escapet (textContent / esc_html), aldri som HTML.
		return mb_substr( $v, 0, $max );
	}

	/** Maks 30 nye kommentarer per bruker per 5 minutter. */
	private static function rate_limit() {
		$key   = 'bvk_rl_' . get_current_user_id();
		$count = (int) get_transient( $key );
		if ( $count >= (int) apply_filters( 'bvk_rate_limit', 30 ) ) {
			return new WP_Error( 'bvk_rate', 'Du har skrevet mange kommentarer på kort tid. Vent litt og prøv igjen.', array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, 5 * MINUTE_IN_SECONDS );
		return true;
	}
}

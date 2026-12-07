<?php
defined( 'ABSPATH' ) || exit;

/**
 * E-postvarsler.
 * - Ny tråd: forfatteren av siden (hvis det ikke er en selv).
 * - Nytt svar: alle som har skrevet i eller er nevnt i tråden, unntatt den som svarte.
 * - @-omtale: den som er nevnt. Får bare denne e-posten, ikke også den vanlige.
 */
class BVK_Notify {

	/**
	 * Varsler brukere som er nevnt i en kommentar.
	 *
	 * @return int[] ID-ene som fikk e-post (hoppes over i de andre varslene).
	 */
	public static function mentions( $comment_id, array $user_ids ) {
		$c = BVK_DB::get( $comment_id );
		if ( ! $c || ! $user_ids ) {
			return array();
		}
		$t    = $c->parent_id ? BVK_DB::get( (int) $c->parent_id ) : $c;
		$post = $t ? get_post( $t->post_id ) : null;
		if ( ! $post ) {
			return array();
		}
		$title   = wp_strip_all_tags( get_the_title( $post ) );
		$subject = sprintf( '[%s] %s nevnte deg i en kommentar på «%s»', self::site(), self::name( $c->user_id ), $title );
		$sent    = array();
		foreach ( array_unique( array_map( 'intval', $user_ids ) ) as $uid ) {
			$u = get_userdata( $uid );
			if ( ! $u || $uid === (int) $c->user_id || ! is_email( $u->user_email ) ) {
				continue;
			}
			$msg = sprintf(
				"%s nevnte deg i en kommentar på «%s».\n\nMarkert tekst:\n«%s»\n\nKommentar:\n%s\n\n%s",
				self::name( $c->user_id ),
				$title,
				self::short( $t->quote, 300 ),
				$c->body,
				self::open_text( $uid, $post, $t->id )
			);
			$to = apply_filters( 'bvk_notify_recipients', array( $u->user_email ), $t );
			foreach ( (array) $to as $email ) {
				wp_mail( $email, $subject, $msg );
			}
			$sent[] = $uid;
		}
		do_action( 'bvk_mentioned', $comment_id, $sent );
		return $sent;
	}

	public static function new_thread( $thread_id, array $skip = array() ) {
		if ( ! BVK_Settings::get( 'notify_author' ) ) {
			return;
		}
		$t    = BVK_DB::get( $thread_id );
		$post = $t ? get_post( $t->post_id ) : null;
		if ( ! $post || (int) $post->post_author === (int) $t->user_id || in_array( (int) $post->post_author, $skip, true ) ) {
			return;
		}
		$to = get_userdata( (int) $post->post_author );
		if ( ! $to ) {
			return;
		}
		$subject = sprintf( '[%s] Ny kommentar på «%s»', self::site(), wp_strip_all_tags( get_the_title( $post ) ) );
		$msg     = sprintf(
			"%s har kommentert en markering på «%s».\n\nMarkert tekst:\n«%s»\n\nKommentar:\n%s\n\n%s",
			self::name( $t->user_id ),
			wp_strip_all_tags( get_the_title( $post ) ),
			self::short( $t->quote, 300 ),
			$t->body,
			self::open_text( $to->ID, $post, $t->id )
		);
		self::send( array( $to->user_email ), $subject, $msg, $t );
	}

	public static function new_reply( $reply_id, array $skip = array() ) {
		if ( ! BVK_Settings::get( 'notify_thread' ) ) {
			return;
		}
		$r = BVK_DB::get( $reply_id );
		$t = $r ? BVK_DB::get( (int) $r->parent_id ) : null;
		if ( ! $t ) {
			return;
		}
		$post = get_post( $t->post_id );
		if ( ! $post ) {
			return;
		}
		$ids = BVK_DB::involved_users( (int) $t->id ); // Har skrevet i eller er nevnt i tråden.
		$ids = array_diff( array_unique( $ids ), array( (int) $r->user_id ), $skip );

		$subject = sprintf( '[%s] Nytt svar på «%s»', self::site(), wp_strip_all_tags( get_the_title( $post ) ) );
		foreach ( $ids as $uid ) {
			$u = get_userdata( $uid );
			if ( ! $u || ! is_email( $u->user_email ) ) {
				continue;
			}
			$msg = sprintf(
				"%s har svart i en kommentartråd på «%s».\n\nMarkert tekst:\n«%s»\n\nSvar:\n%s\n\n%s",
				self::name( $r->user_id ),
				wp_strip_all_tags( get_the_title( $post ) ),
				self::short( $t->quote, 300 ),
				$r->body,
				self::open_text( $uid, $post, $t->id )
			);
			self::send( array( $u->user_email ), $subject, $msg, $t );
		}
	}

	private static function send( array $emails, $subject, $msg, $thread ) {
		$emails = apply_filters( 'bvk_notify_recipients', $emails, $thread );
		foreach ( array_unique( $emails ) as $email ) {
			wp_mail( $email, $subject, $msg ); // Én e-post per mottaker, så adressene ikke deles.
		}
	}

	private static function site() {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	private static function name( $uid ) {
		$u = get_userdata( (int) $uid );
		return $u ? $u->display_name : 'En bruker';
	}

	/** Avslutning med lenke: rett til tråden, eller via foretakskobling for brukere uten foretak. */
	private static function open_text( $user_id, $post, $thread_id ) {
		$link = self::link( $post, $thread_id );
		if ( BVK_Perm::has_company( $user_id ) ) {
			return "Åpne tråden og svar:\n" . $link . "\n";
		}
		return "For å se kommentarene og svare må kontoen din være koblet til et foretak.\n"
			. "Bruk lenken under. Du logger inn, kobler kontoen til et foretak og kommer så tilbake til avsnittet:\n"
			. BVK_Return::url( $link ) . "\n";
	}

	private static function link( $post, $thread_id ) {
		return get_permalink( $post ) . '#bvk-' . (int) $thread_id;
	}

	private static function short( $s, $n ) {
		$s = (string) $s;
		return mb_strlen( $s ) > $n ? mb_substr( $s, 0, $n ) . '…' : $s;
	}
}

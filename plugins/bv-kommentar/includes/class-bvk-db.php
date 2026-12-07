<?php
defined( 'ABSPATH' ) || exit;

/**
 * Egen tabell, slik at kommentarene aldri blandes med vanlige WP-kommentarer,
 * kommentartellere, RSS eller spamfiltre.
 *
 * En rad med parent_id = 0 er en tråd (har sitat/forankring og status).
 * Rader med parent_id > 0 er svar i tråden.
 */
class BVK_DB {

	const DB_VERSION = '2';

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'bv_kommentar';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t       = self::table();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $t (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  post_id bigint(20) unsigned NOT NULL,
  parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL,
  quote text NULL,
  prefix varchar(255) NOT NULL DEFAULT '',
  suffix varchar(255) NOT NULL DEFAULT '',
  pos_hint int(11) NOT NULL DEFAULT 0,
  body text NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'open',
  mentions varchar(1000) NOT NULL DEFAULT '',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY post_id (post_id),
  KEY parent_id (parent_id)
) $charset;";

		dbDelta( $sql );
		update_option( 'bvk_db_version', self::DB_VERSION, false );
	}

	public static function maybe_upgrade() {
		if ( get_option( 'bvk_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	public static function get( $id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) ); // phpcs:ignore
	}

	/** Alle rader for en side, sortert. */
	public static function rows_for_post( $post_id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE post_id = %d ORDER BY parent_id ASC, created_at ASC, id ASC LIMIT 5000", $post_id ) ); // phpcs:ignore
	}

	public static function replies( $thread_id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE parent_id = %d ORDER BY created_at ASC, id ASC", $thread_id ) ); // phpcs:ignore
	}

	public static function insert( array $data ) {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$data = wp_parse_args(
			$data,
			array(
				'post_id'    => 0,
				'parent_id'  => 0,
				'user_id'    => 0,
				'quote'      => null,
				'prefix'     => '',
				'suffix'     => '',
				'pos_hint'   => 0,
				'body'       => '',
				'status'     => 'open',
				'mentions'   => '',
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$ok = $wpdb->insert( self::table(), $data, array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s' ) );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	public static function update( $id, array $data ) {
		global $wpdb;
		if ( isset( $data['body'] ) ) {
			$data['updated_at'] = current_time( 'mysql', true ); // updated_at = sist redigert tekst.
		}
		return false !== $wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
	}

	/** Sletter en kommentar. Er det en tråd, slettes også svarene. */
	public static function delete( $id ) {
		global $wpdb;
		$t = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE id = %d OR parent_id = %d", $id, $id ) ); // phpcs:ignore
	}

	/** Åpne tråder uten innhold: bare forankring og antall kommentarer (for visning uten tilgang). */
	public static function markers_for_post( $post_id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_results( // phpcs:ignore
			$wpdb->prepare(
				"SELECT r.id, r.quote, r.prefix, r.suffix, r.pos_hint,
				        (SELECT COUNT(*) FROM $t c WHERE c.parent_id = r.id) + 1 AS cnt
				 FROM $t r WHERE r.post_id = %d AND r.parent_id = 0 AND r.status = 'open'
				 ORDER BY r.id ASC LIMIT 500", // phpcs:ignore
				$post_id
			)
		);
	}

	/** Bruker-ID-er som er involvert i en tråd: har skrevet i den eller er nevnt i den. */
	public static function involved_users( $thread_id ) {
		$ids  = array();
		$rows = self::replies( $thread_id );
		$root = self::get( $thread_id );
		if ( $root ) {
			$rows[] = $root;
		}
		foreach ( $rows as $r ) {
			$ids[] = (int) $r->user_id;
			$ids   = array_merge( $ids, self::mention_ids( $r ) );
		}
		return array_values( array_unique( $ids ) );
	}

	public static function mention_ids( $row ) {
		return array_values( array_filter( array_map( 'intval', explode( ',', (string) $row->mentions ) ) ) );
	}

	public static function delete_for_post( $post_id ) {
		global $wpdb;
		$t = self::table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE post_id = %d", $post_id ) ); // phpcs:ignore
	}

	/** Siste tråder på tvers av nettstedet (adminoversikt). */
	public static function latest_threads( $status = '', $limit = 100 ) {
		global $wpdb;
		$t     = self::table();
		$where = 'r.parent_id = 0';
		if ( in_array( $status, array( 'open', 'resolved' ), true ) ) {
			$where .= $wpdb->prepare( ' AND r.status = %s', $status );
		}
		return $wpdb->get_results( // phpcs:ignore
			$wpdb->prepare(
				"SELECT r.*, (SELECT COUNT(*) FROM $t c WHERE c.parent_id = r.id) AS reply_count,
				        (SELECT MAX(c2.created_at) FROM $t c2 WHERE c2.parent_id = r.id) AS last_reply
				 FROM $t r WHERE $where ORDER BY r.created_at DESC LIMIT %d", // phpcs:ignore
				$limit
			)
		);
	}
}

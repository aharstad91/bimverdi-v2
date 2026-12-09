<?php
/**
 * Samtalehistorikk per bruker.
 *
 * Hver innlogget bruker ser sine egne samtaler i sidepanelet i chatten, som i
 * Claude Desktop. En samtale har en tittel (det første spørsmålet) og en liste
 * med runder. En runde er ett spørsmål og svaret på det, i én rad. Da kan to
 * faner som skriver til samme samtale samtidig ikke blande spørsmål og svar.
 *
 * Svaret lagres med kildene, ressursgruppene og standardlenkene brukeren så,
 * så en gammel samtale vises likt når den åpnes igjen.
 *
 * @package Bumblebee
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BBEE_Conversations
 */
class BBEE_Conversations {

	/** Maks antall samtaler per bruker. De eldste slettes først. */
	const MAX_PER_USER = 200;

	/** Maks lengde på tittelen (tegn). */
	const TITLE_MAX = 80;

	/** Antall runder svarmodellen får som historikk: 4 runder = 8 meldinger, samme tak som sanitize_history i BBEE_Rest. */
	const HISTORY_TURNS = 4;

	/**
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'bbee_conversations';
	}

	/**
	 * @return string
	 */
	public static function turns_table() {
		global $wpdb;
		return $wpdb->prefix . 'bbee_conversation_turns';
	}

	/**
	 * Lag eller oppdater tabellene.
	 */
	public static function create_tables() {
		global $wpdb;
		$charset_collate = $wpdb->get_charset_collate();
		$conversations   = self::table();
		$turns           = self::turns_table();

		$sql_conversations = "CREATE TABLE {$conversations} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			title VARCHAR(191) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY user_updated (user_id, updated_at)
		) ENGINE=InnoDB {$charset_collate};";

		$sql_turns = "CREATE TABLE {$turns} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			conversation_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			question LONGTEXT NOT NULL,
			answer LONGTEXT NOT NULL,
			meta LONGTEXT NULL,
			created_at DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id)
		) ENGINE=InnoDB {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_conversations );
		dbDelta( $sql_turns );
	}

	/**
	 * Lag en ny samtale. Tittelen er det første spørsmålet, forkortet.
	 *
	 * @param int    $user_id  Bruker-ID.
	 * @param string $question Det første spørsmålet.
	 * @return int Samtale-ID, eller 0 ved feil.
	 */
	public static function create( $user_id, $question ) {
		global $wpdb;
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return 0;
		}
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->insert(
			self::table(),
			array(
				'user_id'    => $user_id,
				'title'      => self::make_title( $question ),
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%d', '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;
		self::prune( $user_id );
		return $id;
	}

	/**
	 * Hent en samtale hvis den tilhører brukeren.
	 *
	 * @param int $id      Samtale-ID.
	 * @param int $user_id Bruker-ID.
	 * @return array|null
	 */
	public static function get_owned( $id, $user_id ) {
		global $wpdb;
		$id      = (int) $id;
		$user_id = (int) $user_id;
		if ( $id <= 0 || $user_id <= 0 ) {
			return null;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, user_id, title, created_at, updated_at FROM {$table} WHERE id = %d AND user_id = %d", $id, $user_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Samtalene til en bruker, nyeste først.
	 *
	 * @param int $user_id Bruker-ID.
	 * @return array Liste med id, title og updated (Unix-tid).
	 */
	public static function list_for_user( $user_id ) {
		global $wpdb;
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return array();
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, title, updated_at FROM {$table} WHERE user_id = %d ORDER BY updated_at DESC, id DESC LIMIT %d", $user_id, self::MAX_PER_USER ), ARRAY_A );

		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array(
				'id'      => (int) $r['id'],
				'title'   => (string) $r['title'],
				'updated' => self::to_timestamp( $r['updated_at'] ),
			);
		}
		return $out;
	}

	/**
	 * Lagre en runde (spørsmål og svar) og flytt samtalen øverst i listen.
	 *
	 * Raden settes inn bare hvis samtalen finnes og tilhører brukeren. Sjekken og
	 * innsettingen er én SQL-setning, så en samtale som slettes i en annen fane
	 * mens svaret lages, ikke får en løs runde etter seg.
	 *
	 * @param int    $id       Samtale-ID.
	 * @param int    $user_id  Bruker-ID.
	 * @param string $question Spørsmålet.
	 * @param string $answer   Svaret.
	 * @param array  $meta     Tillegg til svaret: sources, log_id, groups, standards.
	 * @return bool Om runden ble lagret.
	 */
	public static function add_turn( $id, $user_id, $question, $answer, $meta = array() ) {
		global $wpdb;
		$id      = (int) $id;
		$user_id = (int) $user_id;
		if ( $id <= 0 || $user_id <= 0 ) {
			return false;
		}
		$now           = current_time( 'mysql', true );
		$turns         = self::turns_table();
		$conversations = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$inserted = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$turns} (conversation_id, question, answer, meta, created_at)
				SELECT id, %s, %s, %s, %s FROM {$conversations} WHERE id = %d AND user_id = %d",
				(string) $question,
				(string) $answer,
				empty( $meta ) ? '' : (string) wp_json_encode( $meta ),
				$now,
				$id,
				$user_id
			)
		);
		if ( 1 !== (int) $inserted ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( $conversations, array( 'updated_at' => $now ), array( 'id' => $id ), array( '%s' ), array( '%d' ) );
		return true;
	}

	/**
	 * Rundene i en samtale, eldste først.
	 *
	 * @param int $id    Samtale-ID.
	 * @param int $limit Bare de siste n rundene. 0 = alle.
	 * @return array Rader med question, answer og meta (array).
	 */
	public static function rows( $id, $limit = 0 ) {
		global $wpdb;
		$table = self::turns_table();
		if ( $limit > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT question, answer, meta FROM {$table} WHERE conversation_id = %d ORDER BY id DESC LIMIT %d", (int) $id, (int) $limit ), ARRAY_A );
			$rows = array_reverse( (array) $rows );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT question, answer, meta FROM {$table} WHERE conversation_id = %d ORDER BY id ASC", (int) $id ), ARRAY_A );
		}

		$out = array();
		foreach ( (array) $rows as $r ) {
			$meta  = $r['meta'] ? json_decode( $r['meta'], true ) : array();
			$out[] = array(
				'question' => (string) $r['question'],
				'answer'   => (string) $r['answer'],
				'meta'     => is_array( $meta ) ? $meta : array(),
			);
		}
		return $out;
	}

	/**
	 * Historikken svarmodellen får: de siste rundene som meldinger med role og content.
	 * BBEE_Rest::sanitize_history renser dem videre.
	 *
	 * @param int $id Samtale-ID.
	 * @return array
	 */
	public static function history( $id ) {
		$out = array();
		foreach ( self::rows( $id, self::HISTORY_TURNS ) as $r ) {
			$out[] = array( 'role' => 'user', 'content' => $r['question'] );
			$out[] = array( 'role' => 'assistant', 'content' => $r['answer'] );
		}
		return $out;
	}

	/**
	 * Rundene i formatet chatten viser dem i.
	 *
	 * @param int $id Samtale-ID.
	 * @return array Liste med kind (user|bot), text og tillegg for svar.
	 */
	public static function turns( $id ) {
		$turns = array();
		foreach ( self::rows( $id ) as $r ) {
			$meta    = $r['meta'];
			$turns[] = array(
				'kind' => 'user',
				'text' => $r['question'],
			);
			$turns[] = array(
				'kind'      => 'bot',
				'text'      => $r['answer'],
				'sources'   => isset( $meta['sources'] ) && is_array( $meta['sources'] ) ? $meta['sources'] : array(),
				'logId'     => isset( $meta['log_id'] ) ? (string) $meta['log_id'] : '',
				'groups'    => isset( $meta['groups'] ) && is_array( $meta['groups'] ) ? $meta['groups'] : array(),
				'standards' => isset( $meta['standards'] ) && is_array( $meta['standards'] ) ? $meta['standards'] : array(),
			);
		}
		return $turns;
	}

	/**
	 * Slett en samtale med rundene, hvis den tilhører brukeren.
	 *
	 * @param int $id      Samtale-ID.
	 * @param int $user_id Bruker-ID.
	 * @return bool
	 */
	public static function delete( $id, $user_id ) {
		if ( ! self::get_owned( $id, $user_id ) ) {
			return false;
		}
		self::delete_ids( array( (int) $id ) );
		return true;
	}

	/**
	 * Slett alle samtalene til en bruker. Kjøres når brukeren slettes i WordPress.
	 *
	 * @param int $user_id Bruker-ID.
	 */
	public static function delete_for_user( $user_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d", (int) $user_id ) );
		self::delete_ids( array_map( 'intval', (array) $ids ) );
	}

	/**
	 * Behold bare de nyeste MAX_PER_USER samtalene til brukeren.
	 *
	 * @param int $user_id Bruker-ID.
	 */
	protected static function prune( $user_id ) {
		global $wpdb;
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE user_id = %d ORDER BY updated_at DESC, id DESC LIMIT 1000 OFFSET %d", (int) $user_id, self::MAX_PER_USER ) );
		self::delete_ids( array_map( 'intval', (array) $ids ) );
	}

	/**
	 * Slett samtaler og rundene deres.
	 *
	 * Samtalen slettes først. En runde som lagres samtidig, finner da ikke samtalen
	 * (se add_turn), eller den er allerede lagret og slettes i neste setning.
	 *
	 * @param int[] $ids Samtale-ID-er.
	 */
	protected static function delete_ids( $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', (array) $ids ) ) );
		if ( empty( $ids ) ) {
			return;
		}
		$in    = implode( ',', $ids );
		$table = self::table();
		$turns = self::turns_table();
		// ID-ene er heltall fra intval, så de kan stå rett i spørringen.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$table} WHERE id IN ({$in})" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DELETE FROM {$turns} WHERE conversation_id IN ({$in})" );
	}

	/**
	 * Tittel fra det første spørsmålet: én linje, maks TITLE_MAX tegn.
	 *
	 * @param string $question Spørsmålet.
	 * @return string
	 */
	public static function make_title( $question ) {
		$title = trim( (string) preg_replace( '/\s+/u', ' ', (string) $question ) );
		$len   = function_exists( 'mb_strlen' ) ? mb_strlen( $title ) : strlen( $title );
		if ( $len > self::TITLE_MAX ) {
			$cut   = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, self::TITLE_MAX - 1 ) : substr( $title, 0, self::TITLE_MAX - 1 );
			$title = rtrim( $cut ) . '…';
		}
		return '' === $title ? __( 'Samtale uten tittel', 'bumblebee' ) : $title;
	}

	/**
	 * Tid i UTC fra databasen som Unix-tid.
	 *
	 * @param string $mysql Tid som «Y-m-d H:i:s» i UTC.
	 * @return int
	 */
	protected static function to_timestamp( $mysql ) {
		$t = strtotime( (string) $mysql . ' UTC' );
		return $t ? (int) $t : 0;
	}
}

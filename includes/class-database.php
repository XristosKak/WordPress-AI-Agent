<?php
/**
 * Database schema για συνομιλίες και μηνύματα ανά user.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Database {

	const VERSION_OPTION = 'inventio_um_ai_chat_db_version';
	const SCHEMA_VERSION   = '1.2.0';

	/**
	 * @return string
	 */
	public static function table_conversations() {
		global $wpdb;
		return $wpdb->prefix . 'inventio_um_ai_conversations';
	}

	/**
	 * @return string
	 */
	public static function table_messages() {
		global $wpdb;
		return $wpdb->prefix . 'inventio_um_ai_messages';
	}

	/**
	 * Έγγραφα βάσης γνώσης (RAG).
	 *
	 * @return string
	 */
	public static function table_kb_documents() {
		global $wpdb;
		return $wpdb->prefix . 'inventio_um_ai_kb_documents';
	}

	/**
	 * Chunks + embeddings για RAG.
	 *
	 * @return string
	 */
	public static function table_kb_chunks() {
		global $wpdb;
		return $wpdb->prefix . 'inventio_um_ai_kb_chunks';
	}

	/**
	 * Δημιουργία/ενημέρωση πινάκων (activation & migrations).
	 */
	public static function install_schema() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$t_conv          = self::table_conversations();
		$t_msg           = self::table_messages();
		$t_kb_doc        = self::table_kb_documents();
		$t_kb_chunk      = self::table_kb_chunks();

		$sql_conv = "CREATE TABLE {$t_conv} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			title varchar(255) NOT NULL DEFAULT '',
			cursor_agent_id varchar(128) NULL DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_id (user_id),
			KEY updated_at (updated_at)
		) {$charset_collate};";

		$sql_msg = "CREATE TABLE {$t_msg} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL,
			role varchar(20) NOT NULL,
			content longtext NOT NULL,
			attachments_json longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id),
			KEY user_id (user_id),
			KEY created_at (created_at)
		) {$charset_collate};";

		$sql_kb_doc = "CREATE TABLE {$t_kb_doc} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL DEFAULT '',
			filename varchar(255) NOT NULL DEFAULT '',
			mime varchar(128) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at)
		) {$charset_collate};";

		$sql_kb_chunk = "CREATE TABLE {$t_kb_chunk} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			document_id bigint(20) unsigned NOT NULL,
			chunk_index int unsigned NOT NULL DEFAULT 0,
			content longtext NOT NULL,
			embedding_json longtext NOT NULL,
			PRIMARY KEY  (id),
			KEY document_id (document_id)
		) {$charset_collate};";

		dbDelta( $sql_conv );
		dbDelta( $sql_msg );
		dbDelta( $sql_kb_doc );
		dbDelta( $sql_kb_chunk );
		update_option( self::VERSION_OPTION, self::SCHEMA_VERSION );
	}

	/**
	 * Εκτέλεση migration αν η έκδοση σχήματος έχει αλλάξει.
	 */
	public static function maybe_upgrade() {
		$ver = get_option( self::VERSION_OPTION, '' );
		if ( $ver !== self::SCHEMA_VERSION ) {
			self::install_schema();
		}
	}

	public static function activate() {
		self::install_schema();
	}

	/**
	 * @param int $user_id
	 * @param string $title
	 * @return int|false
	 */
	public static function insert_conversation( $user_id, $title = '' ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert(
			self::table_conversations(),
			array(
				'user_id'    => absint( $user_id ),
				'title'      => sanitize_text_field( $title ),
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%d', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * @param int $conversation_id
	 * @param int $user_id
	 * @param string|null $cursor_agent_id
	 * @return bool
	 */
	public static function update_conversation_cursor_agent( $conversation_id, $user_id, $cursor_agent_id ) {
		global $wpdb;
		$where = array(
			'id'      => absint( $conversation_id ),
			'user_id' => absint( $user_id ),
		);
		return false !== $wpdb->update(
			self::table_conversations(),
			array(
				'cursor_agent_id' => $cursor_agent_id ? sanitize_text_field( $cursor_agent_id ) : null,
				'updated_at'      => current_time( 'mysql', true ),
			),
			$where,
			array( '%s', '%s' ),
			array( '%d', '%d' )
		);
	}

	/**
	 * @param int $conversation_id
	 * @param int $user_id
	 * @param string $title
	 * @return bool
	 */
	public static function update_conversation_title( $conversation_id, $user_id, $title ) {
		global $wpdb;
		return false !== $wpdb->update(
			self::table_conversations(),
			array(
				'title'      => sanitize_text_field( $title ),
				'updated_at' => current_time( 'mysql', true ),
			),
			array(
				'id'      => absint( $conversation_id ),
				'user_id' => absint( $user_id ),
			),
			array( '%s', '%s' ),
			array( '%d', '%d' )
		);
	}

	/**
	 * @param int $user_id
	 * @return array<int, object>
	 */
	public static function list_conversations( $user_id ) {
		global $wpdb;
		$t = self::table_conversations();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from internal helper.
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, user_id, title, cursor_agent_id, created_at, updated_at FROM {$t} WHERE user_id = %d ORDER BY updated_at DESC",
				absint( $user_id )
			)
		);
	}

	/**
	 * @param int $conversation_id
	 * @param int $user_id
	 * @return object|null
	 */
	public static function get_conversation( $conversation_id, $user_id ) {
		global $wpdb;
		$t = self::table_conversations();
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, user_id, title, cursor_agent_id, created_at, updated_at FROM {$t} WHERE id = %d AND user_id = %d",
				absint( $conversation_id ),
				absint( $user_id )
			)
		);
		return $row ? $row : null;
	}

	/**
	 * @param int $conversation_id
	 * @param int $user_id
	 * @param string $role
	 * @param string $content
	 * @return int|false
	 */
	public static function insert_message( $conversation_id, $user_id, $role, $content ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$ok  = $wpdb->insert(
			self::table_messages(),
			array(
				'conversation_id' => absint( $conversation_id ),
				'user_id'         => absint( $user_id ),
				'role'            => sanitize_key( $role ),
				'content'         => wp_kses_post( $content ),
				'created_at'      => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s' )
		);
		if ( $ok ) {
			$wpdb->update(
				self::table_conversations(),
				array( 'updated_at' => $now ),
				array(
					'id'      => absint( $conversation_id ),
					'user_id' => absint( $user_id ),
				),
				array( '%s' ),
				array( '%d', '%d' )
			);
		}
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Raw content για API (χωρίς HTML filtering στο round-trip).
	 *
	 * @param int         $conversation_id
	 * @param int         $user_id
	 * @param string      $role
	 * @param string      $content
	 * @param string|null $attachments_json JSON ή null.
	 * @return int|false
	 */
	public static function insert_message_raw( $conversation_id, $user_id, $role, $content, $attachments_json = null ) {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$row = array(
			'conversation_id' => absint( $conversation_id ),
			'user_id'         => absint( $user_id ),
			'role'            => sanitize_key( $role ),
			'content'         => $content,
			'created_at'      => $now,
		);
		$fmt = array( '%d', '%d', '%s', '%s', '%s' );
		if ( null !== $attachments_json ) {
			$row['attachments_json'] = $attachments_json;
			$fmt[]                   = '%s';
		}
		$ok = $wpdb->insert(
			self::table_messages(),
			$row,
			$fmt
		);
		if ( $ok ) {
			$wpdb->update(
				self::table_conversations(),
				array( 'updated_at' => $now ),
				array(
					'id'      => absint( $conversation_id ),
					'user_id' => absint( $user_id ),
				),
				array( '%s' ),
				array( '%d', '%d' )
			);
		}
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * @param int $conversation_id
	 * @param int $user_id
	 * @return array<int, object>
	 */
	public static function list_messages( $conversation_id, $user_id ) {
		global $wpdb;
		$t = self::table_messages();
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, conversation_id, user_id, role, content, attachments_json, created_at FROM {$t} WHERE conversation_id = %d AND user_id = %d ORDER BY id ASC",
				absint( $conversation_id ),
				absint( $user_id )
			)
		);
	}

	/**
	 * @param int    $message_id
	 * @param int    $conversation_id
	 * @param int    $user_id
	 * @param string $attachments_json
	 * @return bool
	 */
	public static function update_message_attachments_json( $message_id, $conversation_id, $user_id, $attachments_json ) {
		global $wpdb;
		return false !== $wpdb->update(
			self::table_messages(),
			array( 'attachments_json' => $attachments_json ),
			array(
				'id'              => absint( $message_id ),
				'conversation_id' => absint( $conversation_id ),
				'user_id'         => absint( $user_id ),
			),
			array( '%s' ),
			array( '%d', '%d', '%d' )
		);
	}

	/**
	 * @param int $message_id
	 * @param int $conversation_id
	 * @param int $user_id
	 * @return bool
	 */
	public static function delete_message_by_id( $message_id, $conversation_id, $user_id ) {
		global $wpdb;
		return false !== $wpdb->delete(
			self::table_messages(),
			array(
				'id'              => absint( $message_id ),
				'conversation_id' => absint( $conversation_id ),
				'user_id'         => absint( $user_id ),
			),
			array( '%d', '%d', '%d' )
		);
	}

	/**
	 * @param int $conversation_id
	 * @param int $user_id
	 * @return bool
	 */
	public static function delete_conversation( $conversation_id, $user_id ) {
		global $wpdb;
		$t_msg = self::table_messages();
		$t_c   = self::table_conversations();
		$wpdb->delete(
			$t_msg,
			array(
				'conversation_id' => absint( $conversation_id ),
				'user_id'         => absint( $user_id ),
			),
			array( '%d', '%d' )
		);
		return false !== $wpdb->delete(
			$t_c,
			array(
				'id'      => absint( $conversation_id ),
				'user_id' => absint( $user_id ),
			),
			array( '%d', '%d' )
		);
	}

	/**
	 * @param string $title
	 * @param string $filename
	 * @param string $mime
	 * @return int|false
	 */
	public static function kb_insert_document( $title, $filename, $mime ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table_kb_documents(),
			array(
				'title'      => sanitize_text_field( $title ),
				'filename'   => sanitize_file_name( $filename ),
				'mime'       => sanitize_text_field( $mime ),
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * @param int $document_id
	 * @return bool
	 */
	public static function kb_delete_document( $document_id ) {
		global $wpdb;
		$did = absint( $document_id );
		$t_c = self::table_kb_chunks();
		$t_d = self::table_kb_documents();
		$wpdb->delete( $t_c, array( 'document_id' => $did ), array( '%d' ) );
		return false !== $wpdb->delete( $t_d, array( 'id' => $did ), array( '%d' ) );
	}

	/**
	 * @return array<int, object>
	 */
	public static function kb_list_documents() {
		global $wpdb;
		$d = self::table_kb_documents();
		$c = self::table_kb_chunks();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from helpers.
		return $wpdb->get_results(
			"SELECT d.id, d.title, d.filename, d.mime, d.created_at,
			( SELECT COUNT(*) FROM {$c} cc WHERE cc.document_id = d.id ) AS chunk_count
			FROM {$d} d ORDER BY d.created_at DESC"
		);
	}

	/**
	 * @param int    $document_id
	 * @param int    $chunk_index
	 * @param string $content
	 * @param string $embedding_json
	 * @return int|false
	 */
	public static function kb_insert_chunk( $document_id, $chunk_index, $content, $embedding_json ) {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table_kb_chunks(),
			array(
				'document_id'    => absint( $document_id ),
				'chunk_index'    => absint( $chunk_index ),
				'content'        => $content,
				'embedding_json' => $embedding_json,
			),
			array( '%d', '%d', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Όλα τα chunks με τίτλο εγγράφου για semantic search.
	 *
	 * @return array<int, array{document_id: int, title: string, chunk_index: int, content: string, embedding: array<int, float>}>
	 */
	public static function kb_get_chunks_for_retrieval() {
		global $wpdb;
		$d = self::table_kb_documents();
		$c = self::table_kb_chunks();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			"SELECT c.document_id, d.title, c.chunk_index, c.content, c.embedding_json
			FROM {$c} c INNER JOIN {$d} d ON d.id = c.document_id ORDER BY c.document_id ASC, c.chunk_index ASC"
		);
		$out = array();
		foreach ( $rows as $row ) {
			$emb = json_decode( (string) $row->embedding_json, true );
			if ( ! is_array( $emb ) || empty( $emb ) ) {
				continue;
			}
			$out[] = array(
				'document_id' => (int) $row->document_id,
				'title'       => (string) $row->title,
				'chunk_index' => (int) $row->chunk_index,
				'content'     => (string) $row->content,
				'embedding'   => array_map( 'floatval', $emb ),
			);
		}
		return $out;
	}

	/**
	 * @return int
	 */
	public static function kb_total_chunk_count() {
		global $wpdb;
		$t = self::table_kb_chunks();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t}" );
	}
}

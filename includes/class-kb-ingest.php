<?php
/**
 * Εισαγωγή εγγράφου στη βάση γνώσης (chunks + embeddings).
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Kb_Ingest {

	const BATCH_EMBED = 24;
	const MAX_CHUNKS  = 2500;

	/**
	 * @param array<string, mixed> $settings
	 * @param string               $file_path
	 * @param string               $filename Αρχικό όνομα αρχείου.
	 * @param string               $mime
	 * @param string               $title Προαιρετικός τίτλος (κενό = όνομα αρχείου).
	 * @return true|WP_Error
	 */
	public static function ingest_uploaded_file( $settings, $file_path, $filename, $mime, $title = '' ) {
		$text = Inventio_Um_Ai_Chat_Kb_Text_Extract::from_file( $file_path, $mime );
		if ( is_wp_error( $text ) ) {
			return $text;
		}

		$chunk_size = isset( $settings['rag_chunk_size'] ) ? absint( $settings['rag_chunk_size'] ) : 900;
		$overlap    = isset( $settings['rag_chunk_overlap'] ) ? absint( $settings['rag_chunk_overlap'] ) : 120;
		$model      = isset( $settings['openrouter_embedding_model'] ) ? sanitize_text_field( $settings['openrouter_embedding_model'] ) : 'openai/text-embedding-3-small';

		$chunks = Inventio_Um_Ai_Chat_Kb_Chunker::split( $text, $chunk_size, $overlap );
		if ( empty( $chunks ) ) {
			return new WP_Error( 'inventio_kb_empty', __( 'Δεν προέκυψαν chunks από το έγγραφο.', 'inventio-um-ai-chat' ) );
		}

		if ( count( $chunks ) > self::MAX_CHUNKS ) {
			$chunks = array_slice( $chunks, 0, self::MAX_CHUNKS );
		}

		$doc_title = $title ? sanitize_text_field( $title ) : sanitize_file_name( pathinfo( $filename, PATHINFO_FILENAME ) );
		if ( '' === $doc_title ) {
			$doc_title = __( 'Έγγραφο', 'inventio-um-ai-chat' );
		}

		$doc_id = Inventio_Um_Ai_Chat_Database::kb_insert_document( $doc_title, $filename, $mime );
		if ( ! $doc_id ) {
			return new WP_Error( 'inventio_kb_db', __( 'Αποτυχία αποθήκευσης εγγράφου.', 'inventio-um-ai-chat' ) );
		}

		$n = count( $chunks );
		for ( $offset = 0; $offset < $n; $offset += self::BATCH_EMBED ) {
			$slice = array_slice( $chunks, $offset, self::BATCH_EMBED );
			$embeds = Inventio_Um_Ai_Chat_OpenRouter_Client::embed_batch( $settings, $slice, $model );
			if ( is_wp_error( $embeds ) ) {
				Inventio_Um_Ai_Chat_Database::kb_delete_document( $doc_id );
				return $embeds;
			}
			foreach ( $embeds as $j => $vec ) {
				$idx = $offset + (int) $j;
				$json = wp_json_encode( $vec );
				if ( false === $json ) {
					Inventio_Um_Ai_Chat_Database::kb_delete_document( $doc_id );
					return new WP_Error( 'inventio_kb_json', __( 'Σφάλμα κωδικοποίησης embedding.', 'inventio-um-ai-chat' ) );
				}
				$ok = Inventio_Um_Ai_Chat_Database::kb_insert_chunk( $doc_id, $idx, $chunks[ $idx ], $json );
				if ( ! $ok ) {
					Inventio_Um_Ai_Chat_Database::kb_delete_document( $doc_id );
					return new WP_Error( 'inventio_kb_db', __( 'Αποτυχία αποθήκευσης chunk.', 'inventio-um-ai-chat' ) );
				}
			}
		}

		return true;
	}
}

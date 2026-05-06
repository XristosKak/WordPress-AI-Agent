<?php
/**
 * Ανάκτηση σχετικών αποσπασμάτων (RAG) πριν το chat completion.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Kb_Retrieval {

	/**
	 * Χτίζει μπλοκ κειμένου για το system prompt.
	 *
	 * @param array<string, mixed> $settings
	 * @param string               $user_query Τρέχον ερώτημα χρήστη.
	 * @return string Κενό αν RAG απενεργοποιημένο ή χωρίς δεδομένα.
	 */
	public static function build_context_block( $settings, $user_query ) {
		$enabled = ! empty( $settings['rag_enabled'] );
		if ( ! $enabled ) {
			return '';
		}

		$key = isset( $settings['openrouter_api_key'] ) ? trim( (string) $settings['openrouter_api_key'] ) : '';
		if ( '' === $key ) {
			return '';
		}

		if ( Inventio_Um_Ai_Chat_Database::kb_total_chunk_count() === 0 ) {
			return '';
		}

		$query = trim( (string) $user_query );
		if ( '' === $query ) {
			return '';
		}

		$model = isset( $settings['openrouter_embedding_model'] ) ? sanitize_text_field( $settings['openrouter_embedding_model'] ) : 'openai/text-embedding-3-small';
		$top_k = isset( $settings['rag_top_k'] ) ? max( 1, min( 20, absint( $settings['rag_top_k'] ) ) ) : 5;
		$max_chars = isset( $settings['rag_max_context_chars'] ) ? max( 1000, min( 50000, absint( $settings['rag_max_context_chars'] ) ) ) : 12000;

		$q_emb = Inventio_Um_Ai_Chat_OpenRouter_Client::embed_one( $settings, $query, $model );
		if ( is_wp_error( $q_emb ) ) {
			return '';
		}

		$chunks = Inventio_Um_Ai_Chat_Database::kb_get_chunks_for_retrieval();
		if ( empty( $chunks ) ) {
			return '';
		}

		$scored = array();
		foreach ( $chunks as $row ) {
			$sim = self::cosine_similarity( $q_emb, $row['embedding'] );
			$scored[] = array(
				'score' => $sim,
				'title' => $row['title'],
				'text'  => $row['content'],
			);
		}

		usort(
			$scored,
			static function ( $a, $b ) {
				return $b['score'] <=> $a['score'];
			}
		);

		$scored = array_slice( $scored, 0, $top_k );

		$parts    = array();
		$used     = 0;
		$header   = __( '[Πηγή: %s]', 'inventio-um-ai-chat' );
		foreach ( $scored as $row ) {
			$label = sprintf( $header, $row['title'] );
			$block = $label . "\n" . $row['text'];
			$len   = strlen( $block );
			if ( $used + $len > $max_chars && ! empty( $parts ) ) {
				break;
			}
			$parts[] = $block;
			$used   += $len + 2;
			if ( $used >= $max_chars ) {
				break;
			}
		}

		if ( empty( $parts ) ) {
			return '';
		}

		$out = implode( "\n\n---\n\n", $parts );
		$out .= "\n\n";
		$out .= __( 'Οδηγία: Βασίσου στα παραπάνω αποσπάσματα όταν απαντάς για θέματα που καλύπτονται από αυτά. Αν η ερώτηση δεν σχετίζεται ή η πληροφορία λείπει, πες ρητά ότι δεν υπάρχει στα διαθέσιμα έγγραφα και συμπλήρωσε μόνο αν είναι σχετικό χωρίς να επινοείς λεπτομέρειες από τα έγγραφα.', 'inventio-um-ai-chat' );

		/**
		 * Φίλτρο στο τελικό RAG context πριν προστεθεί στο system prompt.
		 *
		 * @param string               $out
		 * @param array<string, mixed> $settings
		 * @param string               $user_query
		 */
		return (string) apply_filters( 'inventio_um_ai_chat_rag_context', $out, $settings, $user_query );
	}

	/**
	 * @param array<int, float> $a
	 * @param array<int, float> $b
	 * @return float
	 */
	protected static function cosine_similarity( array $a, array $b ) {
		$n = min( count( $a ), count( $b ) );
		if ( 0 === $n ) {
			return 0.0;
		}
		$dot = 0.0;
		$na  = 0.0;
		$nb  = 0.0;
		for ( $i = 0; $i < $n; $i++ ) {
			$dot += $a[ $i ] * $b[ $i ];
			$na  += $a[ $i ] * $a[ $i ];
			$nb  += $b[ $i ] * $b[ $i ];
		}
		if ( $na <= 0.0 || $nb <= 0.0 ) {
			return 0.0;
		}
		return $dot / ( sqrt( $na ) * sqrt( $nb ) );
	}
}

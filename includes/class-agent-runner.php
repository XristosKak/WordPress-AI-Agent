<?php
/**
 * Βρόχος agent: πολλαπλές κλήσεις OpenRouter με εργαλεία μέχρι τελική απάντηση κειμένου.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Agent_Runner {

	/**
	 * @param array<string, mixed>              $settings
	 * @param array<int, array<string, mixed>> $api_messages Μηνύματα OpenAI/OpenRouter (system πρώτο).
	 * @param string                           $model
	 * @param int                              $max_steps
	 * @param array<string, mixed>             $context user_id, conversation_id, settings
	 * @return string|WP_Error
	 */
	public static function run( $settings, array $api_messages, $model, $max_steps, array $context ) {
		$tools    = Inventio_Um_Ai_Chat_Agent_Tools::get_definitions();
		$messages = $api_messages;
		$model    = sanitize_text_field( (string) $model );
		if ( '' === $model ) {
			return new WP_Error( 'inventio_agent_no_model', __( 'Κενό μοντέλο για agent.', 'inventio-um-ai-chat' ) );
		}

		$max_steps = max( 1, min( 32, (int) $max_steps ) );
		$step      = 0;

		while ( $step < $max_steps ) {
			++$step;

			$payload = array(
				'model'    => $model,
				'messages' => $messages,
				'tools'    => $tools,
			);
			/*
			 * Όχι tool_choice εξ ορισμού: το OpenRouter συχνά απορρίπτει routing με «tool_choice».
			 * Με tools μόνο, η συμπεριφορά ισοδυναεί με auto. Προσθήκη μέσω φίλτρου agent_payload αν χρειάζεται.
			 */

			/**
			 * Φίλτρο πριν την κλήση agent (π.χ. επιπλέον παράμετροι OpenRouter).
			 *
			 * @param array<string, mixed> $payload
			 * @param array<string, mixed> $settings
			 * @param array<string, mixed> $context
			 */
			$payload = apply_filters( 'inventio_um_ai_chat_agent_payload', $payload, $settings, $context );

			$data = Inventio_Um_Ai_Chat_OpenRouter_Client::chat_completion( $settings, $payload );
			if ( is_wp_error( $data ) ) {
				return $data;
			}

			$choice = isset( $data['choices'][0] ) && is_array( $data['choices'][0] ) ? $data['choices'][0] : null;
			if ( null === $choice ) {
				return new WP_Error( 'inventio_agent_empty_choice', __( 'Κενή επιλογή από OpenRouter (agent).', 'inventio-um-ai-chat' ) );
			}

			$msg = isset( $choice['message'] ) && is_array( $choice['message'] ) ? $choice['message'] : null;
			if ( null === $msg ) {
				return new WP_Error( 'inventio_agent_no_message', __( 'Χωρίς μήνυμα assistant από OpenRouter.', 'inventio-um-ai-chat' ) );
			}

			$messages[] = $msg;

			$tool_calls = isset( $msg['tool_calls'] ) && is_array( $msg['tool_calls'] ) ? $msg['tool_calls'] : array();

			if ( empty( $tool_calls ) ) {
				$content = isset( $msg['content'] ) ? $msg['content'] : '';
				if ( is_array( $content ) ) {
					return new WP_Error( 'inventio_agent_bad_content', __( 'Μη υποστηριζόμενη μορφή περιεχομένου.', 'inventio-um-ai-chat' ) );
				}
				return is_string( $content ) ? $content : '';
			}

			foreach ( $tool_calls as $tc ) {
				if ( ! is_array( $tc ) ) {
					continue;
				}
				$tid = isset( $tc['id'] ) ? (string) $tc['id'] : '';
				$fn  = isset( $tc['function']['name'] ) ? (string) $tc['function']['name'] : '';
				$arg = isset( $tc['function']['arguments'] ) ? (string) $tc['function']['arguments'] : '{}';
				if ( '' === $tid || '' === $fn ) {
					continue;
				}

				$result       = Inventio_Um_Ai_Chat_Agent_Tools::execute( $fn, $arg, $context );
				$messages[] = array(
					'role'         => 'tool',
					'tool_call_id' => $tid,
					'content'      => $result,
				);
			}
		}

		return new WP_Error(
			'inventio_agent_max_steps',
			__( 'Έφτασε το μέγιστο βημάτων agent — δοκιμάστε απλούστερο αίτημα ή αυξήστε το όριο στις ρυθμίσεις.', 'inventio-um-ai-chat' ),
			array( 'status' => 500 )
		);
	}
}

<?php
/**
 * OpenRouter — OpenAI-compatible chat completions.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_OpenRouter_Client {

	const API_URL = 'https://openrouter.ai/api/v1/chat/completions';
	const EMBEDDINGS_URL = 'https://openrouter.ai/api/v1/embeddings';

	/**
	 * @param array<string, mixed> $settings
	 * @param array<int, array{role: string, content: string|array<int, mixed>}> $messages Το content μπορεί να είναι multimodal πίνακας (OpenAI-compatible).
	 * @param string|null          $model_override Προαιρετικό μοντέλο (π.χ. για analyze-media).
	 * @return string|WP_Error
	 */
	public static function complete( $settings, $messages, $model_override = null ) {
		$key = isset( $settings['openrouter_api_key'] ) ? trim( (string) $settings['openrouter_api_key'] ) : '';
		if ( '' === $key ) {
			return new WP_Error( 'inventio_openrouter_key', __( 'Λείπει OpenRouter API key.', 'inventio-um-ai-chat' ) );
		}

		if ( null !== $model_override && '' !== trim( (string) $model_override ) ) {
			$model = sanitize_text_field( (string) $model_override );
		} else {
			$model = isset( $settings['openrouter_model'] ) ? sanitize_text_field( $settings['openrouter_model'] ) : 'openai/gpt-4o-mini';
		}

		$body = array(
			'model'    => $model,
			'messages' => $messages,
		);

		$headers = array(
			'Authorization' => 'Bearer ' . $key,
			'Content-Type'  => 'application/json',
		);

		if ( ! empty( $settings['openrouter_site_url'] ) ) {
			$headers['HTTP-Referer'] = esc_url_raw( $settings['openrouter_site_url'] );
		}
		if ( ! empty( $settings['openrouter_site_title'] ) ) {
			$headers['X-Title'] = sanitize_text_field( $settings['openrouter_site_title'] );
		}

		$response = wp_remote_post(
			self::API_URL,
			array(
				'timeout' => 120,
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : $raw;
			return new WP_Error( 'inventio_openrouter_http', $msg, array( 'status' => $code ) );
		}

		if ( ! is_array( $data ) || empty( $data['choices'][0]['message']['content'] ) ) {
			return new WP_Error( 'inventio_openrouter_parse', __( 'Μη έγκυρη απάντηση από OpenRouter.', 'inventio-um-ai-chat' ) );
		}

		return (string) $data['choices'][0]['message']['content'];
	}

	/**
	 * Πλήρης κλήση chat completions (εργαλεία / tool_calls). Επιστρέφει το αποκωδικοποιημένο JSON.
	 *
	 * @param array<string, mixed> $settings
	 * @param array<string, mixed> $payload Σώμα API: model, messages, προαιρετικά tools, tool_choice.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function chat_completion( $settings, array $payload ) {
		$key = isset( $settings['openrouter_api_key'] ) ? trim( (string) $settings['openrouter_api_key'] ) : '';
		if ( '' === $key ) {
			return new WP_Error( 'inventio_openrouter_key', __( 'Λείπει OpenRouter API key.', 'inventio-um-ai-chat' ) );
		}
		if ( empty( $payload['model'] ) || empty( $payload['messages'] ) || ! is_array( $payload['messages'] ) ) {
			return new WP_Error( 'inventio_openrouter_payload', __( 'Μη έγκυρο σώμα κλήσης OpenRouter.', 'inventio-um-ai-chat' ) );
		}

		$headers = array(
			'Authorization' => 'Bearer ' . $key,
			'Content-Type'  => 'application/json',
		);
		if ( ! empty( $settings['openrouter_site_url'] ) ) {
			$headers['HTTP-Referer'] = esc_url_raw( $settings['openrouter_site_url'] );
		}
		if ( ! empty( $settings['openrouter_site_title'] ) ) {
			$headers['X-Title'] = sanitize_text_field( $settings['openrouter_site_title'] );
		}

		$response = wp_remote_post(
			self::API_URL,
			array(
				'timeout' => 180,
				'headers' => $headers,
				'body'    => wp_json_encode( $payload ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : $raw;
			/*
			 * OpenRouter: «No endpoints found that support the provided tool_choice value» όταν
			 * το μοντέλο/δρομολόγηση δεν υποστηρίζει την τιμή — επανάληψη χωρίς tool_choice.
			 */
			if ( isset( $payload['tool_choice'] ) && false !== stripos( $msg, 'tool_choice' ) ) {
				unset( $payload['tool_choice'] );
				$response = wp_remote_post(
					self::API_URL,
					array(
						'timeout' => 180,
						'headers' => $headers,
						'body'    => wp_json_encode( $payload ),
					)
				);
				if ( is_wp_error( $response ) ) {
					return $response;
				}
				$code = wp_remote_retrieve_response_code( $response );
				$raw  = wp_remote_retrieve_body( $response );
				$data = json_decode( $raw, true );
			}
			if ( $code < 200 || $code >= 300 ) {
				$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : $raw;
				return new WP_Error( 'inventio_openrouter_http', $msg, array( 'status' => $code ) );
			}
		}

		if ( ! is_array( $data ) || empty( $data['choices'][0] ) ) {
			return new WP_Error( 'inventio_openrouter_parse', __( 'Μη έγκυρη απάντηση από OpenRouter (εργαλεία).', 'inventio-um-ai-chat' ) );
		}

		return $data;
	}

	/**
	 * Embeddings (OpenAI-compatible). Το $inputs είναι λίστα κειμένων ίδιου batch.
	 *
	 * @param array<string, mixed>        $settings
	 * @param array<int, string>          $inputs
	 * @param string                      $model
	 * @return array<int, array<int, float>>|WP_Error Ένα embedding ανά στοιχείο του $inputs.
	 */
	public static function embed_batch( $settings, array $inputs, $model ) {
		$key = isset( $settings['openrouter_api_key'] ) ? trim( (string) $settings['openrouter_api_key'] ) : '';
		if ( '' === $key ) {
			return new WP_Error( 'inventio_openrouter_key', __( 'Λείπει OpenRouter API key για embeddings.', 'inventio-um-ai-chat' ) );
		}
		if ( empty( $inputs ) ) {
			return array();
		}

		$body = array(
			'model' => $model,
			'input' => array_values( $inputs ),
		);

		$headers = array(
			'Authorization' => 'Bearer ' . $key,
			'Content-Type'  => 'application/json',
		);
		if ( ! empty( $settings['openrouter_site_url'] ) ) {
			$headers['HTTP-Referer'] = esc_url_raw( $settings['openrouter_site_url'] );
		}
		if ( ! empty( $settings['openrouter_site_title'] ) ) {
			$headers['X-Title'] = sanitize_text_field( $settings['openrouter_site_title'] );
		}

		$response = wp_remote_post(
			self::EMBEDDINGS_URL,
			array(
				'timeout' => 120,
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$raw  = wp_remote_retrieve_body( $response );
		$data = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = isset( $data['error']['message'] ) ? (string) $data['error']['message'] : $raw;
			return new WP_Error( 'inventio_openrouter_embed_http', $msg, array( 'status' => $code ) );
		}

		if ( ! is_array( $data ) || empty( $data['data'] ) || ! is_array( $data['data'] ) ) {
			return new WP_Error( 'inventio_openrouter_embed_parse', __( 'Μη έγκυρη απάντηση embeddings από OpenRouter.', 'inventio-um-ai-chat' ) );
		}

		$by_index = array();
		foreach ( $data['data'] as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['embedding'], $item['index'] ) ) {
				continue;
			}
			$idx = (int) $item['index'];
			$emb = $item['embedding'];
			if ( is_array( $emb ) ) {
				$by_index[ $idx ] = array_map( 'floatval', $emb );
			}
		}
		ksort( $by_index, SORT_NUMERIC );
		$ordered = array();
		$n       = count( $inputs );
		for ( $i = 0; $i < $n; $i++ ) {
			if ( ! isset( $by_index[ $i ] ) ) {
				return new WP_Error( 'inventio_openrouter_embed_mismatch', __( 'Λείπει embedding από την απάντηση.', 'inventio-um-ai-chat' ) );
			}
			$ordered[] = $by_index[ $i ];
		}
		return $ordered;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @param string               $text
	 * @param string               $model
	 * @return array<int, float>|WP_Error
	 */
	public static function embed_one( $settings, $text, $model ) {
		$batch = self::embed_batch( $settings, array( $text ), $model );
		if ( is_wp_error( $batch ) ) {
			return $batch;
		}
		return isset( $batch[0] ) ? $batch[0] : new WP_Error( 'inventio_openrouter_embed_empty', __( 'Κενό embedding.', 'inventio-um-ai-chat' ) );
	}
}

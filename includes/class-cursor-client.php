<?php
/**
 * Cursor Cloud Agents API — δημιουργία agent/τρεξίματος και ανάγνωση SSE ροής.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Cursor_Client {

	const BASE = 'https://api.cursor.com';

	/**
	 * @param array<string, mixed> $settings
	 * @return string|WP_Error
	 */
	protected static function api_key( $settings ) {
		$key = isset( $settings['cursor_api_key'] ) ? trim( (string) $settings['cursor_api_key'] ) : '';
		if ( '' === $key ) {
			return new WP_Error( 'inventio_cursor_key', __( 'Λείπει Cursor API key.', 'inventio-um-ai-chat' ) );
		}
		return $key;
	}

	/**
	 * @param string $api_key
	 * @return array<string, string>
	 */
	protected static function auth_headers( $api_key ) {
		return array(
			'Authorization' => 'Basic ' . base64_encode( $api_key . ':' ),
			'Content-Type'    => 'application/json',
		);
	}

	/**
	 * Πρώτο μήνυμα: δημιουργία agent + αρχικό run.
	 *
	 * @param array<string, mixed> $settings
	 * @param string $prompt_text
	 * @return array{agent_id: string, run_id: string}|WP_Error
	 */
	public static function create_agent_and_run( $settings, $prompt_text ) {
		$key = self::api_key( $settings );
		if ( is_wp_error( $key ) ) {
			return $key;
		}

		$repo = isset( $settings['cursor_repo_url'] ) ? esc_url_raw( $settings['cursor_repo_url'] ) : '';
		if ( '' === $repo ) {
			return new WP_Error( 'inventio_cursor_repo', __( 'Ορίστε GitHub repo URL για Cursor Cloud Agents.', 'inventio-um-ai-chat' ) );
		}

		$ref = isset( $settings['cursor_repo_ref'] ) ? sanitize_text_field( $settings['cursor_repo_ref'] ) : 'main';

		$body = array(
			'prompt' => array(
				'text' => $prompt_text,
			),
			'repos'  => array(
				array(
					'url'         => $repo,
					'startingRef' => $ref,
				),
			),
		);

		$model = isset( $settings['cursor_model'] ) ? trim( (string) $settings['cursor_model'] ) : '';
		if ( '' !== $model ) {
			$body['model'] = array( 'id' => $model );
		}

		$response = wp_remote_post(
			self::BASE . '/v1/agents',
			array(
				'timeout' => 30,
				'headers' => self::auth_headers( $key ),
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
			$msg = is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : $raw;
			return new WP_Error( 'inventio_cursor_create', $msg, array( 'status' => $code ) );
		}

		if ( ! is_array( $data ) || empty( $data['agent']['id'] ) || empty( $data['run']['id'] ) ) {
			return new WP_Error( 'inventio_cursor_parse', __( 'Μη έγκυρη απάντηση κατά τη δημιουργία Cursor agent.', 'inventio-um-ai-chat' ) );
		}

		return array(
			'agent_id' => (string) $data['agent']['id'],
			'run_id'   => (string) $data['run']['id'],
		);
	}

	/**
	 * Επόμενα μηνύματα στο ίδιο agent.
	 *
	 * @param array<string, mixed> $settings
	 * @param string $agent_id
	 * @param string $prompt_text
	 * @return string|WP_Error run id
	 */
	public static function create_followup_run( $settings, $agent_id, $prompt_text ) {
		$key = self::api_key( $settings );
		if ( is_wp_error( $key ) ) {
			return $key;
		}

		$agent_id = sanitize_text_field( $agent_id );
		$url      = self::BASE . '/v1/agents/' . rawurlencode( $agent_id ) . '/runs';

		$body = array(
			'prompt' => array(
				'text' => $prompt_text,
			),
		);

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 30,
				'headers' => self::auth_headers( $key ),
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
			$msg = is_array( $data ) && isset( $data['message'] ) ? (string) $data['message'] : $raw;
			return new WP_Error( 'inventio_cursor_run', $msg, array( 'status' => $code ) );
		}

		if ( ! is_array( $data ) || empty( $data['run']['id'] ) ) {
			return new WP_Error( 'inventio_cursor_parse_run', __( 'Μη έγκυρη απάντηση Cursor follow-up run.', 'inventio-um-ai-chat' ) );
		}

		return (string) $data['run']['id'];
	}

	/**
	 * Συλλογή κειμένου από SSE ροή run.
	 *
	 * @param array<string, mixed> $settings
	 * @param string $agent_id
	 * @param string $run_id
	 * @return string|WP_Error
	 */
	public static function stream_run_to_text( $settings, $agent_id, $run_id ) {
		$key = self::api_key( $settings );
		if ( is_wp_error( $key ) ) {
			return $key;
		}

		if ( ! function_exists( 'curl_init' ) ) {
			return new WP_Error( 'inventio_cursor_curl', __( 'Απαιτείται PHP cURL για ροή Cursor.', 'inventio-um-ai-chat' ) );
		}

		$agent_id = sanitize_text_field( $agent_id );
		$run_id   = sanitize_text_field( $run_id );
		$url      = self::BASE . '/v1/agents/' . rawurlencode( $agent_id ) . '/runs/' . rawurlencode( $run_id ) . '/stream';

		$raw_body = '';

		$ch = curl_init( $url );
		curl_setopt( $ch, CURLOPT_HTTPHEADER, array(
			'Authorization: Basic ' . base64_encode( $key . ':' ),
			'Accept: text/event-stream',
		) );
		curl_setopt( $ch, CURLOPT_TIMEOUT, 600 );
		curl_setopt( $ch, CURLOPT_WRITEFUNCTION, function ( $curl, $data ) use ( &$raw_body ) {
			$raw_body .= $data;
			return strlen( $data );
		} );

		curl_exec( $ch );
		$errno = curl_errno( $ch );
		$cerr  = curl_error( $ch );
		$http  = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
		curl_close( $ch );

		if ( $errno ) {
			return new WP_Error( 'inventio_cursor_stream', $cerr ? $cerr : 'cURL error ' . (string) $errno );
		}

		if ( $http < 200 || $http >= 300 ) {
			return new WP_Error( 'inventio_cursor_stream_http', __( 'Σφάλμα ροής Cursor.', 'inventio-um-ai-chat' ), array( 'status' => $http, 'body' => $raw_body ) );
		}

		$text = trim( self::parse_sse_body( $raw_body ) );
		if ( '' === $text ) {
			return new WP_Error( 'inventio_cursor_empty', __( 'Κενή απάντηση από Cursor ροή.', 'inventio-um-ai-chat' ) );
		}

		return $text;
	}

	/**
	 * Απλός parser SSE για assistant/thinking deltas.
	 *
	 * @param string $body
	 * @return string
	 */
	protected static function parse_sse_body( $body ) {
		$out   = '';
		$parts = explode( "\n\n", $body );
		foreach ( $parts as $block ) {
			$block = trim( $block );
			if ( '' === $block ) {
				continue;
			}
			$lines  = preg_split( '/\r\n|\n|\r/', $block );
			$event  = '';
			$dlines = array();
			foreach ( $lines as $line ) {
				if ( 0 === strpos( $line, 'event:' ) ) {
					$event = trim( substr( $line, 6 ) );
				} elseif ( 0 === strpos( $line, 'data:' ) ) {
					$dlines[] = trim( substr( $line, 5 ) );
				}
			}
			$data_str = implode( "\n", $dlines );
			if ( '' === $data_str || 'heartbeat' === $event || 'done' === $event ) {
				continue;
			}
			$json = json_decode( $data_str, true );
			if ( ! is_array( $json ) ) {
				continue;
			}
			if ( 'assistant' === $event && isset( $json['text'] ) ) {
				$out .= (string) $json['text'];
			} elseif ( 'thinking' === $event && isset( $json['text'] ) ) {
				$out .= (string) $json['text'];
			}
		}
		return $out;
	}
}

<?php
/**
 * REST API — μόνο ο ιδιοκτήτης συνομιλίας βλέπει τα δεδομένα.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Rest_Controller {

	const NS = 'inventio-um-ai/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	public static function register_routes() {
		register_rest_route(
			self::NS,
			'/conversations',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_conversations' ),
					'permission_callback' => array( __CLASS__, 'can_chat' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'create_conversation' ),
					'permission_callback' => array( __CLASS__, 'can_chat' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/conversations/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( __CLASS__, 'delete_conversation' ),
					'permission_callback' => array( __CLASS__, 'can_chat' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/conversations/(?P<id>\d+)/messages',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'list_messages' ),
					'permission_callback' => array( __CLASS__, 'can_chat' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'send_message' ),
					'permission_callback' => array( __CLASS__, 'can_chat' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/analyze-media',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'analyze_media' ),
					'permission_callback' => array( __CLASS__, 'can_chat' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/export-document',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'export_document' ),
					'permission_callback' => array( __CLASS__, 'can_chat' ),
				),
			)
		);
	}

	/**
	 * @return bool|WP_Error
	 */
	public static function can_chat() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_forbidden', __( 'Απαιτείται σύνδεση.', 'inventio-um-ai-chat' ), array( 'status' => 401 ) );
		}
		$uid = get_current_user_id();
		$ok  = apply_filters( 'inventio_um_ai_chat_user_can_chat', true, $uid );
		if ( ! $ok ) {
			return new WP_Error( 'rest_forbidden', __( 'Δεν έχετε πρόσβαση στο chat.', 'inventio-um-ai-chat' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Εργασία χρήστη για routing μοντέλου OpenRouter: general | finance | programming | documents.
	 *
	 * @param WP_REST_Request $request
	 * @return string
	 */
	protected static function get_request_task( $request ) {
		$task = 'general';
		if ( isset( $_POST['task'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- REST, nonce στο header.
			$task = sanitize_key( wp_unslash( (string) $_POST['task'] ) );
		} elseif ( null !== $request->get_param( 'task' ) && '' !== trim( (string) $request->get_param( 'task' ) ) ) {
			$task = sanitize_key( (string) $request->get_param( 'task' ) );
		} else {
			$params = $request->get_json_params();
			if ( is_array( $params ) && ! empty( $params['task'] ) ) {
				$task = sanitize_key( (string) $params['task'] );
			}
		}
		$allowed = array( 'general', 'finance', 'programming', 'documents' );
		if ( ! in_array( $task, $allowed, true ) ) {
			$task = 'general';
		}
		return (string) apply_filters( 'inventio_um_ai_chat_request_task', $task, $request );
	}

	/**
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function list_conversations( $request ) {
		$uid   = get_current_user_id();
		$items = Inventio_Um_Ai_Chat_Database::list_conversations( $uid );
		$out   = array();
		foreach ( $items as $row ) {
			$out[] = self::serialize_conversation( $row );
		}
		return rest_ensure_response( $out );
	}

	/**
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_conversation( $request ) {
		$uid    = get_current_user_id();
		$params = $request->get_json_params();
		$title  = '';
		if ( is_array( $params ) && isset( $params['title'] ) ) {
			$title = sanitize_text_field( wp_unslash( $params['title'] ) );
		}
		$id = Inventio_Um_Ai_Chat_Database::insert_conversation( $uid, $title );
		if ( ! $id ) {
			return new WP_Error( 'inventio_db', __( 'Αποτυχία δημιουργίας συνομιλίας.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
		}
		$row = Inventio_Um_Ai_Chat_Database::get_conversation( $id, $uid );
		return rest_ensure_response( self::serialize_conversation( $row ) );
	}

	/**
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_conversation( $request ) {
		$uid = get_current_user_id();
		$id  = absint( $request['id'] );
		$row = Inventio_Um_Ai_Chat_Database::get_conversation( $id, $uid );
		if ( ! $row ) {
			return new WP_Error( 'inventio_not_found', __( 'Δεν βρέθηκε συνομιλία.', 'inventio-um-ai-chat' ), array( 'status' => 404 ) );
		}
		Inventio_Um_Ai_Chat_Chat_Attachments::delete_conversation_files( $id, $uid );
		Inventio_Um_Ai_Chat_Database::delete_conversation( $id, $uid );
		return rest_ensure_response( array( 'deleted' => true ) );
	}

	/**
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function list_messages( $request ) {
		$uid = get_current_user_id();
		$id  = absint( $request['id'] );
		$row = Inventio_Um_Ai_Chat_Database::get_conversation( $id, $uid );
		if ( ! $row ) {
			return new WP_Error( 'inventio_not_found', __( 'Δεν βρέθηκε συνομιλία.', 'inventio-um-ai-chat' ), array( 'status' => 404 ) );
		}
		$messages = Inventio_Um_Ai_Chat_Database::list_messages( $id, $uid );
		$out      = array();
		foreach ( $messages as $m ) {
			$out[] = self::serialize_message( $m );
		}
		return rest_ensure_response( $out );
	}

	/**
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function send_message( $request ) {
		$uid = get_current_user_id();
		$id  = absint( $request['id'] );
		$conv = Inventio_Um_Ai_Chat_Database::get_conversation( $id, $uid );
		if ( ! $conv ) {
			return new WP_Error( 'inventio_not_found', __( 'Δεν βρέθηκε συνομιλία.', 'inventio-um-ai-chat' ), array( 'status' => 404 ) );
		}

		$params_json = $request->get_json_params();
		$content       = '';
		if ( is_array( $params_json ) && isset( $params_json['content'] ) ) {
			$content = sanitize_textarea_field( wp_unslash( $params_json['content'] ) );
		}
		if ( '' === $content ) {
			$content = sanitize_textarea_field( wp_unslash( (string) $request->get_param( 'content' ) ) );
		}

		$file_params = $request->get_file_params();
		if ( empty( $file_params['attachments'] ) && ! empty( $_FILES['attachments'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$file_params['attachments'] = $_FILES['attachments'];
		}
		$has_files = ! empty( $file_params['attachments'] );

		if ( '' === trim( $content ) && ! $has_files ) {
			return new WP_Error( 'inventio_bad_request', __( 'Κενό μήνυμα ή χωρίς συνημμένα.', 'inventio-um-ai-chat' ), array( 'status' => 400 ) );
		}

		if ( '' === trim( $content ) && $has_files ) {
			$content = __( '(Συνημμένα αρχεία)', 'inventio-um-ai-chat' );
		}

		if ( strlen( $content ) > 32000 ) {
			return new WP_Error( 'inventio_bad_request', __( 'Το μήνυμα είναι πολύ μεγάλο.', 'inventio-um-ai-chat' ), array( 'status' => 400 ) );
		}

		$task = self::get_request_task( $request );

		$settings = Inventio_Um_Ai_Chat_Admin_Settings::get();
		$provider = isset( $settings['provider'] ) ? $settings['provider'] : 'openrouter';

		/*
		 * Αφαιρεί το όριο χρόνου PHP για το αίτημα (ακολουθεί max_execution_time στο php.ini· 0 = απεριόριστο).
		 */
		if ( 'openrouter' === $provider && function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 );
		}

		$user_mid = Inventio_Um_Ai_Chat_Database::insert_message_raw( $id, $uid, 'user', $content );
		if ( ! $user_mid ) {
			return new WP_Error( 'inventio_db', __( 'Αποτυχία αποθήκευσης.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
		}

		if ( $has_files ) {
			$ingest = Inventio_Um_Ai_Chat_Chat_Attachments::ingest_from_request( $request, $uid, $id, $user_mid );
			if ( is_wp_error( $ingest ) ) {
				Inventio_Um_Ai_Chat_Chat_Attachments::delete_message_folder( $id, $uid, $user_mid );
				Inventio_Um_Ai_Chat_Database::delete_message_by_id( $user_mid, $id, $uid );
				return $ingest;
			}
			Inventio_Um_Ai_Chat_Database::update_message_attachments_json( $user_mid, $id, $uid, $ingest );
		}

		$existing = Inventio_Um_Ai_Chat_Database::list_messages( $id, $uid );
		if ( '' === (string) $conv->title && count( $existing ) <= 1 ) {
			$title = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, 80 ) : substr( $content, 0, 80 );
			Inventio_Um_Ai_Chat_Database::update_conversation_title( $id, $uid, $title );
		}

		$block_media = Inventio_Um_Ai_Chat_Media_Generation_Block::is_media_generation_request( $content, $request );

		if ( $block_media ) {
			$reply = Inventio_Um_Ai_Chat_Media_Generation_Block::get_refusal_message( $content, $request );
		} elseif ( 'cursor' === $provider ) {
			$reply = self::complete_with_cursor( $settings, $conv, $content, $existing );
		} else {
			$reply = self::complete_with_openrouter( $settings, $existing, $task, $id );
		}

		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		$asst_mid = Inventio_Um_Ai_Chat_Database::insert_message_raw( $id, $uid, 'assistant', $reply );
		if ( ! $asst_mid ) {
			return new WP_Error( 'inventio_db', __( 'Αποτυχία αποθήκευσης απάντησης.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
		}

		$conv2    = Inventio_Um_Ai_Chat_Database::get_conversation( $id, $uid );
		$all_msgs = Inventio_Um_Ai_Chat_Database::list_messages( $id, $uid );
		$tail     = array_slice( $all_msgs, -2 );
		$packed   = array();
		foreach ( $tail as $m ) {
			$packed[] = self::serialize_message( $m );
		}

		return rest_ensure_response(
			array(
				'conversation' => self::serialize_conversation( $conv2 ),
				'messages'     => $packed,
			)
		);
	}

	/**
	 * Μία «δίοδος» κλήσης OpenRouter: είτε απλό κείμενο είτε πλήρης agent με εργαλεία.
	 *
	 * @param array<string, mixed>              $settings
	 * @param array<int, array<string, mixed>> $api_messages
	 * @param string                             $task
	 * @param int|null                           $conversation_id
	 * @return string|WP_Error
	 */
	protected static function complete_openrouter_single_pass( array $settings, array $api_messages, $task, $conversation_id ) {
		$model          = self::resolve_openrouter_chat_model( $settings, (string) $task, $api_messages );
		$agent_override = trim( (string) ( $settings['openrouter_agent_model'] ?? '' ) );
		if ( ! empty( $settings['agent_enabled'] ) && '' !== $agent_override ) {
			$model = sanitize_text_field( $agent_override );
		}

		if ( ! empty( $settings['agent_enabled'] ) ) {
			$addon = Inventio_Um_Ai_Chat_Agent_Tools::system_prompt_addon();
			if ( '' !== $addon && isset( $api_messages[0]['role'] ) && 'system' === $api_messages[0]['role'] ) {
				$api_messages[0]['content'] .= "\n\n" . $addon;
			}
			$max_steps = isset( $settings['agent_max_steps'] ) ? max( 1, min( 32, absint( $settings['agent_max_steps'] ) ) ) : 8;
			$ctx       = array(
				'user_id'          => get_current_user_id(),
				'conversation_id' => absint( $conversation_id ),
				'settings'        => $settings,
			);
			return Inventio_Um_Ai_Chat_Agent_Runner::run( $settings, $api_messages, $model, $max_steps, $ctx );
		}

		return Inventio_Um_Ai_Chat_OpenRouter_Client::complete( $settings, $api_messages, $model );
	}

	/**
	 * @param array<string, mixed> $settings
	 * @param array<int, object>   $messages_rows
	 * @param string               $task general|finance|programming|documents
	 * @param int|null             $conversation_id Ιδιοκτησία συνομιλίας (για agent / αποθήκευση αρχείων).
	 * @return string|WP_Error
	 */
	protected static function complete_with_openrouter( $settings, $messages_rows, $task = 'general', $conversation_id = null ) {
		$api = self::build_openrouter_api_messages( $settings, $messages_rows, null );

		$chain = (bool) apply_filters(
			'inventio_um_ai_chat_should_chain_vision_task',
			! empty( $settings['openrouter_chain_vision_task'] )
				&& in_array( $task, array( 'finance', 'programming', 'documents' ), true )
				&& self::openrouter_messages_have_images( $api )
				&& ! self::thread_has_earlier_user_image_attachments( $messages_rows ),
			$settings,
			$task,
			$messages_rows,
			$api
		);

		if ( $chain ) {
			$chained = self::complete_openrouter_vision_then_task( $settings, $messages_rows, (string) $task, $api, $conversation_id );
			if ( null !== $chained ) {
				return $chained;
			}
		}

		return self::complete_openrouter_single_pass( $settings, $api, (string) $task, $conversation_id );
	}

	/**
	 * Μήνυματα για OpenRouter (system + RAG + ιστορικό).
	 *
	 * @param array<string, mixed>     $settings
	 * @param array<int, object>       $messages_rows
	 * @param string|null              $last_user_content_override Αντικατάσταση μόνο για το τελευταίο μήνυμα χρήστη (κείμενο).
	 * @return array<int, array<string, mixed>>
	 */
	protected static function build_openrouter_api_messages( $settings, $messages_rows, $last_user_content_override ) {
		$sys = Inventio_Um_Ai_Chat_System_Prompt::get( $settings );
		$rag = Inventio_Um_Ai_Chat_Kb_Retrieval::build_context_block( $settings, self::last_user_message_content( $messages_rows ) );
		if ( '' !== $rag ) {
			$sys .= "\n\n--- " . __( 'Εταιρική βάση γνώσης (RAG)', 'inventio-um-ai-chat' ) . " ---\n" . $rag;
		}
		$api   = array(
			array(
				'role'    => 'system',
				'content' => $sys,
			),
		);
		$lastu = self::index_of_last_user_message( $messages_rows );
		foreach ( $messages_rows as $idx => $row ) {
			if ( ! in_array( $row->role, array( 'user', 'assistant' ), true ) ) {
				continue;
			}
			if ( null !== $last_user_content_override && $idx === $lastu ) {
				$content = $last_user_content_override;
			} else {
				$content = self::openrouter_message_content( $row );
			}
			$api[] = array(
				'role'    => $row->role,
				'content' => $content,
			);
		}
		return $api;
	}

	/**
	 * @param array<int, object> $messages_rows
	 * @return int|null Ευρετήριο τελευταίου μηνύματος ρόλου user.
	 */
	protected static function index_of_last_user_message( $messages_rows ) {
		for ( $i = count( $messages_rows ) - 1; $i >= 0; $i-- ) {
			if ( isset( $messages_rows[ $i ]->role ) && 'user' === $messages_rows[ $i ]->role ) {
				return $i;
			}
		}
		return null;
	}

	/**
	 * Υπάρχουν εικόνες σε παλαιότερο μήνυμα χρήστη (όχι το τελευταίο);
	 * το δίβημα όραση→εργασία δεν υποστηρίζει πλήρως mixed multimodal ιστορικό.
	 *
	 * @param array<int, object> $messages_rows
	 */
	protected static function thread_has_earlier_user_image_attachments( $messages_rows ) {
		$n = count( $messages_rows );
		if ( $n < 2 ) {
			return false;
		}
		for ( $i = 0; $i < $n - 1; $i++ ) {
			$row = $messages_rows[ $i ];
			if ( ! isset( $row->role ) || 'user' !== $row->role ) {
				continue;
			}
			if ( self::message_row_has_image_attachments( $row ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param object $row
	 */
	protected static function message_row_has_image_attachments( $row ) {
		if ( empty( $row->attachments_json ) ) {
			return false;
		}
		$decoded = json_decode( (string) $row->attachments_json, true );
		if ( ! is_array( $decoded ) ) {
			return false;
		}
		foreach ( $decoded as $att ) {
			if ( is_array( $att ) && isset( $att['kind'] ) && 'image' === $att['kind'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Δύο κλήσεις: (1) μοντέλο όρασης μόνο για την εικόνα, (2) μοντέλο εργασίας με κείμενο + ιστορικό.
	 *
	 * @param array<string, mixed>              $settings
	 * @param array<int, object>                $messages_rows
	 * @param string                            $task
	 * @param array<int, array<string, mixed>> $api_full Πλήρες payload με εικόνες (για έλεγχο vision μοντέλου).
	 * @param int|null                          $conversation_id
	 * @return string|WP_Error|null Null αν πρέπει να συνεχίσει το κανονικό μονοπάτι.
	 */
	protected static function complete_openrouter_vision_then_task( $settings, $messages_rows, $task, array $api_full, $conversation_id = null ) {
		$last_idx = self::index_of_last_user_message( $messages_rows );
		if ( null === $last_idx || ! isset( $messages_rows[ $last_idx ] ) ) {
			return null;
		}
		$last_row = $messages_rows[ $last_idx ];
		if ( ! self::message_row_has_image_attachments( $last_row ) ) {
			return null;
		}

		$defaults    = Inventio_Um_Ai_Chat_Admin_Settings::defaults();
		$vision_slug = trim( (string) ( $settings['openrouter_analyze_model'] ?? '' ) );
		if ( '' === $vision_slug ) {
			$vision_slug = $defaults['openrouter_analyze_model'];
		}
		$vision_slug = (string) apply_filters( 'inventio_um_ai_chat_chat_vision_model', $vision_slug, $settings, $api_full );

		$vision_system = (string) apply_filters(
			'inventio_um_ai_chat_vision_chain_system',
			__( 'Είσαι βοηθός ανάλυσης εικόνας. Περιέγραψε με ακρίβεια ό,τι φαίνεται: κείμενο, αριθμούς, πίνακες, γραφήματα και δομή. Απάντησε στα ελληνικά.', 'inventio-um-ai-chat' ),
			$settings,
			$task
		);

		$vision_user_content = self::openrouter_message_content( $last_row );
		$vision_api          = array(
			array(
				'role'    => 'system',
				'content' => $vision_system,
			),
			array(
				'role'    => 'user',
				'content' => $vision_user_content,
			),
		);

		$vision_reply = Inventio_Um_Ai_Chat_OpenRouter_Client::complete( $settings, $vision_api, $vision_slug );
		if ( is_wp_error( $vision_reply ) ) {
			return $vision_reply;
		}

		$user_text = (string) $last_row->content;
		$merged    = (string) apply_filters(
			'inventio_um_ai_chat_vision_chain_merge',
			'--- ' . __( 'Αυτόματη ανάλυση εικόνας', 'inventio-um-ai-chat' ) . " ---\n\n" . trim( $vision_reply ) . "\n\n--- " . __( 'Μήνυμα / ερώτηση χρήστη', 'inventio-um-ai-chat' ) . " ---\n" . $user_text,
			$vision_reply,
			$last_row,
			$settings,
			$task
		);

		$api2       = self::build_openrouter_api_messages( $settings, $messages_rows, $merged );
		$task_model = self::pick_task_model( $settings, $task );
		$task_model = (string) apply_filters( 'inventio_um_ai_chat_vision_chain_task_model', $task_model, $settings, $task, $vision_reply );

		return self::complete_openrouter_single_pass( $settings, $api2, (string) $task, $conversation_id );
	}

	/**
	 * Επιλογή μοντέλου: εικόνες → όραση· αλλιώς μοντέλο ανά εργασία (ή κύριο μοντέλο).
	 *
	 * @param array<string, mixed>              $settings
	 * @param string                            $task
	 * @param array<int, array<string, mixed>> $api_messages Συμπεριλαμβανομένου system.
	 * @return string
	 */
	protected static function resolve_openrouter_chat_model( array $settings, $task, array $api_messages ) {
		if ( self::openrouter_messages_have_images( $api_messages ) ) {
			$defaults = Inventio_Um_Ai_Chat_Admin_Settings::defaults();
			$vision   = trim( (string) ( $settings['openrouter_analyze_model'] ?? '' ) );
			if ( '' === $vision ) {
				$vision = $defaults['openrouter_analyze_model'];
			}
			return (string) apply_filters( 'inventio_um_ai_chat_chat_vision_model', $vision, $settings, $api_messages );
		}
		return self::pick_task_model( $settings, $task );
	}

	/**
	 * Μοντέλο για κείμενο βάσει εργασίας· κενό ειδικό πεδίο → κύριο openrouter_model.
	 *
	 * @param array<string, mixed> $settings
	 * @param string                 $task
	 * @return string
	 */
	protected static function pick_task_model( array $settings, $task ) {
		$allowed = array( 'general', 'finance', 'programming', 'documents' );
		$task    = sanitize_key( (string) $task );
		if ( ! in_array( $task, $allowed, true ) ) {
			$task = 'general';
		}
		$defaults = Inventio_Um_Ai_Chat_Admin_Settings::defaults();
		$fallback = trim( (string) ( $settings['openrouter_model'] ?? '' ) );
		if ( '' === $fallback ) {
			$fallback = $defaults['openrouter_model'];
		}
		$specific = '';
		if ( 'finance' === $task ) {
			$specific = trim( (string) ( $settings['openrouter_model_finance'] ?? '' ) );
		} elseif ( 'programming' === $task ) {
			$specific = trim( (string) ( $settings['openrouter_model_programming'] ?? '' ) );
		} elseif ( 'documents' === $task ) {
			$specific = trim( (string) ( $settings['openrouter_model_documents'] ?? '' ) );
		}
		$picked = '' !== $specific ? $specific : $fallback;
		return (string) apply_filters( 'inventio_um_ai_chat_task_model', $picked, $settings, $task );
	}

	/**
	 * Αν το payload προς το OpenRouter περιέχει image_url (multimodal user turns).
	 *
	 * @param array<int, array<string, mixed>> $messages Μηνύματα μετά το system (ή συμπεριλαμβανομένου).
	 * @return bool
	 */
	protected static function openrouter_messages_have_images( $messages ) {
		foreach ( $messages as $msg ) {
			if ( empty( $msg['content'] ) || ! is_array( $msg['content'] ) ) {
				continue;
			}
			foreach ( $msg['content'] as $part ) {
				if ( is_array( $part ) && isset( $part['type'] ) && 'image_url' === $part['type'] ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * @param array<string, mixed> $settings
	 * @param object                 $conv
	 * @param string                 $latest_user_text
	 * @param array<int, object>     $messages_rows Μετά την εισαγωγή του νέου user message.
	 * @return string|WP_Error
	 */
	protected static function complete_with_cursor( $settings, $conv, $latest_user_text, $messages_rows ) {
		$sys = Inventio_Um_Ai_Chat_System_Prompt::get( $settings );
		$rag = Inventio_Um_Ai_Chat_Kb_Retrieval::build_context_block( $settings, $latest_user_text );
		if ( '' !== $rag ) {
			$sys .= "\n\n--- " . __( 'Εταιρική βάση γνώσης (RAG)', 'inventio-um-ai-chat' ) . " ---\n" . $rag;
		}

		$cursor_user_text = self::cursor_augment_latest_user_text( $latest_user_text, $messages_rows );

		if ( empty( $conv->cursor_agent_id ) ) {
			$prompt = $sys . "\n\n----\n\n" . $cursor_user_text;
			$res    = Inventio_Um_Ai_Chat_Cursor_Client::create_agent_and_run( $settings, $prompt );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			Inventio_Um_Ai_Chat_Database::update_conversation_cursor_agent( (int) $conv->id, (int) $conv->user_id, $res['agent_id'] );
			$text = Inventio_Um_Ai_Chat_Cursor_Client::stream_run_to_text( $settings, $res['agent_id'], $res['run_id'] );
			return $text;
		}

		$follow_text = $cursor_user_text;
		if ( '' !== $rag ) {
			$follow_text = __( 'Βάση γνώσης (σχετικά αποσπάσματα):', 'inventio-um-ai-chat' ) . "\n\n" . $rag . "\n\n---\n\n" . __( 'Ερώτηση χρήστη:', 'inventio-um-ai-chat' ) . "\n" . $cursor_user_text;
		}
		$run_id = Inventio_Um_Ai_Chat_Cursor_Client::create_followup_run( $settings, (string) $conv->cursor_agent_id, $follow_text );
		if ( is_wp_error( $run_id ) ) {
			return $run_id;
		}
		return Inventio_Um_Ai_Chat_Cursor_Client::stream_run_to_text( $settings, (string) $conv->cursor_agent_id, $run_id );
	}

	/**
	 * @param object $row
	 * @return array<string, mixed>
	 */
	protected static function serialize_conversation( $row ) {
		return array(
			'id'         => (int) $row->id,
			'title'      => (string) $row->title,
			'created_at' => $row->created_at,
			'updated_at' => $row->updated_at,
		);
	}

	/**
	 * @param object $row
	 * @return array<string, mixed>
	 */
	protected static function serialize_message( $row ) {
		$attachments = array();
		if ( ! empty( $row->attachments_json ) ) {
			$decoded = json_decode( (string) $row->attachments_json, true );
			if ( is_array( $decoded ) ) {
				$attachments = Inventio_Um_Ai_Chat_Chat_Attachments::serialize_for_client( $decoded );
			}
		}
		return array(
			'id'          => (int) $row->id,
			'role'        => (string) $row->role,
			'content'     => (string) $row->content,
			'attachments' => $attachments,
			'created_at'  => $row->created_at,
		);
	}

	/**
	 * Περιεχόμενο για OpenRouter (κείμενο ή multimodal).
	 *
	 * @param object $row
	 * @return string|array<int, mixed>
	 */
	protected static function openrouter_message_content( $row ) {
		$text = (string) $row->content;
		if ( 'assistant' === $row->role ) {
			return $text;
		}
		if ( empty( $row->attachments_json ) ) {
			return $text;
		}
		$decoded = json_decode( (string) $row->attachments_json, true );
		if ( ! is_array( $decoded ) || empty( $decoded ) ) {
			return $text;
		}
		return Inventio_Um_Ai_Chat_Chat_Attachments::build_openrouter_content( $text, $decoded );
	}

	/**
	 * @param string               $latest_user_text
	 * @param array<int, object>   $messages_rows
	 * @return string
	 */
	protected static function cursor_augment_latest_user_text( $latest_user_text, $messages_rows ) {
		$n = count( $messages_rows );
		if ( $n < 1 ) {
			return $latest_user_text;
		}
		$last = $messages_rows[ $n - 1 ];
		if ( ! isset( $last->role ) || 'user' !== $last->role || empty( $last->attachments_json ) ) {
			return $latest_user_text;
		}
		$decoded = json_decode( (string) $last->attachments_json, true );
		if ( ! is_array( $decoded ) || empty( $decoded ) ) {
			return $latest_user_text;
		}
		return Inventio_Um_Ai_Chat_Chat_Attachments::build_cursor_prompt_addon( $latest_user_text, $decoded );
	}

	/**
	 * Τελευταίο μήνυμα ρόλου user από τη λίστα DB rows.
	 *
	 * @param array<int, object> $messages_rows
	 * @return string
	 */
	protected static function last_user_message_content( $messages_rows ) {
		for ( $i = count( $messages_rows ) - 1; $i >= 0; $i-- ) {
			$row = $messages_rows[ $i ];
			if ( isset( $row->role ) && 'user' === $row->role ) {
				return (string) $row->content;
			}
		}
		return '';
	}

	/**
	 * Ανάλυση εικόνας (vision) ή PDF (εξαγωγή κειμένου + LLM) μέσω OpenRouter.
	 * POST multipart: πεδίο αρχείου `file`, προαιρετικά `prompt`.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function analyze_media( $request ) {
		$settings = Inventio_Um_Ai_Chat_Admin_Settings::get();
		$key      = isset( $settings['openrouter_api_key'] ) ? trim( (string) $settings['openrouter_api_key'] ) : '';
		if ( '' === $key ) {
			return new WP_Error(
				'inventio_analyze_no_key',
				__( 'Απαιτείται OpenRouter API key για ανάλυση εικόνας ή PDF.', 'inventio-um-ai-chat' ),
				array( 'status' => 400 )
			);
		}

		$file_params = $request->get_file_params();
		if ( empty( $file_params['file'] ) && ! empty( $_FILES['file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- REST validated via permission_callback + nonce.
			$file_params['file'] = $_FILES['file'];
		}
		if ( empty( $file_params['file'] ) ) {
			return new WP_Error(
				'inventio_analyze_no_file',
				__( 'Απαιτείται αρχείο στο πεδίο file (εικόνα, PDF ή Excel).', 'inventio-um-ai-chat' ),
				array( 'status' => 400 )
			);
		}

		$f = $file_params['file'];
		if ( ! is_array( $f ) || empty( $f['tmp_name'] ) ) {
			return new WP_Error(
				'inventio_analyze_bad_file',
				__( 'Μη έγκυρο upload αρχείου.', 'inventio-um-ai-chat' ),
				array( 'status' => 400 )
			);
		}

		$tmp  = (string) $f['tmp_name'];
		$name = isset( $f['name'] ) ? (string) $f['name'] : 'upload';
		$size = isset( $f['size'] ) ? (int) $f['size'] : 0;

		if ( ! is_uploaded_file( $tmp ) ) {
			return new WP_Error(
				'inventio_analyze_upload',
				__( 'Το αρχείο δεν είναι έγκυρο upload.', 'inventio-um-ai-chat' ),
				array( 'status' => 400 )
			);
		}

		$mime = Inventio_Um_Ai_Chat_Chat_Attachments::validate_analyze_upload( $tmp, $name, $size );
		if ( is_wp_error( $mime ) ) {
			return $mime;
		}
		$mime = (string) $mime;

		$task = self::get_request_task( $request );

		$prompt = $request->get_param( 'prompt' );
		if ( ! is_string( $prompt ) || '' === trim( $prompt ) ) {
			$prompt = isset( $_POST['prompt'] ) ? sanitize_text_field( wp_unslash( $_POST['prompt'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		} else {
			$prompt = sanitize_text_field( $prompt );
		}
		if ( '' === $prompt ) {
			$prompt = __( 'Ανάλυσε το περιεχόμενο και περίληψέ το στα ελληνικά.', 'inventio-um-ai-chat' );
		}

		if ( Inventio_Um_Ai_Chat_Media_Generation_Block::is_media_generation_request( $prompt, $request ) ) {
			return rest_ensure_response(
				array(
					'analysis' => Inventio_Um_Ai_Chat_Media_Generation_Block::get_refusal_message( $prompt, $request ),
					'mime'     => $mime,
					'blocked'  => true,
				)
			);
		}

		if ( 0 === strpos( $mime, 'image/' ) ) {
			$raw = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- προσωρινό upload.
			if ( false === $raw ) {
				return new WP_Error(
					'inventio_analyze_read',
					__( 'Αποτυχία ανάγνωσης αρχείου.', 'inventio-um-ai-chat' ),
					array( 'status' => 500 )
				);
			}
			$data_url = 'data:' . $mime . ';base64,' . base64_encode( $raw ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- απαιτείται για vision API.
			$messages   = array(
				array(
					'role'    => 'user',
					'content' => array(
						array(
							'type' => 'text',
							'text' => $prompt,
						),
						array(
							'type'      => 'image_url',
							'image_url' => array( 'url' => $data_url ),
						),
					),
				),
			);
		} else {
			$text = Inventio_Um_Ai_Chat_Kb_Text_Extract::from_file( $tmp, $mime );
			if ( is_wp_error( $text ) ) {
				$data = $text->get_error_data();
				if ( ! is_array( $data ) ) {
					$data = array();
				}
				if ( ! isset( $data['status'] ) ) {
					$data['status'] = 400;
				}
				return new WP_Error( $text->get_error_code(), $text->get_error_message(), $data );
			}
			$text = trim( (string) $text );
			if ( '' === $text ) {
				return new WP_Error(
					'inventio_analyze_pdf_empty',
					__( 'Δεν εξήχθη επαρκές κείμενο (πιθανό σαρωμένο PDF, κενό Excel ή πολύ μεγάλο φύλλο εκτός ορίων εξαγωγής).', 'inventio-um-ai-chat' ),
					array( 'status' => 400 )
				);
			}
			$messages = array(
				array(
					'role'    => 'user',
					'content' => $prompt . "\n\n--- " . __( 'Εξαγόμενο κείμενο από έγγραφο', 'inventio-um-ai-chat' ) . " ---\n" . $text,
				),
			);
		}

		$defaults       = Inventio_Um_Ai_Chat_Admin_Settings::defaults();
		$model_override = '';
		if ( 0 === strpos( $mime, 'image/' ) ) {
			$model_override = trim( (string) ( $settings['openrouter_analyze_model'] ?? '' ) );
			if ( '' === $model_override ) {
				$model_override = $defaults['openrouter_analyze_model'];
			}
			$model_override = (string) apply_filters( 'inventio_um_ai_chat_analyze_model', $model_override, $settings );
		} else {
			$model_override = self::pick_task_model( $settings, $task );
		}

		$reply = Inventio_Um_Ai_Chat_OpenRouter_Client::complete( $settings, $messages, $model_override );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}

		return rest_ensure_response(
			array(
				'analysis' => $reply,
				'mime'     => $mime,
			)
		);
	}

	/**
	 * Δημιουργία αρχείου xlsx / docx / pdf από κείμενο (λήψη JSON + base64).
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function export_document( $request ) {
		/*
		 * Εξαγωγή docx/xlsx/pdf + base64 στο JSON — χρειάζεται CPU/RAM· το Local συχνά έχει 30–60s max_execution_time.
		 */
		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'admin' );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 0 );
		}

		$params = $request->get_json_params();
		if ( ! is_array( $params ) ) {
			$params = array();
		}

		$format = isset( $params['format'] ) ? sanitize_key( $params['format'] ) : '';
		$title  = isset( $params['title'] ) ? sanitize_file_name( wp_unslash( $params['title'] ) ) : 'export';
		$text   = isset( $params['text'] ) ? wp_unslash( $params['text'] ) : '';
		$text   = is_string( $text ) ? $text : '';
		// Όχι sanitize_textarea_field — αφαιρεί σειρές %xx (URLs, κωδικοποιήσεις) και μπορεί να αδειάσει όλο το κείμενο.
		$text = wp_strip_all_tags( $text );
		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$text = wp_check_invalid_utf8( $text, true );
		}
		if ( '' === trim( $text ) ) {
			return new WP_Error(
				'inventio_export_empty_text',
				__( 'Κενό κείμενο για εξαγωγή — δεν βρέθηκε κείμενο μετά τον καθαρισμό.', 'inventio-um-ai-chat' ),
				array( 'status' => 400 )
			);
		}

		$rows = null;
		if ( isset( $params['rows'] ) && is_array( $params['rows'] ) ) {
			$rows = self::sanitize_export_rows( $params['rows'] );
		}

		try {
			$result = Inventio_Um_Ai_Chat_Document_Export::generate( $format, $title, $text, $rows );
		} catch ( \Throwable $e ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( 'error_log' ) ) {
				error_log( 'inventio_um_ai_chat export_document: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- μόνο σε WP_DEBUG.
			}
			return new WP_Error(
				'inventio_export_exception',
				sprintf(
					/* translators: %s: PHP exception message */
					__( 'Αποτυχία εξαγωγής αρχείου: %s', 'inventio-um-ai-chat' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$max_bytes = (int) apply_filters( 'inventio_um_ai_chat_export_max_bytes', 6 * 1024 * 1024 );
		if ( strlen( $result['body'] ) > $max_bytes ) {
			return new WP_Error(
				'inventio_export_huge',
				__( 'Το αρχείο είναι πολύ μεγάλο για λήψη μέσω API.', 'inventio-um-ai-chat' ),
				array( 'status' => 413 )
			);
		}

		return rest_ensure_response(
			array(
				'filename' => $result['filename'],
				'mime'     => $result['mime'],
				'data'     => base64_encode( $result['body'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- μεταφορά binary στο JSON.
			)
		);
	}

	/**
	 * @param array<int, mixed> $rows
	 * @return array<int, array<int, string>>
	 */
	protected static function sanitize_export_rows( array $rows ) {
		$out   = array();
		$max_r = 2000;
		$max_c = 256;
		$ri    = 0;
		foreach ( $rows as $row ) {
			if ( $ri >= $max_r ) {
				break;
			}
			if ( ! is_array( $row ) ) {
				continue;
			}
			$line = array();
			$ci   = 0;
			foreach ( $row as $cell ) {
				if ( $ci >= $max_c ) {
					break;
				}
				if ( is_numeric( $cell ) ) {
					$line[] = is_int( $cell ) || is_float( $cell ) ? (string) $cell : sanitize_text_field( (string) $cell );
				} elseif ( is_scalar( $cell ) && null !== $cell ) {
					$line[] = sanitize_text_field( (string) $cell );
				} else {
					$line[] = '';
				}
				++$ci;
			}
			$out[] = $line;
			++$ri;
		}
		return $out;
	}
}

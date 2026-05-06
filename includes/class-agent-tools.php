<?php
/**
 * Ορισμοί και εκτέλεση εργαλείων agent (OpenRouter tool calling).
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Agent_Tools {

	/**
	 * Προαιρετικό κείμενο που προστίθεται στο system prompt όταν είναι ενεργός ο agent.
	 *
	 * @return string
	 */
	public static function system_prompt_addon() {
		return <<<'TXT'

--- Agent εργαλεία (εσωτερικά του διακομιστή) ---
Έχεις πρόσβαση σε εργαλεία που δημιουργούν πραγματικά αρχεία (.pdf, .docx, .xlsx, .pptx) και τα αποθηκεύουν για τον χρήστη.
Όταν ο χρήστης ζητά εξαγωγή ή παρουσίαση, κάλεσε το κατάλληλο εργαλείο με πλήρες κείμενο/δομή — μετά εξήγησε σύντομα τι δημιουργήθηκε και δώσε τον σύνδεσμο λήψης που επιστρέφει το εργαλείο (γίνεται διαθέσιμος στο αποτέλεσμα JSON).
Μην επικολλάς binary περιεχόμενο στη συνομιλία· χρησιμοποίησε πάντα τα εργαλεία για αρχεία.
TXT;
	}

	/**
	 * OpenAI-compatible ορισμοί εργαλείων για το API.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_definitions() {
		$defs = array(
			array(
				'type'     => 'function',
				'function' => array(
					'name'        => 'export_office_file',
					'description' => 'Δημιουργεί αρχείο PDF, Word (.docx) ή Excel (.xlsx) από κείμενο ή πίνακα (γραμμές με tab ή ;). Το αρχείο αποθηκεύεται και επιστρέφεται δημόσιος σύνδεσμος λήψης.',
					'parameters'  => array(
						'type'       => 'object',
						'properties' => array(
							'format' => array(
								'type' => 'string',
								'enum' => array( 'pdf', 'docx', 'xlsx' ),
							),
							'title'  => array(
								'type'        => 'string',
								'description' => 'Βάση ονόματος αρχείου (λατινικά ή αριθμοί προτιμότερα).',
							),
							'text'   => array(
								'type'        => 'string',
								'description' => 'Πλήρες κείμενο εξαγωγής. Για Excel: γραμμές ως πίνακας με tab ή ελληνικό ερωτηματικό (;).',
							),
						),
						'required'   => array( 'format', 'title', 'text' ),
					),
				),
			),
			array(
				'type'     => 'function',
				'function' => array(
					'name'        => 'create_presentation',
					'description' => 'Δημιουργεί αρχείο PowerPoint (.pptx) με διαφάνειες (τίτλος + κουκίδες ανά διαφάνεια). Επιστρέφει σύνδεσμο λήψης.',
					'parameters'  => array(
						'type'       => 'object',
						'properties' => array(
							'presentation_title' => array(
								'type'        => 'string',
								'description' => 'Συνολικός τίτλος παρουσίασης (μεταδεδομένα).',
							),
							'slides'             => array(
								'type'        => 'array',
								'description' => 'Λίστα διαφανειών.',
								'items'       => array(
									'type'       => 'object',
									'properties' => array(
										'title'   => array( 'type' => 'string' ),
										'bullets' => array(
											'type'  => 'array',
											'items' => array( 'type' => 'string' ),
										),
									),
									'required' => array( 'title', 'bullets' ),
								),
							),
						),
						'required'   => array( 'presentation_title', 'slides' ),
					),
				),
			),
		);

		return apply_filters( 'inventio_um_ai_chat_agent_tool_definitions', $defs );
	}

	/**
	 * @param string               $name             Όνομα συνάρτησης εργαλείου.
	 * @param string               $arguments_json   JSON από το μοντέλο.
	 * @param array<string, mixed> $context          user_id, conversation_id, settings.
	 * @return string Κείμενο αποτελέσματος για το μήνυμα role=tool (συνήθως JSON).
	 */
	public static function execute( $name, $arguments_json, array $context ) {
		$args = json_decode( (string) $arguments_json, true );
		if ( ! is_array( $args ) ) {
			return wp_json_encode(
				array(
					'ok'      => false,
					'error'   => 'invalid_json_arguments',
					'message' => __( 'Μη έγκυρα ορίσματα JSON στο εργαλείο.', 'inventio-um-ai-chat' ),
				),
				JSON_UNESCAPED_UNICODE
			);
		}

		$uid = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : 0;
		$cid = isset( $context['conversation_id'] ) ? absint( $context['conversation_id'] ) : 0;
		if ( ! $uid ) {
			return wp_json_encode(
				array(
					'ok'    => false,
					'error' => 'no_user',
				),
				JSON_UNESCAPED_UNICODE
			);
		}

		switch ( $name ) {
			case 'export_office_file':
				return self::tool_export_office_file( $args, $uid, $cid );
			case 'create_presentation':
				return self::tool_create_presentation( $args, $uid, $cid );
			default:
				return wp_json_encode(
					array(
						'ok'    => false,
						'error' => 'unknown_tool',
						'name'  => $name,
					),
					JSON_UNESCAPED_UNICODE
				);
		}
	}

	/**
	 * @param array<string, mixed> $args
	 * @param int                  $uid
	 * @param int                  $cid
	 * @return string
	 */
	protected static function tool_export_office_file( array $args, $uid, $cid ) {
		$format = isset( $args['format'] ) ? sanitize_key( $args['format'] ) : '';
		$title  = isset( $args['title'] ) ? sanitize_file_name( (string) $args['title'] ) : 'export';
		$text   = isset( $args['text'] ) ? wp_strip_all_tags( (string) $args['text'] ) : '';
		if ( '' === $title ) {
			$title = 'export';
		}
		if ( '' === trim( $text ) ) {
			return wp_json_encode(
				array(
					'ok'    => false,
					'error' => 'empty_text',
				),
				JSON_UNESCAPED_UNICODE
			);
		}

		$result = Inventio_Um_Ai_Chat_Document_Export::generate( $format, $title, $text, null );
		if ( is_wp_error( $result ) ) {
			return wp_json_encode(
				array(
					'ok'      => false,
					'error'   => $result->get_error_code(),
					'message' => $result->get_error_message(),
				),
				JSON_UNESCAPED_UNICODE
			);
		}

		$saved = self::save_artifact(
			$uid,
			$cid,
			$result['filename'],
			$result['body'],
			$result['mime']
		);
		if ( is_wp_error( $saved ) ) {
			return wp_json_encode(
				array(
					'ok'      => false,
					'error'   => $saved->get_error_code(),
					'message' => $saved->get_error_message(),
				),
				JSON_UNESCAPED_UNICODE
			);
		}

		return wp_json_encode(
			array_merge(
				array( 'ok' => true ),
				$saved
			),
			JSON_UNESCAPED_UNICODE
		);
	}

	/**
	 * @param array<string, mixed> $args
	 * @param int                  $uid
	 * @param int                  $cid
	 * @return string
	 */
	protected static function tool_create_presentation( array $args, $uid, $cid ) {
		if ( ! class_exists( '\PhpOffice\PhpPresentation\PhpPresentation' ) ) {
			return wp_json_encode(
				array(
					'ok'      => false,
					'error'   => 'missing_phppresentation',
					'message' => __( 'Εγκαταστήστε το phpoffice/phppresentation μέσω Composer στο plugin.', 'inventio-um-ai-chat' ),
				),
				JSON_UNESCAPED_UNICODE
			);
		}

		if ( ! extension_loaded( 'zip' ) || ! class_exists( 'ZipArchive', false ) ) {
			return wp_json_encode(
				array(
					'ok'      => false,
					'error'   => 'missing_zip',
					'message' => __( 'Απαιτείται επέκταση PHP zip για αρχεία .pptx.', 'inventio-um-ai-chat' ),
				),
				JSON_UNESCAPED_UNICODE
			);
		}

		$pres_title = isset( $args['presentation_title'] ) ? sanitize_file_name( (string) $args['presentation_title'] ) : 'presentation';
		if ( '' === $pres_title ) {
			$pres_title = 'presentation';
		}
		$slides = isset( $args['slides'] ) && is_array( $args['slides'] ) ? $args['slides'] : array();
		if ( empty( $slides ) ) {
			return wp_json_encode(
				array(
					'ok'    => false,
					'error' => 'no_slides',
				),
				JSON_UNESCAPED_UNICODE
			);
		}

		try {
			$presentation = new \PhpOffice\PhpPresentation\PhpPresentation();
			$presentation->removeSlideByIndex( 0 );

			foreach ( $slides as $slide_data ) {
				if ( ! is_array( $slide_data ) ) {
					continue;
				}
				$st = isset( $slide_data['title'] ) ? (string) $slide_data['title'] : '';
				$bs = isset( $slide_data['bullets'] ) && is_array( $slide_data['bullets'] ) ? $slide_data['bullets'] : array();

				$slide = $presentation->createSlide();

				$title_shape = $slide->createRichTextShape()
					->setHeight( 80 )
					->setWidth( 900 )
					->setOffsetX( 40 )
					->setOffsetY( 30 );
				$title_shape->getActiveParagraph()->createTextRun( $st )->getFont()->setBold( true )->setSize( 22 );

				$body_shape = $slide->createRichTextShape()
					->setHeight( 380 )
					->setWidth( 900 )
					->setOffsetX( 40 )
					->setOffsetY( 120 );

				$first = true;
				foreach ( $bs as $bullet ) {
					if ( ! is_scalar( $bullet ) ) {
						continue;
					}
					$line = '• ' . sanitize_text_field( (string) $bullet );
					if ( $first ) {
						$body_shape->getActiveParagraph()->createTextRun( $line )->getFont()->setSize( 14 );
						$first = false;
					} else {
						$body_shape->createParagraph()->createTextRun( $line )->getFont()->setSize( 14 );
					}
				}
			}

			$tmp = Inventio_Um_Ai_Chat_Document_Export::temp_file( 'inv-pptx-' );
			if ( ! $tmp ) {
				return wp_json_encode(
					array(
						'ok'    => false,
						'error' => 'temp_fail',
					),
					JSON_UNESCAPED_UNICODE
				);
			}

			$writer = \PhpOffice\PhpPresentation\IOFactory::createWriter( $presentation, 'PowerPoint2007' );
			$writer->save( $tmp );
			$binary = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			@unlink( $tmp );

			if ( false === $binary || '' === $binary ) {
				return wp_json_encode(
					array(
						'ok'    => false,
						'error' => 'write_failed',
					),
					JSON_UNESCAPED_UNICODE
				);
			}

			$filename = $pres_title . '.pptx';
			$saved    = self::save_artifact(
				$uid,
				$cid,
				$filename,
				$binary,
				'application/vnd.openxmlformats-officedocument.presentationml.presentation'
			);
			if ( is_wp_error( $saved ) ) {
				return wp_json_encode(
					array(
						'ok'      => false,
						'error'   => $saved->get_error_code(),
						'message' => $saved->get_error_message(),
					),
					JSON_UNESCAPED_UNICODE
				);
			}

			return wp_json_encode(
				array_merge(
					array( 'ok' => true ),
					$saved
				),
				JSON_UNESCAPED_UNICODE
			);
		} catch ( \Throwable $e ) {
			return wp_json_encode(
				array(
					'ok'      => false,
					'error'   => 'pptx_exception',
					'message' => $e->getMessage(),
				),
				JSON_UNESCAPED_UNICODE
			);
		}
	}

	/**
	 * @param int    $uid
	 * @param int    $conversation_id
	 * @param string $filename
	 * @param string $binary
	 * @param string $mime
	 * @return array<string, string>|WP_Error url, filename, mime
	 */
	protected static function save_artifact( $uid, $conversation_id, $filename, $binary, $mime ) {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'inventio_agent_upload', $upload['error'] );
		}

		$subdir = '/inventio-ai-chat/' . $uid . '/' . max( 0, (int) $conversation_id );
		$dir    = $upload['basedir'] . $subdir;
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'inventio_agent_mkdir', __( 'Αποτυχία δημιουργίας φακέλου.', 'inventio-um-ai-chat' ) );
		}

		$safe = sanitize_file_name( $filename );
		if ( '' === $safe ) {
			$safe = 'file-' . wp_generate_password( 8, false ) . '.bin';
		}
		$safe = wp_unique_filename( $dir, $safe );
		$path = $dir . '/' . $safe;

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- binary artifact.
		if ( false === file_put_contents( $path, $binary ) ) {
			return new WP_Error( 'inventio_agent_write', __( 'Αποτυχία εγγραφής αρχείου.', 'inventio-um-ai-chat' ) );
		}

		$url = $upload['baseurl'] . $subdir . '/' . $safe;

		return array(
			'url'      => $url,
			'filename' => $safe,
			'mime'     => $mime,
		);
	}
}

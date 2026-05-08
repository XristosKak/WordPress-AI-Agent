<?php
/**
 * Συνημμένα στο chat — εικόνες & έγγραφα (χωρίς εκτελέσιμα).
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Chat_Attachments {

	const MAX_FILES      = 10;
	/** Προεπιλογή 150 MB ανά αρχείο. Φίλτρο: inventio_um_ai_chat_max_attachment_bytes */
	const MAX_FILE_BYTES = 157286400;

	/**
	 * Μέγιστο μέγεθος συνημμένου (analyze + μηνύματα).
	 *
	 * @return int
	 */
	public static function max_file_bytes() {
		return (int) apply_filters(
			'inventio_um_ai_chat_max_attachment_bytes',
			(int) self::MAX_FILE_BYTES
		);
	}

	/**
	 * Ανάγνωση ορίου για μηνύματα (π.χ. UI).
	 *
	 * @return string Π.χ. «150 MB» (τοπικοποιημένο).
	 */
	public static function max_file_bytes_formatted() {
		return size_format( self::max_file_bytes() );
	}

	/**
	 * Μήνυμα όταν ένα αρχείο ξεπερνά το όριο ανά αρχείο.
	 *
	 * @param string $original_name Κενό για γενικό μήνυμα.
	 * @return string
	 */
	public static function error_file_too_large( $original_name = '' ) {
		$limit = self::max_file_bytes_formatted();
		$name  = is_string( $original_name ) ? trim( $original_name ) : '';
		if ( '' !== $name ) {
			$display = sanitize_file_name( $name );
			if ( '' === $display ) {
				$display = $name;
			}
			return sprintf(
				/* translators: 1: file name, 2: max size e.g. 150 MB */
				__( 'Το αρχείο «%1$s» υπερβαίνει το μέγιστο όριο ανά αρχείο (%2$s).', 'inventio-um-ai-chat' ),
				$display,
				$limit
			);
		}
		return sprintf(
			/* translators: %s: max size e.g. 150 MB */
			__( 'Ένα αρχείο υπερβαίνει το μέγιστο όριο ανά αρχείο (%s).', 'inventio-um-ai-chat' ),
			$limit
		);
	}

	/** @var array<string, true> */
	protected static $blocked_extensions = array(
		'exe' => true,
		'bat' => true,
		'cmd' => true,
		'com' => true,
		'scr' => true,
		'pif' => true,
		'msi' => true,
		'dll' => true,
		'vbs' => true,
		'ps1' => true,
		'reg' => true,
		'app' => true,
		'deb' => true,
		'rpm' => true,
		'dmg' => true,
		'jar' => true,
		'hta' => true,
		'wsf' => true,
		'drv' => true,
		'sys' => true,
	);

	/**
	 * MIME για το endpoint analyze-media (εικόνα, PDF, Excel).
	 *
	 * @return array<string, true>
	 */
	public static function analyze_mimes() {
		$m = array(
			'image/jpeg'       => true,
			'image/png'        => true,
			'image/gif'        => true,
			'image/webp'       => true,
			'image/heic'       => true,
			'image/heif'       => true,
			'application/pdf'  => true,
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => true,
			'application/vnd.ms-excel' => true,
		);
		return apply_filters( 'inventio_um_ai_chat_analyze_mimes', $m );
	}

	/**
	 * Έλεγχος προσωρινού αρχείου για analyze-media.
	 *
	 * @param string $tmp_path Πλήρες path προσωρινού αρχείου.
	 * @param string $original_name
	 * @param int    $file_size
	 * @return string|WP_Error MIME
	 */
	public static function validate_analyze_upload( $tmp_path, $original_name, $file_size ) {
		if ( (int) $file_size > self::max_file_bytes() ) {
			return new WP_Error(
				'inventio_analyze_large',
				self::error_file_too_large( $original_name ),
				array( 'status' => 400 )
			);
		}
		$ext = strtolower( (string) pathinfo( $original_name, PATHINFO_EXTENSION ) );
		if ( isset( self::$blocked_extensions[ $ext ] ) ) {
			return new WP_Error(
				'inventio_analyze_blocked',
				__( 'Μη επιτρεπόμενος τύπος αρχείου.', 'inventio-um-ai-chat' ),
				array( 'status' => 400 )
			);
		}
		$white = self::analyze_mimes();
		return self::detect_mime_for_whitelist( $tmp_path, $original_name, $white );
	}

	/**
	 * @param string               $tmp_path
	 * @param string               $filename
	 * @param array<string, true>  $whitelist
	 * @return string|WP_Error
	 */
	protected static function detect_mime_for_whitelist( $tmp_path, $filename, array $whitelist ) {
		if ( function_exists( 'wp_check_filetype_and_ext' ) ) {
			$chk = wp_check_filetype_and_ext( $tmp_path, $filename );
			if ( ! empty( $chk['type'] ) ) {
				$t = strtolower( $chk['type'] );
				if ( ! empty( $whitelist[ $t ] ) ) {
					return $t;
				}
			}
		}
		if ( function_exists( 'mime_content_type' ) ) {
			$t = mime_content_type( $tmp_path );
			if ( $t ) {
				$t = strtolower( $t );
				if ( ! empty( $whitelist[ $t ] ) ) {
					return $t;
				}
			}
		}
		return new WP_Error(
			'inventio_analyze_mime',
			__( 'Επιτρέπονται εικόνες, PDF ή Excel (xlsx/xls).', 'inventio-um-ai-chat' ),
			array( 'status' => 400 )
		);
	}

	public static function allowed_mimes() {
		$m = array(
			'image/jpeg'       => true,
			'image/png'        => true,
			'image/gif'        => true,
			'image/webp'       => true,
			'image/heic'       => true,
			'image/heif'       => true,
			'application/pdf'  => true,
			'text/plain'       => true,
			'text/markdown'    => true,
			'text/csv'         => true,
			'text/html'        => true,
			'application/json' => true,
			'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => true,
			'application/msword' => true,
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => true,
			'application/vnd.ms-excel' => true,
		);
		return apply_filters( 'inventio_um_ai_chat_allowed_attachment_mimes', $m );
	}

	/**
	 * Αποθήκευση αρχείων από REST upload μετά τη δημιουργία μηνύματος.
	 *
	 * @param WP_REST_Request $request
	 * @param int             $user_id
	 * @param int             $conversation_id
	 * @param int             $message_id
	 * @return string JSON ή WP_Error
	 */
	public static function ingest_from_request( $request, $user_id, $conversation_id, $message_id ) {
		$params = $request->get_file_params();
		if ( empty( $params['attachments'] ) && ! empty( $_FILES['attachments'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- REST nonce verified upstream.
			$params['attachments'] = $_FILES['attachments'];
		}
		if ( empty( $params['attachments'] ) ) {
			return wp_json_encode( array() );
		}

		$files = self::normalize_files_input( $params['attachments'] );
		if ( empty( $files ) ) {
			return wp_json_encode( array() );
		}

		if ( count( $files ) > self::MAX_FILES ) {
			return new WP_Error(
				'inventio_attach_many',
				sprintf(
					/* translators: %d: max files */
					__( 'Μέχρι %d αρχεία ανά μήνυμα.', 'inventio-um-ai-chat' ),
					self::MAX_FILES
				),
				array( 'status' => 400 )
			);
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return new WP_Error( 'inventio_upload_dir', $upload['error'], array( 'status' => 500 ) );
		}

		$subdir = '/inventio-um-ai-chat/' . absint( $user_id ) . '/' . absint( $conversation_id ) . '/' . absint( $message_id );
		$dir    = $upload['basedir'] . $subdir;
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'inventio_mkdir', __( 'Αποτυχία δημιουργίας φακέλου.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
		}

		$meta = array();

		foreach ( $files as $file ) {
			if ( ! isset( $file['tmp_name'], $file['name'], $file['size'], $file['error'] ) ) {
				continue;
			}
			if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
				return new WP_Error( 'inventio_upload_err', __( 'Σφάλμα ανεβάσματος αρχείου.', 'inventio-um-ai-chat' ), array( 'status' => 400 ) );
			}

			$name = (string) $file['name'];
			$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( isset( self::$blocked_extensions[ $ext ] ) ) {
				return new WP_Error(
					'inventio_blocked_ext',
					sprintf(
						/* translators: %s: filename */
						__( 'Μη επιτρεπόμενος τύπος αρχείου: %s', 'inventio-um-ai-chat' ),
						$name
					),
					array( 'status' => 400 )
				);
			}

			if ( (int) $file['size'] > self::max_file_bytes() ) {
				return new WP_Error(
					'inventio_attach_large',
					self::error_file_too_large( $name ),
					array( 'status' => 400 )
				);
			}

			$mime = self::detect_mime( $file['tmp_name'], $name );
			if ( is_wp_error( $mime ) ) {
				return $mime;
			}

			$allowed = self::allowed_mimes();
			if ( empty( $allowed[ $mime ] ) ) {
				return new WP_Error(
					'inventio_mime',
					sprintf(
						/* translators: %s: mime type */
						__( 'Μη υποστηριζόμενος τύπος αρχείου (%s).', 'inventio-um-ai-chat' ),
						$mime
					),
					array( 'status' => 400 )
				);
			}

			$safe_base = sanitize_file_name( pathinfo( $name, PATHINFO_FILENAME ) );
			if ( '' === $safe_base ) {
				$safe_base = 'file';
			}
			$safe_ext = $ext ? '.' . preg_replace( '/[^a-z0-9]/i', '', $ext ) : '';
			$dest_name = $safe_base . $safe_ext;
			$suffix    = 1;
			while ( file_exists( $dir . '/' . $dest_name ) ) {
				$dest_name = $safe_base . '-' . $suffix . $safe_ext;
				++$suffix;
			}

			$dest_path = $dir . '/' . $dest_name;
			if ( ! move_uploaded_file( $file['tmp_name'], $dest_path ) ) {
				return new WP_Error( 'inventio_move', __( 'Αποτυχία αποθήκευσης αρχείου.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
			}

			$kind = ( 0 === strpos( $mime, 'image/' ) ) ? 'image' : 'file';

			$item = array(
				'kind' => $kind,
				'name' => $name,
				'mime' => $mime,
				'rel'  => ltrim( $subdir . '/' . $dest_name, '/' ),
			);

			if ( 'file' === $kind ) {
				$extracted = Inventio_Um_Ai_Chat_Kb_Text_Extract::from_file( $dest_path, $mime );
				if ( is_wp_error( $extracted ) ) {
					if ( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document' === $mime ) {
						$extracted = self::extract_docx_plain( $dest_path );
					}
				}
				if ( is_wp_error( $extracted ) ) {
					$item['extract_error'] = $extracted->get_error_message();
					$item['extracted']     = '';
				} else {
					$item['extracted'] = mb_substr( $extracted, 0, 120000 );
				}
			}

			$meta[] = $item;
		}

		$json = wp_json_encode( $meta );
		return false !== $json ? $json : new WP_Error( 'inventio_json', __( 'Σφάλμα κωδικοποίησης.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
	}

	/**
	 * @param array<string, mixed> $input Στοιχείο από $_FILES['attachments'] (ενιαίο ή πίνακας).
	 * @return array<int, array<string, mixed>>
	 */
	protected static function normalize_files_input( $input ) {
		if ( isset( $input['tmp_name'] ) && is_array( $input['tmp_name'] ) ) {
			$out = array();
			foreach ( $input['tmp_name'] as $i => $tmp ) {
				$out[] = array(
					'name'     => isset( $input['name'][ $i ] ) ? $input['name'][ $i ] : '',
					'type'     => isset( $input['type'][ $i ] ) ? $input['type'][ $i ] : '',
					'tmp_name' => $tmp,
					'error'    => isset( $input['error'][ $i ] ) ? $input['error'][ $i ] : UPLOAD_ERR_NO_FILE,
					'size'     => isset( $input['size'][ $i ] ) ? $input['size'][ $i ] : 0,
				);
			}
			return array_values(
				array_filter(
					$out,
					static function ( $f ) {
						return ! empty( $f['tmp_name'] ) && UPLOAD_ERR_OK === (int) $f['error'];
					}
				)
			);
		}

		if ( ! empty( $input['tmp_name'] ) && is_string( $input['tmp_name'] ) ) {
			return array( $input );
		}

		return array();
	}

	/**
	 * @param string $tmp_path
	 * @param string $filename
	 * @return string|WP_Error MIME
	 */
	protected static function detect_mime( $tmp_path, $filename ) {
		$allowed = self::allowed_mimes();
		if ( function_exists( 'wp_check_filetype_and_ext' ) ) {
			$chk = wp_check_filetype_and_ext( $tmp_path, $filename );
			if ( ! empty( $chk['type'] ) ) {
				$t = strtolower( $chk['type'] );
				if ( ! empty( $allowed[ $t ] ) ) {
					return $t;
				}
			}
		}
		if ( function_exists( 'mime_content_type' ) ) {
			$t = mime_content_type( $tmp_path );
			if ( $t ) {
				$t = strtolower( $t );
				if ( ! empty( $allowed[ $t ] ) ) {
					return $t;
				}
			}
		}
		return new WP_Error( 'inventio_mime_unknown', __( 'Δεν αναγνωρίστηκε ή δεν επιτρέπεται ο τύπος του αρχείου.', 'inventio-um-ai-chat' ), array( 'status' => 400 ) );
	}

	/**
	 * @param string $path
	 * @return string|WP_Error
	 */
	protected static function extract_docx_plain( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'inventio_docx', __( 'Η PHP ZipArchive δεν είναι διαθέσιμη για DOCX.', 'inventio-um-ai-chat' ) );
		}
		$z = new ZipArchive();
		if ( true !== $z->open( $path ) ) {
			return new WP_Error( 'inventio_docx', __( 'Δεν ανοίγει το DOCX.', 'inventio-um-ai-chat' ) );
		}
		$xml = $z->getFromName( 'word/document.xml' );
		$z->close();
		if ( false === $xml || '' === $xml ) {
			return new WP_Error( 'inventio_docx', __( 'Κενό DOCX.', 'inventio-um-ai-chat' ) );
		}
		$txt = wp_strip_all_tags( str_replace( '</w:p>', "\n", $xml ) );
		return trim( $txt );
	}

	/**
	 * Περιεχόμενο μηνύματος για OpenRouter (κείμενο ή multimodal πίνακας).
	 *
	 * @param string               $text
	 * @param array<int, mixed>    $attachments Μετα-δεδομένα από JSON.
	 * @return string|array<int, mixed>
	 */
	public static function build_openrouter_content( $text, array $attachments ) {
		if ( empty( $attachments ) ) {
			return $text;
		}

		$upload = wp_upload_dir();
		$parts  = array();

		$header = trim( (string) $text );
		if ( '' !== $header ) {
			$parts[] = array(
				'type' => 'text',
				'text' => $header,
			);
		}

		foreach ( $attachments as $att ) {
			if ( ! is_array( $att ) ) {
				continue;
			}
			$kind = isset( $att['kind'] ) ? $att['kind'] : '';
			$name = isset( $att['name'] ) ? $att['name'] : '';

			if ( 'file' === $kind && ! empty( $att['extracted'] ) ) {
				$parts[] = array(
					'type' => 'text',
					'text' => '[' . __( 'Αρχείο', 'inventio-um-ai-chat' ) . ': ' . $name . "]\n" . $att['extracted'],
				);
			} elseif ( 'file' === $kind && ! empty( $att['extract_error'] ) ) {
				$parts[] = array(
					'type' => 'text',
					'text' => '[' . $name . '] (' . $att['extract_error'] . ')',
				);
			}

			if ( 'image' === $kind && ! empty( $att['rel'] ) ) {
				$full = $upload['basedir'] . '/' . str_replace( '\\', '/', $att['rel'] );
				if ( is_readable( $full ) ) {
					$data = file_get_contents( $full ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
					if ( false !== $data && '' !== $data ) {
						$mime = isset( $att['mime'] ) ? $att['mime'] : 'image/jpeg';
						$b64  = base64_encode( $data );
						$parts[] = array(
							'type'      => 'image_url',
							'image_url' => array(
								'url' => 'data:' . $mime . ';base64,' . $b64,
							),
						);
					}
				}
			}
		}

		if ( empty( $parts ) ) {
			return $text;
		}

		if ( 1 === count( $parts ) && 'text' === $parts[0]['type'] ) {
			return $parts[0]['text'];
		}

		return $parts;
	}

	/**
	 * Κείμενο για Cursor (χωρίς vision) — εξαγωγές + σημείωση για εικόνες.
	 *
	 * @param string               $text
	 * @param array<int, mixed>    $attachments
	 * @return string
	 */
	public static function build_cursor_prompt_addon( $text, array $attachments ) {
		if ( empty( $attachments ) ) {
			return $text;
		}
		$chunks = array();
		foreach ( $attachments as $att ) {
			if ( ! is_array( $att ) ) {
				continue;
			}
			if ( 'image' === ( $att['kind'] ?? '' ) ) {
				$n        = isset( $att['name'] ) ? $att['name'] : '';
				$chunks[] = '[' . __( 'Εικόνα συνημμένη', 'inventio-um-ai-chat' ) . ': ' . $n . '] — ' . __( 'δεν εμφανίζονται pixels σε αυτό το κανάλι· περιγράψτε αν χρειάζεται ανάλυση εικόνας μέσω OpenRouter.', 'inventio-um-ai-chat' );
			}
			if ( 'file' === ( $att['kind'] ?? '' ) && ! empty( $att['extracted'] ) ) {
				$n        = isset( $att['name'] ) ? $att['name'] : '';
				$chunks[] = '[' . __( 'Αρχείο', 'inventio-um-ai-chat' ) . ': ' . $n . "]\n" . $att['extracted'];
			}
		}
		if ( empty( $chunks ) ) {
			return $text;
		}
		$block = implode( "\n\n---\n\n", $chunks );
		return trim( $text ) !== ''
			? $text . "\n\n---\n\n" . $block
			: $block;
	}

	/**
	 * Διαγραφή φακέλου συνημμένων συνομιλίας.
	 *
	 * @param int $conversation_id
	 * @param int $user_id
	 */
	/**
	 * Φάκελος συνημμένων ενός μηνύματος (rollback μετά από σφάλμα).
	 *
	 * @param int $conversation_id
	 * @param int $user_id
	 * @param int $message_id
	 */
	public static function delete_message_folder( $conversation_id, $user_id, $message_id ) {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return;
		}
		$dir = $upload['basedir'] . '/inventio-um-ai-chat/' . absint( $user_id ) . '/' . absint( $conversation_id ) . '/' . absint( $message_id );
		self::recursive_delete( $dir );
	}

	public static function delete_conversation_files( $conversation_id, $user_id ) {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return;
		}
		$dir = $upload['basedir'] . '/inventio-um-ai-chat/' . absint( $user_id ) . '/' . absint( $conversation_id );
		self::recursive_delete( $dir );
	}

	/**
	 * @param string $dir
	 */
	protected static function recursive_delete( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		if ( false === $items ) {
			return;
		}
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				self::recursive_delete( $path );
			} else {
				wp_delete_file( $path );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Δημόσια URLs για το frontend (χωρίς ευαίσθητα δεδομένα).
	 *
	 * @param array<int, mixed>|null $attachments
	 * @return array<int, array<string, string>>
	 */
	public static function serialize_for_client( $attachments ) {
		if ( null === $attachments || ! is_array( $attachments ) ) {
			return array();
		}
		$upload = wp_upload_dir();
		$base   = trailingslashit( $upload['baseurl'] );
		$out    = array();
		foreach ( $attachments as $att ) {
			if ( ! is_array( $att ) || empty( $att['rel'] ) ) {
				continue;
			}
			$url = $base . str_replace( '\\', '/', $att['rel'] );
			$out[] = array(
				'name' => isset( $att['name'] ) ? (string) $att['name'] : '',
				'mime' => isset( $att['mime'] ) ? (string) $att['mime'] : '',
				'kind' => isset( $att['kind'] ) ? (string) $att['kind'] : 'file',
				'url'  => esc_url_raw( $url ),
			);
		}
		return $out;
	}
}

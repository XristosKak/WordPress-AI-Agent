<?php
/**
 * Δημιουργία αρχείων Excel / Word / PDF από κείμενο (λήψη από το chat).
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Document_Export {

	const MAX_TEXT_CHARS = 500000;

	/**
	 * Καθαρισμός συμβολοσειράς για OOXML (Word/Excel): χαρακτήρες εκτός XML 1.0 ή κατεστραμμένα UTF-8
	 * κάνουν το Word να αναφέρει «Word experienced an error trying to open the file».
	 *
	 * @param string $s Ακατέργαστο κείμενο (π.χ. από LLM με ελέγχους/NUL).
	 * @return string
	 */
	protected static function sanitize_ooxml_string( $s ) {
		$s = (string) $s;
		if ( '' === $s ) {
			return '';
		}
		// Προτιμούμε scrub UTF-8 του WordPress — το iconv σε ορισμένα Windows/PHP μπορεί να «φάει» έγκυρο κείμενο.
		if ( function_exists( 'wp_check_invalid_utf8' ) ) {
			$s = wp_check_invalid_utf8( $s, true );
		} elseif ( function_exists( 'iconv' ) ) {
			$converted = @iconv( 'UTF-8', 'UTF-8//IGNORE', $s );
			if ( false !== $converted ) {
				$s = $converted;
			}
		}
		// XML 1.0: απαγορευμένοι έλεγχοι εκτός tab (9), LF (10), CR (13).
		$s = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $s );
		// Μη-χαρακτήρες U+FFFE / U+FFFF (σημασιολογικά XML). Δεν χρησιμοποιούμε surrogate στο regex:
		// το PCRE2 απορρίπτει patterns με U+D800–U+DFFF· σε έγκυρο UTF-8 δεν υπάρχουν surrogates πάντως.
		if ( function_exists( 'mb_check_encoding' ) && mb_check_encoding( $s, 'UTF-8' ) ) {
			$s = preg_replace( '/\x{FFFE}|\x{FFFF}/u', '', $s );
		}
		return $s;
	}

	/**
	 * Προσωρινό αρχείο για εγγραφή βιβλιοθηκών.
	 * Η `wp_tempnam()` ορίζεται στο `wp-admin/includes/file.php` — σε REST/cron δεν φορτώνει πάντα.
	 *
	 * @param string $prefix Πρόθεμα (π.χ. inv-xlsx-).
	 * @return string|false Απόλυτη διαδρομή ή false.
	 */
	public static function temp_file( $prefix ) {
		if ( ! function_exists( 'wp_tempnam' ) && defined( 'ABSPATH' ) ) {
			$admin_file = ABSPATH . 'wp-admin/includes/file.php';
			if ( is_readable( $admin_file ) ) {
				require_once $admin_file;
			}
		}
		if ( function_exists( 'wp_tempnam' ) ) {
			$p = wp_tempnam( $prefix );
			return $p ? $p : false;
		}
		$dir = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
		$p   = @tempnam( $dir, 'inv' );
		return $p ? $p : false;
	}

	/**
	 * @param string               $format xlsx|docx|pdf
	 * @param string               $title Βάση ονόματος αρχείου (χωρίς κατάληξη).
	 * @param string               $text Κείμενο απάντησης βοηθού.
	 * @param array<int, mixed>|null $rows Προαιρετικά για xlsx: πίνακας γραμμών (πίνακας κελιών).
	 * @return array{filename: string, mime: string, body: string}|WP_Error body = raw binary.
	 */
	public static function generate( $format, $title, $text, $rows = null ) {
		$format = strtolower( sanitize_key( (string) $format ) );
		$title  = sanitize_file_name( (string) $title );
		if ( '' === $title ) {
			$title = 'export';
		}
		$text = (string) $text;
		if ( strlen( $text ) > self::MAX_TEXT_CHARS ) {
			return new WP_Error(
				'inventio_export_long',
				__( 'Το κείμενο είναι πολύ μεγάλο για εξαγωγή.', 'inventio-um-ai-chat' ),
				array( 'status' => 400 )
			);
		}

		switch ( $format ) {
			case 'xlsx':
				return self::build_xlsx( $title, $text, $rows );
			case 'docx':
				return self::build_docx( $title, $text );
			case 'pdf':
				return self::build_pdf( $title, $text );
			default:
				return new WP_Error(
					'inventio_export_format',
					__( 'Μη έγκυρη μορφή. Χρησιμοποιήστε xlsx, docx ή pdf.', 'inventio-um-ai-chat' ),
					array( 'status' => 400 )
				);
		}
	}

	/**
	 * @param array<int, mixed>|null $rows
	 * @return array{filename: string, mime: string, body: string}|WP_Error
	 */
	protected static function build_xlsx( $title, $text, $rows ) {
		if ( ! class_exists( '\PhpOffice\PhpSpreadsheet\Spreadsheet' ) ) {
			return new WP_Error(
				'inventio_export_lib',
				__( 'Λείπει η βιβλιοθήκη PhpSpreadsheet (Composer στο plugin).', 'inventio-um-ai-chat' ),
				array( 'status' => 503 )
			);
		}

		if ( ! extension_loaded( 'zip' ) || ! class_exists( 'ZipArchive', false ) ) {
			return new WP_Error(
				'inventio_export_zip',
				__( 'Η επέκταση PHP zip δεν είναι ενεργή — απαιτείται για Excel (.xlsx). Ενεργοποιήστε extension=zip στο php.ini.', 'inventio-um-ai-chat' ),
				array( 'status' => 503 )
			);
		}

		$data = self::normalize_rows( $rows, $text );
		if ( empty( $data ) ) {
			return new WP_Error(
				'inventio_export_empty',
				__( 'Κενό περιεχόμενο για Excel.', 'inventio-um-ai-chat' ),
				array( 'status' => 400 )
			);
		}

		$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
		$sheet       = $spreadsheet->getActiveSheet();
		$sheet->fromArray( $data, null, 'A1', true );

		$tmp = self::temp_file( 'inv-xlsx-' );
		if ( ! $tmp ) {
			return new WP_Error( 'inventio_export_tmp', __( 'Προσωρινό αρχείο.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
		}
		$writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx( $spreadsheet );
		$writer->save( $tmp );
		$body = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		@unlink( $tmp );
		$spreadsheet->disconnectWorksheets();
		unset( $spreadsheet );

		if ( false === $body ) {
			return new WP_Error( 'inventio_export_read', __( 'Αποτυχία ανάγνωσης αρχείου.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
		}

		return array(
			'filename' => $title . '.xlsx',
			'mime'     => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'body'     => $body,
		);
	}

	/**
	 * @param array<int, mixed>|null $rows
	 * @return array<int, array<int, string>>
	 */
	protected static function normalize_rows( $rows, $text ) {
		if ( is_array( $rows ) && ! empty( $rows ) ) {
			$out = array();
			foreach ( $rows as $line ) {
				if ( ! is_array( $line ) ) {
					continue;
				}
				$r = array();
				foreach ( $line as $cell ) {
					if ( is_scalar( $cell ) || null === $cell ) {
						$r[] = null === $cell ? '' : (string) $cell;
					}
				}
				if ( ! empty( $r ) ) {
					$out[] = array_map( array( __CLASS__, 'sanitize_ooxml_string' ), $r );
				}
			}
			if ( ! empty( $out ) ) {
				return $out;
			}
		}
		$from_text = self::text_to_rows( $text );
		foreach ( $from_text as $ri => $row ) {
			foreach ( $row as $ci => $cell ) {
				$from_text[ $ri ][ $ci ] = self::sanitize_ooxml_string( $cell );
			}
		}
		return $from_text;
	}

	/**
	 * @return array<int, array<int, string>>
	 */
	protected static function text_to_rows( $text ) {
		$lines = preg_split( "/\r\n|\n|\r/", (string) $text );
		$out   = array();
		foreach ( $lines as $line ) {
			if ( false !== strpos( $line, "\t" ) ) {
				$cells = array_map( 'trim', explode( "\t", $line ) );
			} elseif ( substr_count( $line, ';' ) > 0 ) {
				$cells = str_getcsv( $line, ';' );
				$cells = array_map( 'trim', $cells );
			} else {
				$cells = array( $line );
			}
			$out[] = $cells;
		}
		return $out;
	}

	/**
	 * @return array{filename: string, mime: string, body: string}|WP_Error
	 */
	protected static function build_docx( $title, $text ) {
		if ( ! class_exists( '\PhpOffice\PhpWord\PhpWord' ) ) {
			return new WP_Error(
				'inventio_export_lib',
				__( 'Λείπει η βιβλιοθήκη PhpWord (composer require phpoffice/phpword).', 'inventio-um-ai-chat' ),
				array( 'status' => 503 )
			);
		}

		if ( ! extension_loaded( 'zip' ) || ! class_exists( 'ZipArchive', false ) ) {
			return new WP_Error(
				'inventio_export_zip',
				__( 'Η επέκταση PHP zip δεν είναι ενεργή — απαιτείται για αρχεία Word (.docx). Ενεργοποιήστε extension=zip στο php.ini του Local/server.', 'inventio-um-ai-chat' ),
				array( 'status' => 503 )
			);
		}

		try {
			\PhpOffice\PhpWord\Settings::setOutputEscapingEnabled( true );

			$text = self::sanitize_ooxml_string( $text );
			if ( '' === trim( $text ) ) {
				return new WP_Error(
					'inventio_export_empty',
					__( 'Το κείμενο για Word είναι κενό μετά τον καθαρισμό — η εξαγωγή ακυρώθηκε.', 'inventio-um-ai-chat' ),
					array( 'status' => 400 )
				);
			}

			$php_word = new \PhpOffice\PhpWord\PhpWord();
			$php_word->setDefaultFontName( 'Arial' );
			$php_word->setDefaultFontSize( 11 );

			$section = $php_word->addSection();
			foreach ( preg_split( "/\r\n|\n|\r/", $text ) as $para ) {
				if ( '' === $para ) {
					$section->addTextBreak( 1 );
					continue;
				}
				$section->addText( $para, array( 'name' => 'Arial', 'size' => 11 ) );
				$section->addTextBreak( 1 );
			}

			$tmp = self::temp_file( 'inv-docx-' );
			if ( ! $tmp ) {
				return new WP_Error( 'inventio_export_tmp', __( 'Προσωρινό αρχείο.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
			}
			$obj_writer = \PhpOffice\PhpWord\IOFactory::createWriter( $php_word, 'Word2007' );
			$obj_writer->save( $tmp );
			$body = file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			@unlink( $tmp );

			if ( false === $body ) {
				return new WP_Error( 'inventio_export_read', __( 'Αποτυχία ανάγνωσης αρχείου.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
			}

			// Το .docx είναι ZIP· αν το αποτέλεσμα δεν ξεκινά με PK, το Word απορρίπτει το αρχείο.
			if ( strlen( $body ) < 4 || 'PK' !== substr( $body, 0, 2 ) ) {
				return new WP_Error(
					'inventio_export_docx_zip',
					__( 'Το αρχείο Word δεν δημιουργήθηκε σωστά (μη έγκυρο ZIP). Δοκιμάστε ξανά ή μικρότερο κείμενο.', 'inventio-um-ai-chat' ),
					array( 'status' => 500 )
				);
			}

			return array(
				'filename' => $title . '.docx',
				'mime'     => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				'body'     => $body,
			);
		} catch ( \Throwable $e ) {
			if ( isset( $tmp ) && is_string( $tmp ) && $tmp && file_exists( $tmp ) ) {
				@unlink( $tmp );
			}
			return new WP_Error(
				'inventio_export_docx',
				sprintf(
					/* translators: %s: technical error message */
					__( 'Αποτυχία δημιουργίας Word: %s', 'inventio-um-ai-chat' ),
					$e->getMessage()
				),
				array( 'status' => 500 )
			);
		} finally {
			if ( class_exists( '\PhpOffice\PhpWord\Settings', false ) ) {
				\PhpOffice\PhpWord\Settings::setOutputEscapingEnabled( false );
			}
		}
	}

	/**
	 * @return array{filename: string, mime: string, body: string}|WP_Error
	 */
	protected static function build_pdf( $title, $text ) {
		if ( ! class_exists( '\Dompdf\Dompdf' ) ) {
			return new WP_Error(
				'inventio_export_lib',
				__( 'Λείπει η βιβλιοθήκη Dompdf (composer require dompdf/dompdf).', 'inventio-um-ai-chat' ),
				array( 'status' => 503 )
			);
		}

		$safe = htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
		/*
		 * Το <pre> κληρονομεί monospace → Dompdf χαρτογραφεί σε Courier (χωρίς ελληνικά → «?»).
		 * Χρησιμοποιούμε block με λευκό κενό + γραμματοσειρά «dejavu sans» (όπως στο installed-fonts του Dompdf).
		 */
		$html = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=UTF-8"/>'
			. '<style>'
			. 'body{margin:0;padding:12px;font-family:"dejavu sans",sans-serif;font-size:11pt;}'
			. '.inv-pdf-text{white-space:pre-wrap;word-wrap:break-word;font-family:"dejavu sans",sans-serif;}'
			. '</style></head><body><div class="inv-pdf-text">' . $safe . '</div></body></html>';

		$options = new \Dompdf\Options();
		$options->set( 'isRemoteEnabled', false );
		$options->set( 'defaultFont', 'dejavu sans' );

		$dompdf = new \Dompdf\Dompdf( $options );
		$dompdf->loadHtml( $html, 'UTF-8' );
		$dompdf->setPaper( 'A4', 'portrait' );
		$dompdf->render();
		$body = $dompdf->output();
		if ( ! is_string( $body ) || '' === $body ) {
			return new WP_Error( 'inventio_export_pdf', __( 'Αποτυχία δημιουργίας PDF.', 'inventio-um-ai-chat' ), array( 'status' => 500 ) );
		}

		return array(
			'filename' => $title . '.pdf',
			'mime'     => 'application/pdf',
			'body'     => $body,
		);
	}
}

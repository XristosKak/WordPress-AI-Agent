<?php
/**
 * Εξαγωγή απλού κειμένου από αρχεία (RAG ingest).
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Kb_Text_Extract {

	/**
	 * @param string $file_path Απόλυτο path.
	 * @param string $mime
	 * @return string|WP_Error UTF-8 κείμενο.
	 */
	public static function from_file( $file_path, $mime ) {
		if ( ! is_readable( $file_path ) ) {
			return new WP_Error( 'inventio_kb_read', __( 'Το αρχείο δεν διαβάζεται.', 'inventio-um-ai-chat' ) );
		}

		$mime = strtolower( (string) $mime );
		$ext  = strtolower( (string) pathinfo( $file_path, PATHINFO_EXTENSION ) );
		if ( '' !== $ext && ( '' === $mime || 'application/octet-stream' === $mime ) ) {
			$map = array(
				'txt'   => 'text/plain',
				'md'    => 'text/markdown',
				'csv'   => 'text/csv',
				'json'  => 'application/json',
				'html'  => 'text/html',
				'htm'   => 'text/html',
				'pdf'   => 'application/pdf',
				'xlsx'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				'xls'   => 'application/vnd.ms-excel',
			);
			if ( isset( $map[ $ext ] ) ) {
				$mime = $map[ $ext ];
			}
		}

		if ( in_array( $mime, array( 'text/plain', 'text/markdown', 'text/csv', 'application/json' ), true ) ) {
			$raw = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- τοπικό temp upload.
			if ( false === $raw ) {
				return new WP_Error( 'inventio_kb_read', __( 'Αποτυχία ανάγνωσης αρχείου.', 'inventio-um-ai-chat' ) );
			}
			return self::to_utf8( $raw );
		}

		if ( in_array( $mime, array( 'text/html', 'application/xhtml+xml' ), true ) ) {
			$raw = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $raw ) {
				return new WP_Error( 'inventio_kb_read', __( 'Αποτυχία ανάγνωσης αρχείου.', 'inventio-um-ai-chat' ) );
			}
			$txt = wp_strip_all_tags( $raw );
			return self::to_utf8( html_entity_decode( $txt, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}

		if ( 'application/pdf' === $mime || preg_match( '/\.pdf$/i', $file_path ) ) {
			return self::from_pdf( $file_path );
		}

		if ( self::is_spreadsheet_mime( $mime, $file_path ) ) {
			return self::from_excel( $file_path );
		}

		return new WP_Error(
			'inventio_kb_mime',
			__( 'Μη υποστηριζόμενος τύπος αρχείου. Υποστηρίζονται PDF, Excel (xlsx/xls), TXT, MD, HTML, CSV. Για PDF: smalot/pdfparser. Για Excel: phpoffice/phpspreadsheet (Composer στο φάκελο του plugin).', 'inventio-um-ai-chat' )
		);
	}

	/**
	 * @param string $raw
	 * @return string
	 */
	protected static function to_utf8( $raw ) {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		if ( function_exists( 'mb_convert_encoding' ) && function_exists( 'mb_detect_encoding' ) ) {
			// CP1253 = ελληνικά Windows — το "Windows-1253" ρίχνει ValueError σε PHP 8.2+ ως μη έγκυρο όνομα στο mb_*.
			$enc_list = array( 'UTF-8', 'ISO-8859-7', 'ISO-8859-1', 'CP1253' );
			if ( function_exists( 'mb_list_encodings' ) ) {
				$available = array_fill_keys( array_map( 'strtoupper', mb_list_encodings() ), true );
				$enc_list  = array_values(
					array_filter(
						$enc_list,
						static function ( $e ) use ( $available ) {
							return isset( $available[ strtoupper( $e ) ] );
						}
					)
				);
			}
			if ( empty( $enc_list ) ) {
				$enc_list = array( 'UTF-8' );
			}
			$enc = mb_detect_encoding( $raw, $enc_list, true );
			if ( $enc && 'UTF-8' !== $enc ) {
				return mb_convert_encoding( $raw, 'UTF-8', $enc );
			}
		}
		return $raw;
	}

	/**
	 * @param string $file_path
	 * @return string|WP_Error
	 */
	protected static function from_pdf( $file_path ) {
		if ( class_exists( '\Smalot\PdfParser\Parser' ) ) {
			try {
				$parser = new \Smalot\PdfParser\Parser();
				$pdf    = $parser->parseFile( $file_path );
				$text   = $pdf->getText();
				$text   = is_string( $text ) ? trim( $text ) : '';
				if ( '' === $text ) {
					return new WP_Error( 'inventio_kb_pdf_empty', __( 'Το PDF δεν περιέχει εξαγώγιμο κείμενο.', 'inventio-um-ai-chat' ) );
				}
				return self::to_utf8( $text );
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- WP_Error
				return new WP_Error( 'inventio_kb_pdf', $e->getMessage() );
			}
		}

		return new WP_Error(
			'inventio_kb_pdf_lib',
			__( 'Για PDF εγκαταστήστε τις εξαρτήσεις Composer μέσα στο φάκελο του plugin (smalot/pdfparser).', 'inventio-um-ai-chat' )
		);
	}

	/**
	 * @param string $mime
	 * @param string $file_path
	 */
	protected static function is_spreadsheet_mime( $mime, $file_path ) {
		$mimes = array(
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'application/vnd.ms-excel',
		);
		if ( in_array( $mime, $mimes, true ) ) {
			return true;
		}
		return (bool) preg_match( '/\.xlsx$/i', $file_path ) || (bool) preg_match( '/\.xls$/i', $file_path );
	}

	/**
	 * Εξαγωγή ως TSV ανά φύλλο (ορία για μέγεθος/token).
	 *
	 * @param string $file_path
	 * @return string|WP_Error
	 */
	protected static function from_excel( $file_path ) {
		if ( ! class_exists( '\PhpOffice\PhpSpreadsheet\IOFactory' ) ) {
			return new WP_Error(
				'inventio_kb_excel_lib',
				__( 'Για αρχεία Excel εγκαταστήστε τις εξαρτήσεις Composer στο φάκελο του plugin: composer require phpoffice/phpspreadsheet', 'inventio-um-ai-chat' )
			);
		}

		try {
			$reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile( $file_path );
			// Μειώνει φόρτο· για εξαγωγή κειμένου δεν χρειάζονται στυλ/σχήματα.
			if ( method_exists( $reader, 'setReadDataOnly' ) ) {
				$reader->setReadDataOnly( true );
			}
			$spreadsheet = $reader->load( $file_path );
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			return new WP_Error( 'inventio_kb_excel', $e->getMessage() );
		}

		/** @var int $max_sheets */
		$max_sheets = (int) apply_filters( 'inventio_um_ai_chat_excel_max_sheets', 12 );
		/** @var int $max_rows */
		$max_rows = (int) apply_filters( 'inventio_um_ai_chat_excel_max_rows', 500 );
		/** @var int $max_cols */
		$max_cols = (int) apply_filters( 'inventio_um_ai_chat_excel_max_cols', 40 );

		$blocks      = array();
		$sheet_index = 0;
		foreach ( $spreadsheet->getWorksheetIterator() as $sheet ) {
			if ( $sheet_index >= max( 1, $max_sheets ) ) {
				$blocks[] = "\n[... " . __( 'παραλείφθηκαν επιπλέον φύλλα εργασίας', 'inventio-um-ai-chat' ) . ' ...]';
				break;
			}
			++$sheet_index;
			$title = (string) $sheet->getTitle();
			$lines = array( '=== ' . __( 'Φύλλο', 'inventio-um-ai-chat' ) . ': ' . $title . ' ===' );

			$highest_row = (int) $sheet->getHighestDataRow();
			$highest_row = min( max( 1, $highest_row ), max( 1, $max_rows ) );

			$highest_col_str = $sheet->getHighestDataColumn();
			$col_idx         = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString( $highest_col_str );
			$col_idx         = min( max( 1, $col_idx ), max( 1, $max_cols ) );
			$col_limited     = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex( $col_idx );

			/*
			 * calculateFormulas = false: μεγάλα οικονομικά μοντέλα ρίχνουν CalculationException στο Cell.php
			 * όταν ο μηχανισμός τύπων δεν μπορεί να αναπαραστήσει όλα τα references — για RAG/chat
			 * αρκούν οι αποθηκευμένες τιμές ή το κείμενο του τύπου χωρίς επαναϋπολογισμό.
			 */
			$data = $sheet->rangeToArray( 'A1:' . $col_limited . $highest_row, null, false, true );
			foreach ( $data as $row ) {
				$cells = array();
				foreach ( $row as $cell ) {
					$cells[] = self::excel_cell_to_string( $cell );
				}
				$lines[] = implode( "\t", $cells );
			}

			if ( (int) $sheet->getHighestDataRow() > $max_rows ) {
				$lines[] = '[... ' . __( 'παραλείφθηκαν επιπλέον γραμμές σε αυτό το φύλλο', 'inventio-um-ai-chat' ) . ' ...]';
			}

			$blocks[] = implode( "\n", $lines );
		}

		$spreadsheet->disconnectWorksheets();
		unset( $spreadsheet );

		$text = trim( implode( "\n\n", array_filter( $blocks ) ) );
		if ( '' === $text ) {
			return new WP_Error(
				'inventio_kb_excel_empty',
				__( 'Το Excel δεν περιέχει εξαγώγιμο περιεχόμενο στα όρια ανάγνωσης.', 'inventio-um-ai-chat' )
			);
		}

		return self::to_utf8( $text );
	}

	/**
	 * @param mixed $cell Τιμή από rangeToArray().
	 * @return string
	 */
	protected static function excel_cell_to_string( $cell ) {
		if ( null === $cell ) {
			return '';
		}
		if ( is_scalar( $cell ) ) {
			return (string) $cell;
		}
		if ( $cell instanceof \DateTimeInterface ) {
			return $cell->format( 'Y-m-d H:i:s' );
		}
		if ( is_object( $cell ) && method_exists( $cell, 'getPlainText' ) ) {
			return (string) $cell->getPlainText();
		}
		if ( is_object( $cell ) && method_exists( $cell, '__toString' ) ) {
			return (string) $cell;
		}
		return '';
	}
}

<?php
/**
 * Κόψιμο κειμένου σε chunks για RAG.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Kb_Chunker {

	/**
	 * @param string $text
	 * @param int    $chunk_size Χαρακτήρες (Unicode-safe όπου υποστηρίζεται).
	 * @param int    $overlap
	 * @return array<int, string>
	 */
	public static function split( $text, $chunk_size, $overlap ) {
		$text = (string) $text;
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		$text = trim( $text );
		if ( '' === $text ) {
			return array();
		}

		$chunk_size = max( 200, min( 8000, (int) $chunk_size ) );
		$overlap    = max( 0, min( $chunk_size - 1, (int) $overlap ) );
		$step       = max( 1, $chunk_size - $overlap );

		$has_mb = function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' );

		if ( $has_mb ) {
			$len = mb_strlen( $text );
		} else {
			$len = strlen( $text );
		}

		$chunks = array();
		for ( $i = 0; $i < $len; $i += $step ) {
			if ( $has_mb ) {
				$piece = mb_substr( $text, $i, $chunk_size );
			} else {
				$piece = substr( $text, $i, $chunk_size );
			}
			if ( '' !== trim( $piece ) ) {
				$chunks[] = $piece;
			}
			if ( $i + $chunk_size >= $len ) {
				break;
			}
		}

		return $chunks;
	}
}

<?php
/**
 * Φραγή αιτημάτων δημιουργίας εικόνας / βίντεο / άλλου media — αυτόματη άρνηση χωρίς κλήση AI.
 *
 * Φίλτρα:
 * - inventio_um_ai_chat_is_media_generation_request (bool, $detected, string $content, ?WP_REST_Request $request)
 * - inventio_um_ai_chat_media_generation_refusal_message (string, string $default, string $content, ?WP_REST_Request $request)
 * - inventio_um_ai_chat_client_fast_refusal_patterns (array<{p:string,f:string}>) — πρότυπα για JS ώστε να μην εμφανίζεται το χρονόμετρο 15s όταν το αίτημα θα απορριφθεί αμέσως
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Media_Generation_Block {

	/**
	 * @param string               $content Κείμενο χρήστη ή prompt.
	 * @param WP_REST_Request|null $request
	 * @return bool
	 */
	public static function is_media_generation_request( $content, $request = null ) {
		$content = trim( (string) $content );
		if ( '' === $content ) {
			return false;
		}

		$normalized = self::normalize_for_match( $content );
		$detected   = self::match_heuristics( $normalized );

		return (bool) apply_filters(
			'inventio_um_ai_chat_is_media_generation_request',
			$detected,
			$content,
			$request
		);
	}

	/**
	 * Μήνυμα που επιστρέφεται αντί για απάντηση AI.
	 *
	 * @param string               $content
	 * @param WP_REST_Request|null $request
	 * @return string
	 */
	public static function get_refusal_message( $content = '', $request = null ) {
		$default = __(
			'Δεν μπορώ να δημιουργήσω φωτογραφίες, βίντεο ή άλλο πολυμεσικό περιεχόμενο (π.χ. ήχο· ομιλία· animation). Μπορώ όμως να σε βοηθήσω με κείμενο, ανάλυση αρχείων που ανεβάζεις ή οδηγίες για εργαλεία εκτός αυτής της συνομιλίας.',
			'inventio-um-ai-chat'
		);

		return (string) apply_filters(
			'inventio_um_ai_chat_media_generation_refusal_message',
			$default,
			(string) $content,
			$request
		);
	}

	/**
	 * @param string $text UTF-8
	 * @return string
	 */
	protected static function normalize_for_match( $text ) {
		if ( function_exists( 'mb_strtolower' ) ) {
			$t = mb_strtolower( $text, 'UTF-8' );
		} else {
			$t = strtolower( $text );
		}
		$t = preg_replace( '/\s+/u', ' ', $t );
		return is_string( $t ) ? trim( $t ) : '';
	}

	/**
	 * Regex (με οριοθέτες PCRE) — κοινό backend + χειριστήριο χωρίς χρονόμετρο.
	 *
	 * @return array<int, string>
	 */
	protected static function get_heuristic_pattern_strings() {
		return array(
			// Ελληνικά: ρήματα δημιουργίας + τύπος media.
			'/\b(δημιουργ|φτιάξ|φτιαξ|παράγαγ|παραγαγ|βγάλ|βγαλ|παραγωγ|render)\w*\b.{0,96}\b(εικόν|εικον|φωτογραφ|φωτο\b|βίντεο|βιντεο|βιντ|βίντ|κλιπ|βιντεοκλιπ|gif\b|animation|κινούμεν|ταινιούλ|multimedia|πολυμεσ)/u',
			'/\b(εικόν|εικον|φωτογραφ|φωτο\b|βίντεο|βιντεο|video|clip|gif\b|animation)\w*\b.{0,72}\b(δημιουργ|φτιάξ|φτιαξ|άσε\s+με\s+να|ασε\s+με\s+να|generate|creat|make|draw|rend|παραγωγ)/u',
			'/\b(κάνε|κανε)\s+(μου\s+)?(μια\s+|ένα\s+)?(εικόν|φωτο|βίντεο|βιντεο|video|clip|gif)/u',
			'/\b(φέρε|φερε|δώσε|δωσε)\s+(μου\s+)?(μια\s+|ένα\s+)?(εικόν|φωτογραφ|βίντεο)/u',
			// Ήχος / ομιλία / μουσική.
			'/\b(generate|creat|make|δημιουργ|φτιάξ|φτιαξ|παραγωγ)\w*\b.{0,96}\b(ήχο|ηχητικ|audio|music|μουσικ|τραγουδ|voice|φωνητικ|ομιλία|ομιλια|tts\b|speech|podcast|soundtrack)/u',
			'/\b(ήχο|ηχητικ|audio|μουσικ|τραγουδ)\w*\b.{0,72}\b(δημιουργ|φτιάξ|generate|creat|make|παραγωγ)/u',
			// Αγγλικά + γνωστά εργαλεία.
			'/\b(generate|creat|make|draw|render|produce)\w*\b.{0,96}\b(image|photo|picture|video|clip|gif|animation|film|movie|audio|music|voice\s*over)/u',
			'/\b(image|photo|picture|video|clip|gif|animation)\w*\b.{0,72}\b(generate|creat|make|draw|render)/u',
			'/\b(dall-?e|midjourney|stable\s*diffusion|runway|sora|pika|leonardo\.ai|firefly|ideogram|flux\.?1|imagen)\b/u',
			'/\b(text\s*[- ]?\s*to\s*[- ]?\s*(image|video|speech|audio)|txt2img|img2img|εικόνα\s+από\s+κείμενο|βίντεο\s+από\s+κείμενο)/iu',
			// Logo / thumbnail συχνά ως «δημιουργία».
			'/\b(δημιουργ|φτιάξ|design|creat|make)\w*\b.{0,64}\b(logo|λογότυπο|λογοτυπο|thumbnail|banner|cover\s*art|εξώφυλλο)/u',
		);
	}

	/**
	 * Πρότυπα για JavaScript (σώμα + σημαίες) — γρήγορο UI χωρίς χρονόμετρο 15s.
	 *
	 * @return array<int, array{p: string, f: string}>
	 */
	public static function get_patterns_for_client_js() {
		$patterns = self::get_heuristic_pattern_strings();
		$out      = array();
		foreach ( $patterns as $re ) {
			if ( ! is_string( $re ) || strlen( $re ) < 3 ) {
				continue;
			}
			$d = $re[0];
			if ( '/' !== $d && '#' !== $d && '~' !== $d ) {
				continue;
			}
			$end = strrpos( $re, $d );
			if ( false === $end || $end < 2 ) {
				continue;
			}
			$body  = substr( $re, 1, $end - 1 );
			$flags = substr( $re, $end + 1 );
			$out[] = array(
				'p' => $body,
				'f' => '' !== $flags ? $flags : 'u',
			);
		}
		return apply_filters( 'inventio_um_ai_chat_client_fast_refusal_patterns', $out );
	}

	/**
	 * @param string $n Κανονικοποιημένο κείμενο.
	 * @return bool
	 */
	protected static function match_heuristics( $n ) {
		if ( '' === $n ) {
			return false;
		}

		foreach ( self::get_heuristic_pattern_strings() as $re ) {
			if ( 1 === preg_match( $re, $n ) ) {
				return true;
			}
		}

		return false;
	}
}

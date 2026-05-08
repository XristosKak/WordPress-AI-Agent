<?php
/**
 * Shortcode [top-models] — Puter.js, επιλογή μοντέλου από dropdown.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Shortcode_Top_Models {

	const TAG = 'top-models';

	/** @var int */
	protected static $instance_seq = 0;

	public static function init() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'the_posts', array( __CLASS__, 'maybe_enqueue_from_posts' ), 11 );
		add_filter( 'render_block', array( __CLASS__, 'maybe_enqueue_from_shortcode_block' ), 6, 2 );
	}

	public static function register_assets() {
		wp_register_script(
			'puter-js',
			'https://js.puter.com/v2/',
			array(),
			null,
			true
		);
		wp_register_style(
			'inventio-top-models',
			INVENTIO_UM_AI_CHAT_URL . 'assets/top-models.css',
			array(),
			INVENTIO_UM_AI_CHAT_VERSION
		);
		wp_register_script(
			'inventio-top-models',
			INVENTIO_UM_AI_CHAT_URL . 'assets/top-models.js',
			array( 'puter-js' ),
			INVENTIO_UM_AI_CHAT_VERSION,
			true
		);
	}

	protected static function enqueue_assets() {
		wp_enqueue_style( 'inventio-top-models' );
		wp_enqueue_script( 'puter-js' );
		wp_enqueue_script( 'inventio-top-models' );
		wp_localize_script(
			'inventio-top-models',
			'inventioTopModels',
			self::get_js_config()
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	protected static function get_js_config() {
		return array(
			'i18n' => array(
				'placeholder'   => __( 'Γράψτε το κείμενό σας ή την οδηγία εδώ…', 'inventio-um-ai-chat' ),
				'placeholderVision' => __( 'Προαιρετικά: ερώτηση ή οδηγία για την εικόνα (π.χ. «Τι βλέπεις;»). Αν μείνει κενό, γίνεται γενική περιγραφή.', 'inventio-um-ai-chat' ),
				'submit'        => __( 'Αποστολή', 'inventio-um-ai-chat' ),
				'modelLabel'    => __( 'Μοντέλο', 'inventio-um-ai-chat' ),
				'loading'       => __( 'Επεξεργασία…', 'inventio-um-ai-chat' ),
				'errorPuter'    => __( 'Το Puter.js δεν φορτώθηκε. Ελέγξτε τη σύνδεση ή το ad blocker.', 'inventio-um-ai-chat' ),
				'errorGeneric'  => __( 'Σφάλμα κατά την κλήση του Puter AI.', 'inventio-um-ai-chat' ),
				'emptyPrompt'   => __( 'Γράψτε κείμενο στο πεδίο.', 'inventio-um-ai-chat' ),
				'groupChat'     => __( 'Κείμενο / συνομιλία', 'inventio-um-ai-chat' ),
				'groupWebSearch' => __( 'Συνομιλία + αναζήτηση ιστού', 'inventio-um-ai-chat' ),
				'groupOsGpt'    => __( 'Open-source GPT-OSS (OpenAI)', 'inventio-um-ai-chat' ),
				'groupImage'    => __( 'Δημιουργία εικόνας', 'inventio-um-ai-chat' ),
				'groupVideo'    => __( 'Κείμενο σε βίντεο', 'inventio-um-ai-chat' ),
				'groupVision'   => __( 'Ανάλυση εικόνας (vision)', 'inventio-um-ai-chat' ),
				'groupOcr'      => __( 'Εξαγωγή κειμένου από εικόνα (OCR)', 'inventio-um-ai-chat' ),
				'groupTts'      => __( 'Μετατροπή κειμένου σε ομιλία (TTS)', 'inventio-um-ai-chat' ),
				'ttsHint'       => __( 'Για TTS χρησιμοποιείται προεπιλεγμένη φωνή OpenAI· απαιτείται λογαριασμός Puter.', 'inventio-um-ai-chat' ),
				'imageHint'     => __( 'Η εικόνα εμφανίζεται παρακάτω μετά τη δημιουργία.', 'inventio-um-ai-chat' ),
				'videoHint'     => __( 'Η δημιουργία βίντεο μπορεί να διαρκέσει αρκετά λεπτά· απαιτείται λογαριασμός Puter (πόροι AI).', 'inventio-um-ai-chat' ),
				'visionHint'    => __( 'Ανεβάστε εικόνα· στο κείμενο γράψτε τι θέλετε να γίνει (περιγραφή, ερωτήσεις). Αν μείνει κενό, χρησιμοποιείται προεπιλεγμένη οδηγία.', 'inventio-um-ai-chat' ),
				'ocrHint'       => __( 'Ανεβάστε εικόνα με κείμενο· το πεδίο κειμένου από κάτω δεν χρησιμοποιείται για OCR.', 'inventio-um-ai-chat' ),
				'imageFileLabel' => __( 'Εικόνα', 'inventio-um-ai-chat' ),
				'emptyImage'    => __( 'Επιλέξτε αρχείο εικόνας.', 'inventio-um-ai-chat' ),
				'visionDefaultPrompt' => __( 'Περιέγραψε λεπτομερώς αυτή την εικόνα.', 'inventio-um-ai-chat' ),
				'loadingVideo'  => __( 'Δημιουργία βίντεο… (μπορεί να πάρει λίγο)', 'inventio-um-ai-chat' ),
				'errorTxt2vid'  => __( 'Το Puter.js δεν υποστηρίζει txt2vid σε αυτή την έκδοση.', 'inventio-um-ai-chat' ),
				'errorImg2txt'  => __( 'Το Puter.js δεν υποστηρίζει img2txt σε αυτή την έκδοση.', 'inventio-um-ai-chat' ),
				'webSearchHint' => __( 'Ενεργοποιείται το εργαλείο web search του OpenAI (πιθανώς επιπλέον χρέωση)· συμβατά κυρίως μοντέλα με πρόθεμα openai/.', 'inventio-um-ai-chat' ),
			),
			'models' => Inventio_Um_Ai_Chat_Top_Models_Catalog::get_models(),
		);
	}

	/**
	 * @param array<int, WP_Post> $posts
	 * @return array<int, WP_Post>
	 */
	public static function maybe_enqueue_from_posts( $posts ) {
		if ( empty( $posts ) || is_admin() ) {
			return $posts;
		}
		foreach ( $posts as $post ) {
			if ( $post instanceof WP_Post && has_shortcode( $post->post_content, self::TAG ) ) {
				self::enqueue_assets();
				break;
			}
		}
		return $posts;
	}

	/**
	 * @param string                               $block_content
	 * @param array<string, mixed>|null $block
	 * @return string
	 */
	public static function maybe_enqueue_from_shortcode_block( $block_content, $block ) {
		if ( empty( $block['blockName'] ) || 'core/shortcode' !== $block['blockName'] ) {
			return $block_content;
		}
		$haystack = '';
		if ( ! empty( $block['innerHTML'] ) ) {
			$haystack .= $block['innerHTML'];
		}
		if ( ! empty( $block['innerContent'] ) && is_array( $block['innerContent'] ) ) {
			$haystack .= implode( '', $block['innerContent'] );
		}
		if ( '' === $haystack ) {
			return $block_content;
		}
		if ( has_shortcode( $haystack, self::TAG ) || false !== strpos( $haystack, '[' . self::TAG ) ) {
			self::enqueue_assets();
		}
		return $block_content;
	}

	/**
	 * @param array<string, string>|string $atts
	 * @return string
	 */
	public static function render( $atts ) {
		self::enqueue_assets();

		$atts = shortcode_atts(
			array(
				'height' => 'min(72vh, 680px)',
				'class'  => '',
			),
			$atts,
			self::TAG
		);

		$height = sanitize_text_field( $atts['height'] );
		$extra  = sanitize_html_class( $atts['class'] );

		$config_json = wp_json_encode(
			self::get_js_config(),
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		if ( false === $config_json ) {
			$config_json = '{}';
		}

		++self::$instance_seq;
		$uid = 'inventio-top-models-' . self::$instance_seq;

		ob_start();
		?>
		<div
			id="<?php echo esc_attr( $uid ); ?>"
			class="inventio-top-models <?php echo esc_attr( $extra ); ?>"
			style="--inventio-top-models-height: <?php echo esc_attr( $height ); ?>;"
			data-inventio-top-models-config="<?php echo esc_attr( $config_json ); ?>"
			role="region"
			aria-label="<?php esc_attr_e( 'Puter AI — επιλογή μοντέλου', 'inventio-um-ai-chat' ); ?>"
		>
			<noscript><?php esc_html_e( 'Απαιτείται JavaScript για το Puter AI.', 'inventio-um-ai-chat' ); ?></noscript>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}

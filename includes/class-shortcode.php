<?php
/**
 * Shortcode και frontend assets.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Shortcode {

	const TAG = 'inventio_ai_chat';

	public static function init() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_filter( 'the_posts', array( __CLASS__, 'maybe_enqueue_from_posts' ) );
		/* Gutenberg: μπλοκ «Shortcode» (core/shortcode) — αξιόπιστο enqueue πριν το the_content. */
		add_filter( 'render_block', array( __CLASS__, 'maybe_enqueue_from_shortcode_block' ), 5, 2 );
	}

	public static function register_assets() {
		wp_register_style(
			'inventio-um-ai-chat',
			INVENTIO_UM_AI_CHAT_URL . 'assets/chat.css',
			array(),
			INVENTIO_UM_AI_CHAT_VERSION
		);
		wp_register_script(
			'inventio-um-ai-chat',
			INVENTIO_UM_AI_CHAT_URL . 'assets/chat.js',
			array(),
			INVENTIO_UM_AI_CHAT_VERSION,
			true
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
	 * Εντοπισμός shortcode μέσα στο Gutenberg Shortcode block.
	 *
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
	 * Ρυθμίσεις frontend για REST + i18n (και για wp_localize και για data-attribute αν χαθεί το localize).
	 *
	 * @return array<string, mixed>
	 */
	protected static function get_frontend_config() {
		return array(
			'restUrl'    => esc_url_raw( rest_url( Inventio_Um_Ai_Chat_Rest_Controller::NS ) ),
			'analyzeUrl' => esc_url_raw( rest_url( Inventio_Um_Ai_Chat_Rest_Controller::NS . '/analyze-media' ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'maxAttachmentBytes' => Inventio_Um_Ai_Chat_Chat_Attachments::max_file_bytes(),
			'maxAttachmentHuman' => Inventio_Um_Ai_Chat_Chat_Attachments::max_file_bytes_formatted(),
			'fastRefusalPatterns' => Inventio_Um_Ai_Chat_Media_Generation_Block::get_patterns_for_client_js(),
			'i18n'    => array(
				'loading'        => __( 'Φόρτωση…', 'inventio-um-ai-chat' ),
				'thinking'       => __( 'Σκέφτεται', 'inventio-um-ai-chat' ),
				'send'           => __( 'Αποστολή', 'inventio-um-ai-chat' ),
				'placeholder'    => __( 'Γράψτε το μήνυμά σας…', 'inventio-um-ai-chat' ),
				'newChat'        => __( 'Νέα συνομιλία', 'inventio-um-ai-chat' ),
				'deleteChat'     => __( 'Διαγραφή συνομιλίας', 'inventio-um-ai-chat' ),
				'attachFiles'    => __( 'Συνημμένα (εικόνες, PDF, Office, κ.λπ.)', 'inventio-um-ai-chat' ),
				'confirmDelete'  => __( 'Να διαγραφεί αυτή η συνομιλία και όλα της τα μηνύματα;', 'inventio-um-ai-chat' ),
				'conversations' => __( 'Συνομιλίες', 'inventio-um-ai-chat' ),
				'recentChats'   => __( 'Πρόσφατα', 'inventio-um-ai-chat' ),
				'sidebarLabel'  => __( 'Λίστα συνομιλιών', 'inventio-um-ai-chat' ),
				'loginPrompt'    => __( 'Συνδεθείτε για να χρησιμοποιήσετε το chat.', 'inventio-um-ai-chat' ),
				'errorGeneric'   => __( 'Παρουσιάστηκε σφάλμα. Δοκιμάστε ξανά.', 'inventio-um-ai-chat' ),
				'badJsonResponse' => __( 'Μη έγκυρη απάντηση JSON από τον διακομιστή (συχνά προειδοποίηση PHP πριν το JSON). Ελέγξτε τα error logs του PHP.', 'inventio-um-ai-chat' ),
				'bootError'      => __( 'Δεν φορτώθηκε η ρύθμιση του chat. Ανανεώστε τη σελίδα ή απενεργοποιήστε τη συγχώνευση JavaScript.', 'inventio-um-ai-chat' ),
				'taskLabel'       => __( 'Εργασία', 'inventio-um-ai-chat' ),
				'taskGeneral'     => __( 'Γενικά', 'inventio-um-ai-chat' ),
				'taskDocuments'   => __( 'Έγγραφα / αρχεία', 'inventio-um-ai-chat' ),
				'taskFinance'     => __( 'Οικονομικά', 'inventio-um-ai-chat' ),
				'taskProgramming' => __( 'Προγραμματισμός', 'inventio-um-ai-chat' ),
				'exportLabel'     => __( 'Λήψη τελευταίας απάντησης', 'inventio-um-ai-chat' ),
				'exportPdf'       => __( 'PDF', 'inventio-um-ai-chat' ),
				'exportWord'      => __( 'Word', 'inventio-um-ai-chat' ),
				'exportExcel'     => __( 'Excel', 'inventio-um-ai-chat' ),
				'pasteHint'       => __( 'Εικόνες και αρχεία: επικόλληση με Ctrl+V στο πεδίο μηνύματος.', 'inventio-um-ai-chat' ),
				'attachTooLargeOne' => __( 'Το αρχείο «%1$s» υπερβαίνει το μέγιστο όριο ανά αρχείο (%2$s).', 'inventio-um-ai-chat' ),
				'attachTooLargeMany' => __( 'Τα ακόλουθα αρχεία υπερβαίνουν το μέγιστο όριο ανά αρχείο (%1$s): %2$s.', 'inventio-um-ai-chat' ),
				'longWaitEstimateLine' => __( 'Εκτιμώμενος επιπλέον χρόνος ολοκλήρωσης: περίπου %1$s–%2$s δευτ.', 'inventio-um-ai-chat' ),
				'longWaitElapsedLine' => __( 'Από την αποστολή του μηνύματος: ~%1$s δευτ.', 'inventio-um-ai-chat' ),
				'longWaitProgressAria' => __( 'Εκτιμώμενη πρόοδος αναμονής', 'inventio-um-ai-chat' ),
			),
		);
	}

	/**
	 * JSON ασφαλές για HTML attribute (χωρίς raw εισαγωγικά που σπάνε με minify/defer).
	 *
	 * @return string
	 */
	protected static function get_frontend_config_json_for_attr() {
		$config = self::get_frontend_config();
		$flags  = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
		return wp_json_encode( $config, $flags );
	}

	protected static function enqueue_assets() {
		wp_enqueue_style( 'inventio-um-ai-chat' );
		wp_enqueue_script( 'inventio-um-ai-chat' );
		wp_localize_script(
			'inventio-um-ai-chat',
			'inventioUmAiChat',
			self::get_frontend_config()
		);
	}

	/**
	 * @param array<string, string>|string $atts
	 * @return string
	 */
	public static function render( $atts ) {
		self::enqueue_assets();

		$atts = shortcode_atts(
			array(
				'height' => 'min(70vh, 640px)',
				'class'  => '',
			),
			$atts,
			self::TAG
		);

		$height = sanitize_text_field( $atts['height'] );
		$extra  = sanitize_html_class( $atts['class'] );

		if ( ! is_user_logged_in() ) {
			$login_url = wp_login_url( get_permalink() );
			if ( function_exists( 'um_get_core_page' ) ) {
				$um_login = um_get_core_page( 'login' );
				if ( ! empty( $um_login ) ) {
					$login_url = esc_url( is_numeric( $um_login ) ? get_permalink( (int) $um_login ) : $um_login );
				}
			}
			ob_start();
			?>
			<div class="inventio-ai-chat inventio-ai-chat--guest <?php echo esc_attr( $extra ); ?>">
				<p class="inventio-ai-chat__login-notice">
					<?php esc_html_e( 'Για συνομιλία με το AI απαιτείται σύνδεση μέλους.', 'inventio-um-ai-chat' ); ?>
					<a href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Σύνδεση', 'inventio-um-ai-chat' ); ?></a>
				</p>
			</div>
			<?php
			return (string) ob_get_clean();
		}

		$uid = get_current_user_id();

		ob_start();
		?>
		<div
			id="inventio-ai-chat-root-<?php echo esc_attr( (string) $uid ); ?>"
			class="inventio-ai-chat <?php echo esc_attr( $extra ); ?>"
			style="--inventio-ai-chat-height: <?php echo esc_attr( $height ); ?>;"
			data-user-id="<?php echo esc_attr( (string) $uid ); ?>"
			data-inventio-chat-config="<?php echo esc_attr( self::get_frontend_config_json_for_attr() ); ?>"
			role="region"
			aria-label="<?php esc_attr_e( 'AI συνομιλία', 'inventio-um-ai-chat' ); ?>"
		></div>
		<?php
		return (string) ob_get_clean();
	}
}

<?php
/**
 * Ρυθμίσεις διαχειριστή: πάροχος API, κλειδιά, μοντέλο, Cursor repo.
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Admin_Settings {

	const OPTION_KEY = 'inventio_um_ai_chat_settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	public static function register_menu() {
		add_options_page(
			__( 'Inventio AI Chat', 'inventio-um-ai-chat' ),
			__( 'Inventio AI Chat', 'inventio-um-ai-chat' ),
			'manage_options',
			'inventio-um-ai-chat',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function register_settings() {
		register_setting(
			'inventio_um_ai_chat',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => self::defaults(),
			)
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'provider'              => 'openrouter',
			'openrouter_api_key'    => '',
			'openrouter_model'           => 'openai/gpt-4o-mini',
			'openrouter_analyze_model'   => 'openai/gpt-4o-mini',
			'openrouter_model_documents' => '',
			'openrouter_model_finance'   => '',
			'openrouter_model_programming' => '',
			'openrouter_chain_vision_task' => 0,
			'agent_enabled'           => 0,
			'agent_max_steps'           => 8,
			'openrouter_agent_model'    => '',
			'openrouter_site_url'   => '',
			'openrouter_site_title' => '',
			'cursor_api_key'        => '',
			'cursor_model'          => '',
			'cursor_repo_url'       => '',
			'cursor_repo_ref'       => 'main',
			'rag_enabled'                   => 1,
			'openrouter_embedding_model'    => 'openai/text-embedding-3-small',
			'rag_chunk_size'                => 900,
			'rag_chunk_overlap'             => 120,
			'rag_top_k'                     => 5,
			'rag_max_context_chars'         => 12000,
		);
	}

	/**
	 * @param array<string, mixed>|null $input
	 * @return array<string, mixed>
	 */
	public static function sanitize_settings( $input ) {
		$defaults = self::defaults();
		$out      = $defaults;

		if ( ! is_array( $input ) ) {
			return $out;
		}

		$provider = isset( $input['provider'] ) ? sanitize_key( $input['provider'] ) : 'openrouter';
		if ( ! in_array( $provider, array( 'openrouter', 'cursor' ), true ) ) {
			$provider = 'openrouter';
		}
		$out['provider'] = $provider;

		$out['openrouter_api_key']    = isset( $input['openrouter_api_key'] ) ? sanitize_text_field( wp_unslash( $input['openrouter_api_key'] ) ) : '';
		$out['openrouter_model']      = isset( $input['openrouter_model'] ) ? sanitize_text_field( wp_unslash( $input['openrouter_model'] ) ) : $defaults['openrouter_model'];
		$out['openrouter_analyze_model'] = isset( $input['openrouter_analyze_model'] )
			? sanitize_text_field( wp_unslash( $input['openrouter_analyze_model'] ) )
			: $defaults['openrouter_analyze_model'];
		$out['openrouter_model_documents'] = isset( $input['openrouter_model_documents'] )
			? sanitize_text_field( wp_unslash( $input['openrouter_model_documents'] ) )
			: '';
		$out['openrouter_model_finance'] = isset( $input['openrouter_model_finance'] )
			? sanitize_text_field( wp_unslash( $input['openrouter_model_finance'] ) )
			: '';
		$out['openrouter_model_programming'] = isset( $input['openrouter_model_programming'] )
			? sanitize_text_field( wp_unslash( $input['openrouter_model_programming'] ) )
			: '';
		$out['openrouter_chain_vision_task'] = isset( $input['openrouter_chain_vision_task'] ) && '1' === (string) $input['openrouter_chain_vision_task'] ? 1 : 0;
		$out['agent_enabled']                = isset( $input['agent_enabled'] ) && '1' === (string) $input['agent_enabled'] ? 1 : 0;
		$out['agent_max_steps']              = isset( $input['agent_max_steps'] )
			? max( 1, min( 32, absint( $input['agent_max_steps'] ) ) )
			: $defaults['agent_max_steps'];
		$out['openrouter_agent_model']       = isset( $input['openrouter_agent_model'] )
			? sanitize_text_field( wp_unslash( $input['openrouter_agent_model'] ) )
			: '';
		$out['openrouter_site_url']   = isset( $input['openrouter_site_url'] ) ? esc_url_raw( wp_unslash( $input['openrouter_site_url'] ) ) : '';
		$out['openrouter_site_title'] = isset( $input['openrouter_site_title'] ) ? sanitize_text_field( wp_unslash( $input['openrouter_site_title'] ) ) : '';

		$out['cursor_api_key']  = isset( $input['cursor_api_key'] ) ? sanitize_text_field( wp_unslash( $input['cursor_api_key'] ) ) : '';
		$out['cursor_model']    = isset( $input['cursor_model'] ) ? sanitize_text_field( wp_unslash( $input['cursor_model'] ) ) : '';
		$out['cursor_repo_url'] = isset( $input['cursor_repo_url'] ) ? esc_url_raw( wp_unslash( $input['cursor_repo_url'] ) ) : '';
		$out['cursor_repo_ref'] = isset( $input['cursor_repo_ref'] ) ? sanitize_text_field( wp_unslash( $input['cursor_repo_ref'] ) ) : 'main';

		$out['rag_enabled'] = isset( $input['rag_enabled'] ) && '1' === (string) $input['rag_enabled'] ? 1 : 0;
		$out['openrouter_embedding_model'] = isset( $input['openrouter_embedding_model'] )
			? sanitize_text_field( wp_unslash( $input['openrouter_embedding_model'] ) )
			: $defaults['openrouter_embedding_model'];
		$out['rag_chunk_size'] = isset( $input['rag_chunk_size'] )
			? max( 200, min( 8000, absint( $input['rag_chunk_size'] ) ) )
			: $defaults['rag_chunk_size'];
		$out['rag_chunk_overlap'] = isset( $input['rag_chunk_overlap'] )
			? max( 0, min( 2000, absint( $input['rag_chunk_overlap'] ) ) )
			: $defaults['rag_chunk_overlap'];
		$out['rag_top_k'] = isset( $input['rag_top_k'] )
			? max( 1, min( 20, absint( $input['rag_top_k'] ) ) )
			: $defaults['rag_top_k'];
		$out['rag_max_context_chars'] = isset( $input['rag_max_context_chars'] )
			? max( 1000, min( 50000, absint( $input['rag_max_context_chars'] ) ) )
			: $defaults['rag_max_context_chars'];

		return $out;
	}

	/**
	 * @return array<string, mixed>
	 */
	public static function get() {
		$stored = get_option( self::OPTION_KEY, array() );
		$parsed = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		// Παλιό κλειδί· το prompt ορίζεται πλέον μόνο στον κώδικα (class-system-prompt.php).
		unset( $parsed['system_prompt'] );
		return $parsed;
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$opts = self::get();
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="notice notice-info" style="margin: 12px 0 16px;">
				<p style="margin: 0.35em 0;">
					<strong><?php esc_html_e( 'Shortcode για εμφάνιση του chat:', 'inventio-um-ai-chat' ); ?></strong>
				</p>
				<p style="margin: 0.35em 0;">
					<code style="font-size: 14px; padding: 4px 8px; background: #fff; border: 1px solid #c3c4c7;">[<?php echo esc_html( Inventio_Um_Ai_Chat_Shortcode::TAG ); ?>]</code>
				</p>
				<p class="description" style="margin-bottom: 0;">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: shortcode attributes example */
							__( 'Προαιρετικά: %s — ύψος παραθύρου και επιπλέον CSS class για το theme/Elementor.', 'inventio-um-ai-chat' ),
							'[inventio_ai_chat height="min(70vh, 640px)" class="my-chat-wrap"]'
						)
					);
					?>
				</p>
			</div>

			<div class="notice notice-info" style="margin: 12px 0 16px;">
				<p style="margin: 0.35em 0;">
					<strong><?php esc_html_e( 'Shortcode Puter — πολλά μοντέλα (chat, εικόνα, ανάλυση εικόνας, OCR, βίντεο, TTS):', 'inventio-um-ai-chat' ); ?></strong>
				</p>
				<p style="margin: 0.35em 0;">
					<code style="font-size: 14px; padding: 4px 8px; background: #fff; border: 1px solid #c3c4c7;">[<?php echo esc_html( Inventio_Um_Ai_Chat_Shortcode_Top_Models::TAG ); ?>]</code>
				</p>
				<p class="description" style="margin-bottom: 0;">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: shortcode attributes example */
							__( 'Ξεχωριστή σελίδα με Puter.js· προαιρετικά: %s', 'inventio-um-ai-chat' ),
							'[top-models height="min(72vh, 680px)" class="my-puter-models"]'
						)
					);
					?>
				</p>
			</div>

			<p class="description">
				<?php esc_html_e( 'Ο πάροχος που επιλέγετε εδώ καθορίζει ποιο API θα χρησιμοποιεί το chat για όλους τους συνδεδεμένους χρήστες. Το ιστορικό παραμένει ιδιωτικό ανά χρήστη.', 'inventio-um-ai-chat' ); ?>
			</p>
			<form action="options.php" method="post">
				<?php
				settings_fields( 'inventio_um_ai_chat' );
				?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Πάροχος API', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[provider]">
								<option value="openrouter" <?php selected( $opts['provider'], 'openrouter' ); ?>><?php esc_html_e( 'OpenRouter (συνιστάται για chat)', 'inventio-um-ai-chat' ); ?></option>
								<option value="cursor" <?php selected( $opts['provider'], 'cursor' ); ?>><?php esc_html_e( 'Cursor Cloud Agents API', 'inventio-um-ai-chat' ); ?></option>
							</select>
							<p class="description">
								<?php esc_html_e( 'Το Cursor Cloud Agents απαιτεί έγκυρο GitHub repo στη ρύθμιση παρακάτω και κατάλληλο API key από το Cursor Dashboard → Integrations.', 'inventio-um-ai-chat' ); ?>
							</p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'OpenRouter', 'inventio-um-ai-chat' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'API Key', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="password" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_api_key]" value="<?php echo esc_attr( $opts['openrouter_api_key'] ); ?>" class="regular-text" autocomplete="off" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Μοντέλο', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_model]" value="<?php echo esc_attr( $opts['openrouter_model'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Π.χ. openai/gpt-4o-mini — δείτε λίστα στο OpenRouter. Αν ανεβάσετε εικόνες στο chat, για την κλήση API χρησιμοποιείται αυτόματα το μοντέλο «Ανάλυσης εικόνας/PDF» (vision), ώστε να μην εμφανίζεται σφάλμα από μοντέλα κειμένου μόνο.', 'inventio-um-ai-chat' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Μοντέλο όρασης (εικόνες στο chat)', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_analyze_model]" value="<?php echo esc_attr( $opts['openrouter_analyze_model'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Όταν το μήνυμα περιέχει εικόνες (multimodal), χρησιμοποιείται πάντα αυτό το μοντέλο — απαιτείται υποστήριξη vision στο OpenRouter. Το endpoint analyze-media για εικόνα χρησιμοποιεί επίσης αυτή τη ρύθμιση.', 'inventio-um-ai-chat' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Agent (εργαλεία OpenRouter)', 'inventio-um-ai-chat' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Ο agent εκτελεί πολλαπλές κλήσεις API και καλεί εργαλεία στον διακομιστή (παραγωγή PDF, Word, Excel, PowerPoint). Χρησιμοποιήστε μοντέλο με υποστήριξη function/tool calling στο OpenRouter (π.χ. openai/gpt-4o, anthropic/claude-3.5-sonnet).', 'inventio-um-ai-chat' ); ?>
				</p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Ενεργό agent', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[agent_enabled]" value="1" <?php checked( ! empty( $opts['agent_enabled'] ) ); ?> />
								<?php esc_html_e( 'Ενεργοποίηση πολυβηματικού agent με εργαλεία (μόνο πάροχος OpenRouter)', 'inventio-um-ai-chat' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Μέγιστα βήματα agent', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[agent_max_steps]" value="<?php echo esc_attr( (string) $opts['agent_max_steps'] ); ?>" min="1" max="32" class="small-text" />
							<p class="description"><?php esc_html_e( 'Κάθε βήμα μπορεί να περιλαμβάνει μία κλήση μοντέλου και εκτελέσεις εργαλείων.', 'inventio-um-ai-chat' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Μοντέλο agent (προαιρετικό)', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_agent_model]" value="<?php echo esc_attr( $opts['openrouter_agent_model'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'κενό = μοντέλο εργασίας ή κύριο μοντέλο', 'inventio-um-ai-chat' ); ?>" />
							<p class="description"><?php esc_html_e( 'Αν συμπληρωθεί, χρησιμοποιείται πάντα για τον agent αντί για το μοντέλο της εργασίας.', 'inventio-um-ai-chat' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Μοντέλα ανά εργασία (κείμενο)', 'inventio-um-ai-chat' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Ο χρήστης επιλέγει «Εργασία» στο chat. Αν το πεδίο είναι κενό, χρησιμοποιείται το κύριο μοντέλο OpenRouter παραπάνω. Οι εικόνες παρακάμπτουν αυτή τη λογική και πάνε στο μοντέλο όρασης.', 'inventio-um-ai-chat' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Έγγραφα / αρχεία (PDF, Office, κ.λπ.)', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_model_documents]" value="<?php echo esc_attr( $opts['openrouter_model_documents'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'προαιρετικό — fallback στο κύριο μοντέλο', 'inventio-um-ai-chat' ); ?>" />
							<p class="description"><?php esc_html_e( 'Όταν η επιλεγμένη εργασία είναι «Έγγραφα / αρχεία» (κείμενο από συνημμένα χωρίς εικόνες).', 'inventio-um-ai-chat' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Οικονομικά', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_model_finance]" value="<?php echo esc_attr( $opts['openrouter_model_finance'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'προαιρετικό', 'inventio-um-ai-chat' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Προγραμματισμός', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_model_programming]" value="<?php echo esc_attr( $opts['openrouter_model_programming'] ); ?>" class="regular-text" placeholder="<?php esc_attr_e( 'προαιρετικό', 'inventio-um-ai-chat' ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Δίβημα εικόνα → εργασία', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_chain_vision_task]" value="1" <?php checked( ! empty( $opts['openrouter_chain_vision_task'] ) ); ?> />
								<?php esc_html_e( 'Όταν υπάρχουν εικόνες και επιλέγεται Έγγραφα / Οικονομικά / Προγραμματισμός: πρώτα ανάλυση με το μοντέλο όρασης, μετά απάντηση με το μοντέλο της εργασίας (δύο κλήσεις API).', 'inventio-um-ai-chat' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Λειτουργεί μόνο αν στη συνομιλία δεν υπάρχουν παλαιότερα μηνύματα με εικόνες· διαφορετικά χρησιμοποιείται ένα ενιαίο μοντέλο όρασης για όλο το ιστορικό.', 'inventio-um-ai-chat' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'OpenRouter — λοιπά', 'inventio-um-ai-chat' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'HTTP-Referer (προαιρετικό)', 'inventio-um-ai-chat' ); ?></th>
						<td><input type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_site_url]" value="<?php echo esc_attr( $opts['openrouter_site_url'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'X-Title (προαιρετικό)', 'inventio-um-ai-chat' ); ?></th>
						<td><input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_site_title]" value="<?php echo esc_attr( $opts['openrouter_site_title'] ); ?>" class="regular-text" /></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Βάση γνώσης (RAG)', 'inventio-um-ai-chat' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Τα embeddings χρησιμοποιούν το ίδιο OpenRouter API key. Ενεργοποιείται ανάκτηση αποσπασμάτων από τα ανεβασμένα έγγραφα πριν από κάθε απάντηση (και με πάροχο Cursor, αν υπάρχει κλειδί OpenRouter).', 'inventio-um-ai-chat' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'RAG ενεργό', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[rag_enabled]" value="1" <?php checked( ! empty( $opts['rag_enabled'] ) ); ?> />
								<?php esc_html_e( 'Έγχυση σχετικών αποσπασμάτων εγγράφων στο system prompt', 'inventio-um-ai-chat' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Μοντέλο embeddings', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[openrouter_embedding_model]" value="<?php echo esc_attr( $opts['openrouter_embedding_model'] ); ?>" class="regular-text" />
							<p class="description"><?php esc_html_e( 'Π.χ. openai/text-embedding-3-small — ίδιο API με το chat.', 'inventio-um-ai-chat' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Μέγεθος chunk (χαρακτ.)', 'inventio-um-ai-chat' ); ?></th>
						<td><input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[rag_chunk_size]" value="<?php echo esc_attr( (string) $opts['rag_chunk_size'] ); ?>" min="200" max="8000" class="small-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Επικάλυψη chunk', 'inventio-um-ai-chat' ); ?></th>
						<td><input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[rag_chunk_overlap]" value="<?php echo esc_attr( (string) $opts['rag_chunk_overlap'] ); ?>" min="0" max="2000" class="small-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Αριθμός αποσπασμάτων (top-K)', 'inventio-um-ai-chat' ); ?></th>
						<td><input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[rag_top_k]" value="<?php echo esc_attr( (string) $opts['rag_top_k'] ); ?>" min="1" max="20" class="small-text" /></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Μέγιστο μήκος RAG context', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="number" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[rag_max_context_chars]" value="<?php echo esc_attr( (string) $opts['rag_max_context_chars'] ); ?>" min="1000" max="50000" class="small-text" />
							<p class="description"><?php esc_html_e( 'Όριο χαρακτήρων για τα απόσπασματα που στέλνονται στο μοντέλο.', 'inventio-um-ai-chat' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Cursor Cloud Agents', 'inventio-um-ai-chat' ); ?></h2>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'API Key', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="password" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cursor_api_key]" value="<?php echo esc_attr( $opts['cursor_api_key'] ); ?>" class="regular-text" autocomplete="off" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Μοντέλο (προαιρετικό)', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cursor_model]" value="<?php echo esc_attr( $opts['cursor_model'] ); ?>" class="regular-text" placeholder="composer-2" />
							<p class="description"><?php esc_html_e( 'Κενό = προεπιλογή λογαριασμού. Διαθέσιμα: GET https://api.cursor.com/v1/models', 'inventio-um-ai-chat' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'GitHub repo URL', 'inventio-um-ai-chat' ); ?></th>
						<td>
							<input type="url" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cursor_repo_url]" value="<?php echo esc_attr( $opts['cursor_repo_url'] ); ?>" class="large-text" placeholder="https://github.com/org/repo" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Branch / ref', 'inventio-um-ai-chat' ); ?></th>
						<td><input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[cursor_repo_ref]" value="<?php echo esc_attr( $opts['cursor_repo_ref'] ); ?>" class="regular-text" /></td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<?php Inventio_Um_Ai_Chat_Knowledge_Admin::render_section(); ?>
		</div>
		<?php
	}
}

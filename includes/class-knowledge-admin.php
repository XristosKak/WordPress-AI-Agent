<?php
/**
 * Διαχείριση βάσης γνώσης (ανέβασμα / διαγραφή εγγράφων).
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Knowledge_Admin {

	const ACTION_UPLOAD = 'inventio_um_ai_kb_upload';
	const ACTION_DELETE = 'inventio_um_ai_kb_delete';

	public static function init() {
		add_action( 'admin_post_' . self::ACTION_UPLOAD, array( __CLASS__, 'handle_upload' ) );
		add_action( 'admin_post_' . self::ACTION_DELETE, array( __CLASS__, 'handle_delete' ) );
		add_action( 'admin_notices', array( __CLASS__, 'admin_notices' ) );
	}

	public static function admin_notices() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_GET['page'] ) || 'inventio-um-ai-chat' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( class_exists( '\Smalot\PdfParser\Parser' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		esc_html_e( 'RAG — PDF: για εξαγωγή κειμένου από PDF εκτελέστε «composer install» μέσα στο φάκελο του plugin (smalot/pdfparser). TXT/MD/HTML λειτουργούν χωρίς επιπλέον βιβλιοθήκες.', 'inventio-um-ai-chat' );
		echo '</p></div>';
	}

	public static function handle_upload() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Απαγορεύεται.', 'inventio-um-ai-chat' ) );
		}
		check_admin_referer( self::ACTION_UPLOAD );

		if ( empty( $_FILES['inventio_kb_file']['name'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			self::redirect_with_msg( 'empty' );
		}

		$file = $_FILES['inventio_kb_file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_handle_upload sanitizes.
		$title = isset( $_POST['inventio_kb_title'] ) ? sanitize_text_field( wp_unslash( $_POST['inventio_kb_title'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$allowed = array(
			'pdf'   => 'application/pdf',
			'txt'   => 'text/plain',
			'md'    => 'text/markdown',
			'html'  => 'text/html',
			'htm'   => 'text/html',
			'csv'   => 'text/csv',
			'json'  => 'application/json',
			'xlsx'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'xls'   => 'application/vnd.ms-excel',
		);

		add_filter(
			'upload_mimes',
			static function ( $mimes ) use ( $allowed ) {
				foreach ( $allowed as $ext => $mime ) {
					$mimes[ $ext ] = $mime;
				}
				return $mimes;
			}
		);

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$move = wp_handle_upload( $file, array( 'test_form' => false ) );
		if ( isset( $move['error'] ) ) {
			self::redirect_with_msg( 'upload_error', $move['error'] );
		}

		$settings = Inventio_Um_Ai_Chat_Admin_Settings::get();
		if ( empty( $settings['openrouter_api_key'] ) ) {
			@unlink( $move['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			self::redirect_with_msg( 'no_key' );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 );
		}

		$res = Inventio_Um_Ai_Chat_Kb_Ingest::ingest_uploaded_file(
			$settings,
			$move['file'],
			basename( $file['name'] ),
			isset( $move['type'] ) ? (string) $move['type'] : '',
			$title
		);

		@unlink( $move['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( is_wp_error( $res ) ) {
			self::redirect_with_msg( 'ingest_error', $res->get_error_message() );
		}

		self::redirect_with_msg( 'ok' );
	}

	public static function handle_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Απαγορεύεται.', 'inventio-um-ai-chat' ) );
		}
		check_admin_referer( self::ACTION_DELETE );

		$id = isset( $_POST['document_id'] ) ? absint( $_POST['document_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! $id ) {
			self::redirect_with_msg( 'bad_id' );
		}

		Inventio_Um_Ai_Chat_Database::kb_delete_document( $id );
		self::redirect_with_msg( 'deleted' );
	}

	/**
	 * @param string      $code
	 * @param string|null $detail
	 */
	protected static function redirect_with_msg( $code, $detail = null ) {
		$url = admin_url( 'options-general.php?page=inventio-um-ai-chat' );
		$url = add_query_arg( 'inventio_kb', rawurlencode( $code ), $url );
		if ( null !== $detail && '' !== (string) $detail ) {
			$url = add_query_arg( 'inventio_kb_d', rawurlencode( (string) $detail ), $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	public static function render_section() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$msgs = array(
			'ok'           => __( 'Το έγγραφο ενσωματώθηκε στη βάση γνώσης.', 'inventio-um-ai-chat' ),
			'deleted'      => __( 'Το έγγραφο διαγράφηκε.', 'inventio-um-ai-chat' ),
			'empty'        => __( 'Δεν επιλέχθηκε αρχείο.', 'inventio-um-ai-chat' ),
			'no_key'       => __( 'Απαιτείται OpenRouter API key για embeddings.', 'inventio-um-ai-chat' ),
			'bad_id'       => __( 'Μη έγκυρο αίτημα διαγραφής.', 'inventio-um-ai-chat' ),
			'upload_error' => __( 'Σφάλμα ανεβάσματος.', 'inventio-um-ai-chat' ),
			'ingest_error' => __( 'Σφάλμα επεξεργασίας εγγράφου.', 'inventio-um-ai-chat' ),
		);

		if ( isset( $_GET['inventio_kb'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$code = sanitize_key( wp_unslash( $_GET['inventio_kb'] ) );
			if ( isset( $msgs[ $code ] ) ) {
				$txt = $msgs[ $code ];
				if ( 'upload_error' === $code || 'ingest_error' === $code ) {
					if ( isset( $_GET['inventio_kb_d'] ) ) {
						$txt .= ' ' . sanitize_text_field( wp_unslash( rawurldecode( (string) $_GET['inventio_kb_d'] ) ) );
					}
				}
				$ok_codes = array( 'ok', 'deleted' );
				$class    = in_array( $code, $ok_codes, true ) ? 'notice-success' : 'notice-error';
				echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $txt ) . '</p></div>';
			}
		}

		$docs = Inventio_Um_Ai_Chat_Database::kb_list_documents();
		?>
		<hr />
		<h2><?php esc_html_e( 'Βάση γνώσης (RAG)', 'inventio-um-ai-chat' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Ανεβάστε εταιρικά έγγραφα (PDF, TXT, MD, HTML, CSV). Το chat χρησιμοποιεί embeddings μέσω OpenRouter για να εμφανίζει σχετικά αποσπάσματα πριν απαντήσει ο βοηθός.', 'inventio-um-ai-chat' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="margin: 1em 0;">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_UPLOAD ); ?>" />
			<?php wp_nonce_field( self::ACTION_UPLOAD ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Νέο έγγραφο', 'inventio-um-ai-chat' ); ?></th>
					<td>
						<p><input type="file" name="inventio_kb_file" accept=".pdf,.txt,.md,.html,.htm,.csv,.json" required /></p>
						<p>
							<label>
								<?php esc_html_e( 'Τίτλος (προαιρετικό)', 'inventio-um-ai-chat' ); ?>
								<input type="text" name="inventio_kb_title" class="regular-text" placeholder="<?php esc_attr_e( 'Π.χ. Εταιρικό εγχειρίδιο 2025', 'inventio-um-ai-chat' ); ?>" />
							</label>
						</p>
						<?php submit_button( __( 'Ανέβασμα & ευρετηρίαση', 'inventio-um-ai-chat' ), 'secondary', 'submit', false ); ?>
					</td>
				</tr>
			</table>
		</form>

		<h3><?php esc_html_e( 'Ανεβασμένα έγγραφα', 'inventio-um-ai-chat' ); ?></h3>
		<?php if ( empty( $docs ) ) : ?>
			<p><?php esc_html_e( 'Δεν υπάρχουν έγγραφα.', 'inventio-um-ai-chat' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Τίτλος', 'inventio-um-ai-chat' ); ?></th>
						<th><?php esc_html_e( 'Αρχείο', 'inventio-um-ai-chat' ); ?></th>
						<th><?php esc_html_e( 'Chunks', 'inventio-um-ai-chat' ); ?></th>
						<th><?php esc_html_e( 'Ημερομηνία', 'inventio-um-ai-chat' ); ?></th>
						<th><?php esc_html_e( 'Ενέργειες', 'inventio-um-ai-chat' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $docs as $d ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $d->title ); ?></td>
							<td><?php echo esc_html( (string) $d->filename ); ?></td>
							<td><?php echo esc_html( (string) $d->chunk_count ); ?></td>
							<td><?php echo esc_html( mysql2date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $d->created_at ) ); ?></td>
							<td>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( 'Διαγραφή εγγράφου και όλων των chunks;', 'inventio-um-ai-chat' ) ); ?>');">
									<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION_DELETE ); ?>" />
									<input type="hidden" name="document_id" value="<?php echo esc_attr( (string) $d->id ); ?>" />
									<?php wp_nonce_field( self::ACTION_DELETE ); ?>
									<button type="submit" class="button-link-delete"><?php esc_html_e( 'Διαγραφή', 'inventio-um-ai-chat' ); ?></button>
								</form>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
		<?php
	}
}

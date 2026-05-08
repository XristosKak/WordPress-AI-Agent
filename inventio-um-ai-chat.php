<?php
/**
 * Plugin Name: Inventio UM AI Chat
 * Description: Shortcode για chat τύπου ChatGPT με ιστορικό ανά χρήστη (Ultimate Member / σύνδεση WordPress). OpenRouter ή Cursor Cloud Agents API. RAG (ανέβασμα εγγράφων).
 * Version: 1.7.4
 * Author: Inventio
 * Text Domain: inventio-um-ai-chat
 * Requires at least: 6.0
 * Requires PHP: 8.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'INVENTIO_UM_AI_CHAT_VERSION', '1.7.4' );
define( 'INVENTIO_UM_AI_CHAT_FILE', __FILE__ );
define( 'INVENTIO_UM_AI_CHAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'INVENTIO_UM_AI_CHAT_URL', plugin_dir_url( __FILE__ ) );

if ( is_readable( INVENTIO_UM_AI_CHAT_DIR . 'vendor/autoload.php' ) ) {
	require_once INVENTIO_UM_AI_CHAT_DIR . 'vendor/autoload.php';
}

require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-database.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-openrouter-client.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-cursor-client.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-system-prompt.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-kb-chunker.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-kb-text-extract.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-document-export.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-agent-tools.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-agent-runner.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-chat-attachments.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-media-generation-block.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-kb-ingest.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-kb-retrieval.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-admin-settings.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-knowledge-admin.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-rest-controller.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-top-models-catalog.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-shortcode-top-models.php';
require_once INVENTIO_UM_AI_CHAT_DIR . 'includes/class-shortcode.php';

register_activation_hook( __FILE__, array( 'Inventio_Um_Ai_Chat_Database', 'activate' ) );

add_action(
	'plugins_loaded',
	function () {
		load_plugin_textdomain( 'inventio-um-ai-chat', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		Inventio_Um_Ai_Chat_Database::maybe_upgrade();
		Inventio_Um_Ai_Chat_Admin_Settings::init();
		Inventio_Um_Ai_Chat_Knowledge_Admin::init();
		Inventio_Um_Ai_Chat_Rest_Controller::init();
		Inventio_Um_Ai_Chat_Shortcode_Top_Models::init();
		Inventio_Um_Ai_Chat_Shortcode::init();
	}
);

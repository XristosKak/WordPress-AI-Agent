<?php
/**
 * Κατάλογος μοντέλων Puter για το shortcode [top-models].
 *
 * Φίλτρο: inventio_um_ai_chat_puter_top_models_catalog
 *
 * Κάθε στοιχείο: id (string), kind: chat|chat_search|chat_oss|image|vision|ocr|video|tts, label (προαιρετικό).
 *
 * @package Inventio_Um_Ai_Chat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Inventio_Um_Ai_Chat_Top_Models_Catalog {

	/**
	 * @return array<int, array{id: string, kind: string, label?: string}>
	 */
	public static function get_models() {
		$models = array_merge(
			self::tts_models(),
			self::image_models(),
			self::vision_models(),
			self::ocr_models(),
			self::video_models(),
			self::chat_models(),
			self::chat_web_search_models(),
			self::open_source_gpt_oss_models()
		);

		return apply_filters( 'inventio_um_ai_chat_puter_top_models_catalog', $models );
	}

	/**
	 * @return array<int, array{id: string, kind: string}>
	 */
	protected static function tts_models() {
		$ids = array(
			'gpt-4o-mini-tts',
			'tts-1',
			'tts-1-hd',
		);
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = array(
				'id'   => $id,
				'kind' => 'tts',
			);
		}
		return $out;
	}

	/**
	 * @return array<int, array{id: string, kind: string}>
	 */
	protected static function image_models() {
		$ids = array(
			'gpt-image-2',
			'gpt-image-1.5',
			'gpt-image-1-mini',
			'gpt-image-1',
			'dall-e-3',
			'dall-e-2',
		);
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = array(
				'id'   => $id,
				'kind' => 'image',
			);
		}
		return $out;
	}

	/**
	 * Ανάλυση εικόνας με vision μοντέλα (Puter: puter.ai.chat(prompt, imageFile, false, { model })).
	 *
	 * @return array<int, array{id: string, kind: string, label?: string}>
	 */
	protected static function vision_models() {
		$definitions = array(
			array(
				'id'    => 'gpt-4o',
				'label' => 'GPT-4o (vision)',
			),
			array(
				'id'    => 'gpt-4o-mini',
				'label' => 'GPT-4o mini (vision)',
			),
			array(
				'id'    => 'gpt-5',
				'label' => 'GPT-5 (vision)',
			),
			array(
				'id'    => 'gpt-5-mini',
				'label' => 'GPT-5 mini (vision)',
			),
			array(
				'id'    => 'claude-sonnet-4-6',
				'label' => 'Claude Sonnet 4.6 (vision)',
			),
			array(
				'id'    => 'claude-opus-4-7',
				'label' => 'Claude Opus 4.7 (vision)',
			),
			array(
				'id'    => 'gpt-5.4-mini',
				'label' => 'GPT-5.4 mini (vision)',
			),
			array(
				'id'    => 'gpt-5-nano',
				'label' => 'GPT-5 nano (vision)',
			),
		);
		$out = array();
		foreach ( $definitions as $row ) {
			$out[] = array(
				'id'    => $row['id'],
				'kind'  => 'vision',
				'label' => $row['label'],
			);
		}
		return $out;
	}

	/**
	 * OCR — εξαγωγή κειμένου από εικόνα (Puter: puter.ai.img2txt · provider στο id).
	 *
	 * @return array<int, array{id: string, kind: string, label?: string}>
	 */
	protected static function ocr_models() {
		$definitions = array(
			array(
				'id'    => 'aws-textract',
				'label' => 'AWS Textract',
			),
			array(
				'id'    => 'mistral',
				'label' => 'Mistral OCR',
			),
		);
		$out = array();
		foreach ( $definitions as $row ) {
			$out[] = array(
				'id'    => $row['id'],
				'kind'  => 'ocr',
				'label' => $row['label'],
			);
		}
		return $out;
	}

	/**
	 * Text-to-video (Puter: puter.ai.txt2vid). Χρόνος παράδοσης: πολλά λεπτά.
	 *
	 * @return array<int, array{id: string, kind: string, label?: string}>
	 */
	protected static function video_models() {
		$definitions = array(
			array(
				'id'    => 'sora-2',
				'label' => 'OpenAI Sora 2',
			),
			array(
				'id'    => 'sora-2-pro',
				'label' => 'OpenAI Sora 2 Pro',
			),
			array(
				'id'    => 'veo-2.0-generate-001',
				'label' => 'Google Veo 2',
			),
			array(
				'id'    => 'veo-3.0-generate-001',
				'label' => 'Google Veo 3',
			),
			array(
				'id'    => 'veo-3.0-fast-generate-001',
				'label' => 'Google Veo 3 Fast',
			),
			array(
				'id'    => 'veo-3.1-generate-preview',
				'label' => 'Google Veo 3.1',
			),
			array(
				'id'    => 'veo-3.1-fast-generate-preview',
				'label' => 'Google Veo 3.1 Fast',
			),
			array(
				'id'    => 'veo-3.1-lite-generate-preview',
				'label' => 'Google Veo 3.1 Lite',
			),
		);
		$out = array();
		foreach ( $definitions as $row ) {
			$out[] = array(
				'id'    => $row['id'],
				'kind'  => 'video',
				'label' => $row['label'],
			);
		}
		return $out;
	}

	/**
	 * @return array<int, array{id: string, kind: string}>
	 */
	protected static function chat_models() {
		$ids = array(
			'gpt-5.5-pro',
			'gpt-5.5',
			'gpt-5.4-mini',
			'gpt-5.4-nano',
			'gpt-5.4',
			'gpt-5.4-pro',
			'gpt-5.3-chat',
			'gpt-5.2',
			'gpt-5.2-chat',
			'gpt-5.2-pro',
			'gpt-5.1',
			'gpt-5.1-chat-latest',
			'gpt-5.3-codex',
			'gpt-5.2-codex',
			'gpt-5.1-codex',
			'gpt-5.1-codex-mini',
			'gpt-5.1-codex-max',
			'gpt-5-codex',
			'gpt-5',
			'gpt-5-mini',
			'gpt-5-nano',
			'gpt-5-chat-latest',
			'gpt-4.1',
			'gpt-4.1-mini',
			'gpt-4.1-nano',
			'gpt-4.5-preview',
			'gpt-4o',
			'gpt-4o-mini',
			'o1',
			'o1-mini',
			'o1-pro',
			'o3',
			'o3-mini',
			'o4-mini',
			'claude-opus-4-7',
			'claude-opus-4.6-fast',
			'claude-sonnet-4-6',
			'claude-opus-4-6',
			'claude-opus-4-5',
			'claude-haiku-4-5',
			'claude-sonnet-4-5',
			'claude-opus-4-1',
			'claude-opus-4',
			'claude-sonnet-4',
			'deepseek/deepseek-r1',
		);
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = array(
				'id'   => $id,
				'kind' => 'chat',
			);
		}
		return $out;
	}

	/**
	 * Συνομιλία με εργαλείο αναζήτησης ιστού (Puter: tools web_search — συνήθως μοντέλα OpenAI με πρόθεμα openai/).
	 *
	 * @return array<int, array{id: string, kind: string, label?: string}>
	 */
	protected static function chat_web_search_models() {
		$definitions = array(
			array(
				'id'    => 'openai/gpt-5.5-pro',
				'label' => 'GPT-5.5 Pro + web',
			),
			array(
				'id'    => 'openai/gpt-5.5',
				'label' => 'GPT-5.5 + web',
			),
			array(
				'id'    => 'openai/gpt-5.4-pro',
				'label' => 'GPT-5.4 Pro + web',
			),
			array(
				'id'    => 'openai/gpt-5.4',
				'label' => 'GPT-5.4 + web',
			),
			array(
				'id'    => 'openai/gpt-5.4-mini',
				'label' => 'GPT-5.4 mini + web',
			),
			array(
				'id'    => 'openai/gpt-5.4-nano',
				'label' => 'GPT-5.4 nano + web',
			),
			array(
				'id'    => 'openai/gpt-5.3-chat',
				'label' => 'GPT-5.3 Chat + web',
			),
			array(
				'id'    => 'openai/gpt-5.2-chat',
				'label' => 'GPT-5.2 Chat + web',
			),
			array(
				'id'    => 'openai/gpt-5.2',
				'label' => 'GPT-5.2 + web',
			),
			array(
				'id'    => 'openai/gpt-5-mini',
				'label' => 'GPT-5 mini + web',
			),
			array(
				'id'    => 'openai/gpt-5-nano',
				'label' => 'GPT-5 nano + web',
			),
			array(
				'id'    => 'openai/gpt-5-chat-latest',
				'label' => 'GPT-5 Chat (latest) + web',
			),
			array(
				'id'    => 'openai/gpt-4o',
				'label' => 'GPT-4o + web',
			),
			array(
				'id'    => 'openai/gpt-4o-mini',
				'label' => 'GPT-4o mini + web',
			),
			array(
				'id'    => 'openai/o4-mini',
				'label' => 'o4-mini + web',
			),
			array(
				'id'    => 'openai/o3-mini',
				'label' => 'o3-mini + web',
			),
		);
		$out = array();
		foreach ( $definitions as $row ) {
			$out[] = array(
				'id'    => $row['id'],
				'kind'  => 'chat_search',
				'label' => $row['label'],
			);
		}
		return $out;
	}

	/**
	 * Open-weight μοντέλα GPT-OSS της OpenAI (Apache 2.0). Ετικέτα με πρόθεμα «OS ».
	 *
	 * @return array<int, array{id: string, kind: string, label?: string}>
	 */
	protected static function open_source_gpt_oss_models() {
		$definitions = array(
			array(
				'id'    => 'openai/gpt-oss-120b',
				'label' => 'OS GPT-OSS 120B',
			),
			array(
				'id'    => 'openai/gpt-oss-20b',
				'label' => 'OS GPT-OSS 20B',
			),
			array(
				'id'    => 'openai/gpt-oss-safeguard-20b',
				'label' => 'OS GPT-OSS Safeguard 20B',
			),
		);
		$out = array();
		foreach ( $definitions as $row ) {
			$out[] = array(
				'id'    => $row['id'],
				'kind'  => 'chat_oss',
				'label' => $row['label'],
			);
		}
		return $out;
	}
}

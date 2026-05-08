# Configuration (wp-admin)

All settings are stored in the WordPress option `inventio_um_ai_chat_settings` and edited under **Settings → Inventio AI Chat**. The admin screen also shows copy-paste **shortcode** examples for the main chat and for **`[top-models]`**.

---

## API provider

| Value | Description |
|-------|-------------|
| **openrouter** | Recommended for chat. Supports embeddings, vision-capable models, and the agent with function/tool calling. |
| **cursor** | Cursor Cloud Agents API. Requires a valid GitHub repository URL and an API key from the Cursor Dashboard. |

---

## OpenRouter

| Field | Purpose |
|-------|---------|
| **OpenRouter API key** | From [openrouter.ai/keys](https://openrouter.ai/keys) |
| **Default chat model** | e.g. `openai/gpt-4o-mini` — used when no task-specific override is set |
| **Vision / media analysis model** | Used when messages include images and for the `POST /analyze-media` endpoint. Must be a **vision-capable** model on OpenRouter. |
| **Models per task** | If left empty, the default chat model is used. You can set different model slugs for `documents`, `finance`, and `programming` tasks. |
| **Vision → task chain** | When enabled, if the thread contains images, the plugin can first run a vision pass, then a second call using the user-selected task model (see filter `inventio_um_ai_chat_should_chain_vision_task`). |
| **HTTP-Referer / title** | Optional headers for OpenRouter policy compliance (`HTTP-Referer`, `X-Title`). |

### Agent (OpenRouter only)

| Field | Purpose |
|-------|---------|
| **Enable agent** | Multi-step loop with **tools** (e.g. `export_office_file`, `create_presentation`). |
| **Max agent steps** | 1–32 (default 8). Each step may include a model call and tool executions. |
| **Agent model** | Often a model that supports reliable tool calling (may differ from the default chat model). |

When the agent is active, PHP may raise `max_execution_time` (e.g. 600 seconds) for long-running requests.

---

## Cursor

| Field | Purpose |
|-------|---------|
| **Cursor API key** | From the Cursor Dashboard (Integrations / Agents). |
| **Model** | Per Cursor Agents API availability. |
| **Repository URL** | GitHub repository connected to the agent. |
| **Branch / ref** | Default `main` or your working branch. |

---

## RAG (knowledge base)

| Field | Purpose |
|-------|---------|
| **Enable RAG** | Injects retrieved chunk text from uploaded KB documents into the request context. |
| **Embeddings model** | Must be an **embedding** model on OpenRouter, not a chat model (e.g. `openai/text-embedding-3-small`). |
| **Chunk size** | Characters per chunk (sanitized within safe bounds in code). |
| **Chunk overlap** | Overlap between adjacent chunks to preserve context at boundaries. |
| **Top-K** | How many chunks to retrieve for each user query. |
| **Max RAG context characters** | Hard cap on how much retrieved text is injected into the prompt. |

Do **not** put a chat model slug in the embeddings field; use an embedding endpoint supported by OpenRouter.

---

## Shortcode: main chat

Display on any page:

```text
[inventio_ai_chat]
```

With optional attributes:

```text
[inventio_ai_chat height="min(70vh, 640px)" class="custom-wrap"]
```

The `height` value is exposed to CSS as `--inventio-ai-chat-height` where the stylesheet supports it.

<a id="shortcode-top-models-puterjs"></a>

---

## Shortcode: `[top-models]` (Puter.js)

This shortcode is **independent** of the plugin’s OpenRouter/Cursor configuration. It:

1. Enqueues **Puter.js v2** from the official CDN (`https://js.puter.com/v2/`).  
2. Renders a toolbar with a **grouped dropdown** of models (see `includes/class-top-models-catalog.php`).  
3. Provides a text area, submit button, optional **image file** input (for vision and OCR modes), status text, contextual hints, and an output region.

Usage:

```text
[top-models]
```

Optional attributes:

```text
[top-models height="min(72vh, 680px)" class="my-puter-wrap"]
```

### Billing and identity

Usage limits and billing for Puter’s AI APIs are governed by **Puter**, not by this WordPress plugin. Users typically authenticate with Puter in the browser; consult [Puter documentation](https://docs.puter.com/) for accounts, pricing, and quotas.

### Model groups (`kind` values)

The catalog merges several PHP builders. Each model entry has:

- **`id`** — string passed to Puter (e.g. `gpt-4o`, `openai/gpt-oss-120b`, `aws-textract`).  
- **`kind`** — determines UI grouping and JavaScript behavior.  
- **`label`** (optional) — human-readable label in the dropdown.

| `kind` | Behavior (frontend) |
|--------|---------------------|
| **chat** | `puter.ai.chat(prompt, { model })` |
| **chat_search** | Same as chat plus OpenAI **web search** tool: `tools: [{ type: 'web_search' }]` — typically use `openai/...` model IDs per Puter docs |
| **chat_oss** | Open-weight **GPT-OSS** models (`openai/gpt-oss-*`); labels are prefixed with **OS** (e.g. “OS GPT-OSS 120B”) |
| **image** | `puter.ai.txt2img(prompt, { model })` |
| **vision** | Requires an uploaded image file; `puter.ai.chat(prompt, file, false, { model })` |
| **ocr** | Requires an image file; `puter.ai.img2txt(file, { provider })` where `id` is the provider (`aws-textract`, `mistral`) |
| **video** | `puter.ai.txt2vid(prompt, { model })` — can take **minutes** |
| **tts** | `puter.ai.txt2speech(...)` with OpenAI TTS models |

Hints in the UI explain TTS voice defaults, image/video latency, vision instructions, OCR (textarea disabled for pure OCR), and web-search caveats.

### Developer filter: customize the catalog

```php
add_filter( 'inventio_um_ai_chat_puter_top_models_catalog', function ( array $models ) {
	// Each item: [ 'id' => string, 'kind' => string, 'label' => optional string ]
	return $models;
}, 10, 1 );
```

Use this to add/remove models, fix IDs for your Puter tier, or rename labels without editing plugin core.

---

## Developer filters (main chat / server)

| Filter | Purpose |
|--------|---------|
| `inventio_um_ai_chat_system_prompt` | Adjust the system prompt (default lives in `includes/class-system-prompt.php`). |
| `inventio_um_ai_chat_user_can_chat` | `(bool, $user_id)` — restrict chat access (e.g. Ultimate Member roles). |
| `inventio_um_ai_chat_request_task` | Modify the task string from REST (`general`, `documents`, etc.). |
| `inventio_um_ai_chat_export_max_bytes` | Maximum export file size in bytes. |
| `inventio_um_ai_chat_puter_top_models_catalog` | Customize Puter model list for `[top-models]` (see above). |

Additional filters are listed in [development.md](development.md).

# REST API

All programmatic access for the **main chat** goes through the WordPress REST API under a dedicated namespace. The **`[top-models]`** shortcode does **not** call these routes — it uses Puter.js directly in the browser.

---

## Namespace

```text
/wp-json/inventio-um-ai/v1
```

### Authentication and nonce

Every endpoint below requires:

1. **`is_user_logged_in()`** — an authenticated WordPress user session (cookies).  
2. Header **`X-WP-Nonce`** set to `wp_create_nonce( 'wp_rest' )`.

The bundled **`chat.js`** reads the nonce from localized script data and sends it on each `fetch` request. Missing or invalid nonce → **401** or **403** with standard WordPress REST error JSON.

### Access filter

```php
apply_filters( 'inventio_um_ai_chat_user_can_chat', true, $user_id );
```

Returning **`false`** causes the REST layer to respond with **403** (“no access to chat”) even for logged-in users — useful for membership or role checks.

---

## Endpoints

### `GET /conversations`

Returns the current user’s conversations.

**Response:** JSON array of objects such as `{ id, title, created_at, updated_at }` (exact fields match `class-rest-controller.php` serialization).

---

### `POST /conversations`

Creates an empty conversation.

**Optional JSON body:** `{ "title": "..." }`

**Response:** Conversation object.

---

### `DELETE /conversations/{id}`

Deletes a conversation owned by the current user and removes associated attachment files under the plugin’s upload structure for that conversation.

**Response:** `{ "deleted": true }` on success.

---

### `GET /conversations/{id}/messages`

Lists all messages for the conversation (ownership enforced).

**Response:** JSON array of `{ id, role, content, attachments[], created_at }` (shape may include extra metadata — verify in controller).

---

### `POST /conversations/{id}/messages`

Sends a user message and returns the assistant reply via the configured provider (**OpenRouter** or **Cursor**).

**Body — choose one:**

1. **JSON:** `{ "content": "...", "task": "general|documents|finance|programming" }`  
2. **Multipart (`FormData`):** fields `content`, `task`, and file field **`attachments[]`** for uploads.

**Successful response (typical):**

```json
{
  "conversation": { },
  "messages": [ ]
}
```

The `messages` array usually contains the latest **user + assistant** pair for UI refresh.

**Errors:** **400** for empty content; **500** / timeouts for upstream API or PHP failures — inspect server logs.

---

### `POST /analyze-media`

Accepts **multipart** upload of an image or PDF (and other allowed MIME types per `class-chat-attachments.php`). Uses the **vision / analysis model** from settings to describe or extract content via OpenRouter.

Implementation: `Inventio_Um_Ai_Chat_Rest_Controller::analyze_media`.

---

### `POST /export-document`

Generates **PDF**, **Word**, or **Excel** from plain text (not raw binary pasted as chat).

**JSON body:**

```json
{
  "format": "pdf|docx|xlsx",
  "title": "filename-base",
  "text": "full text to export",
  "rows": null
}
```

For structured spreadsheets, **`rows`** may be a two-dimensional array of cell values.

**Response:**

```json
{
  "filename": "...",
  "mime": "...",
  "data": "<base64-encoded binary>"
}
```

**Size limit:** filter **`inventio_um_ai_chat_export_max_bytes`** (default on the order of a few megabytes).

---

## Security notes

- Conversation content is **not** exposed anonymously; REST checks ownership or user context before returning rows.  
- Attachment URLs under uploads may still be reachable depending on server **directory listing** and WordPress **file URL** behavior — harden uploads directory policy at the web server level if needed.

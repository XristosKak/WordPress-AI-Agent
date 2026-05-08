# Documentation — Inventio UM AI Chat

This directory contains the detailed documentation for the plugin. The authoritative **version number** is `INVENTIO_UM_AI_CHAT_VERSION` in the main plugin file (`inventio-um-ai-chat.php`).

## Table of contents

1. **[Installation](installation.md)** — Composer, zip builds without Composer on the server, PHP extensions (`zip`, `mbstring`), Local WP notes  
2. **[Configuration](configuration.md)** — OpenRouter vs Cursor, keys, models per task, agent, RAG, embeddings, shortcodes `[inventio_ai_chat]` and `[top-models]` (Puter.js)  
3. **[REST API](rest-api.md)** — Routes, nonce, JSON / multipart bodies, error patterns  
4. **[RAG and attachments](rag-and-attachments.md)** — Knowledge base upload, chunking, file types, Excel extraction limits  
5. **[Troubleshooting](troubleshooting.md)** — HTTP 500, corrupt Word, PhpSpreadsheet, `mb_detect_encoding`, timeouts, Composer platform issues  
6. **[Development](development.md)** — File structure, WordPress hooks, `composer.json` constraints, release zip script  

## High-level user flow

```text
User logs in → Page with [inventio_ai_chat] → REST calls with X-WP-Nonce
→ (optional) RAG context from KB documents
→ OpenRouter or Cursor → Messages stored in the database
→ (optional) agent tool steps → files under uploads
→ Download PDF/Word/Excel from export buttons
```

The **`[top-models]`** shortcode is a **separate** client-side flow: it uses Puter.js in the browser and does **not** use the plugin’s OpenRouter/Cursor API keys. End users may need a Puter account for usage/credits as described in Puter’s documentation.

For the repository overview, see the root [README.md](../README.md).

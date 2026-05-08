# RAG and chat attachments

This document explains how user-uploaded files are handled in the main chat flow and how the **Retrieval-Augmented Generation (RAG)** pipeline augments prompts with knowledge-base content.

---

## Attachments in chat messages

Users can attach files (images, PDF, Office formats, etc.) through the chat UI where the front-end supports it.

### Server-side flow (summary)

1. Uploads are validated and processed by `class-chat-attachments.php`.  
2. Files are stored under a structured path tied to **user**, **conversation**, and **message** identifiers.  
3. For **OpenRouter**, multimodal message payloads are built according to MIME type (text segments, image URLs or base64, etc.).  
4. **Cursor** integration uses extracted text paths where vision is not applicable — see implementation in the REST controller and attachment helpers.  
5. Text extraction from PDF, HTML, Excel, and other formats reuses **`Inventio_Um_Ai_Chat_Kb_Text_Extract`** — the same core logic as RAG document ingestion, keeping parsing behavior consistent.

---

## Excel (`.xlsx` / `.xls`)

PhpSpreadsheet is used with performance-oriented settings:

- Readers use **`readDataOnly`** where appropriate to reduce memory use.  
- **`rangeToArray`** is called with **`calculateFormulas = false`** so extremely complex financial spreadsheets do not trigger **`CalculationException`** during a simple text dump.

Configurable limits (filters such as `inventio_um_ai_chat_excel_max_sheets`) cap how many sheets, rows, and columns are scanned — see code and filters for exact names.

---

## Text encoding (`to_utf8`)

Legacy encoding detection uses **`mb_detect_encoding`** with a curated candidate list.  
Invalid PHP encoding aliases are avoided: for Greek legacy pages **`CP1253`** is used instead of **`Windows-1253`** (invalid on PHP 8.2+), and candidates are intersected with **`mb_list_encodings()`** so only supported labels are passed to `mb_convert_encoding`.

---

## RAG — purpose

RAG injects **relevant excerpts** from administrator-uploaded documents into the model context so answers can cite internal material without storing full documents in every prompt.

### High-level pipeline

1. **Ingest:** Upload file → extract plain text (`class-kb-text-extract.php`) → split into chunks (`class-kb-chunker.php`).  
2. **Embed:** Call OpenRouter with the **embedding** model configured in settings (must not be a chat completion model).  
3. **Store:** Rows in `wp_*inventio_um_ai_kb_documents` and `wp_*inventio_um_ai_kb_chunks` (see `class-database.php`).  
4. **Retrieve:** On each user message, embed the latest query text and select **top-K** similar chunks (`class-kb-retrieval.php`).  
5. **Inject:** Retrieved chunks are appended to the API payload (system or user context blocks, depending on implementation version) before the completion request.

### Tunables

Chunk size, overlap, top-K, and maximum injected character count are documented under **RAG** in [configuration.md](configuration.md).

### Critical rule for embeddings

Never assign a **chat** model slug to the embeddings field. Use an **embedding** model ID that OpenRouter exposes for embedding endpoints.

---

## Agent-exported files

When the agent invokes Office export tools, generated files are written under **`wp-content/uploads/`** following plugin conventions, and the response may include **public URLs** for download.

In **`chat.js`**, bare `https://` URLs inside assistant messages are turned into clickable links (and limited Markdown-style links where supported) so users can open agent-produced downloads quickly.

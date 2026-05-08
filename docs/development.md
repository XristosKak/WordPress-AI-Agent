# Development and codebase layout

This document describes how the plugin is structured, how PHP dependencies are managed, and which WordPress hooks are exposed for customization.

---

## Directory structure

```text
inventio-um-ai-chat/
├── inventio-um-ai-chat.php      # Bootstrap, constants, activation, includes
├── composer.json / composer.lock
├── assets/
│   ├── chat.js                  # REST client, conversation UI, exports, URL linkify
│   ├── chat.css
│   ├── top-models.js          # [top-models]: Puter.js (chat, web search, GPT-OSS, image, vision, OCR, video, TTS)
│   └── top-models.css
├── includes/
│   ├── class-database.php       # MySQL schema, conversations, messages, KB tables
│   ├── class-rest-controller.php
│   ├── class-openrouter-client.php
│   ├── class-cursor-client.php
│   ├── class-system-prompt.php
│   ├── class-shortcode.php              # [inventio_ai_chat]
│   ├── class-shortcode-top-models.php   # [top-models], localizes Puter catalog + i18n
│   ├── class-top-models-catalog.php    # Puter model definitions (all kinds)
│   ├── class-admin-settings.php
│   ├── class-knowledge-admin.php
│   ├── class-document-export.php       # PDF / Word / Excel generation
│   ├── class-chat-attachments.php
│   ├── class-agent-tools.php
│   ├── class-agent-runner.php
│   ├── class-kb-*.php                  # chunking, ingest, retrieval, text extract
│   └── ...
├── scripts/
│   └── build-release.ps1        # Zip with vendor/ for hosts without Composer
└── docs/                        # Markdown documentation (English)
```

---

## Composer dependencies

Main libraries (see `composer.json`):

| Package | Role |
|---------|------|
| `phpoffice/phpspreadsheet` | Excel read/write for exports and text extraction |
| `phpoffice/phpword` | Word export |
| `phpoffice/phppresentation` | Presentation generation (agent tool) — currently **`dev-master`** in `composer.json` so it remains compatible with PhpSpreadsheet 5.x (stable tags did not allow both); the lock file pins a commit |
| `dompdf/dompdf` | PDF export |
| `smalot/pdfparser` | PDF text extraction |
| `maennchen/zipstream-php` | Explicit **`^2.1`** so the dependency tree stays compatible with **PHP 8.1+** (ZipStream 3.2+ required PHP 8.3 via `php-64bit`) |

**`prefer-stable`: true** is set so transitive packages prefer stable releases where possible.

After editing `composer.json`:

```bash
composer update --no-dev --optimize-autoloader
```

The `vendor/` directory should not be committed if your workflow runs `composer install` on deploy; use the release script for zip distributions that must include `vendor/`.

---

## Release zip (Windows)

From the plugin root:

```powershell
.\scripts\build-release.ps1
```

With a specific PHP binary:

```powershell
$env:INVENTIO_PHP = 'C:\path\to\php.exe'
.\scripts\build-release.ps1
```

Output zip is written under `dist/`.

---

## Hooks and filters (non-exhaustive)

| Hook / filter | Purpose |
|---------------|---------|
| `inventio_um_ai_chat_system_prompt` | Override or wrap the default system prompt string |
| `inventio_um_ai_chat_user_can_chat` | Return `false` to block REST chat for a user ID |
| `inventio_um_ai_chat_request_task` | Adjust task slug from the REST request |
| `inventio_um_ai_chat_export_max_bytes` | Cap export payload size |
| `inventio_um_ai_chat_excel_max_sheets` | Limits Excel sheet iteration during text extraction |
| `inventio_um_ai_chat_should_chain_vision_task` | Control vision-then-task chaining behavior |
| `inventio_um_ai_chat_puter_top_models_catalog` | Modify the array of models for `[top-models]` |

Inspect `includes/*.php` for additional `apply_filters` / `do_action` calls as the codebase evolves.

---

## Git workflow recommendations

- Small, focused commits with clear messages.  
- Keep `vendor/` out of version control when CI or servers run Composer (see `.gitignore`).  
- For frontend tweaks, prefer child themes or a small companion plugin over editing plugin files directly unless you maintain a fork.

---

## Compatibility notes

- REST requests require a logged-in user and a valid **`wp_rest`** nonce passed as **`X-WP-Nonce`** (handled in `chat.js`).  
- Puter.js runs entirely in the visitor’s browser for `[top-models]`; ad blockers or CSP rules may block the CDN script — see troubleshooting.  
- PHP **8.1** is the minimum supported version as declared in the plugin header.

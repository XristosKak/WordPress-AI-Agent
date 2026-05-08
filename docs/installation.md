# Installation

## Prerequisites

| Requirement | Notes |
|-------------|--------|
| WordPress | 6.0 or newer |
| PHP | **8.1** or newer (as declared in the plugin header) |
| PHP **`zip`** extension | **Required** for reading/writing `.xlsx` and `.docx`. Enable `extension=zip` in `php.ini`. |
| Composer | Needed on the machine that installs dependencies into `vendor/` |
| Logged-in users | The main chat REST API requires authentication. Use `inventio_um_ai_chat_user_can_chat` to restrict roles (e.g. membership plugins). |

Optional but recommended for parsing some documents:

- **`mbstring`** — multibyte string handling during text extraction.

---

## Method A — Git / copy + Composer on the server

1. Place the `inventio-um-ai-chat` directory under `wp-content/plugins/`.
2. From the **plugin root** (where `composer.json` lives), run:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
3. Activate the plugin under **Plugins** in WordPress.

If `vendor/autoload.php` is missing, Composer-powered features (PDF/Office export, large parts of attachment parsing, agent document generation) will fail or degrade. The main plugin file loads `vendor/autoload.php` only if it exists.

---

## Method B — Zip package without Composer on production (recommended)

On **Windows**, from the plugin root:

```powershell
.\scripts\build-release.ps1
```

The script:

- Locates `php.exe` (PATH or `INVENTIO_PHP`)
- Runs `composer install` when `composer` or `composer.phar` is available
- Produces a zip in `dist/` containing the **full plugin including `vendor/`**

Upload the zip via **Plugins → Add New → Upload** or extract into `wp-content/plugins/`.

---

## Local development (Local WP / Flywheel / similar)

- Ensure **`extension=php_zip.dll`** (Windows) or equivalent `zip` extension is enabled in the PHP INI used by the site.
- For agent runs or large exports, raise **`max_execution_time`** and **`memory_limit`** (e.g. 256M+) — see [Troubleshooting](troubleshooting.md).

---

## After installation

1. **Settings → Inventio AI Chat** — enter API keys and model slugs ([Configuration](configuration.md)).  
2. Create a page with **`[inventio_ai_chat]`**.  
3. Optionally create another page with **`[top-models]`** if you want the Puter.js multi-model UI ([Configuration — top-models](configuration.md#shortcode-top-models-puterjs)).  
4. Optionally upload knowledge-base documents via the plugin’s KB admin UI when RAG is enabled.

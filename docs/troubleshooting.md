# Troubleshooting

This guide covers frequent operational issues when running Inventio UM AI Chat in development (e.g. Local WP) and production.

---

## HTTP 500 or invalid JSON in the browser

**Symptoms:** Generic error in the chat UI, or “Invalid JSON response”.

**Typical causes:**

- PHP **warnings or notices** emitted **before** the REST JSON body (with `display_errors = On`, HTML appears before JSON).  
- PHP or web server **timeout** during long agent runs or large uploads.

**What to do:**

1. Check **PHP error logs**, Local’s site logs, or `wp-content/debug.log` with `WP_DEBUG_LOG` enabled.  
2. In production, keep **`display_errors = Off`** and **`log_errors = On`**.  
3. Increase **`max_execution_time`** and **`memory_limit`** if errors mention exhaustion or timeouts.  
4. With the agent enabled, the plugin attempts to raise execution time limits for long OpenRouter sequences — if your host forbids `set_time_limit`, configure limits in `php.ini` or nginx/php-fpm instead.

---

## Word (`.docx`) will not open or is empty

**Corrupt / won’t open:** Often caused by problematic characters in exported XML; the plugin sanitizes OOXML and applies PhpWord escaping where needed.

**Empty document:** Historically linked to over-aggressive **`sanitize_textarea_field`** stripping encoded sequences from export payloads — if this recurs after updates, verify the exported text is non-empty server-side before PhpWord runs.

**Requirement:** PHP **`zip`** extension must be enabled.

---

## PhpSpreadsheet — `CalculationException` / Cell evaluation

Large spreadsheets with complex formulas could throw when PhpSpreadsheet attempted to **recalculate** cells during `rangeToArray`.

**Mitigation in code:** use **`calculateFormulas = false`** and **`setReadDataOnly(true)`** during chat/KB text extraction from Excel.

---

## `mb_detect_encoding` — invalid `Windows-1253`

On PHP 8.2+, **`Windows-1253`** is not a valid encoding name for `mb_*` functions.

**Fix in code:** use **`CP1253`** and filter encoding names against **`mb_list_encodings()`**.

---

## PCRE2 — surrogate pair range in `preg_replace`

Regex patterns containing `\x{D800}-\x{DFFF` may be rejected by PCRE2.

**Fix:** remove surrogate ranges from patterns; valid UTF-8 strings should not contain lone surrogates.

---

## Timeouts with agent or chained exports

- Reduce **agent max steps** or prompt/attachment size.  
- Raise PHP limits and, if applicable, **nginx** `fastcgi_read_timeout` / proxy read timeouts.  
- The export REST handler sets higher time/memory limits for binary generation — if failures persist, check hosting kill timers.

---

## OpenRouter / Cursor API keys

- **401 / 403 from OpenRouter:** verify key, account credits, and that model slugs exist for your account.  
- **Cursor:** verify repository URL, branch, and that the Agents API is enabled for the key.

---

## Composer platform / PHP version errors

If activation fails with:

```text
Composer detected issues in your platform: Your Composer dependencies require a PHP version ">= 8.3.0"
```

the packaged **`vendor/`** was likely built with dependencies that require PHP 8.3+ (e.g. ZipStream 3.2+). This plugin pins **`maennchen/zipstream-php`** to **`^2.1`** in `composer.json` for PHP 8.1 compatibility — run **`composer install`** or **`composer update`** at the plugin root on a machine with Composer, then redeploy `vendor/`.

---

## `[top-models]` / Puter.js does not load

**Symptoms:** Error alert that Puter failed to load, or blank UI.

**Checks:**

- Browser **ad blocker** or **privacy extension** blocking `js.puter.com`.  
- **Content-Security-Policy** headers blocking external scripts — whitelist Puter’s CDN if you use strict CSP.  
- Network offline or corporate firewall blocking third-party JS.

The shortcode does **not** use WordPress OpenRouter keys; users rely on **Puter** authentication and quotas as described on [Puter’s site](https://puter.com/).

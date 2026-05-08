(function () {
	'use strict';

	function qs(sel, root) {
		return (root || document).querySelector(sel);
	}

	function esc(s) {
		var d = document.createElement('div');
		d.textContent = s;
		return d.innerHTML;
	}

	/** Escaping για τιμές HTML attributes (href). */
	function escAttr(s) {
		return String(s)
			.replace(/&/g, '&amp;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;');
	}

	/**
	 * Μετατρέπει κατά προσέγγιση συνδέσμους λήψης σε κλικάρισμα HTML· υπόλοιπο κείμενο escaped.
	 * Υποστηρίζει markdown [ετικέτα](https://...) και γυμνά https?:// URLs.
	 */
	function formatChatMessageHtml(raw) {
		if (raw == null || raw === '') {
			return '';
		}
		raw = String(raw);
		var mdRe = /\[([^\]]*)\]\((https?:\/\/[^)\s]+)\)/g;
		var out = '';
		var last = 0;
		var m;
		while ((m = mdRe.exec(raw)) !== null) {
			out += linkifyBareUrlsOnly(raw.slice(last, m.index));
			var label = m[1];
			var u = m[2];
			out += buildMsgLink(u, label || u);
			last = m.index + m[0].length;
		}
		out += linkifyBareUrlsOnly(raw.slice(last));
		return out;
	}

	function linkifyBareUrlsOnly(text) {
		var chunks = text.split(/(https?:\/\/[^\s<>"']+)/gi);
		return chunks
			.map(function (chunk) {
				if (/^https?:\/\//i.test(chunk)) {
					var url = chunk.replace(/[.,;:!?)\]}]+$/, '');
					var tail = chunk.slice(url.length);
					return buildMsgLink(url, url) + esc(tail);
				}
				return esc(chunk);
			})
			.join('');
	}

	function buildMsgLink(url, linkText) {
		var href = escAttr(url);
		var wantsDownload =
			/\/wp-content\/uploads\//i.test(url) ||
			/\.(pdf|docx?|xlsx?|pptx?|potx?|zip|csv|txt|md|json)(\?|#|$)/i.test(url);
		var dl = wantsDownload ? ' download' : '';
		return (
			'<a href="' +
			href +
			'"' +
			dl +
			' target="_blank" rel="noopener noreferrer" class="inventio-ai-chat__msg-link">' +
			esc(linkText) +
			'</a>'
		);
	}

	function fileKey(f) {
		return (f && f.name ? f.name : 'blob') + '|' + (f.size || 0) + '|' + (f.lastModified || 0);
	}

	/** @param {HTMLInputElement} input @param {File[]} newFiles @param {number} maxN */
	function mergeFilesIntoInput(input, newFiles, maxN) {
		maxN = typeof maxN === 'number' ? maxN : 10;
		if (typeof DataTransfer === 'undefined' || !input) {
			return;
		}
		var dt = new DataTransfer();
		var seen = {};
		var n = 0;
		function add(f) {
			if (!f || !f.size || n >= maxN) {
				return;
			}
			var k = fileKey(f);
			if (seen[k]) {
				return;
			}
			seen[k] = true;
			dt.items.add(f);
			n++;
		}
		var i;
		if (input.files && input.files.length) {
			for (i = 0; i < input.files.length; i++) {
				add(input.files[i]);
			}
		}
		for (i = 0; i < newFiles.length; i++) {
			add(newFiles[i]);
		}
		input.files = dt.files;
	}

	function getConfig(root) {
		var raw = root.getAttribute('data-inventio-chat-config');
		if (raw) {
			try {
				var parsed = JSON.parse(raw);
				if (parsed && parsed.restUrl && parsed.nonce) {
					return parsed;
				}
			} catch (e) {}
		}
		if (typeof inventioUmAiChat !== 'undefined' && inventioUmAiChat && inventioUmAiChat.restUrl && inventioUmAiChat.nonce) {
			return inventioUmAiChat;
		}
		return null;
	}

	async function api(cfg, path, opts) {
		opts = opts || {};
		var headers = {
			'X-WP-Nonce': cfg.nonce,
		};
		var isFD = typeof FormData !== 'undefined' && opts.body instanceof FormData;
		if (!isFD && (opts.body || (opts.method && opts.method !== 'GET'))) {
			headers['Content-Type'] = 'application/json';
		}
		var url = cfg.restUrl.replace(/\/$/, '') + path;
		var res = await fetch(url, Object.assign({ credentials: 'same-origin', headers: headers }, opts));
		var text = await res.text();
		var data = null;
		var jsonOk = true;
		try {
			data = text ? JSON.parse(text) : null;
		} catch (e) {
			data = null;
			jsonOk = false;
		}
		if (!res.ok) {
			var msg = cfg.i18n.errorGeneric;
			if (data && data.message) {
				msg = data.message;
				if (data.code) {
					msg += ' (' + data.code + ')';
				}
			} else if (!data && text) {
				var snippet = text.replace(/\s+/g, ' ').trim();
				if (snippet.indexOf('Fatal error') !== -1 || snippet.indexOf('Parse error') !== -1) {
					msg =
						'Σφάλμα PHP στον διακομιστή (HTTP ' +
						res.status +
						'). Δείτε wp-content/debug.log ή τα Site Logs στο Local. ' +
						snippet.substring(0, 320);
				} else if (snippet.indexOf('<!DOCTYPE') === 0 || snippet.indexOf('<html') !== -1 || snippet.indexOf('<p>') !== -1) {
					msg =
						'Σφάλμα διακομιστή (HTTP ' +
						res.status +
						'). Συχνά: λήξη χρόνου PHP ή κρίσιμο σφάλμα — δοκιμάστε μικρότερο αίτημα, απενεργοποιήστε προσωρινά τον agent ή αυξήστε max_execution_time στο PHP.';
				} else if (snippet.length && snippet.length < 400) {
					msg = snippet;
				}
			}
			throw new Error(msg);
		}
		/* HTTP 200 αλλά όχι έγκυρο JSON (συχνά PHP Warning πριν το σώμα) → μην επιστρέφουμε null (σπάει το res.messages). */
		if (!jsonOk && (text || '').trim()) {
			throw new Error(
				(cfg.i18n && cfg.i18n.badJsonResponse) ||
					'Μη έγκυρη απάντηση JSON από τον διακομιστή (συχνά προειδοποίηση PHP πριν το JSON). Ελέγξτε τα logs.'
			);
		}
		if (data === null || typeof data === 'undefined') {
			return {};
		}
		return data;
	}

	function bubble(role, content, attachments) {
		var wrap = document.createElement('div');
		wrap.className =
			'inventio-ai-chat__bubble-wrap inventio-ai-chat__bubble-wrap--' +
			(role === 'user' ? 'user' : 'assistant');

		if (attachments && attachments.length) {
			var attEl = document.createElement('div');
			attEl.className = 'inventio-ai-chat__attachments';
			attachments.forEach(function (a) {
				if (a.kind === 'image' && a.url) {
					var img = document.createElement('img');
					img.src = a.url;
					img.alt = a.name || '';
					img.className = 'inventio-ai-chat__attach-thumb';
					img.loading = 'lazy';
					attEl.appendChild(img);
				} else {
					var chip = document.createElement('span');
					chip.className = 'inventio-ai-chat__attach-chip';
					chip.textContent = '📎 ' + (a.name || '');
					attEl.appendChild(chip);
				}
			});
			wrap.appendChild(attEl);
		}

		var div = document.createElement('div');
		div.className =
			'inventio-ai-chat__bubble inventio-ai-chat__bubble--' +
			(role === 'user' ? 'user' : 'assistant');
		div.innerHTML = formatChatMessageHtml(content);
		wrap.appendChild(div);
		return wrap;
	}

	var svgTrash =
		'<svg class="inventio-ai-chat__icon-del" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" aria-hidden="true"><path d="M3 6h18"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>';

	function mount(root) {
		var cfg = getConfig(root);
		if (!cfg || !cfg.restUrl || !cfg.nonce) {
			var errMsg =
				(typeof inventioUmAiChat !== 'undefined' &&
					inventioUmAiChat &&
					inventioUmAiChat.i18n &&
					inventioUmAiChat.i18n.bootError) ||
				'Δεν φορτώθηκε η ρύθμιση του chat.';
			root.innerHTML =
				'<p class="inventio-ai-chat__boot-err" role="alert">' + esc(errMsg) + '</p>';
			return;
		}

		var iThinking = cfg.i18n.thinking || cfg.i18n.loading;
		var iConversations = cfg.i18n.conversations || 'Συνομιλίες';
		var iRecent = cfg.i18n.recentChats || cfg.i18n.conversations || 'Πρόσφατα';
		var iSidebar = cfg.i18n.sidebarLabel || 'Conversations';

		var convId = null;
		var pasteHintId =
			root.id && String(root.id).length ? String(root.id) + '-paste-hint' : 'inventio-ai-chat-paste-hint';

		root.innerHTML =
			'<header class="inventio-ai-chat__toolbar">' +
			'<div class="inventio-ai-chat__brand">' +
			'<p class="inventio-ai-chat__title"><span class="inventio-ai-chat__title-main">' +
			esc(iConversations) +
			'</span><span class="inventio-ai-chat__badge" hidden data-count="0">0</span></p>' +
			'</div>' +
			'<button type="button" class="inventio-ai-chat__btn inventio-ai-chat__btn--primary inventio-ai-chat__new">' +
			esc(cfg.i18n.newChat) +
			'</button>' +
			'</header>' +
			'<div class="inventio-ai-chat__main">' +
			'<aside class="inventio-ai-chat__sidebar" aria-label="' +
			esc(iSidebar) +
			'">' +
			'<div class="inventio-ai-chat__sidebar-head">' +
			esc(iRecent) +
			'</div>' +
			'<ul class="inventio-ai-chat__conv-list"></ul>' +
			'</aside>' +
			'<section class="inventio-ai-chat__thread">' +
			'<div class="inventio-ai-chat__messages" role="log" aria-live="polite"></div>' +
			'<div class="inventio-ai-chat__export" hidden role="toolbar" aria-label="' +
			esc(cfg.i18n.exportLabel || '') +
			'">' +
			'<span class="inventio-ai-chat__export-label">' +
			esc(cfg.i18n.exportLabel || '') +
			'</span>' +
			'<div class="inventio-ai-chat__export-actions">' +
			'<button type="button" class="inventio-ai-chat__btn inventio-ai-chat__btn--export" data-format="pdf">' +
			esc(cfg.i18n.exportPdf || 'PDF') +
			'</button>' +
			'<button type="button" class="inventio-ai-chat__btn inventio-ai-chat__btn--export" data-format="docx">' +
			esc(cfg.i18n.exportWord || 'Word') +
			'</button>' +
			'<button type="button" class="inventio-ai-chat__btn inventio-ai-chat__btn--export" data-format="xlsx">' +
			esc(cfg.i18n.exportExcel || 'Excel') +
			'</button>' +
			'</div>' +
			'</div>' +
			'<div class="inventio-ai-chat__status" hidden role="status"></div>' +
			'<form class="inventio-ai-chat__composer">' +
			'<div class="inventio-ai-chat__composer-inner">' +
			'<div class="inventio-ai-chat__task-row">' +
			'<label class="inventio-ai-chat__task-field">' +
			'<span class="inventio-ai-chat__task-label">' +
			esc(cfg.i18n.taskLabel || 'Εργασία') +
			'</span>' +
			'<select class="inventio-ai-chat__task-select" autocomplete="off">' +
			'<option value="general">' +
			esc(cfg.i18n.taskGeneral || 'Γενικά') +
			'</option>' +
			'<option value="documents">' +
			esc(cfg.i18n.taskDocuments || 'Έγγραφα') +
			'</option>' +
			'<option value="finance">' +
			esc(cfg.i18n.taskFinance || 'Οικονομικά') +
			'</option>' +
			'<option value="programming">' +
			esc(cfg.i18n.taskProgramming || 'Προγραμματισμός') +
			'</option>' +
			'</select>' +
			'</label>' +
			'</div>' +
			'<textarea class="inventio-ai-chat__textarea" rows="2" placeholder="' +
			esc(cfg.i18n.placeholder) +
			'" autocomplete="off" aria-describedby="' +
			pasteHintId +
			'"></textarea>' +
			'<div class="inventio-ai-chat__attach-toolbar">' +
			'<input type="file" class="inventio-ai-chat__file" name="attachments[]" multiple tabindex="-1" accept="image/*,.pdf,.txt,.md,.csv,.json,.html,.htm,.doc,.docx,.xls,.xlsx" />' +
			'<button type="button" class="inventio-ai-chat__btn inventio-ai-chat__attach-trigger" aria-label="' +
			esc(cfg.i18n.attachFiles || '') +
			'" title="' +
			esc(cfg.i18n.attachFiles || '') +
			'">' +
			'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>' +
			'</button>' +
			'</div>' +
			'<div class="inventio-ai-chat__file-preview" hidden></div>' +
			'<p class="inventio-ai-chat__paste-hint" id="' +
			pasteHintId +
			'">' +
			esc(cfg.i18n.pasteHint || '') +
			'</p>' +
			'</div>' +
			'<button type="submit" class="inventio-ai-chat__btn inventio-ai-chat__btn--send" aria-label="' +
			esc(cfg.i18n.send) +
			'">' +
			'<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M22 2L11 13M22 2l-7 20-4-9-9-4 20-7z"/></svg>' +
			'</button>' +
			'</form>' +
			'</section>' +
			'</div>';

		var listEl = qs('.inventio-ai-chat__conv-list', root);
		var msgEl = qs('.inventio-ai-chat__messages', root);
		var exportEl = qs('.inventio-ai-chat__export', root);
		var form = qs('.inventio-ai-chat__composer', root);
		var ta = qs('.inventio-ai-chat__textarea', root);
		var fileInput = qs('.inventio-ai-chat__file', root);
		var filePreview = qs('.inventio-ai-chat__file-preview', root);
		var attachTrigger = qs('.inventio-ai-chat__attach-trigger', root);
		var taskSelect = qs('.inventio-ai-chat__task-select', root);
		var statusEl = qs('.inventio-ai-chat__status', root);
		var newBtn = qs('.inventio-ai-chat__new', root);
		var badgeEl = qs('.inventio-ai-chat__badge', root);

		var longWaitSessionId = 0;
		var busyStartedAt = null;
		var longWaitTimerId = null;
		var progressTickId = null;
		var LONG_WAIT_MS = 15000;

		var lastAssistantText = '';

		function updateExportBar(rows) {
			lastAssistantText = '';
			if (!exportEl) {
				return;
			}
			if (!rows || !rows.length) {
				exportEl.hidden = true;
				return;
			}
			for (var i = rows.length - 1; i >= 0; i--) {
				if (rows[i].role === 'assistant') {
					lastAssistantText = rows[i].content ? String(rows[i].content) : '';
					break;
				}
			}
			exportEl.hidden = !lastAssistantText.trim();
		}

		async function downloadExport(format) {
			if (!lastAssistantText.trim() || !exportEl) {
				return;
			}
			var titleBase = convId ? 'chat-' + convId : 'inventio-export';
			var btns = exportEl.querySelectorAll('.inventio-ai-chat__btn--export');
			btns.forEach(function (b) {
				b.disabled = true;
			});
			setBusy(true, 'loading');
			try {
				var data = await api(cfg, '/export-document', {
					method: 'POST',
					body: JSON.stringify({
						format: format,
						title: titleBase,
						text: lastAssistantText,
					}),
				});
				if (!data || !data.data) {
					throw new Error(cfg.i18n.errorGeneric);
				}
				var bin = atob(data.data);
				var bytes = new Uint8Array(bin.length);
				for (var j = 0; j < bin.length; j++) {
					bytes[j] = bin.charCodeAt(j);
				}
				var blob = new Blob([bytes], { type: data.mime || 'application/octet-stream' });
				var url = URL.createObjectURL(blob);
				var a = document.createElement('a');
				a.href = url;
				a.download = data.filename || 'export.' + format;
				document.body.appendChild(a);
				a.click();
				document.body.removeChild(a);
				URL.revokeObjectURL(url);
			} catch (e) {
				alert(e.message);
			} finally {
				btns.forEach(function (b) {
					b.disabled = false;
				});
				setBusy(false);
			}
		}

		if (exportEl) {
			exportEl.addEventListener('click', function (ev) {
				var t = ev.target;
				if (!t || !t.getAttribute) {
					return;
				}
				var fmt = t.getAttribute('data-format');
				if (!fmt) {
					return;
				}
				ev.preventDefault();
				downloadExport(fmt);
			});
		}

		function setBadge(count) {
			var n = typeof count === 'number' ? count : parseInt(String(count), 10) || 0;
			badgeEl.textContent = String(n);
			badgeEl.hidden = n === 0;
			badgeEl.setAttribute('data-count', String(n));
		}

		function clearWaitTimersOnly() {
			if (longWaitTimerId !== null) {
				window.clearTimeout(longWaitTimerId);
				longWaitTimerId = null;
			}
			if (progressTickId !== null) {
				window.clearInterval(progressTickId);
				progressTickId = null;
			}
		}

		function thinkingCardHtml() {
			return (
				'<span class="inventio-ai-chat__thinking-card">' +
				'<span class="inventio-ai-chat__thinking-label">' +
				esc(iThinking) +
				'</span>' +
				'<span class="inventio-ai-chat__thinking-dots" aria-hidden="true">' +
				'<span></span><span></span><span></span>' +
				'</span></span>'
			);
		}

		function extraTimeRange(elapsedSec) {
			var e = typeof elapsedSec === 'number' ? elapsedSec : 0;
			var pastBreak = Math.max(0, e - 15);
			var extraHi = Math.max(12, Math.round(85 - pastBreak * 0.55));
			var extraLo = Math.max(8, Math.round(extraHi * 0.28));
			if (extraLo >= extraHi) {
				extraLo = Math.max(8, extraHi - 10);
			}
			return { lo: extraLo, hi: extraHi };
		}

		function longWaitPanelHtml() {
			var aria =
				escAttr((cfg.i18n && cfg.i18n.longWaitProgressAria) || 'Εκτιμώμενη πρόοδος');
			return (
				thinkingCardHtml() +
				'<div class="inventio-ai-chat__long-wait">' +
				'<p class="inventio-ai-chat__long-wait-line inventio-ai-chat__long-wait-line--est"></p>' +
				'<p class="inventio-ai-chat__long-wait-line inventio-ai-chat__long-wait-line--elapsed"></p>' +
				'<div class="inventio-ai-chat__progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-label="' +
				aria +
				'">' +
				'<div class="inventio-ai-chat__progress-fill"></div></div></div>'
			);
		}

		function updateLongWaitProgressUi() {
			if (!statusEl || busyStartedAt === null) {
				return;
			}
			var estEl = statusEl.querySelector('.inventio-ai-chat__long-wait-line--est');
			var elpEl = statusEl.querySelector('.inventio-ai-chat__long-wait-line--elapsed');
			var fill = statusEl.querySelector('.inventio-ai-chat__progress-fill');
			var track = statusEl.querySelector('.inventio-ai-chat__progress-track');
			var elapsed = (Date.now() - busyStartedAt) / 1000;
			var er = extraTimeRange(elapsed);
			var i18n = cfg.i18n || {};
			var lineEst =
				i18n.longWaitEstimateLine ||
				'Εκτιμώμενος επιπλέον χρόνος ολοκλήρωσης: περίπου %1$s–%2$s δευτ.';
			var lineEl =
				i18n.longWaitElapsedLine || 'Από την αποστολή του μηνύματος: ~%1$s δευτ.';
			if (estEl) {
				estEl.textContent = lineEst
					.replace('%1$s', String(er.lo))
					.replace('%2$s', String(er.hi));
			}
			if (elpEl) {
				elpEl.textContent = lineEl.replace(
					'%1$s',
					String(Math.max(1, Math.round(elapsed)))
				);
			}
			var sinceLong = Math.max(0, elapsed - 15);
			var pct = Math.min(95, 100 * (1 - Math.exp(-sinceLong / 38)));
			if (fill) {
				fill.style.width = pct.toFixed(2) + '%';
			}
			if (track) {
				track.setAttribute('aria-valuenow', String(Math.round(pct)));
			}
		}

		function beginLongWaitUi() {
			if (!statusEl || busyStartedAt === null) {
				return;
			}
			statusEl.className =
				'inventio-ai-chat__status inventio-ai-chat__status--thinking inventio-ai-chat__status--long';
			statusEl.innerHTML = longWaitPanelHtml();
			updateLongWaitProgressUi();
			progressTickId = window.setInterval(updateLongWaitProgressUi, 350);
		}

		function setBusy(on, mode) {
			var submitBtn = form.querySelector('button[type="submit"]');
			submitBtn.disabled = on;
			newBtn.disabled = on;
			ta.disabled = on;
			if (attachTrigger) attachTrigger.disabled = on;
			if (fileInput) fileInput.disabled = on;
			if (taskSelect) taskSelect.disabled = on;

			if (!on) {
				longWaitSessionId++;
				clearWaitTimersOnly();
				busyStartedAt = null;
				statusEl.hidden = true;
				statusEl.textContent = '';
				statusEl.className = 'inventio-ai-chat__status';
				return;
			}

			longWaitSessionId++;
			var sid = longWaitSessionId;
			clearWaitTimersOnly();
			statusEl.hidden = false;

			if (mode === 'thinking') {
				busyStartedAt = Date.now();
				statusEl.className = 'inventio-ai-chat__status inventio-ai-chat__status--thinking';
				statusEl.innerHTML = thinkingCardHtml();
				longWaitTimerId = window.setTimeout(function () {
					if (sid !== longWaitSessionId || busyStartedAt === null) {
						return;
					}
					beginLongWaitUi();
				}, LONG_WAIT_MS);
			} else {
				busyStartedAt = null;
				statusEl.className = 'inventio-ai-chat__status inventio-ai-chat__status--loading';
				statusEl.innerHTML =
					'<span class="inventio-ai-chat__loading-line">' + esc(cfg.i18n.loading) + '</span>';
			}
		}

		function renderFilePreview() {
			if (!filePreview || !fileInput) return;
			filePreview.innerHTML = '';
			var n = fileInput.files ? fileInput.files.length : 0;
			if (!n) {
				filePreview.hidden = true;
				return;
			}
			filePreview.hidden = false;
			for (var i = 0; i < n; i++) {
				var f = fileInput.files[i];
				var span = document.createElement('span');
				span.className = 'inventio-ai-chat__file-chip';
				span.textContent = f.name;
				filePreview.appendChild(span);
			}
		}

		if (attachTrigger && fileInput) {
			attachTrigger.addEventListener('click', function () {
				fileInput.click();
			});
			fileInput.addEventListener('change', renderFilePreview);
		}

		ta.addEventListener('keydown', function (ev) {
			if (ev.key !== 'Enter' || ev.shiftKey) {
				return;
			}
			if (ev.isComposing) {
				return;
			}
			ev.preventDefault();
			if (typeof form.requestSubmit === 'function') {
				form.requestSubmit();
			} else {
				var sb = form.querySelector('button[type="submit"]');
				if (sb) sb.click();
			}
		});

		ta.addEventListener('paste', function (ev) {
			if (!fileInput || fileInput.disabled) {
				return;
			}
			var cd = ev.clipboardData;
			if (!cd) {
				return;
			}
			var collected = [];
			var seen = {};
			function pushFile(f) {
				if (!f || !f.size) {
					return;
				}
				var k = fileKey(f);
				if (seen[k]) {
					return;
				}
				seen[k] = true;
				collected.push(f);
			}
			var i;
			if (cd.items && cd.items.length) {
				for (i = 0; i < cd.items.length; i++) {
					if (cd.items[i].kind === 'file') {
						var gf = cd.items[i].getAsFile();
						pushFile(gf);
					}
				}
			}
			if (cd.files && cd.files.length) {
				for (i = 0; i < cd.files.length; i++) {
					pushFile(cd.files[i]);
				}
			}
			if (!collected.length) {
				return;
			}
			ev.preventDefault();
			mergeFilesIntoInput(fileInput, collected, 10);
			renderFilePreview();
			var plain = cd.getData('text/plain') || '';
			if (plain) {
				var start = typeof ta.selectionStart === 'number' ? ta.selectionStart : (ta.value || '').length;
				var end = typeof ta.selectionEnd === 'number' ? ta.selectionEnd : start;
				var val = ta.value || '';
				ta.value = val.slice(0, start) + plain + val.slice(end);
				var np = start + plain.length;
				ta.focus();
				if (ta.setSelectionRange) {
					ta.setSelectionRange(np, np);
				}
			}
		});

		function renderMessages(rows) {
			msgEl.innerHTML = '';
			(rows || []).forEach(function (m) {
				msgEl.appendChild(bubble(m.role, m.content, m.attachments || []));
			});
			msgEl.scrollTop = msgEl.scrollHeight;
			updateExportBar(rows);
		}

		function renderConvList(items, activeId) {
			listEl.innerHTML = '';
			if (!Array.isArray(items)) {
				return;
			}
			items.forEach(function (c) {
				var li = document.createElement('li');
				li.className = 'inventio-ai-chat__conv-row';

				var sel = document.createElement('button');
				sel.type = 'button';
				sel.className =
					'inventio-ai-chat__conv-item' + (c.id === activeId ? ' is-active' : '');
				sel.dataset.id = String(c.id);
				sel.innerHTML =
					'<span class="inventio-ai-chat__conv-title">' +
					esc(c.title || 'Chat #' + c.id) +
					'</span>';
				sel.addEventListener('click', function () {
					selectConv(Number(sel.dataset.id));
				});

				var del = document.createElement('button');
				del.type = 'button';
				del.className = 'inventio-ai-chat__conv-del';
				del.setAttribute('aria-label', cfg.i18n.deleteChat || 'Διαγραφή');
				del.title = cfg.i18n.deleteChat || '';
				del.dataset.id = String(c.id);
				del.innerHTML = svgTrash;
				del.addEventListener('click', function (ev) {
					deleteConv(Number(del.dataset.id), ev);
				});

				li.appendChild(sel);
				li.appendChild(del);
				listEl.appendChild(li);
			});
		}

		async function deleteConv(id, ev) {
			if (ev) {
				ev.preventDefault();
				ev.stopPropagation();
			}
			var msg = cfg.i18n.confirmDelete || 'Διαγραφή;';
			if (!window.confirm(msg)) {
				return;
			}
			var wasActive = convId === id;
			setBusy(true, 'loading');
			try {
				await api(cfg, '/conversations/' + id, { method: 'DELETE' });
				var items = await api(cfg, '/conversations');
				if (!Array.isArray(items)) {
					items = [];
				}
				setBadge(items.length);
				if (wasActive) {
					convId = items.length ? items[0].id : null;
					if (convId) {
						var rows = await api(cfg, '/conversations/' + convId + '/messages');
						renderMessages(Array.isArray(rows) ? rows : []);
					} else {
						renderMessages([]);
					}
				}
				renderConvList(items, convId);
			} catch (e) {
				alert(e.message);
			} finally {
				setBusy(false);
			}
		}

		async function loadConvList() {
			var items = await api(cfg, '/conversations');
			if (!Array.isArray(items)) {
				items = [];
			}
			if (!convId && items.length) {
				convId = items[0].id;
			}
			setBadge(items.length);
			renderConvList(items, convId);
		}

		async function selectConv(id) {
			convId = id;
			setBusy(true, 'loading');
			try {
				var rows = await api(cfg, '/conversations/' + id + '/messages');
				renderMessages(Array.isArray(rows) ? rows : []);
				var items = await api(cfg, '/conversations');
				if (!Array.isArray(items)) {
					items = [];
				}
				renderConvList(items, convId);
				setBadge(items.length);
			} catch (e) {
				alert(e.message);
			} finally {
				setBusy(false);
			}
		}

		async function ensureConversation() {
			if (convId) return convId;
			var c = await api(cfg, '/conversations', { method: 'POST', body: '{}' });
			if (!c || c.id == null) {
				throw new Error(cfg.i18n.errorGeneric);
			}
			convId = c.id;
			await loadConvList();
			renderMessages([]);
			return convId;
		}

		function maxAttachmentBytes() {
			var m = cfg.maxAttachmentBytes;
			if (typeof m === 'number' && m > 0) {
				return m;
			}
			return 157286400;
		}

		function maxAttachmentHumanLabel() {
			var h = cfg.maxAttachmentHuman;
			if (h && typeof h === 'string') {
				return h;
			}
			return '150 MB';
		}

		/** @param {string[]} names */
		function normalizeForFastRefusalMatch(s) {
			var raw = String(s || '');
			var low;
			try {
				low = raw.toLocaleLowerCase('el-GR');
			} catch (e) {
				low = raw.toLowerCase();
			}
			return low.replace(/\s+/g, ' ').trim();
		}

		/**
		 * Συγχρονίζεται με inventio_um_ai_chat_* στο backend — χωρίς χρονόμετρο 15s για γρήγορη άρνηση (π.χ. δημιουργία media).
		 *
		 * @param {string} text
		 * @returns {boolean}
		 */
		function messageUsesFastRefusalUi(text) {
			var t = String(text || '').trim();
			if (!t) {
				return false;
			}
			var list = cfg.fastRefusalPatterns;
			if (!Array.isArray(list) || !list.length) {
				return false;
			}
			var n = normalizeForFastRefusalMatch(t);
			for (var i = 0; i < list.length; i++) {
				var item = list[i];
				if (!item || !item.p) {
					continue;
				}
				var f = item.f || 'u';
				try {
					if (new RegExp(item.p, f).test(n)) {
						return true;
					}
				} catch (e) {}
			}
			return false;
		}

		function formatAttachSizeError(names) {
			var human = maxAttachmentHumanLabel();
			var i18n = cfg.i18n || {};
			var one = i18n.attachTooLargeOne;
			var many = i18n.attachTooLargeMany;
			if (names.length === 1) {
				if (one) {
					return one.replace('%1$s', names[0]).replace('%2$s', human);
				}
				return (
					'Το αρχείο «' +
					names[0] +
					'» υπερβαίνει το μέγιστο όριο ανά αρχείο (' +
					human +
					').'
				);
			}
			if (many) {
				return many.replace('%1$s', human).replace('%2$s', names.join(', '));
			}
			return (
				'Τα ακόλουθα αρχεία υπερβαίνουν το μέγιστο όριο ανά αρχείο (' +
				human +
				'): ' +
				names.join(', ') +
				'.'
			);
		}

		form.addEventListener('submit', async function (ev) {
			ev.preventDefault();
			var text = (ta.value || '').trim();
			var hasFiles = fileInput && fileInput.files && fileInput.files.length > 0;
			if (!text && !hasFiles) return;
			if (hasFiles) {
				var maxB = maxAttachmentBytes();
				var bad = [];
				var fi;
				for (fi = 0; fi < fileInput.files.length; fi++) {
					var fp = fileInput.files[fi];
					if (fp.size > maxB) {
						bad.push(fp.name || ('file-' + (fi + 1)));
					}
				}
				if (bad.length) {
					alert(formatAttachSizeError(bad));
					return;
				}
			}
			var fastRefusal = messageUsesFastRefusalUi(text);
			setBusy(true, fastRefusal ? 'loading' : 'thinking');
			try {
				var id = await ensureConversation();
				var taskVal =
					taskSelect && taskSelect.value ? String(taskSelect.value) : 'general';
				var postOpts = { method: 'POST' };
				if (hasFiles) {
					var fd = new FormData();
					fd.append('content', text);
					fd.append('task', taskVal);
					for (var i = 0; i < fileInput.files.length; i++) {
						fd.append('attachments[]', fileInput.files[i]);
					}
					postOpts.body = fd;
				} else {
					postOpts.body = JSON.stringify({ content: text, task: taskVal });
				}
				var res = await api(cfg, '/conversations/' + id + '/messages', postOpts);
				if (!res || typeof res !== 'object') {
					res = {};
				}
				ta.value = '';
				if (fileInput) fileInput.value = '';
				renderFilePreview();
				var newMsgs = Array.isArray(res.messages) ? res.messages : [];
				if (newMsgs.length) {
					newMsgs.forEach(function (m) {
						msgEl.appendChild(bubble(m.role, m.content, m.attachments || []));
					});
					msgEl.scrollTop = msgEl.scrollHeight;
					updateExportBar(newMsgs);
				} else {
					updateExportBar([]);
				}
				await loadConvList();
			} catch (e) {
				alert(e.message);
			} finally {
				setBusy(false);
			}
		});

		newBtn.addEventListener('click', async function () {
			setBusy(true, 'loading');
			try {
				var c = await api(cfg, '/conversations', { method: 'POST', body: '{}' });
				if (!c || c.id == null) {
					throw new Error(cfg.i18n.errorGeneric);
				}
				convId = c.id;
				renderMessages([]);
				await loadConvList();
			} catch (e) {
				alert(e.message);
			} finally {
				setBusy(false);
			}
		});

		loadConvList()
			.then(function () {
				if (convId) return selectConv(convId);
			})
			.catch(function (e) {
				setBadge(0);
				alert(e.message);
			})
			.finally(function () {
				setBusy(false);
			});
	}

	function mountPending() {
		var nodes = document.querySelectorAll(
			'.inventio-ai-chat:not(.inventio-ai-chat--guest):not(.inventio-ai-chat--js-ready)'
		);
		nodes.forEach(function (root) {
			root.classList.add('inventio-ai-chat--js-ready');
			try {
				mount(root);
			} catch (err) {
				root.classList.remove('inventio-ai-chat--js-ready');
				if (typeof console !== 'undefined' && console.error) {
					console.error('Inventio AI Chat:', err);
				}
			}
		});
	}

	var moTimer;
	function scheduleMountPending() {
		clearTimeout(moTimer);
		moTimer = setTimeout(mountPending, 80);
	}

	document.addEventListener('DOMContentLoaded', mountPending);
	window.addEventListener('load', mountPending);

	if (typeof MutationObserver !== 'undefined') {
		try {
			var mo = new MutationObserver(scheduleMountPending);
			mo.observe(document.documentElement, { childList: true, subtree: true });
		} catch (e) {}
	}

	if (typeof jQuery !== 'undefined') {
		jQuery(window).on('elementor/frontend/init', function () {
			mountPending();
			if (typeof elementorFrontend !== 'undefined' && elementorFrontend.hooks && elementorFrontend.hooks.addAction) {
				elementorFrontend.hooks.addAction('frontend/element_ready/shortcode', mountPending);
			}
		});
	}
})();

(function () {
	'use strict';

	function esc(s) {
		var d = document.createElement('div');
		d.textContent = s;
		return d.innerHTML;
	}

	function getConfig(root) {
		var raw = root.getAttribute('data-inventio-top-models-config');
		if (raw) {
			try {
				var p = JSON.parse(raw);
				if (p && p.models) return p;
			} catch (e) {}
		}
		if (typeof inventioTopModels !== 'undefined' && inventioTopModels && inventioTopModels.models) {
			return inventioTopModels;
		}
		return null;
	}

	function chatResponseToText(r) {
		if (r == null) return '';
		if (typeof r === 'string') return r;
		if (typeof r.text === 'string') return r.text;
		if (r.message) {
			var c = r.message.content;
			if (typeof c === 'string') return c;
			if (Array.isArray(c)) {
				var parts = [];
				for (var i = 0; i < c.length; i++) {
					var block = c[i];
					if (!block) continue;
					if (typeof block === 'string') parts.push(block);
					else if (block.text) parts.push(String(block.text));
				}
				return parts.join('\n');
			}
		}
		try {
			return JSON.stringify(r);
		} catch (e) {
			return String(r);
		}
	}

	function mount(root) {
		var cfg = getConfig(root);
		if (!cfg || !Array.isArray(cfg.models)) {
			root.innerHTML =
				'<p class="inventio-top-models__err" role="alert">' +
				esc((cfg && cfg.i18n && cfg.i18n.errorGeneric) || 'Invalid config.') +
				'</p>';
			return;
		}

		var i18n = cfg.i18n || {};
		var modelsByKind = { chat: [], image: [], vision: [], ocr: [], video: [], tts: [] };
		cfg.models.forEach(function (m) {
			if (!m || !m.id || !m.kind) return;
			var k = m.kind;
			if (!modelsByKind[k]) modelsByKind[k] = [];
			modelsByKind[k].push(m);
		});

		var html =
			'<div class="inventio-top-models__toolbar">' +
			'<label class="inventio-top-models__model-field">' +
			'<span class="inventio-top-models__model-label">' +
			esc(i18n.modelLabel || 'Model') +
			'</span>' +
			'<select class="inventio-top-models__select" autocomplete="off"></select>' +
			'</label>' +
			'</div>' +
			'<div class="inventio-top-models__media-row" hidden>' +
			'<label class="inventio-top-models__file-field">' +
			'<span class="inventio-top-models__file-label">' +
			esc(i18n.imageFileLabel || 'Image') +
			'</span>' +
			'<input type="file" class="inventio-top-models__file" accept="image/*" />' +
			'</label>' +
			'</div>' +
			'<textarea class="inventio-top-models__textarea" rows="5" placeholder="' +
			esc(i18n.placeholder || '') +
			'"></textarea>' +
			'<div class="inventio-top-models__actions">' +
			'<button type="button" class="inventio-top-models__submit">' +
			esc(i18n.submit || 'Submit') +
			'</button>' +
			'<span class="inventio-top-models__status" hidden></span>' +
			'</div>' +
			'<p class="inventio-top-models__hint inventio-top-models__hint--tts" hidden>' +
			esc(i18n.ttsHint || '') +
			'</p>' +
			'<p class="inventio-top-models__hint inventio-top-models__hint--image" hidden>' +
			esc(i18n.imageHint || '') +
			'</p>' +
			'<p class="inventio-top-models__hint inventio-top-models__hint--video" hidden>' +
			esc(i18n.videoHint || '') +
			'</p>' +
			'<p class="inventio-top-models__hint inventio-top-models__hint--vision" hidden>' +
			esc(i18n.visionHint || '') +
			'</p>' +
			'<p class="inventio-top-models__hint inventio-top-models__hint--ocr" hidden>' +
			esc(i18n.ocrHint || '') +
			'</p>' +
			'<p class="inventio-top-models__hint inventio-top-models__hint--websearch" hidden>' +
			esc(i18n.webSearchHint || '') +
			'</p>' +
			'<div class="inventio-top-models__output" aria-live="polite"></div>';

		root.innerHTML = html;

		var sel = root.querySelector('.inventio-top-models__select');
		var ta = root.querySelector('.inventio-top-models__textarea');
		var btn = root.querySelector('.inventio-top-models__submit');
		var statusEl = root.querySelector('.inventio-top-models__status');
		var out = root.querySelector('.inventio-top-models__output');
		var hintTts = root.querySelector('.inventio-top-models__hint--tts');
		var hintImg = root.querySelector('.inventio-top-models__hint--image');
		var hintVid = root.querySelector('.inventio-top-models__hint--video');
		var hintVision = root.querySelector('.inventio-top-models__hint--vision');
		var hintOcr = root.querySelector('.inventio-top-models__hint--ocr');
		var hintWebSearch = root.querySelector('.inventio-top-models__hint--websearch');
		var mediaRow = root.querySelector('.inventio-top-models__media-row');
		var fileEl = root.querySelector('.inventio-top-models__file');
		var defaultPlaceholder = i18n.placeholder || '';

		function addGroup(label, items) {
			if (!items || !items.length) return;
			var og = document.createElement('optgroup');
			og.label = label;
			items.forEach(function (m) {
				var opt = document.createElement('option');
				opt.value = JSON.stringify({ id: m.id, kind: m.kind });
				opt.textContent = m.label || m.id;
				og.appendChild(opt);
			});
			sel.appendChild(og);
		}

		addGroup(i18n.groupChat || 'Chat', modelsByKind.chat);
		addGroup(i18n.groupWebSearch || 'Chat + web', modelsByKind.chat_search);
		addGroup(i18n.groupOsGpt || 'GPT-OSS', modelsByKind.chat_oss);
		addGroup(i18n.groupImage || 'Image', modelsByKind.image);
		addGroup(i18n.groupVision || 'Vision', modelsByKind.vision);
		addGroup(i18n.groupOcr || 'OCR', modelsByKind.ocr);
		addGroup(i18n.groupVideo || 'Video', modelsByKind.video);
		addGroup(i18n.groupTts || 'TTS', modelsByKind.tts);

		function selectedPayload() {
			try {
				return JSON.parse(sel.value || '{}');
			} catch (e) {
				return {};
			}
		}

		function updateHints() {
			var p = selectedPayload();
			var k = p.kind || '';
			if (hintTts) hintTts.hidden = k !== 'tts';
			if (hintImg) hintImg.hidden = k !== 'image';
			if (hintVid) hintVid.hidden = k !== 'video';
			if (hintVision) hintVision.hidden = k !== 'vision';
			if (hintOcr) hintOcr.hidden = k !== 'ocr';
			if (hintWebSearch) hintWebSearch.hidden = k !== 'chat_search';
			if (mediaRow) mediaRow.hidden = k !== 'vision' && k !== 'ocr';
			if (ta) {
				ta.disabled = k === 'ocr';
				ta.placeholder =
					k === 'vision'
						? i18n.placeholderVision || defaultPlaceholder
						: defaultPlaceholder;
			}
		}

		sel.addEventListener('change', updateHints);
		updateHints();

		function setBusy(on, loadingMsg) {
			btn.disabled = on;
			sel.disabled = on;
			if (ta) {
				var p = selectedPayload();
				var k = p.kind || '';
				ta.disabled = on || k === 'ocr';
			}
			if (fileEl) fileEl.disabled = on;
			statusEl.hidden = !on;
			if (on) {
				statusEl.textContent = loadingMsg || i18n.loading || '…';
			} else {
				statusEl.textContent = '';
			}
		}

		btn.addEventListener('click', async function () {
			var text = (ta.value || '').trim();
			if (typeof puter === 'undefined' || !puter.ai) {
				alert(i18n.errorPuter || 'Puter not loaded');
				return;
			}

			var payload = selectedPayload();
			var modelId = payload.id;
			var kind = payload.kind || 'chat';
			if (!modelId) {
				alert(i18n.emptyPrompt || '');
				return;
			}

			var imageFile = fileEl && fileEl.files && fileEl.files[0] ? fileEl.files[0] : null;

			if (kind === 'vision' || kind === 'ocr') {
				if (!imageFile) {
					alert(i18n.emptyImage || 'Pick an image');
					return;
				}
			} else if (!text) {
				alert(i18n.emptyPrompt || 'Empty');
				return;
			}

			out.innerHTML = '';
			var busyLabel =
				kind === 'video' && i18n.loadingVideo ? i18n.loadingVideo : null;
			setBusy(true, busyLabel);

			try {
				if (kind === 'tts') {
					var audio = await puter.ai.txt2speech(text, {
						provider: 'openai',
						model: modelId,
						voice: 'alloy',
						response_format: 'mp3',
					});
					if (audio && audio.play) {
						out.appendChild(audio);
						audio.controls = true;
						audio.play();
					}
				} else if (kind === 'image') {
					var img = await puter.ai.txt2img(text, { model: modelId });
					if (img) {
						img.className = 'inventio-top-models__gen-image';
						out.appendChild(img);
					}
				} else if (kind === 'video') {
					if (!puter.ai.txt2vid || typeof puter.ai.txt2vid !== 'function') {
						throw new Error(i18n.errorTxt2vid || 'txt2vid unavailable');
					}
					var vid = await puter.ai.txt2vid(text, { model: modelId });
					if (vid) {
						vid.className = 'inventio-top-models__gen-video';
						vid.setAttribute('controls', 'controls');
						out.appendChild(vid);
					}
				} else if (kind === 'vision') {
					var vPrompt =
						text ||
						(i18n.visionDefaultPrompt || 'Describe this image.');
					var vRes = await puter.ai.chat(vPrompt, imageFile, false, {
						model: modelId,
					});
					var vReply = chatResponseToText(vRes);
					var vPre = document.createElement('pre');
					vPre.className = 'inventio-top-models__reply';
					vPre.textContent = vReply;
					out.appendChild(vPre);
				} else if (kind === 'ocr') {
					if (!puter.ai.img2txt || typeof puter.ai.img2txt !== 'function') {
						throw new Error(i18n.errorImg2txt || 'img2txt unavailable');
					}
					var ocrOut = await puter.ai.img2txt(imageFile, {
						provider: modelId,
					});
					var oPre = document.createElement('pre');
					oPre.className = 'inventio-top-models__reply';
					oPre.textContent =
						typeof ocrOut === 'string' ? ocrOut : String(ocrOut || '');
					out.appendChild(oPre);
				} else if (kind === 'chat_search') {
					var resWs = await puter.ai.chat(text, {
						model: modelId,
						tools: [{ type: 'web_search' }],
					});
					var replyWs = chatResponseToText(resWs);
					var preWs = document.createElement('pre');
					preWs.className = 'inventio-top-models__reply';
					preWs.textContent = replyWs;
					out.appendChild(preWs);
				} else if (kind === 'chat' || kind === 'chat_oss') {
					var resCh = await puter.ai.chat(text, { model: modelId });
					var replyCh = chatResponseToText(resCh);
					var preCh = document.createElement('pre');
					preCh.className = 'inventio-top-models__reply';
					preCh.textContent = replyCh;
					out.appendChild(preCh);
				} else {
					var res = await puter.ai.chat(text, { model: modelId });
					var reply = chatResponseToText(res);
					var pre = document.createElement('pre');
					pre.className = 'inventio-top-models__reply';
					pre.textContent = reply;
					out.appendChild(pre);
				}
			} catch (err) {
				var msg =
					err && err.message
						? String(err.message)
						: i18n.errorGeneric || 'Error';
				var errEl = document.createElement('p');
				errEl.className = 'inventio-top-models__err';
				errEl.textContent = msg;
				out.appendChild(errEl);
			} finally {
				setBusy(false);
			}
		});
	}

	function boot() {
		document.querySelectorAll('.inventio-top-models').forEach(function (root) {
			if (root.getAttribute('data-inventio-top-models-ready')) return;
			root.setAttribute('data-inventio-top-models-ready', '1');
			try {
				mount(root);
			} catch (e) {
				root.innerHTML =
					'<p class="inventio-top-models__err">' + esc(String(e && e.message ? e.message : e)) + '</p>';
			}
		});
	}

	document.addEventListener('DOMContentLoaded', boot);
	window.addEventListener('load', boot);

	if (typeof MutationObserver !== 'undefined') {
		try {
			var mo = new MutationObserver(function () {
				boot();
			});
			mo.observe(document.documentElement, { childList: true, subtree: true });
		} catch (e) {}
	}
})();

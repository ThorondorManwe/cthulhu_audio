(function () {
	'use strict';

	const cleanups = [];
	let pjaxSeq = 0;
	let cachedWebglBootUrl = '';

	function runCleanups() {
		while (cleanups.length) {
			const fn = cleanups.pop();
			try {
				fn();
			} catch (err) {
				// Ignore cleanup errors during teardown.
			}
		}
	}

	const WEBGL_BOOT_PATH_RE = /\/wp-content\/plugins\/cthulhu-webgl-fx\/build\/boot\.js$/i;

	function toSafeHttpUrl(raw) {
		if (typeof raw !== 'string') return '';
		const trimmed = raw.trim();
		if (!trimmed) return '';
		try {
			const base = (typeof window !== 'undefined' && window.location && window.location.origin)
				? window.location.origin
				: 'https://example.invalid';
			const parsed = new URL(trimmed, base);
			return (parsed.protocol === 'http:' || parsed.protocol === 'https:') ? parsed.href : '';
		} catch (err) {
			return '';
		}
	}

	function isTrustedWebglBootUrl(src, expectedOrigin) {
		if (typeof src !== 'string' || !src.trim()) return false;
		const origin = expectedOrigin || (typeof window !== 'undefined' && window.location ? window.location.origin : '');
		if (!origin) return false;
		try {
			const parsed = new URL(src, origin);
			if (parsed.origin !== origin) return false;
			if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return false;
			return WEBGL_BOOT_PATH_RE.test(parsed.pathname);
		} catch (err) {
			return false;
		}
	}

	function findWebglBootUrl(doc) {
		const scope = doc || document;
		const scripts = scope.querySelectorAll('script[type="module"][src]');
		const origin = typeof window !== 'undefined' && window.location ? window.location.origin : '';
		for (let i = 0; i < scripts.length; i++) {
			const src = scripts[i].getAttribute('src') || '';
			if (isTrustedWebglBootUrl(src, origin)) {
				cachedWebglBootUrl = new URL(src, origin).href;
				return cachedWebglBootUrl;
			}
		}
		return cachedWebglBootUrl;
	}

	function syncWebglDom(fetchedDoc) {
		// 1. Sync full-page homepage stage immediately after <body>.
		document.querySelectorAll('body > .cthulhu-fx-home-stage').forEach(function (el) {
			el.remove();
		});
		const nextHomeStage = fetchedDoc.querySelector('body > .cthulhu-fx-home-stage');
		if (nextHomeStage && document.body) {
			document.body.prepend(document.importNode(nextHomeStage, true));
		}

		// 2. Sync visitor pause/resume WebGL toggle & status region.
		document.querySelectorAll('[data-cthulhu-fx-toggle], [data-cthulhu-fx-status]').forEach(function (el) {
			el.remove();
		});
		const barEl = document.getElementById('cthulhu-audio-bar');
		const nextToggle = fetchedDoc.querySelector('[data-cthulhu-fx-toggle]');
		const nextStatus = fetchedDoc.querySelector('[data-cthulhu-fx-status]');
		if (nextToggle && document.body) {
			const importedToggle = document.importNode(nextToggle, true);
			if (barEl && barEl.parentNode === document.body) {
				document.body.insertBefore(importedToggle, barEl);
			} else {
				document.body.appendChild(importedToggle);
			}
		}
		if (nextStatus && document.body) {
			const importedStatus = document.importNode(nextStatus, true);
			if (barEl && barEl.parentNode === document.body) {
				document.body.insertBefore(importedStatus, barEl);
			} else {
				document.body.appendChild(importedStatus);
			}
		}
	}

	function rebootWebglStages(fetchedDoc) {
		const mounts = document.querySelectorAll('[data-cthulhu-fx-mount]');
		if (!mounts.length) {
			return;
		}
		const bootUrl = findWebglBootUrl(fetchedDoc) || findWebglBootUrl(document);
		const origin = typeof window !== 'undefined' && window.location ? window.location.origin : '';
		if (!bootUrl || !isTrustedWebglBootUrl(bootUrl, origin)) {
			return;
		}

		pjaxSeq += 1;
		const parsed = new URL(bootUrl, origin);
		parsed.searchParams.set('_cthulhu_pjax', String(pjaxSeq));
		const bustUrl = parsed.href;

		// Native dynamic ES module import re-evaluates tiny boot.js while reusing cached Three.js chunks (CSP-safe, no eval/Function).
		try {
			import(bustUrl).catch(function () {
				// Gracefully remain in CSS atmospheric fallback if WebGL boot fails.
			});
		} catch (err) {
			// Older browsers without dynamic import stay in CSS fallback mode.
		}
	}

	function initEditorialTabs(scope) {
		scope.querySelectorAll('[data-cthulhu-tabs]').forEach(function (section) {
			const buttons = Array.prototype.slice.call(section.querySelectorAll('.section-tabs button[data-tab-target]'));
			const panels = section.querySelectorAll('.tab-panel');
			if (!buttons.length || !panels.length) return;

			function activateTab(btn, focusTab) {
				const targetId = btn.getAttribute('data-tab-target');
				buttons.forEach(function (b) {
					const isCurrent = b === btn;
					b.setAttribute('aria-selected', String(isCurrent));
					b.setAttribute('tabindex', isCurrent ? '0' : '-1');
				});
				panels.forEach(function (panel) {
					panel.hidden = panel.id !== targetId;
				});
				if (focusTab) btn.focus();
			}

			buttons.forEach(function (btn, idx) {
				const isSelected = btn.getAttribute('aria-selected') === 'true';
				btn.setAttribute('tabindex', isSelected ? '0' : '-1');
				btn.addEventListener('click', function () { activateTab(btn, false); });
				btn.addEventListener('keydown', function (e) {
					if (e.altKey || e.ctrlKey || e.metaKey) return;
					let nextIdx = null;
					if (e.key === 'ArrowRight') nextIdx = (idx + 1) % buttons.length;
					else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + buttons.length) % buttons.length;
					else if (e.key === 'Home') nextIdx = 0;
					else if (e.key === 'End') nextIdx = buttons.length - 1;
					if (nextIdx !== null) {
						e.preventDefault();
						activateTab(buttons[nextIdx], true);
					}
				});
			});
		});
	}

	function makeButtonFromLink(link, label) {
		if (!link) return null;
		const node = document.createElement('button');
		node.type = 'button';
		node.className = link.className;
		node.textContent = link.textContent;
		if (label) node.setAttribute('aria-label', label);
		link.replaceWith(node);
		return node;
	}

	function initNativeBlocks(scope) {
		const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		const labels = Object.assign(
			{
				stories: 'Stories',
				pause: 'Pause news ticker',
				resume: 'Resume news ticker',
				previous: 'Previous headline',
				next: 'Next headline',
			},
			window.ctheNativeI18n || {}
		);

		scope.querySelectorAll('.cthe-native .cthe-newsletter-preview .wp-block-button__link').forEach(function (link) {
			const node = makeButtonFromLink(link);
			if (node) node.disabled = true;
		});

		scope.querySelectorAll('.cthe-native .cthe-tabs:not(.is-enhanced)').forEach(function (section, index) {
			const panels = Array.prototype.filter.call(section.children, function (el) {
				return el.classList.contains('cthe-tab-panel');
			});
			const links = Array.prototype.slice.call(
				section.querySelectorAll(':scope > .cthe-section-top .cthe-tab-buttons .wp-block-button__link')
			);
			if (!panels.length || panels.length !== links.length) return;
			const list = section.querySelector(':scope > .cthe-section-top .cthe-tab-buttons');
			if (!list) return;

			const tabs = links.map(function (link) { return makeButtonFromLink(link); });
			const heading = section.querySelector(':scope > .cthe-section-top .cthe-section-heading');
			list.setAttribute('role', 'tablist');
			list.setAttribute('aria-label', heading ? heading.textContent.trim() : labels.stories);

			function activate(n, focus) {
				tabs.forEach(function (tab, i) {
					const active = i === n;
					tab.setAttribute('aria-selected', String(active));
					tab.tabIndex = active ? 0 : -1;
					if (tab.parentElement) tab.parentElement.classList.toggle('is-active', active);
					panels[i].hidden = !active;
				});
				if (focus) tabs[n].focus();
			}

			tabs.forEach(function (tab, i) {
				tab.id = 'cthe-pjax-tab-' + index + '-' + i;
				tab.setAttribute('role', 'tab');
				tab.setAttribute('aria-controls', 'cthe-pjax-panel-' + index + '-' + i);
				panels[i].id = 'cthe-pjax-panel-' + index + '-' + i;
				panels[i].setAttribute('role', 'tabpanel');
				panels[i].setAttribute('aria-labelledby', tab.id);
				tab.addEventListener('click', function () { activate(i, false); });
				tab.addEventListener('keydown', function (e) {
					let n = i;
					if (e.key === 'ArrowRight') n = (i + 1) % tabs.length;
					else if (e.key === 'ArrowLeft') n = (i + tabs.length - 1) % tabs.length;
					else if (e.key === 'Home') n = 0;
					else if (e.key === 'End') n = tabs.length - 1;
					else return;
					e.preventDefault();
					activate(n, true);
				});
			});
			section.classList.add('is-enhanced');
			activate(0, false);
		});

		scope.querySelectorAll('.cthe-native .cthe-ticker:not(.is-enhanced)').forEach(function (ticker) {
			const list = ticker.querySelector('.cthe-posts-ticker');
			if (!list) return;
			const items = Array.prototype.filter.call(list.children, function (el) { return el.tagName === 'LI'; });
			if (!items.length) return;

			const toggle = makeButtonFromLink(ticker.querySelector('.cthe-ticker-toggle .wp-block-button__link'), labels.pause);
			const prev = makeButtonFromLink(ticker.querySelector('.cthe-ticker-prev .wp-block-button__link'), labels.previous);
			const next = makeButtonFromLink(ticker.querySelector('.cthe-ticker-next .wp-block-button__link'), labels.next);
			const original = items.map(function (item) {
				const link = item.querySelector('.cthe-card-title a');
				return { link: link, title: link ? link.textContent : '' };
			});

			let current = 0;
			let timer = 0;
			let typing = 0;
			let paused = reduced || !toggle;
			let hovered = false;
			let focused = false;

			function stop() {
				clearTimeout(timer);
				clearTimeout(typing);
			}
			function restore() {
				original.forEach(function (row) {
					if (row.link) row.link.textContent = row.title;
				});
			}
			function schedule() {
				clearTimeout(timer);
				if (!paused && !hovered && !focused && !document.hidden && items.length > 1) {
					timer = setTimeout(
						function () { show((current + 1) % items.length, true); },
						Math.max(6500, Array.from(original[current].title).length * 45 + 1600)
					);
				}
			}
			function show(n, animate) {
				stop();
				restore();
				current = n;
				items.forEach(function (item, i) { item.hidden = i !== current; });
				const row = original[current];
				if (row.link) {
					row.link.setAttribute('aria-label', row.title);
					if (animate && !paused && !reduced && !focused && !hovered) {
						const chars = Array.from(row.title);
						let at = 0;
						const text = document.createElement('span');
						text.setAttribute('aria-hidden', 'true');
						const cursor = document.createElement('span');
						cursor.className = 'cthe-typing-cursor is-typing';
						cursor.setAttribute('aria-hidden', 'true');
						row.link.replaceChildren(text, cursor);
						const tick = function () {
							text.textContent = chars.slice(0, ++at).join('');
							if (at < chars.length) typing = setTimeout(tick, 45);
							else cursor.classList.remove('is-typing');
						};
						tick();
					}
				}
				schedule();
			}

			if (toggle) {
				toggle.addEventListener('click', function () {
					paused = !paused;
					toggle.setAttribute('aria-pressed', String(paused));
					toggle.setAttribute('aria-label', paused ? labels.resume : labels.pause);
					toggle.textContent = paused ? '▷' : 'Ⅱ';
					if (paused) { stop(); restore(); } else { schedule(); }
				});
			}
			if (prev) prev.addEventListener('click', function () { show((current + items.length - 1) % items.length, true); });
			if (next) next.addEventListener('click', function () { show((current + 1) % items.length, true); });
			ticker.addEventListener('mouseenter', function () { hovered = true; stop(); restore(); });
			ticker.addEventListener('mouseleave', function () { hovered = false; schedule(); });
			ticker.addEventListener('focusin', function () { focused = true; stop(); restore(); });
			ticker.addEventListener('focusout', function (e) { if (!ticker.contains(e.relatedTarget)) { focused = false; schedule(); } });

			list.classList.add('is-enhanced');
			ticker.classList.add('is-enhanced');
			if (toggle) {
				toggle.setAttribute('aria-pressed', String(paused));
				toggle.setAttribute('aria-label', paused ? labels.resume : labels.pause);
				if (paused) toggle.textContent = '▷';
			}
			show(0, false);
			cleanups.push(stop);
		});
	}

	function initEditorialTickers(scope) {
		const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		scope.querySelectorAll('[data-cthulhu-ticker]').forEach(function (tickerEl) {
			let items = [];
			try {
				items = JSON.parse(tickerEl.getAttribute('data-cthulhu-ticker') || '[]');
			} catch (err) {
				return;
			}
			if (!items.length) return;

			const catLink = tickerEl.querySelector('[data-ticker-cat]');
			const catLabel = tickerEl.querySelector('[data-ticker-label]');
			const storyLink = tickerEl.querySelector('[data-ticker-story]');
			const storyText = tickerEl.querySelector('[data-ticker-text]') || storyLink;
			const prevBtn = tickerEl.querySelector('[data-ticker-prev]');
			const nextBtn = tickerEl.querySelector('[data-ticker-next]');
			const toggleBtn = tickerEl.querySelector('[data-ticker-toggle]');
			const autoplay = tickerEl.getAttribute('data-ticker-autoplay') !== '0';
			const intervalMs = Math.max(2000, Math.min(20000, parseInt(tickerEl.getAttribute('data-ticker-interval') || '6500', 10) || 6500));

			let index = 0;
			let paused = reduced;
			let hovered = false;
			let timer = null;

			function clearTimer() {
				if (timer !== null) { clearTimeout(timer); timer = null; }
			}
			function render() {
				clearTimer();
				const item = items[index];
				if (!item) return;
				const safeCatUrl = toSafeHttpUrl(item.catUrl);
				const safeStoryUrl = toSafeHttpUrl(item.url);
				if (catLink && safeCatUrl) catLink.setAttribute('href', safeCatUrl);
				if (catLabel && item.category) catLabel.textContent = item.category;
				if (storyLink && safeStoryUrl) {
					storyLink.setAttribute('href', safeStoryUrl);
					storyLink.setAttribute('aria-label', item.title || '');
				}
				if (storyText) storyText.textContent = item.title || '';
				if (autoplay && items.length > 1 && !paused && !hovered) {
					timer = setTimeout(function () {
						index = (index + 1) % items.length;
						render();
					}, intervalMs);
				}
			}

			if (prevBtn) prevBtn.addEventListener('click', function () { index = (index - 1 + items.length) % items.length; render(); });
			if (nextBtn) nextBtn.addEventListener('click', function () { index = (index + 1) % items.length; render(); });
			if (toggleBtn) {
				toggleBtn.addEventListener('click', function () {
					paused = !paused;
					toggleBtn.setAttribute('aria-pressed', String(paused));
					render();
				});
			}
			tickerEl.addEventListener('mouseenter', function () { hovered = true; clearTimer(); });
			tickerEl.addEventListener('mouseleave', function () { hovered = false; render(); });
			render();
			cleanups.push(clearTimer);
		});
	}

	window.cthulhuAudioCompatUtils = {
		toSafeHttpUrl: toSafeHttpUrl,
		isTrustedWebglBootUrl: isTrustedWebglBootUrl,
	};

	window.cthulhuAudioCompat = {
		beforeSwap: function () {
			if (typeof window.cthulhuFxDestroy === 'function') {
				try {
					window.cthulhuFxDestroy();
				} catch (err) {
					// Ignore teardown errors.
				}
			}
			runCleanups();
		},
		afterSwap: function (mainEl, fetchedDoc) {
			if (fetchedDoc) {
				syncWebglDom(fetchedDoc);
			}
			if (mainEl) {
				initEditorialTabs(mainEl);
				initEditorialTickers(mainEl);
				initNativeBlocks(mainEl);
				if (typeof window.cthulhuAudioBindBlockTriggers === 'function') {
					window.cthulhuAudioBindBlockTriggers(mainEl);
				}
			}
			rebootWebglStages(fetchedDoc);
			if (window.a2a && typeof window.a2a.init_all === 'function') {
				try {
					window.a2a.init_all();
				} catch (err) {
					// Ignore third-party share re-init errors.
				}
			}
		},
	};
})();

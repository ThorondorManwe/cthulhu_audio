(function () {
	'use strict';

	const NON_HTML_EXT = /\.(?:pdf|zip|gz|tar|rar|7z|mp3|wav|ogg|flac|mp4|webm|mov|jpg|jpeg|png|gif|webp|avif|svg|ico|xml|json|csv|txt|doc|docx|xls|xlsx|ppt|pptx)$/i;
	const ALWAYS_BYPASS_PATHS = ['/wp-admin', '/wp-login.php', '/wp-json', '/xmlrpc.php', '/wp-content/uploads'];

	function isSameOriginUrl(rawUrl, expectedOrigin) {
		if (typeof rawUrl !== 'string' || !rawUrl.trim()) return false;
		try {
			const parsed = new URL(rawUrl, expectedOrigin);
			return parsed.origin === expectedOrigin && (parsed.protocol === 'http:' || parsed.protocol === 'https:');
		} catch (err) {
			return false;
		}
	}

	function normalizeHomePrefix(homePath) {
		if (typeof homePath !== 'string') return '';
		const trimmed = homePath.trim().replace(/\/+$/, '');
		if (!trimmed || trimmed === '/') return '';
		return trimmed.startsWith('/') ? trimmed : '/' + trimmed;
	}

	function decodePathSafely(pathname) {
		const raw = String(pathname || '');
		let decoded = raw;
		try {
			decoded = decodeURIComponent(raw);
		} catch (err) {
			decoded = raw;
		}
		return decoded.replace(/\/{2,}/g, '/');
	}

	function pathMatchesPrefix(pathname, prefix) {
		if (!prefix) return false;
		const p = pathname.toLowerCase();
		const pref = prefix.toLowerCase();
		const cleanPref = pref.endsWith('/') ? pref.slice(0, -1) : pref;
		return p === cleanPref || p === pref || p.startsWith(cleanPref + '/');
	}

	/**
	 * Shared URL eligibility predicate applied to BOTH clicked links and final redirected response URLs (F2).
	 */
	function isEligibleUrl(rawUrl, config, currentLoc) {
		if (typeof rawUrl !== 'string' || !rawUrl.trim() || !currentLoc) return false;
		let url;
		try {
			url = new URL(rawUrl, currentLoc.href);
		} catch (err) {
			return false;
		}

		if (url.origin !== currentLoc.origin) {
			return false;
		}
		if (url.protocol !== 'http:' && url.protocol !== 'https:') {
			return false;
		}

		const rawPath = url.pathname || '/';
		const decodedPath = decodePathSafely(rawPath);
		const candidatePaths = decodedPath !== rawPath ? [rawPath, decodedPath] : [rawPath];

		for (let pIdx = 0; pIdx < candidatePaths.length; pIdx++) {
			const candidate = candidatePaths[pIdx];
			if (NON_HTML_EXT.test(candidate)) {
				return false;
			}
			if (candidate.toLowerCase().endsWith('/feed/') || candidate.toLowerCase() === '/feed') {
				return false;
			}
		}

		if (
			url.searchParams.has('preview') ||
			url.searchParams.has('customize_changeset_uuid') ||
			url.searchParams.has('_wpnonce') ||
			url.searchParams.get('action') === 'logout'
		) {
			return false;
		}

		const homePrefix = normalizeHomePrefix(config && config.homePath);
		for (let i = 0; i < ALWAYS_BYPASS_PATHS.length; i++) {
			const basePath = ALWAYS_BYPASS_PATHS[i];
			const prefixedPath = homePrefix ? homePrefix + basePath : '';
			for (let pIdx = 0; pIdx < candidatePaths.length; pIdx++) {
				const candidate = candidatePaths[pIdx];
				if (
					pathMatchesPrefix(candidate, basePath) ||
					(prefixedPath && pathMatchesPrefix(candidate, prefixedPath))
				) {
					return false;
				}
			}
		}

		const excludes = Array.isArray(config && config.excludePaths) ? config.excludePaths : [];
		for (let j = 0; j < excludes.length; j++) {
			const prefix = String(excludes[j] || '').trim();
			if (!prefix) continue;
			for (let pIdx = 0; pIdx < candidatePaths.length; pIdx++) {
				if (pathMatchesPrefix(candidatePaths[pIdx], prefix)) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Pure helper determining whether a clicked anchor is eligible for PJAX navigation.
	 */
	function isEligibleLink(anchor, config, currentLoc) {
		if (!anchor || anchor.tagName !== 'A') return false;
		const rawHref = anchor.getAttribute('href');
		if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('mailto:') || rawHref.startsWith('tel:') || rawHref.startsWith('javascript:')) {
			return false;
		}
		if (anchor.hasAttribute('download') || anchor.hasAttribute('data-no-pjax') || anchor.hasAttribute('data-cthulhu-no-pjax')) {
			return false;
		}
		const target = (anchor.getAttribute('target') || '').toLowerCase();
		if (target && target !== '_self') {
			return false;
		}
		if (anchor.closest && anchor.closest('#wpadminbar, [data-no-pjax], [data-cthulhu-no-pjax], .cthulhu-audio-bar')) {
			return false;
		}

		let url;
		try {
			url = new URL(anchor.href || rawHref, currentLoc.href);
		} catch (err) {
			return false;
		}

		if (url.pathname === currentLoc.pathname && url.search === currentLoc.search && url.hash) {
			return false;
		}

		return isEligibleUrl(url.href, config, currentLoc);
	}

	/**
	 * Security (F1): Detect destination HTTP or <meta> Content-Security-Policy that PJAX cannot safely install.
	 */
	function hasIncompatiblePolicy(response, fetchedDoc) {
		if (response && response.headers && typeof response.headers.get === 'function') {
			const cspHeader = String(response.headers.get('content-security-policy') || '').trim();
			if (cspHeader) {
				return true;
			}
		}
		if (fetchedDoc && typeof fetchedDoc.querySelectorAll === 'function') {
			const metas = fetchedDoc.querySelectorAll('meta[http-equiv]');
			for (let i = 0; i < metas.length; i++) {
				const equiv = String(metas[i].getAttribute('http-equiv') || '').trim().toLowerCase();
				if (equiv === 'content-security-policy') {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Pure helper checking whether a fetched HTML document must fall back to full browser load.
	 */
	function shouldBailoutDocument(fetchedDoc, contentSelector) {
		if (!fetchedDoc || !fetchedDoc.body) return true;
		if (fetchedDoc.body.hasAttribute('data-cthulhu-no-pjax')) return true;
		if (!fetchedDoc.querySelector(contentSelector || '#main-content')) return true;
		if (
			fetchedDoc.querySelector(
				'.gform_wrapper, form[id^="gform_"], script[src*="gravityforms"], .wpcf7, .wpforms-container, .woocommerce-checkout, .woocommerce-cart'
			)
		) {
			return true;
		}
		return false;
	}

	function getStylesheetKey(href, integrity, crossOriginAttr) {
		const integ = typeof integrity === 'string' ? integrity.trim() : '';
		const cors = crossOriginAttr === null || crossOriginAttr === undefined ? 'none' : 'cors:' + String(crossOriginAttr);
		return String(href || '') + '|' + integ + '|' + cors;
	}

	function collectLoadedStylesheetKeys(doc) {
		const keys = new Set();
		if (!doc || !doc.head) return keys;
		doc.head.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (link) {
			const href = link.href || link.getAttribute('href') || '';
			if (!href) return;
			const integrity = link.getAttribute('integrity') || '';
			const cors = link.hasAttribute('crossorigin') ? String(link.getAttribute('crossorigin') || '') : null;
			keys.add(getStylesheetKey(href, integrity, cors));
		});
		return keys;
	}

	/**
	 * Security (F3): Detect newly introduced stylesheets with CSP nonces that won't match the current document.
	 */
	function hasNewNoncedStylesheet(fetchedDoc, loadedKeys, baseHref) {
		if (!fetchedDoc || !fetchedDoc.head) return false;
		const links = fetchedDoc.head.querySelectorAll('link[rel="stylesheet"][href]');
		for (let i = 0; i < links.length; i++) {
			const link = links[i];
			const rawHref = link.getAttribute('href') || link.href;
			if (!rawHref) continue;
			let resolvedHref = '';
			try {
				const parsed = new URL(rawHref, baseHref);
				if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') continue;
				resolvedHref = parsed.href;
			} catch (err) {
				continue;
			}
			const integrity = link.getAttribute('integrity') || '';
			const cors = link.hasAttribute('crossorigin') ? String(link.getAttribute('crossorigin') || '') : null;
			if (loadedKeys.has(getStylesheetKey(resolvedHref, integrity, cors))) {
				continue;
			}
			const nonce = String(link.getAttribute('nonce') || link.nonce || '').trim();
			if (nonce) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Security (F3): Clone a destination stylesheet link while preserving integrity, crossorigin, and referrerpolicy.
	 */
	function prepareStylesheetClone(sourceLink, baseHref, ownerDoc) {
		if (!sourceLink) return null;
		const rawHref = sourceLink.getAttribute('href') || sourceLink.href;
		if (!rawHref) return null;
		let resolvedHref = '';
		try {
			const parsed = new URL(rawHref, baseHref);
			if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') return null;
			resolvedHref = parsed.href;
		} catch (err) {
			return null;
		}

		const doc = ownerDoc || document;
		const clone = doc.createElement('link');
		clone.rel = 'stylesheet';
		clone.href = resolvedHref;
		if (sourceLink.id) clone.id = sourceLink.id;
		const media = sourceLink.getAttribute('media');
		if (media) clone.setAttribute('media', media);

		const integrity = sourceLink.getAttribute('integrity');
		if (integrity) clone.setAttribute('integrity', integrity);
		if (sourceLink.hasAttribute('crossorigin')) {
			clone.setAttribute('crossorigin', sourceLink.getAttribute('crossorigin') || '');
		}
		const referrerPolicy = sourceLink.getAttribute('referrerpolicy');
		if (referrerPolicy) clone.setAttribute('referrerpolicy', referrerPolicy);

		return clone;
	}

	function syncStylesheets(fetchedDoc, baseHref) {
		const resolvedBase = baseHref || window.location.href;
		const loadedKeys = collectLoadedStylesheetKeys(document);

		if (hasNewNoncedStylesheet(fetchedDoc, loadedKeys, resolvedBase)) {
			return Promise.resolve({ bailout: true });
		}

		const pending = [];
		fetchedDoc.head.querySelectorAll('link[rel="stylesheet"][href]').forEach(function (link) {
			const clone = prepareStylesheetClone(link, resolvedBase, document);
			if (!clone) return;
			const integrity = clone.getAttribute('integrity') || '';
			const cors = clone.hasAttribute('crossorigin') ? String(clone.getAttribute('crossorigin') || '') : null;
			const key = getStylesheetKey(clone.href, integrity, cors);
			if (loadedKeys.has(key)) return;
			loadedKeys.add(key);

			const wait = new Promise(function (resolve) {
				const timer = window.setTimeout(resolve, 2500);
				clone.addEventListener('load', function () { window.clearTimeout(timer); resolve(); }, { once: true });
				clone.addEventListener('error', function () { window.clearTimeout(timer); resolve(); }, { once: true });
			});
			pending.push(wait);
			document.head.appendChild(clone);
		});

		return Promise.all(pending).then(function () {
			return { bailout: false };
		});
	}

	function syncInlineBlockStyles(fetchedDoc) {
		const isPageInlineStyle = function (id) {
			return (
				id === 'core-block-supports-inline-css' ||
				id === 'global-styles-inline-css' ||
				/^wp-block-.*-inline-css$/.test(id)
			);
		};

		const fetchedMap = new Map();
		fetchedDoc.head.querySelectorAll('style[id]').forEach(function (styleEl) {
			if (isPageInlineStyle(styleEl.id)) {
				fetchedMap.set(styleEl.id, styleEl.textContent || '');
			}
		});

		// Update existing or remove obsolete block inline styles.
		document.head.querySelectorAll('style[id]').forEach(function (existing) {
			if (!isPageInlineStyle(existing.id)) return;
			if (fetchedMap.has(existing.id)) {
				const nextCss = fetchedMap.get(existing.id);
				if (existing.textContent !== nextCss) {
					existing.textContent = nextCss;
				}
				fetchedMap.delete(existing.id);
			} else {
				existing.remove();
			}
		});

		// Append any newly required block inline styles.
		fetchedMap.forEach(function (cssText, id) {
			const styleEl = document.createElement('style');
			styleEl.id = id;
			styleEl.textContent = cssText;
			document.head.appendChild(styleEl);
		});
	}

	function syncHeadMeta(fetchedDoc) {
		if (fetchedDoc.title) {
			document.title = fetchedDoc.title;
		}
		const nextDesc = fetchedDoc.head.querySelector('meta[name="description"]');
		const curDesc = document.head.querySelector('meta[name="description"]');
		if (nextDesc && curDesc) {
			curDesc.setAttribute('content', nextDesc.getAttribute('content') || '');
		}
		const nextCanon = fetchedDoc.head.querySelector('link[rel="canonical"]');
		const curCanon = document.head.querySelector('link[rel="canonical"]');
		if (nextCanon && curCanon) {
			curCanon.setAttribute('href', nextCanon.getAttribute('href') || '');
		}
	}

	function syncBodyClasses(fetchedDoc) {
		if (!document.body || !fetchedDoc.body) return;
		const preservedAudioClasses = Array.prototype.filter.call(document.body.classList, function (cls) {
			return cls.indexOf('cthulhu-audio-') === 0;
		});
		const nextClasses = Array.prototype.filter.call(fetchedDoc.body.classList, function (cls) {
			return cls.indexOf('cthulhu-audio-') !== 0;
		});
		document.body.className = nextClasses.concat(preservedAudioClasses).join(' ');
	}

	function syncNavigationState(fetchedDoc) {
		// Close open mobile drawer / submenus in header.
		document.querySelectorAll('.nav-bar nav.navigation.open').forEach(function (nav) {
			nav.classList.remove('open');
		});
		document.querySelectorAll('.nav-bar .menu-toggle[aria-expanded="true"]').forEach(function (btn) {
			btn.setAttribute('aria-expanded', 'false');
		});
		document.querySelectorAll('.nav-bar .nav-item.is-open').forEach(function (item) {
			item.classList.remove('is-open');
			const toggle = item.querySelector('.nav-submenu-toggle');
			if (toggle) toggle.setAttribute('aria-expanded', 'false');
			const sub = item.querySelector('.nav-submenu');
			if (sub) sub.hidden = true;
		});

		const activeHrefs = new Set();
		fetchedDoc.querySelectorAll('header nav a[aria-current="page"], header nav .current-menu-item > a, header nav .current_page_item > a').forEach(function (a) {
			try {
				activeHrefs.add(new URL(a.href, window.location.href).pathname.replace(/\/+$/, '') || '/');
			} catch (err) {
				// Ignore invalid URL.
			}
		});

		document.querySelectorAll('header nav a[href]').forEach(function (a) {
			let normalized = '';
			try {
				normalized = new URL(a.href, window.location.href).pathname.replace(/\/+$/, '') || '/';
			} catch (err) {
				return;
			}
			const isActive = activeHrefs.has(normalized);
			if (isActive) {
				a.setAttribute('aria-current', 'page');
			} else {
				a.removeAttribute('aria-current');
			}
			const li = a.closest('li');
			if (li) {
				li.classList.toggle('current-menu-item', isActive);
				li.classList.toggle('current_page_item', isActive);
			}
		});

		// Keep WP Admin Bar "Edit Post / Page" link in sync for logged-in editors.
		const curEdit = document.querySelector('#wp-admin-bar-edit a');
		const nextEdit = fetchedDoc.querySelector('#wp-admin-bar-edit a');
		if (curEdit && nextEdit) {
			curEdit.setAttribute('href', nextEdit.getAttribute('href') || '#');
			curEdit.textContent = nextEdit.textContent;
		}
	}

	function initRouter() {
		const cfg = window.cthulhuAudioConfig || {};
		if (!cfg.enablePjax) {
			return;
		}

		const contentSelector = cfg.contentSelector || '#main-content';
		const progressEl = document.getElementById('cthulhu-pjax-progress');
		const announcerEl = document.getElementById('cthulhu-pjax-announcer');
		let activeController = null;

		function setProgress(state) {
			if (!progressEl) return;
			progressEl.classList.remove('is-loading', 'is-finishing');
			if (state === 'loading') {
				void progressEl.offsetWidth;
				progressEl.classList.add('is-loading');
			} else if (state === 'finishing') {
				progressEl.classList.add('is-finishing');
				window.setTimeout(function () {
					progressEl.classList.remove('is-finishing');
				}, 220);
			}
		}

		function announceRoute(title) {
			if (!announcerEl || !title) return;
			const prefix = (cfg.i18n && cfg.i18n.navigatedTo) || 'Navigated to:';
			announcerEl.textContent = '';
			window.setTimeout(function () {
				announcerEl.textContent = prefix + ' ' + title;
			}, 30);
		}

		// Record initial history state so Back restores the landing page cleanly.
		if (!window.history.state || !window.history.state.cthulhuPjax) {
			window.history.replaceState(
				{ cthulhuPjax: true, url: window.location.href, scrollY: window.scrollY || 0 },
				'',
				window.location.href
			);
		}

		async function navigate(targetUrl, options) {
			const opts = options || {};
			const currentMain = document.querySelector(contentSelector);
			if (!currentMain) {
				window.location.assign(targetUrl);
				return;
			}

			if (activeController) {
				activeController.abort();
			}
			activeController = new AbortController();
			setProgress('loading');

			let response;
			let html;
			try {
				response = await fetch(targetUrl, {
					method: 'GET',
					credentials: 'same-origin',
					signal: activeController.signal,
					headers: {
						'X-Requested-With': 'cthulhu-audio-pjax',
						Accept: 'text/html,application/xhtml+xml',
					},
				});

				if (!response.ok) {
					window.location.assign(targetUrl);
					return;
				}

				const finalResponseUrl = response.url || targetUrl;
				if (!isEligibleUrl(finalResponseUrl, cfg, window.location)) {
					setProgress('idle');
					window.location.assign(finalResponseUrl);
					return;
				}

				if (hasIncompatiblePolicy(response, null)) {
					setProgress('idle');
					window.location.assign(finalResponseUrl);
					return;
				}

				const contentType = (response.headers.get('content-type') || '').toLowerCase();
				if (contentType.indexOf('text/html') === -1) {
					window.location.assign(finalResponseUrl);
					return;
				}

				html = await response.text();
			} catch (err) {
				if (err && err.name === 'AbortError') {
					return;
				}
				setProgress('idle');
				window.location.assign(targetUrl);
				return;
			}

			const parser = new DOMParser();
			const fetchedDoc = parser.parseFromString(html, 'text/html');

			if (hasIncompatiblePolicy(response, fetchedDoc) || shouldBailoutDocument(fetchedDoc, contentSelector)) {
				setProgress('idle');
				window.location.assign(response.url || targetUrl);
				return;
			}

			const nextMain = fetchedDoc.querySelector(contentSelector);
			if (!nextMain) {
				setProgress('idle');
				window.location.assign(response.url || targetUrl);
				return;
			}

			const finalUrl = response.url || targetUrl;

			// Wait for any newly needed stylesheets before swapping DOM to avoid FOUC (preserving SRI; bailing out on nonced styles).
			const styleResult = await syncStylesheets(fetchedDoc, finalUrl);
			if (activeController.signal.aborted) {
				return;
			}
			if (styleResult && styleResult.bailout) {
				setProgress('idle');
				window.location.assign(finalUrl);
				return;
			}

			// Save scroll position on outgoing history entry before pushing new state.
			if (!opts.isPopState) {
				window.history.replaceState(
					{ cthulhuPjax: true, url: window.location.href, scrollY: window.scrollY || 0 },
					'',
					window.location.href
				);
			}

			document.dispatchEvent(new CustomEvent('cthulhuAudio:beforeSwap', { detail: { url: finalUrl } }));
			if (window.cthulhuAudioCompat && typeof window.cthulhuAudioCompat.beforeSwap === 'function') {
				window.cthulhuAudioCompat.beforeSwap();
			}

			syncInlineBlockStyles(fetchedDoc);
			syncHeadMeta(fetchedDoc);
			syncBodyClasses(fetchedDoc);

			const importedMain = document.importNode(nextMain, true);
			currentMain.replaceWith(importedMain);

			syncNavigationState(fetchedDoc);

			if (!opts.isPopState) {
				window.history.pushState(
					{ cthulhuPjax: true, url: finalUrl, scrollY: 0 },
					'',
					finalUrl
				);
			}

			if (window.cthulhuAudioCompat && typeof window.cthulhuAudioCompat.afterSwap === 'function') {
				window.cthulhuAudioCompat.afterSwap(importedMain, fetchedDoc);
			}
			document.dispatchEvent(new CustomEvent('cthulhuAudio:afterSwap', { detail: { url: finalUrl, main: importedMain } }));

			// Scroll management.
			const parsedFinal = new URL(finalUrl, window.location.href);
			if (opts.isPopState && typeof opts.scrollY === 'number') {
				window.scrollTo(0, opts.scrollY);
			} else if (parsedFinal.hash) {
				const hashTarget = document.getElementById(decodeURIComponent(parsedFinal.hash.slice(1)));
				if (hashTarget) {
					hashTarget.scrollIntoView();
				} else {
					window.scrollTo(0, 0);
				}
			} else {
				window.scrollTo(0, 0);
			}

			// Accessible focus management & screen-reader route announcement.
			if (!importedMain.hasAttribute('tabindex')) {
				importedMain.setAttribute('tabindex', '-1');
			}
			importedMain.focus({ preventScroll: true });
			announceRoute(document.title);
			setProgress('finishing');
		}

		document.addEventListener('click', function (event) {
			if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
				return;
			}
			const anchor = event.target && event.target.closest ? event.target.closest('a') : null;
			if (!anchor || !isEligibleLink(anchor, cfg, window.location)) {
				return;
			}
			event.preventDefault();
			navigate(anchor.href, { isPopState: false });
		});

		window.addEventListener('popstate', function (event) {
			const state = event.state;
			navigate(window.location.href, {
				isPopState: true,
				scrollY: state && typeof state.scrollY === 'number' ? state.scrollY : 0,
			});
		});

		window.cthulhuAudioRouter = {
			navigate: navigate,
		};
	}

	window.cthulhuAudioRouterUtils = {
		isEligibleUrl: isEligibleUrl,
		isEligibleLink: isEligibleLink,
		shouldBailoutDocument: shouldBailoutDocument,
		isSameOriginUrl: isSameOriginUrl,
		hasIncompatiblePolicy: hasIncompatiblePolicy,
		getStylesheetKey: getStylesheetKey,
		prepareStylesheetClone: prepareStylesheetClone,
		hasNewNoncedStylesheet: hasNewNoncedStylesheet,
	};

	if (typeof document !== 'undefined') {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', initRouter, { once: true });
		} else {
			initRouter();
		}
	}
})();

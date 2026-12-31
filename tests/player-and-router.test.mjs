import { readFileSync } from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';
import test from 'node:test';

function createFakeElement(tagName, attrs = {}) {
	const listeners = new Map();
	const attributes = new Map(Object.entries(attrs));
	const classes = new Set((attrs.class || '').split(/\s+/).filter(Boolean));
	const children = [];
	const el = {
		tagName: tagName.toUpperCase(),
		hidden: Boolean(attrs.hidden),
		disabled: Boolean(attrs.disabled),
		textContent: '',
		innerHTML: '',
		href: attrs.href || '',
		children,
		classList: {
			add: (...names) => names.forEach((n) => classes.add(n)),
			remove: (...names) => names.forEach((n) => classes.delete(n)),
			toggle: (name, force) => {
				if (force === undefined) {
					if (classes.has(name)) { classes.delete(name); return false; }
					classes.add(name); return true;
				}
				if (force) classes.add(name); else classes.delete(name);
				return Boolean(force);
			},
			contains: (name) => classes.has(name),
		},
		get className() { return Array.from(classes).join(' '); },
		set className(val) {
			classes.clear();
			String(val || '').split(/\s+/).filter(Boolean).forEach((c) => classes.add(c));
		},
		getAttribute: (k) => (attributes.has(k) ? attributes.get(k) : null),
		setAttribute: (k, v) => {
			attributes.set(k, String(v));
			if (k === 'href') el.href = String(v);
		},
		hasAttribute: (k) => attributes.has(k),
		removeAttribute: (k) => attributes.delete(k),
		addEventListener: (ev, cb) => {
			if (!listeners.has(ev)) listeners.set(ev, []);
			listeners.get(ev).push(cb);
		},
		dispatch: (ev, eventObj = {}) => {
			(listeners.get(ev) || []).forEach((cb) => cb(eventObj));
		},
		appendChild: (child) => { children.push(child); return child; },
		contains: (node) => node === el || children.includes(node),
		focus: () => {},
		closest: () => null,
		querySelector: (sel) => el._selectors?.[sel] || null,
		querySelectorAll: (sel) => el._allSelectors?.[sel] || [],
	};
	return el;
}

function loadRouterUtils() {
	const sandbox = {
		window: {},
		URL,
		console,
	};
	sandbox.window = sandbox;
	vm.createContext(sandbox);
	vm.runInContext(
		readFileSync(new URL('../assets/js/router.js', import.meta.url), 'utf8'),
		sandbox
	);
	return sandbox.cthulhuAudioRouterUtils;
}

function loadPlayerSandbox(isMobile = false) {
	const storage = new Map();
	const local = new Map();
	const body = createFakeElement('body');
	const doc = {
		readyState: 'complete',
		body,
		createElement: (tag) => createFakeElement(tag),
		addEventListener: () => {},
		querySelector: () => null,
		querySelectorAll: () => [],
	};
	const sandbox = {
		window: {},
		document: doc,
		console,
		setTimeout: (fn) => { fn(); return 0; },
		clearTimeout: () => {},
		URL,
		sessionStorage: {
			getItem: (k) => (storage.has(k) ? storage.get(k) : null),
			setItem: (k, v) => storage.set(k, String(v)),
		},
		localStorage: {
			getItem: (k) => (local.has(k) ? local.get(k) : null),
			setItem: (k, v) => local.set(k, String(v)),
		},
		matchMedia: () => ({ matches: isMobile }),
	};
	sandbox.window = sandbox;
	vm.createContext(sandbox);
	vm.runInContext(
		readFileSync(new URL('../assets/js/player.js', import.meta.url), 'utf8'),
		sandbox
	);
	return { sandbox, body, storage, local };
}

function buildPlayerBarEl() {
	const bar = createFakeElement('aside');
	const parts = {
		'[data-audio-prev]': createFakeElement('button'),
		'[data-audio-next]': createFakeElement('button'),
		'[data-audio-stop]': createFakeElement('button'),
		'[data-audio-reload]': createFakeElement('button'),
		'[data-audio-song-title]': createFakeElement('span'),
		'[data-audio-song-duration]': createFakeElement('span'),
		'[data-audio-song-sub]': createFakeElement('div'),
		'[data-audio-iframe-wrap]': createFakeElement('div'),
		'[data-audio-iframe]': createFakeElement('iframe', { src: 'https://bandcamp.com/EmbeddedPlayer/album=111/size=small/' }),
		'[data-audio-stopped-bar]': createFakeElement('div', { hidden: true }),
		'[data-audio-stopped-meta]': createFakeElement('span'),
		'[data-audio-drawer]': createFakeElement('div', { hidden: true }),
		'[data-audio-drawer-toggle]': createFakeElement('button'),
		'[data-audio-drawer-close]': createFakeElement('button'),
		'[data-audio-view-toggle]': createFakeElement('button'),
		'[data-audio-playlist-list]': createFakeElement('ul'),
		'[data-audio-count]': createFakeElement('span'),
		'[data-audio-ext-link]': createFakeElement('a'),
		'[data-audio-position-toggle]': createFakeElement('button'),
		'[data-audio-minimize]': createFakeElement('button'),
		'[data-audio-expand]': createFakeElement('button', { hidden: true }),
		'[data-audio-pill-text]': createFakeElement('span'),
		'[data-audio-live]': createFakeElement('span'),
	};
	bar._selectors = parts;
	return { bar, parts };
}

test('router eligibility accepts internal links and rejects external, admin, files, hashes, and excluded paths', () => {
	const { isEligibleLink } = loadRouterUtils();
	const loc = new URL('https://cthulhu.local/stories/call/');
	const cfg = { excludePaths: ['/contact/', '/shop/'] };

	const makeLink = (href, extra = {}) => {
		const a = createFakeElement('a', { href, ...extra });
		a.href = new URL(href, loc.href).href;
		return a;
	};

	assert.equal(isEligibleLink(makeLink('/category/horror/'), cfg, loc), true);
	assert.equal(isEligibleLink(makeLink('https://cthulhu.local/about/'), cfg, loc), true);
	assert.equal(isEligibleLink(makeLink('https://loscarniceros.bandcamp.com/album/poe-is-dead-ep'), cfg, loc), false);
	assert.equal(isEligibleLink(makeLink('/wp-admin/options-general.php'), cfg, loc), false);
	assert.equal(isEligibleLink(makeLink('/wp-login.php'), cfg, loc), false);
	assert.equal(isEligibleLink(makeLink('/feed/'), cfg, loc), false);
	assert.equal(isEligibleLink(makeLink('/files/issue.pdf'), cfg, loc), false);
	assert.equal(isEligibleLink(makeLink('/contact/'), cfg, loc), false);
	assert.equal(isEligibleLink(makeLink('/stories/call/#comments'), cfg, loc), false);
	assert.equal(isEligibleLink(makeLink('/about/', { target: '_blank' }), cfg, loc), false);
	assert.equal(isEligibleLink(makeLink('/about/', { 'data-no-pjax': '1' }), cfg, loc), false);
});

test('router bailout detects missing main container and Gravity Forms', () => {
	const { shouldBailoutDocument } = loadRouterUtils();
	const okDoc = {
		body: { hasAttribute: () => false },
		querySelector: (sel) => (sel === '#main-content' ? {} : null),
	};
	assert.equal(shouldBailoutDocument(okDoc, '#main-content'), false);

	const noMainDoc = {
		body: { hasAttribute: () => false },
		querySelector: () => null,
	};
	assert.equal(shouldBailoutDocument(noMainDoc, '#main-content'), true);

	const gformDoc = {
		body: { hasAttribute: () => false },
		querySelector: (sel) => (sel === '#main-content' || sel.includes('gform_wrapper') ? {} : null),
	};
	assert.equal(shouldBailoutDocument(gformDoc, '#main-content'), true);
});

test('player honors configured minimized pill default with click-to-load iframe deferral and uninterrupted re-minimize', () => {
	const items = [
		{ type: 'album', id: '4048883024', title: 'Poe is Dead EP', artist: 'Los Carniceros del Norte', source_url: 'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' },
	];

	const desktop = loadPlayerSandbox(false);
	const dUi = buildPlayerBarEl();
	dUi.parts['[data-audio-iframe]'].setAttribute('src', 'about:blank');
	const dCtrl = desktop.sandbox.cthulhuAudioCreateController(dUi.bar, {
		playlist: items,
		desktopInitial: 'minimized',
		mobileInitial: 'minimized',
		barPosition: 'bottom',
		barPlayerStyle: 'standard',
	});
	// Hardening #3: Starting minimized defers Bandcamp load (zero Bandcamp requests on initial load).
	assert.equal(dCtrl.getState().isMinimized, true);
	assert.equal(dCtrl.getState().hasLoadedIframe, false);
	assert.equal(desktop.body.classList.contains('cthulhu-audio-is-minimized'), true);
	assert.equal(dUi.parts['[data-audio-expand]'].hidden, false);
	assert.equal(dUi.parts['[data-audio-iframe]'].getAttribute('src'), 'about:blank');

	// Clicking Expand loads Bandcamp immediately.
	dUi.parts['[data-audio-expand]'].dispatch('click');
	assert.equal(dCtrl.getState().isMinimized, false);
	assert.equal(dCtrl.getState().hasLoadedIframe, true);
	const loadedSrc = dUi.parts['[data-audio-iframe]'].getAttribute('src');
	assert.match(loadedSrc, /^https:\/\/bandcamp\.com\/EmbeddedPlayer\/album=4048883024\//);

	// Minimizing back keeps the loaded Bandcamp iframe alive so audio keeps playing.
	dUi.parts['[data-audio-minimize]'].dispatch('click');
	assert.equal(dCtrl.getState().isMinimized, true);
	assert.equal(dUi.parts['[data-audio-iframe]'].getAttribute('src'), loadedSrc);

	const mobile = loadPlayerSandbox(true);
	const mUi = buildPlayerBarEl();
	mUi.parts['[data-audio-iframe]'].setAttribute('src', 'about:blank');
	const mCtrl = mobile.sandbox.cthulhuAudioCreateController(mUi.bar, {
		playlist: items,
		desktopInitial: 'minimized',
		mobileInitial: 'minimized',
		barPosition: 'bottom',
	});
	assert.equal(mCtrl.getState().isMinimized, true);
	assert.equal(mCtrl.getState().hasLoadedIframe, false);
	assert.equal(mUi.parts['[data-audio-iframe]'].getAttribute('src'), 'about:blank');
});

test('player supports next/prev wrap-around, stop/reload, minimize without unloading iframe, and block playItem handoff', () => {
	const { sandbox } = loadPlayerSandbox(false);
	const { bar, parts } = buildPlayerBarEl();
	const ctrl = sandbox.cthulhuAudioCreateController(bar, {
		playlist: [
			{ type: 'album', id: '111', title: 'First Album', artist: 'Band One' },
			{ type: 'track', id: '222', title: 'Second Track', artist: 'Band Two' },
		],
		colors: { bgcol: '151a23', linkcol: '2dd4bf' },
		desktopInitial: 'expanded',
		mobileInitial: 'minimized',
	});

	// Next wraps cleanly.
	ctrl.next();
	assert.equal(ctrl.getState().currentIndex, 1);
	assert.match(parts['[data-audio-iframe]'].getAttribute('src'), /\/track=222\//);

	ctrl.next();
	assert.equal(ctrl.getState().currentIndex, 0);
	assert.match(parts['[data-audio-iframe]'].getAttribute('src'), /\/album=111\//);

	// Minimizing keeps iframe src mounted so Bandcamp audio never stops.
	const srcBeforeMin = parts['[data-audio-iframe]'].getAttribute('src');
	ctrl.setMinimized(true);
	assert.equal(ctrl.getState().isMinimized, true);
	assert.equal(parts['[data-audio-iframe]'].getAttribute('src'), srcBeforeMin);

	// Stop unloads iframe to about:blank and reveals reload bar.
	ctrl.stop();
	assert.equal(ctrl.getState().isStopped, true);
	assert.equal(parts['[data-audio-iframe]'].getAttribute('src'), 'about:blank');
	assert.equal(parts['[data-audio-stopped-bar]'].hidden, false);

	// Reload restores Bandcamp embed.
	ctrl.reload();
	assert.equal(ctrl.getState().isStopped, false);
	assert.match(parts['[data-audio-iframe]'].getAttribute('src'), /\/album=111\//);

	// Gutenberg block playItem handoff appends new item, switches to it, and expands bar.
	ctrl.playItem({ type: 'album', id: '999', title: 'Block Release', artist: 'Guest Artist' });
	assert.equal(ctrl.getState().playlist.length, 3);
	assert.equal(ctrl.getState().currentIndex, 2);
	assert.equal(ctrl.getState().isMinimized, false);
	assert.match(parts['[data-audio-iframe]'].getAttribute('src'), /\/album=999\//);

	// Calling playItem again with same album deduplicates instead of duplicating.
	ctrl.playItem({ type: 'album', id: '999', title: 'Block Release', artist: 'Guest Artist' });
	assert.equal(ctrl.getState().playlist.length, 3);
});

test('player defaults to bottom dock and lets visitors toggle top/bottom with persistence and no iframe reload', () => {
	const { sandbox, body, local } = loadPlayerSandbox(false);
	const { bar, parts } = buildPlayerBarEl();
	const ctrl = sandbox.cthulhuAudioCreateController(bar, {
		playlist: [{ type: 'album', id: '111', title: 'Poe is Dead EP', artist: 'Los Carniceros del Norte' }],
		barPosition: 'bottom',
		desktopInitial: 'expanded',
		mobileInitial: 'minimized',
	});

	assert.equal(ctrl.getState().position, 'bottom');
	assert.equal(bar.classList.contains('is-pos-bottom'), true);
	assert.equal(body.classList.contains('cthulhu-audio-pos-bottom'), true);
	assert.equal(parts['[data-audio-position-toggle]'].getAttribute('aria-pressed'), 'false');

	const srcBefore = parts['[data-audio-iframe]'].getAttribute('src');
	parts['[data-audio-position-toggle]'].dispatch('click');

	assert.equal(ctrl.getState().position, 'top');
	assert.equal(bar.classList.contains('is-pos-top'), true);
	assert.equal(bar.classList.contains('is-pos-bottom'), false);
	assert.equal(body.classList.contains('cthulhu-audio-pos-top'), true);
	assert.equal(body.classList.contains('cthulhu-audio-pos-bottom'), false);
	assert.equal(parts['[data-audio-position-toggle]'].getAttribute('aria-pressed'), 'true');
	assert.equal(local.get('cthulhu_audio_position'), 'top');
	assert.equal(parts['[data-audio-iframe]'].getAttribute('src'), srcBefore);

	// Toggling back returns to bottom cleanly.
	parts['[data-audio-position-toggle]'].dispatch('click');
	assert.equal(ctrl.getState().position, 'bottom');
	assert.equal(body.classList.contains('cthulhu-audio-pos-bottom'), true);
	assert.equal(local.get('cthulhu_audio_position'), 'bottom');
});

test('player displays song title, album name, artist, and duration clearly across multi-track album items', () => {
	const { sandbox } = loadPlayerSandbox(false);
	const { bar, parts } = buildPlayerBarEl();
	const ctrl = sandbox.cthulhuAudioCreateController(bar, {
		playlist: [
			{ type: 'album', id: '4048883024', track_id: '2196988183', title: 'El Gato Negro', album: 'Poe is Dead EP', artist: 'Los Carniceros del Norte', duration: '06:11' },
			{ type: 'album', id: '4048883024', track_id: '561472018', title: 'El Cuervo', album: 'Poe is Dead EP', artist: 'Los Carniceros del Norte', duration: '06:01' },
		],
		colors: { bgcol: '333333', linkcol: '2dd4bf' },
		desktopInitial: 'expanded',
		mobileInitial: 'minimized',
	});

	assert.equal(parts['[data-audio-song-title]'].textContent, 'El Gato Negro');
	assert.equal(parts['[data-audio-song-duration]'].textContent, '06:11');
	const subTexts1 = parts['[data-audio-song-sub]'].children.map((c) => c.textContent).join('');
	assert.equal(subTexts1, 'Poe is Dead EP · Los Carniceros del Norte');

	ctrl.next();
	assert.equal(parts['[data-audio-song-title]'].textContent, 'El Cuervo');
	assert.equal(parts['[data-audio-song-duration]'].textContent, '06:01');
	assert.match(parts['[data-audio-iframe]'].getAttribute('src'), /\/album=4048883024\/size=large\/bgcol=333333\/linkcol=2dd4bf\/tracklist=false\/artwork=small\/track=561472018\/transparent=true\//);
});

test('standard 120px album mode hides outer prev/next for a single album, uses full-album embed URL, and lists tracks in drawer', () => {
	const { sandbox, body } = loadPlayerSandbox(false);
	const { bar, parts } = buildPlayerBarEl();
	const ctrl = sandbox.cthulhuAudioCreateController(bar, {
		playlist: [
			{
				type: 'album',
				id: '4048883024',
				track_id: '',
				title: 'Poe is Dead EP',
				album: 'Poe is Dead EP',
				artist: 'Los Carniceros del Norte',
				tracks: [
					{ track_num: 1, track_id: '2196988183', title: 'El Gato Negro', duration: '06:12' },
					{ track_num: 2, track_id: '561472018', title: 'El Cuervo', duration: '06:02' },
				],
			},
		],
		barPlayerStyle: 'standard',
		colors: { bgcol: '333333', linkcol: '2dd4bf' },
		desktopInitial: 'expanded',
		mobileInitial: 'minimized',
	});

	assert.equal(ctrl.getState().playerStyle, 'standard');
	assert.equal(bar.classList.contains('is-style-standard'), true);
	assert.equal(body.classList.contains('cthulhu-audio-style-standard'), true);
	assert.equal(parts['[data-audio-prev]'].hidden, true);
	assert.equal(parts['[data-audio-next]'].hidden, true);
	assert.equal(parts['[data-audio-count]'].textContent, '2');

	// Reload triggers full-album 120px standard URL (without track= lock so Bandcamp |<< / >>| auto-plays).
	ctrl.stop();
	ctrl.reload();
	assert.equal(
		parts['[data-audio-iframe]'].getAttribute('src'),
		'https://bandcamp.com/EmbeddedPlayer/album=4048883024/size=large/bgcol=333333/linkcol=2dd4bf/tracklist=false/artwork=small/transparent=true/'
	);

	// Adding a second album via playItem reveals outer prev/next release buttons.
	ctrl.playItem({ type: 'album', id: '999999', title: 'Second Album', artist: 'Band Two' });
	assert.equal(parts['[data-audio-prev]'].hidden, false);
	assert.equal(parts['[data-audio-next]'].hidden, false);
});

test('SECURITY HIGH-1: player.js ignores attacker-supplied embed URLs and blocks non-block triggers', () => {
	const { sandbox } = loadPlayerSandbox(false);
	const { bar, parts } = buildPlayerBarEl();
	const ctrl = sandbox.cthulhuAudioCreateController(bar, {
		playlist: [{ type: 'album', id: '4048883024', title: 'Poe is Dead EP' }],
		barPlayerStyle: 'standard',
		colors: { bgcol: '333333', linkcol: '2dd4bf' },
	});

	// Even if a malicious payload specifies javascript: or evil.example embed URLs, player.js reconstructs the safe Bandcamp URL.
	ctrl.playItem({
		type: 'album',
		id: '12345',
		title: 'Injected',
		source_url: 'javascript:alert(1)',
		standard_embed_url: 'javascript:alert(document.domain)',
		slim_embed_url: 'https://evil.example/phish',
		full_embed_url: 'data:text/html,<script>alert(1)</script>',
	});

	assert.equal(
		parts['[data-audio-iframe]'].getAttribute('src'),
		'https://bandcamp.com/EmbeddedPlayer/album=12345/size=large/bgcol=333333/linkcol=2dd4bf/tracklist=false/artwork=small/transparent=true/'
	);
	assert.equal(parts['[data-audio-ext-link]'].hidden, true);
});

test('SECURITY HIGH-2 & MEDIUM-2: compat.js blocks javascript: ticker hrefs and untrusted dynamic import URLs', () => {
	const compatSrc = readFileSync(new URL('../assets/js/compat.js', import.meta.url), 'utf8');
	assert.equal(/new\s+Function\s*\(/.test(compatSrc), false, 'compat.js must not use new Function()');

	const storyLink = createFakeElement('a', { href: 'https://cthulhu.local/safe/' });
	const catLink = createFakeElement('a', { href: 'https://cthulhu.local/cat/' });
	const ticker = createFakeElement('div', {
		'data-cthulhu-ticker': JSON.stringify([
			{ url: 'javascript:alert(1)', catUrl: 'data:text/html,evil', title: 'Evil', category: 'Cat' },
		]),
	});
	ticker._selectors = {
		'[data-ticker-story]': storyLink,
		'[data-ticker-cat]': catLink,
	};

	const mainEl = createFakeElement('main');
	mainEl._allSelectors = {
		'[data-cthulhu-tabs]': [],
		'[data-cthulhu-ticker]': [ticker],
		'.cthe-native .cthe-newsletter-preview .wp-block-button__link': [],
		'.cthe-native .cthe-tabs:not(.is-enhanced)': [],
		'.cthe-native .cthe-ticker:not(.is-enhanced)': [],
	};

	const sandbox = {
		window: {},
		document: {
			body: createFakeElement('body'),
			getElementById: () => null,
			querySelectorAll: () => [],
		},
		location: { origin: 'https://cthulhu.local', href: 'https://cthulhu.local/' },
		URL,
		console,
		matchMedia: () => ({ matches: false }),
		setTimeout: () => 0,
		clearTimeout: () => {},
	};
	sandbox.window = sandbox;
	vm.createContext(sandbox);
	vm.runInContext(compatSrc, sandbox);

	const { toSafeHttpUrl, isTrustedWebglBootUrl } = sandbox.cthulhuAudioCompatUtils;
	assert.equal(toSafeHttpUrl('javascript:alert(1)'), '');
	assert.equal(toSafeHttpUrl('data:text/html,<h1>x</h1>'), '');
	assert.equal(toSafeHttpUrl('https://cthulhu.local/story/'), 'https://cthulhu.local/story/');

	// Ensure ticker did not overwrite safe hrefs with javascript:/data: URIs.
	sandbox.cthulhuAudioCompat.afterSwap(mainEl, null);
	assert.equal(storyLink.getAttribute('href'), 'https://cthulhu.local/safe/');
	assert.equal(catLink.getAttribute('href'), 'https://cthulhu.local/cat/');

	// Ensure only same-origin cthulhu-webgl-fx/build/boot.js is trusted.
	assert.equal(
		isTrustedWebglBootUrl('https://cthulhu.local/wp-content/plugins/cthulhu-webgl-fx/build/boot.js?ver=1', 'https://cthulhu.local'),
		true
	);
	assert.equal(
		isTrustedWebglBootUrl('https://evil.example/wp-content/plugins/cthulhu-webgl-fx/build/boot.js', 'https://cthulhu.local'),
		false
	);
	assert.equal(
		isTrustedWebglBootUrl('data:text/javascript,//cthulhu-webgl-fx/boot.js', 'https://cthulhu.local'),
		false
	);
	assert.equal(
		isTrustedWebglBootUrl('https://cthulhu.local/wp-content/uploads/cthulhu-webgl-fx-boot.js', 'https://cthulhu.local'),
		false
	);
});

test('SECURITY MEDIUM-2 & LOW-2: router.js rejects cross-origin redirects, subdirectory admin paths, logout/nonce links, and stateful forms', () => {
	const { isEligibleLink, shouldBailoutDocument, isSameOriginUrl } = loadRouterUtils();

	assert.equal(isSameOriginUrl('https://cthulhu.local/post/', 'https://cthulhu.local'), true);
	assert.equal(isSameOriginUrl('https://evil.example/phish/', 'https://cthulhu.local'), false);

	const loc = new URL('https://example.com/blog/');
	const cfg = { homePath: '/blog/', excludePaths: [] };
	const mk = (href) => {
		const a = createFakeElement('a', { href });
		a.href = new URL(href, loc.href).href;
		return a;
	};

	assert.equal(isEligibleLink(mk('/blog/wp-admin/options-general.php'), cfg, loc), false);
	assert.equal(isEligibleLink(mk('/blog/wp-login.php?action=logout&_wpnonce=abc'), cfg, loc), false);
	assert.equal(isEligibleLink(mk('/blog/account/?_wpnonce=12345'), cfg, loc), false);
	assert.equal(isEligibleLink(mk('/blog/stories/my-post/'), cfg, loc), true);

	const wcDoc = {
		body: { hasAttribute: () => false },
		querySelector: (sel) => (sel === '#main-content' || sel.includes('.woocommerce-checkout') ? {} : null),
	};
	assert.equal(shouldBailoutDocument(wcDoc, '#main-content'), true);
});

test('SECURITY F1: router.js detects HTTP and meta Content-Security-Policy and bails out to full navigation', () => {
	const { hasIncompatiblePolicy } = loadRouterUtils();

	const cspResponse = { headers: { get: (k) => (k.toLowerCase() === 'content-security-policy' ? "default-src 'none'; script-src 'none'" : null) } };
	const cleanResponse = { headers: { get: () => null } };
	const cleanDoc = { querySelectorAll: () => [] };
	const metaCspDoc = {
		querySelectorAll: (sel) => (sel === 'meta[http-equiv]' ? [createFakeElement('meta', { 'http-equiv': 'Content-Security-Policy', content: "script-src 'none'" })] : []),
	};

	assert.equal(hasIncompatiblePolicy(cspResponse, cleanDoc), true);
	assert.equal(hasIncompatiblePolicy(cleanResponse, metaCspDoc), true);
	assert.equal(hasIncompatiblePolicy(cleanResponse, cleanDoc), false);
});

test('SECURITY F2: router.js isEligibleUrl rejects redirected final URLs pointing to uploads, encoded uploads, admin, or excluded paths', () => {
	const { isEligibleUrl } = loadRouterUtils();
	const loc = new URL('https://cthulhu.local/jump/');
	const cfg = { homePath: '/', excludePaths: ['/private/'] };

	assert.equal(isEligibleUrl('https://cthulhu.local/wp-content/uploads/document.html', cfg, loc), false);
	assert.equal(isEligibleUrl('https://cthulhu.local/wp-content/%75ploads/document.html', cfg, loc), false);
	assert.equal(isEligibleUrl('https://cthulhu.local/wp-admin/index.php', cfg, loc), false);
	assert.equal(isEligibleUrl('https://cthulhu.local/private/report/', cfg, loc), false);
	assert.equal(isEligibleUrl('https://cthulhu.local/stories/valid-post/', cfg, loc), true);
});

test('SECURITY F3: router.js preserves stylesheet SRI, crossorigin, referrerpolicy and bails out on new nonced stylesheets', () => {
	const { getStylesheetKey, prepareStylesheetClone, hasNewNoncedStylesheet } = loadRouterUtils();
	const fakeDoc = { createElement: (tag) => createFakeElement(tag) };

	const sriLink = createFakeElement('link', {
		rel: 'stylesheet',
		href: 'https://cdn.example/app.css',
		integrity: 'sha384-abc123',
		crossorigin: '',
		referrerpolicy: 'no-referrer',
		media: 'screen',
	});
	const clone = prepareStylesheetClone(sriLink, 'https://cthulhu.local/', fakeDoc);
	assert.ok(clone);
	assert.equal(clone.getAttribute('integrity'), 'sha384-abc123');
	assert.equal(clone.hasAttribute('crossorigin'), true);
	assert.equal(clone.getAttribute('crossorigin'), '');
	assert.equal(clone.getAttribute('referrerpolicy'), 'no-referrer');
	assert.equal(clone.getAttribute('media'), 'screen');

	// Unverified existing link must NOT satisfy an integrity-protected destination link.
	const unverifiedKey = getStylesheetKey('https://cdn.example/app.css', '', null);
	const verifiedKey = getStylesheetKey('https://cdn.example/app.css', 'sha384-abc123', '');
	assert.notEqual(unverifiedKey, verifiedKey);

	// New stylesheet carrying a CSP nonce triggers bailout.
	const noncedLink = createFakeElement('link', {
		rel: 'stylesheet',
		href: 'https://cthulhu.local/wp-content/themes/cthulhu/special.css',
		nonce: 'dest-nonce-xyz',
	});
	const fetchedDoc = {
		head: { querySelectorAll: () => [noncedLink] },
	};
	assert.equal(hasNewNoncedStylesheet(fetchedDoc, new Set(), 'https://cthulhu.local/'), true);
});

test('Gutenberg block registers cthulhu-audio/bandcamp-player with aligned attributes', () => {
	const blockJson = JSON.parse(
		readFileSync(new URL('../blocks/bandcamp-player/block.json', import.meta.url), 'utf8')
	);
	const registered = new Map();
	const component = (name) => name;
	const wp = {
		i18n: { __: (s) => s },
		element: {
			createElement: (type, props, ...children) => ({ type, props: props || {}, children }),
			Fragment: 'Fragment',
			useState: (v) => [v, () => {}],
		},
		blockEditor: { useBlockProps: (x) => x, InspectorControls: 'InspectorControls' },
		components: Object.fromEntries(
			['PanelBody', 'TextControl', 'TextareaControl', 'SelectControl', 'ToggleControl', 'Button', 'Notice'].map((n) => [n, component(n)])
		),
		apiFetch: () => Promise.resolve({}),
		blocks: { registerBlockType: (name, def) => registered.set(name, def) },
	};
	const ctx = vm.createContext({ window: { wp }, console });
	vm.runInContext(
		readFileSync(new URL('../assets/js/block-editor.js', import.meta.url), 'utf8'),
		ctx
	);

	const def = registered.get('cthulhu-audio/bandcamp-player');
	assert.ok(def, 'Block registered');
	assert.equal(def.save(), null, 'Dynamic block returns null save');
	for (const [key, schema] of Object.entries(blockJson.attributes)) {
		assert.equal(def.attributes[key]?.type, schema.type, `Attribute ${key} type matches block.json`);
		assert.deepEqual(
			JSON.parse(JSON.stringify(def.attributes[key]?.default)),
			schema.default,
			`Attribute ${key} default matches block.json`
		);
	}
});

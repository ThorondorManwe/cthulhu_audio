(function () {
	'use strict';

	const SESSION_MINIMIZED_KEY = 'cthulhu_audio_minimized';
	const SESSION_INDEX_KEY = 'cthulhu_audio_index';
	const LOCAL_POSITION_KEY = 'cthulhu_audio_position';

	const BANDCAMP_EMBED_RE = /^https:\/\/bandcamp\.com\/EmbeddedPlayer\/[A-Za-z0-9_=\/-]+$/;

	function isSafeBandcampEmbedUrl(url) {
		return typeof url === 'string' && BANDCAMP_EMBED_RE.test(url);
	}

	function toSafeHttpsUrl(raw) {
		if (typeof raw !== 'string') return '';
		const trimmed = raw.trim();
		if (!trimmed || !trimmed.startsWith('https://')) return '';
		try {
			const parsed = new URL(trimmed);
			return parsed.protocol === 'https:' && parsed.hostname ? parsed.href : '';
		} catch (err) {
			return '';
		}
	}

	/**
	 * Build a Bandcamp EmbeddedPlayer URL safely on the client (used for dynamic block handoffs).
	 *
	 * @param {Object} item
	 * @param {Object} colors
	 * @param {string} layout
	 * @returns {string}
	 */
	function buildBandcampUrl(item, colors, layout) {
		if (!item || (item.type !== 'album' && item.type !== 'track')) {
			return '';
		}
		const id = String(item.id || '').replace(/[^0-9]/g, '');
		if (!id) return '';

		const trackId = String(item.track_id || item.trackId || '').replace(/[^0-9]/g, '');
		const rawBg = String((colors && colors.bgcol) || '333333')
			.replace(/[^0-9a-fA-F]/g, '')
			.slice(0, 6) || '333333';
		const bgcol = rawBg.toLowerCase() === 'ffffff' ? 'ffffff' : '333333';
		const linkcol = String((colors && colors.linkcol) || '2dd4bf')
			.replace(/[^0-9a-fA-F]/g, '')
			.slice(0, 6) || '2dd4bf';

		const segs = [];
		if (item.type === 'album') {
			segs.push('album=' + id);
		} else {
			segs.push('track=' + id);
		}

		if (layout === 'artwork-tracklist') {
			segs.push('size=large', 'bgcol=' + bgcol, 'linkcol=' + linkcol, 'tracklist=true', 'artwork=small');
			if (item.type === 'album' && trackId) segs.push('track=' + trackId);
			segs.push('transparent=true');
		} else if (layout === 'standard') {
			segs.push('size=large', 'bgcol=' + bgcol, 'linkcol=' + linkcol, 'tracklist=false', 'artwork=small');
			if (item.type === 'album' && trackId) segs.push('track=' + trackId);
			segs.push('transparent=true');
		} else {
			segs.push('size=small', 'bgcol=' + bgcol, 'linkcol=' + linkcol);
			if (item.type === 'album' && trackId) segs.push('track=' + trackId);
			segs.push('transparent=true');
		}

		return 'https://bandcamp.com/EmbeddedPlayer/' + segs.join('/') + '/';
	}

	function normalizeItem(raw, colors) {
		if (!raw || (raw.type !== 'album' && raw.type !== 'track')) return null;
		const id = String(raw.id || '').replace(/[^0-9]/g, '');
		if (!id) return null;
		const trackId = String(raw.track_id || raw.trackId || '').replace(/[^0-9]/g, '');
		const rawTracks = Array.isArray(raw.tracks) ? raw.tracks : [];
		const tracks = rawTracks
			.filter(function (t) { return t && typeof t.title === 'string' && t.title.trim(); })
			.map(function (t, i) {
				return {
					track_num: t.track_num || i + 1,
					track_id: String(t.track_id || '').replace(/[^0-9]/g, ''),
					title: String(t.title),
					duration: String(t.duration || ''),
					source_url: typeof t.source_url === 'string' && t.source_url.startsWith('https://') ? t.source_url : '',
				};
			});
		const item = {
			type: raw.type,
			id: id,
			track_id: trackId,
			title: String(raw.title || (raw.type === 'album' ? 'Bandcamp Album #' + id : 'Bandcamp Track #' + id)),
			album: String(raw.album || ''),
			artist: String(raw.artist || ''),
			duration: String(raw.duration || ''),
			source_url: toSafeHttpsUrl(raw.source_url) || toSafeHttpsUrl(raw.sourceUrl),
			tracks: tracks,
			// Security (HIGH-1): Never trust pre-built embed URLs from DOM payloads; always reconstruct locally.
			slim_embed_url: '',
			standard_embed_url: '',
			full_embed_url: '',
		};
		item.slim_embed_url = buildBandcampUrl(item, colors, 'slim');
		item.standard_embed_url = buildBandcampUrl(item, colors, 'standard');
		item.full_embed_url = buildBandcampUrl(item, colors, 'artwork-tracklist');
		return item;
	}

	function readSession(key) {
		try {
			return window.sessionStorage.getItem(key);
		} catch (err) {
			return null;
		}
	}

	function writeSession(key, value) {
		try {
			window.sessionStorage.setItem(key, value);
		} catch (err) {
			// Ignore private browsing storage restrictions.
		}
	}

	function readLocal(key) {
		try {
			return window.localStorage.getItem(key);
		} catch (err) {
			return readSession(key);
		}
	}

	function writeLocal(key, value) {
		try {
			window.localStorage.setItem(key, value);
		} catch (err) {
			writeSession(key, value);
		}
	}

	/**
	 * Create the persistent player controller bound to a DOM bar element.
	 * Exported for automated testing as well as live frontend boot.
	 */
	function createController(barEl, config) {
		const cfg = config || {};
		const i18n = cfg.i18n || {};
		const colors = cfg.colors || { bgcol: '151a23', linkcol: '2dd4bf' };

		let playlist = (Array.isArray(cfg.playlist) ? cfg.playlist : [])
			.map(function (item) { return normalizeItem(item, colors); })
			.filter(Boolean);

		const savedIndex = parseInt(readSession(SESSION_INDEX_KEY) || '0', 10);
		let currentIndex = Number.isInteger(savedIndex) && savedIndex >= 0 && savedIndex < playlist.length ? savedIndex : 0;
		let isStopped = false;
		let isFullView = false;
		let isDrawerOpen = false;

		const isMobileViewport = typeof window !== 'undefined' && window.matchMedia
			? window.matchMedia('(max-width: 782px)').matches
			: false;
		const savedMinimized = readSession(SESSION_MINIMIZED_KEY);
		let isMinimized = savedMinimized !== null
			? savedMinimized === '1'
			: (isMobileViewport ? cfg.mobileInitial !== 'expanded' : cfg.desktopInitial === 'minimized');

		const savedPosition = readLocal(LOCAL_POSITION_KEY);
		let position = (savedPosition === 'top' || savedPosition === 'bottom')
			? savedPosition
			: (cfg.barPosition === 'top' ? 'top' : 'bottom');
		const playerStyle = cfg.barPlayerStyle === 'slim' ? 'slim' : 'standard';

		const prevBtn = barEl.querySelector('[data-audio-prev]');
		const nextBtn = barEl.querySelector('[data-audio-next]');
		const stopBtn = barEl.querySelector('[data-audio-stop]');
		const reloadBtn = barEl.querySelector('[data-audio-reload]');
		const songTitleEl = barEl.querySelector('[data-audio-song-title]');
		const songDurationEl = barEl.querySelector('[data-audio-song-duration]');
		const songSubEl = barEl.querySelector('[data-audio-song-sub]');
		const iframeWrap = barEl.querySelector('[data-audio-iframe-wrap]');
		const iframeEl = barEl.querySelector('[data-audio-iframe]');
		const initialIframeSrc = iframeEl ? (iframeEl.getAttribute('src') || '') : '';
		let hasLoadedIframe = !isMinimized && isSafeBandcampEmbedUrl(initialIframeSrc);
		const stoppedBar = barEl.querySelector('[data-audio-stopped-bar]');
		const stoppedMeta = barEl.querySelector('[data-audio-stopped-meta]');
		const drawerEl = barEl.querySelector('[data-audio-drawer]');
		const drawerToggle = barEl.querySelector('[data-audio-drawer-toggle]');
		const drawerClose = barEl.querySelector('[data-audio-drawer-close]');
		const viewToggle = barEl.querySelector('[data-audio-view-toggle]');
		const playlistList = barEl.querySelector('[data-audio-playlist-list]');
		const countEl = barEl.querySelector('[data-audio-count]');
		const extLink = barEl.querySelector('[data-audio-ext-link]');
		const posToggleBtn = barEl.querySelector('[data-audio-position-toggle]');
		const minimizeBtn = barEl.querySelector('[data-audio-minimize]');
		const expandBtn = barEl.querySelector('[data-audio-expand]');
		const pillText = barEl.querySelector('[data-audio-pill-text]');
		const liveRegion = barEl.querySelector('[data-audio-live]');

		function announce(message) {
			if (!liveRegion || !message) return;
			liveRegion.textContent = '';
			window.setTimeout(function () {
				liveRegion.textContent = message;
			}, 20);
		}

		function getCurrentItem() {
			return playlist[currentIndex] || null;
		}

		function syncBodyClasses() {
			if (!document.body) return;
			const hasItems = playlist.length > 0;
			const isTop = position === 'top';
			const isStandard = playerStyle === 'standard';
			barEl.hidden = !hasItems;
			barEl.classList.toggle('is-empty', !hasItems);
			barEl.classList.toggle('is-pos-top', isTop);
			barEl.classList.toggle('is-pos-bottom', !isTop);
			barEl.classList.toggle('is-style-standard', isStandard);
			barEl.classList.toggle('is-style-slim', !isStandard);
			document.body.classList.toggle('cthulhu-audio-has-bar', hasItems);
			document.body.classList.toggle('cthulhu-audio-is-minimized', hasItems && isMinimized);
			if (hasItems) {
				document.body.classList.toggle('cthulhu-audio-pos-top', isTop);
				document.body.classList.toggle('cthulhu-audio-pos-bottom', !isTop);
				document.body.classList.toggle('cthulhu-audio-style-standard', isStandard);
				document.body.classList.toggle('cthulhu-audio-style-slim', !isStandard);
			}
			if (posToggleBtn) {
				const label = isTop
					? (i18n.moveToBottom || 'Dock player at bottom')
					: (i18n.moveToTop || 'Dock player at top');
				posToggleBtn.setAttribute('aria-pressed', String(isTop));
				posToggleBtn.setAttribute('aria-label', label);
				posToggleBtn.setAttribute('title', label);
			}
		}

		function syncMinimizedUi() {
			barEl.classList.toggle('is-minimized', isMinimized);
			if (expandBtn) expandBtn.hidden = !isMinimized;
			if (isMinimized && isDrawerOpen) {
				setDrawerOpen(false);
			}
			syncBodyClasses();
		}

		function setDrawerOpen(open) {
			isDrawerOpen = Boolean(open);
			if (drawerEl) drawerEl.hidden = !isDrawerOpen;
			if (drawerToggle) drawerToggle.setAttribute('aria-expanded', String(isDrawerOpen));
		}

		function renderPlaylistDrawer() {
			const singleAlbumTracks = playlist.length === 1 && playlist[0] && Array.isArray(playlist[0].tracks) && playlist[0].tracks.length > 0
				? playlist[0].tracks.length
				: playlist.length;
			if (countEl) countEl.textContent = String(singleAlbumTracks);
			if (!playlistList) return;
			playlistList.innerHTML = '';

			playlist.forEach(function (item, idx) {
				const li = document.createElement('li');
				const btn = document.createElement('button');
				btn.type = 'button';
				btn.className = 'cthulhu-audio-playlist-btn' + (idx === currentIndex ? ' is-active' : '');
				btn.setAttribute('aria-current', idx === currentIndex ? 'true' : 'false');

				const num = document.createElement('span');
				num.className = 'cthulhu-audio-playlist-idx';
				num.textContent = String(idx + 1).padStart(2, '0');

				const info = document.createElement('span');
				info.className = 'cthulhu-audio-playlist-info';

				const titleSpan = document.createElement('span');
				titleSpan.className = 'cthulhu-audio-playlist-title';
				titleSpan.textContent = item.title;
				info.appendChild(titleSpan);

				const subParts = [];
				if (item.album && item.album !== item.title) subParts.push(item.album);
				if (item.artist) subParts.push(item.artist);
				if (subParts.length) {
					const artistSpan = document.createElement('span');
					artistSpan.className = 'cthulhu-audio-playlist-artist';
					artistSpan.textContent = subParts.join(' · ');
					info.appendChild(artistSpan);
				}

				const badge = document.createElement('span');
				badge.className = 'cthulhu-audio-playlist-badge';
				const trackCount = Array.isArray(item.tracks) ? item.tracks.length : 0;
				badge.textContent = trackCount > 0
					? trackCount + ' tracks'
					: (item.duration || (item.type === 'album' ? (i18n.albumBadge || 'Album') : (i18n.trackBadge || 'Track')));

				btn.appendChild(num);
				btn.appendChild(info);
				btn.appendChild(badge);
				btn.addEventListener('click', function () {
					selectIndex(idx, true);
					setDrawerOpen(false);
				});

				li.appendChild(btn);

				if (trackCount > 0 && idx === currentIndex) {
					const trackOl = document.createElement('ol');
					trackOl.className = 'cthulhu-audio-drawer-tracks';
					item.tracks.forEach(function (track, tIdx) {
						const tLi = document.createElement('li');
						tLi.className = 'cthulhu-audio-drawer-track-row';
						const tNum = document.createElement('span');
						tNum.className = 'cthulhu-audio-drawer-track-num';
						tNum.textContent = String(track.track_num || tIdx + 1).padStart(2, '0');
						const tTitle = document.createElement('span');
						tTitle.className = 'cthulhu-audio-drawer-track-title';
						tTitle.textContent = track.title;
						tLi.appendChild(tNum);
						tLi.appendChild(tTitle);
						if (track.duration) {
							const tDur = document.createElement('span');
							tDur.className = 'cthulhu-audio-drawer-track-dur';
							tDur.textContent = track.duration;
							tLi.appendChild(tDur);
						}
						trackOl.appendChild(tLi);
					});
					li.appendChild(trackOl);
				}

				playlistList.appendChild(li);
			});
		}

		function updateTrackUi(reloadIframe) {
			const item = getCurrentItem();
			const multi = playlist.length > 1;
			const isStandard = playerStyle === 'standard';
			const hideNav = isStandard && !multi;

			if (prevBtn) {
				prevBtn.disabled = !multi;
				prevBtn.hidden = hideNav;
			}
			if (nextBtn) {
				nextBtn.disabled = !multi;
				nextBtn.hidden = hideNav;
			}
			if (stopBtn) stopBtn.disabled = !item || isStopped;

			if (viewToggle) {
				const canFull = Boolean(item && item.type === 'album');
				viewToggle.hidden = !canFull;
				if (!canFull && isFullView) {
					isFullView = false;
				}
				viewToggle.setAttribute('aria-pressed', String(isFullView));
				viewToggle.textContent = isFullView ? (i18n.slimView || 'Compact bar') : (i18n.tracklistView || 'Full tracklist');
			}
			barEl.classList.toggle('is-full-view', isFullView && !isStopped);

			if (!item) {
				syncBodyClasses();
				renderPlaylistDrawer();
				return;
			}

			const metaParts = [item.title];
			if (item.album && item.album !== item.title) metaParts.push(item.album);
			if (item.artist) metaParts.push(item.artist);
			const labelText = metaParts.join(' — ');
			const trackCount = Array.isArray(item.tracks) ? item.tracks.length : 0;

			if (songTitleEl) songTitleEl.textContent = item.title;
			if (songDurationEl) {
				const badgeText = item.duration || (trackCount > 0 ? trackCount + ' tracks' : '');
				songDurationEl.textContent = badgeText;
				songDurationEl.hidden = !badgeText;
			}
			if (songSubEl) {
				songSubEl.innerHTML = '';
				const hasAlbum = Boolean(item.album && item.album !== item.title);
				const hasArtist = Boolean(item.artist);
				if (hasAlbum) {
					const alb = document.createElement('span');
					alb.className = 'cthulhu-audio-album-name';
					alb.textContent = item.album;
					songSubEl.appendChild(alb);
				}
				if (hasAlbum && hasArtist) {
					const sep = document.createElement('span');
					sep.className = 'cthulhu-audio-sep';
					sep.setAttribute('aria-hidden', 'true');
					sep.textContent = ' · ';
					songSubEl.appendChild(sep);
				}
				if (hasArtist) {
					const art = document.createElement('span');
					art.className = 'cthulhu-audio-artist-name';
					art.textContent = item.artist;
					songSubEl.appendChild(art);
				}
				songSubEl.hidden = !hasAlbum && !hasArtist;
			}

			if (pillText) pillText.textContent = item.title;
			if (stoppedMeta) stoppedMeta.textContent = labelText;

			if (extLink) {
				if (item.source_url) {
					extLink.href = item.source_url;
					extLink.hidden = false;
				} else {
					extLink.hidden = true;
				}
			}

			if (iframeWrap) iframeWrap.hidden = isStopped;
			if (stoppedBar) stoppedBar.hidden = !isStopped;

			if (iframeEl) {
				if (isStopped) {
					if (iframeEl.getAttribute('src') !== 'about:blank') {
						iframeEl.setAttribute('src', 'about:blank');
					}
				} else if (!hasLoadedIframe && isMinimized) {
					// Privacy (Hardening #3): Click-to-load — defer Bandcamp request until visitor expands the pill.
					if (iframeEl.getAttribute('src') !== 'about:blank') {
						iframeEl.setAttribute('src', 'about:blank');
					}
				} else if (reloadIframe) {
					const baseUrl = isStandard ? item.standard_embed_url : item.slim_embed_url;
					const targetUrl = isFullView ? item.full_embed_url : baseUrl;
					if (isSafeBandcampEmbedUrl(targetUrl)) {
						hasLoadedIframe = true;
						if (iframeEl.getAttribute('src') !== targetUrl) {
							iframeEl.setAttribute('src', targetUrl);
						}
						iframeEl.removeAttribute('data-audio-deferred');
					}
					iframeEl.setAttribute('title', labelText);
				}
			}

			renderPlaylistDrawer();
			syncMinimizedUi();
		}

		function selectIndex(nextIdx, announceChange) {
			if (!playlist.length) return;
			currentIndex = ((nextIdx % playlist.length) + playlist.length) % playlist.length;
			writeSession(SESSION_INDEX_KEY, String(currentIndex));
			isStopped = false;
			hasLoadedIframe = true;
			updateTrackUi(true);
			const item = getCurrentItem();
			if (announceChange && item) {
				announce((i18n.nowLoaded || 'Loaded in audio player:') + ' ' + item.title);
			}
		}

		function stop() {
			if (!playlist.length) return;
			isStopped = true;
			isFullView = false;
			updateTrackUi(false);
			announce(i18n.stoppedNotice || 'Playback stopped.');
		}

		function reload() {
			if (!playlist.length) return;
			isStopped = false;
			hasLoadedIframe = true;
			updateTrackUi(true);
			const item = getCurrentItem();
			if (item) {
				announce((i18n.nowLoaded || 'Loaded in audio player:') + ' ' + item.title);
			}
		}

		function setMinimized(minimized) {
			isMinimized = Boolean(minimized);
			writeSession(SESSION_MINIMIZED_KEY, isMinimized ? '1' : '0');
			if (!isMinimized && !isStopped && !hasLoadedIframe && playlist.length > 0) {
				hasLoadedIframe = true;
				updateTrackUi(true);
				return;
			}
			syncMinimizedUi();
		}

		function setPosition(nextPosition, announceChange) {
			const normalized = nextPosition === 'top' ? 'top' : 'bottom';
			position = normalized;
			writeLocal(LOCAL_POSITION_KEY, position);
			syncBodyClasses();
			if (announceChange) {
				announce(
					position === 'top'
						? (i18n.movedToTop || 'Audio player moved to top of page.')
						: (i18n.movedToBottom || 'Audio player moved to bottom of page.')
				);
			}
		}

		function togglePosition() {
			setPosition(position === 'top' ? 'bottom' : 'top', true);
		}

		function toggleFullView() {
			const item = getCurrentItem();
			if (!item || item.type !== 'album') return;
			isFullView = !isFullView;
			isStopped = false;
			updateTrackUi(true);
		}

		function playItem(rawItem) {
			const item = normalizeItem(rawItem, colors);
			if (!item) return false;

			const existingIdx = playlist.findIndex(function (entry) {
				return entry.type === item.type && entry.id === item.id && entry.track_id === item.track_id;
			});

			if (existingIdx >= 0) {
				currentIndex = existingIdx;
			} else {
				playlist.push(item);
				currentIndex = playlist.length - 1;
			}

			writeSession(SESSION_INDEX_KEY, String(currentIndex));
			isStopped = false;
			hasLoadedIframe = true;
			setMinimized(false);
			updateTrackUi(true);
			announce((i18n.sentToStickyBar || 'Loaded in sticky player bar:') + ' ' + item.title);
			return true;
		}

		if (prevBtn) {
			prevBtn.addEventListener('click', function () {
				selectIndex(currentIndex - 1, true);
			});
		}
		if (nextBtn) {
			nextBtn.addEventListener('click', function () {
				selectIndex(currentIndex + 1, true);
			});
		}
		if (stopBtn) {
			stopBtn.addEventListener('click', stop);
		}
		if (reloadBtn) {
			reloadBtn.addEventListener('click', reload);
		}
		if (drawerToggle) {
			drawerToggle.addEventListener('click', function () {
				setDrawerOpen(!isDrawerOpen);
			});
		}
		if (drawerClose) {
			drawerClose.addEventListener('click', function () {
				setDrawerOpen(false);
				if (drawerToggle) drawerToggle.focus();
			});
		}
		if (viewToggle) {
			viewToggle.addEventListener('click', toggleFullView);
		}
		if (posToggleBtn) {
			posToggleBtn.addEventListener('click', togglePosition);
		}
		if (minimizeBtn) {
			minimizeBtn.addEventListener('click', function () {
				setMinimized(true);
				if (expandBtn) expandBtn.focus();
			});
		}
		if (expandBtn) {
			expandBtn.addEventListener('click', function () {
				setMinimized(false);
				if (minimizeBtn) minimizeBtn.focus();
			});
		}

		barEl.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && isDrawerOpen) {
				setDrawerOpen(false);
				if (drawerToggle) drawerToggle.focus();
			}
		});

		document.addEventListener('click', function (event) {
			if (isDrawerOpen && !barEl.contains(event.target)) {
				setDrawerOpen(false);
			}
		});

		// Initial sync: load iframe immediately only when starting expanded (or when a non-zero session track was restored while expanded).
		const shouldLoadNow = !isMinimized && (!hasLoadedIframe || currentIndex !== 0);
		if (shouldLoadNow) {
			hasLoadedIframe = true;
		}
		updateTrackUi(shouldLoadNow);

		return {
			getState: function () {
				return {
					playlist: playlist.slice(),
					currentIndex: currentIndex,
					isStopped: isStopped,
					isMinimized: isMinimized,
					hasLoadedIframe: hasLoadedIframe,
					isFullView: isFullView,
					isDrawerOpen: isDrawerOpen,
					position: position,
					playerStyle: playerStyle,
				};
			},
			selectIndex: selectIndex,
			next: function () { selectIndex(currentIndex + 1, true); },
			prev: function () { selectIndex(currentIndex - 1, true); },
			stop: stop,
			reload: reload,
			setMinimized: setMinimized,
			setPosition: setPosition,
			togglePosition: togglePosition,
			setDrawerOpen: setDrawerOpen,
			toggleFullView: toggleFullView,
			playItem: playItem,
		};
	}

	/**
	 * Bind any "Play in Sticky Bar" buttons rendered by the Gutenberg block within rootEl.
	 */
	function bindBlockTriggers(rootEl) {
		const scope = rootEl || document;
		scope.querySelectorAll('button.cthulhu-audio-send-sticky-btn[data-cthulhu-audio-play-item]').forEach(function (btn) {
			if (btn.hasAttribute('data-audio-bound')) return;
			btn.setAttribute('data-audio-bound', '1');
			btn.addEventListener('click', function () {
				if (!window.cthulhuAudioPlayer) return;
				try {
					const payload = JSON.parse(btn.getAttribute('data-cthulhu-audio-play-item') || '{}');
					window.cthulhuAudioPlayer.playItem(payload);
				} catch (err) {
					// Ignore malformed button JSON.
				}
			});
		});
	}

	function boot() {
		const barEl = document.querySelector('[data-cthulhu-audio-bar]');
		if (barEl && window.cthulhuAudioConfig) {
			window.cthulhuAudioPlayer = createController(barEl, window.cthulhuAudioConfig);
		}
		bindBlockTriggers(document);
	}

	window.cthulhuAudioCreateController = createController;
	window.cthulhuAudioBindBlockTriggers = bindBlockTriggers;
	window.cthulhuAudioBuildBandcampUrl = buildBandcampUrl;

	if (typeof document !== 'undefined') {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', boot, { once: true });
		} else {
			boot();
		}
	}
})();

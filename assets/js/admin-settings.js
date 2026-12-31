(function () {
	'use strict';

	const cfg = window.cthulhuAudioAdmin || {};
	const i18n = cfg.i18n || {};
	const inputEl = document.getElementById('cthulhu-audio-bandcamp-input');
	const resolveBtn = document.getElementById('cthulhu-audio-resolve-btn');
	const statusEl = document.getElementById('cthulhu-audio-resolve-status');
	const listEl = document.getElementById('cthulhu-audio-playlist-list');
	const hiddenInput = document.getElementById('cthulhu-audio-playlist-json');
	const themeSelect = document.getElementById('cthulhu-audio-embed-theme');
	const customColorsBox = document.getElementById('cthulhu-audio-custom-colors');

	if (!listEl || !hiddenInput) {
		return;
	}

	let playlist = Array.isArray(cfg.playlist) ? cfg.playlist.slice() : [];

	function setStatus(msg, isError) {
		if (!statusEl) return;
		statusEl.textContent = msg || '';
		statusEl.classList.toggle('is-error', Boolean(isError));
	}

	function syncHidden() {
		hiddenInput.value = JSON.stringify(playlist);
	}

	function toSafeBandcampUrl(raw) {
		if (typeof raw !== 'string') return '';
		try {
			const parsed = new URL(raw.trim());
			if (parsed.protocol !== 'https:') return '';
			const host = parsed.hostname.toLowerCase();
			if (host === 'bandcamp.com' || host.endsWith('.bandcamp.com')) {
				return parsed.href;
			}
			return '';
		} catch (err) {
			return '';
		}
	}

	function parseEmbedClientSide(raw) {
		const text = (raw || '').trim();
		const srcMatch =
			text.match(/src=["'](https:\/\/bandcamp\.com\/EmbeddedPlayer\/[^"']+)["']/i) ||
			text.match(/(https:\/\/bandcamp\.com\/EmbeddedPlayer\/[^\s"'<>]+)/i);
		if (!srcMatch) return null;

		const embedUrl = srcMatch[1];
		const albumMatch = embedUrl.match(/\/album=(\d+)/i);
		const trackMatch = embedUrl.match(/\/track=(\d+)/i);

		let type = '';
		let id = '';
		let trackId = '';
		if (albumMatch) {
			type = 'album';
			id = albumMatch[1];
			trackId = trackMatch ? trackMatch[1] : '';
		} else if (trackMatch) {
			type = 'track';
			id = trackMatch[1];
		} else {
			return null;
		}

		let title = '';
		let artist = '';
		let sourceUrl = '';
		const linkMatch = text.match(/<a[^>]+href=["'](https:\/\/[^"']+)["'][^>]*>([\s\S]*?)<\/a>/i);
		if (linkMatch) {
			sourceUrl = toSafeBandcampUrl(linkMatch[1]);
			const plain = linkMatch[2].replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();
			const split = plain.match(/^(.+?)(?:,\s+|\s+)by\s+(.+)$/i);
			if (split) {
				title = split[1].trim();
				artist = split[2].trim();
			} else {
				title = plain;
			}
		}

		return {
			type: type,
			id: id,
			track_id: trackId,
			title: title || (type === 'album' ? 'Bandcamp Album #' + id : 'Bandcamp Track #' + id),
			artist: artist,
			source_url: sourceUrl,
		};
	}

	function renderPlaylist() {
		syncHidden();
		listEl.innerHTML = '';

		if (!playlist.length) {
			const empty = document.createElement('p');
			empty.className = 'cthulhu-audio-empty';
			empty.textContent = i18n.emptyPlaylist || 'No Bandcamp releases yet.';
			listEl.appendChild(empty);
			return;
		}

		playlist.forEach(function (item, idx) {
			const row = document.createElement('div');
			row.className = 'cthulhu-audio-item';

			const header = document.createElement('div');
			header.className = 'cthulhu-audio-item-head';

			const badge = document.createElement('span');
			badge.className = 'cthulhu-audio-badge';
			const trackCount = Array.isArray(item.tracks) ? item.tracks.length : 0;
			badge.textContent =
				(item.type === 'album' ? i18n.albumBadge || 'Album' : i18n.trackBadge || 'Track') +
				' #' +
				item.id +
				(trackCount > 0 ? ' · ' + trackCount + ' tracks' : '');

			const actions = document.createElement('div');
			actions.className = 'cthulhu-audio-item-actions';

			const upBtn = document.createElement('button');
			upBtn.type = 'button';
			upBtn.className = 'button button-small';
			upBtn.textContent = '↑';
			upBtn.title = i18n.moveUp || 'Move up';
			upBtn.disabled = idx === 0;
			upBtn.addEventListener('click', function () {
				if (idx === 0) return;
				const swap = playlist[idx - 1];
				playlist[idx - 1] = playlist[idx];
				playlist[idx] = swap;
				renderPlaylist();
			});

			const downBtn = document.createElement('button');
			downBtn.type = 'button';
			downBtn.className = 'button button-small';
			downBtn.textContent = '↓';
			downBtn.title = i18n.moveDown || 'Move down';
			downBtn.disabled = idx === playlist.length - 1;
			downBtn.addEventListener('click', function () {
				if (idx >= playlist.length - 1) return;
				const swap = playlist[idx + 1];
				playlist[idx + 1] = playlist[idx];
				playlist[idx] = swap;
				renderPlaylist();
			});

			const removeBtn = document.createElement('button');
			removeBtn.type = 'button';
			removeBtn.className = 'button button-small button-link-delete';
			removeBtn.textContent = i18n.remove || 'Remove';
			removeBtn.addEventListener('click', function () {
				playlist.splice(idx, 1);
				renderPlaylist();
			});

			actions.appendChild(upBtn);
			actions.appendChild(downBtn);
			actions.appendChild(removeBtn);

			header.appendChild(badge);
			const safeExtUrl = toSafeBandcampUrl(item.source_url);
			if (safeExtUrl) {
				const ext = document.createElement('a');
				ext.href = safeExtUrl;
				ext.target = '_blank';
				ext.rel = 'noopener noreferrer';
				ext.className = 'cthulhu-audio-ext-link';
				ext.textContent = i18n.openBandcamp || 'Open on Bandcamp';
				header.appendChild(ext);
			}
			header.appendChild(actions);

			const fields = document.createElement('div');
			fields.className = 'cthulhu-audio-item-fields';

			const titleLabel = document.createElement('label');
			titleLabel.textContent = (i18n.titleLabel || 'Song Title') + ' ';
			const titleInput = document.createElement('input');
			titleInput.type = 'text';
			titleInput.className = 'regular-text';
			titleInput.value = item.title || '';
			titleInput.addEventListener('input', function () {
				playlist[idx].title = titleInput.value;
				syncHidden();
			});
			titleLabel.appendChild(titleInput);

			const albumLabel = document.createElement('label');
			albumLabel.textContent = (i18n.albumLabel || 'Album') + ' ';
			const albumInput = document.createElement('input');
			albumInput.type = 'text';
			albumInput.className = 'regular-text';
			albumInput.value = item.album || '';
			albumInput.addEventListener('input', function () {
				playlist[idx].album = albumInput.value;
				syncHidden();
			});
			albumLabel.appendChild(albumInput);

			const artistLabel = document.createElement('label');
			artistLabel.textContent = (i18n.artistLabel || 'Artist') + ' ';
			const artistInput = document.createElement('input');
			artistInput.type = 'text';
			artistInput.className = 'regular-text';
			artistInput.value = item.artist || '';
			artistInput.addEventListener('input', function () {
				playlist[idx].artist = artistInput.value;
				syncHidden();
			});
			artistLabel.appendChild(artistInput);

			fields.appendChild(titleLabel);
			fields.appendChild(albumLabel);
			fields.appendChild(artistLabel);

			row.appendChild(header);
			row.appendChild(fields);

			if (Array.isArray(item.tracks) && item.tracks.length > 0) {
				const trackSummary = document.createElement('ol');
				trackSummary.className = 'cthulhu-audio-admin-tracks';
				item.tracks.forEach(function (t) {
					const li = document.createElement('li');
					li.textContent = t.title + (t.duration ? ' (' + t.duration + ')' : '');
					trackSummary.appendChild(li);
				});
				row.appendChild(trackSummary);
			}

			listEl.appendChild(row);
		});
	}

	async function handleResolve() {
		if (!inputEl) return;
		const raw = inputEl.value.trim();
		if (!raw) {
			setStatus(i18n.invalidInput || 'Paste a Bandcamp URL or embed code.', true);
			return;
		}

		// Instant local parse for embed snippets.
		const localItem = parseEmbedClientSide(raw);
		if (localItem) {
			playlist.push(localItem);
			inputEl.value = '';
			renderPlaylist();
			setStatus(i18n.added || 'Added to playlist.', false);
			return;
		}

		if (!cfg.restUrl) {
			setStatus(i18n.invalidInput || 'Invalid Bandcamp embed.', true);
			return;
		}

		if (resolveBtn) resolveBtn.disabled = true;
		setStatus(i18n.fetching || 'Resolving Bandcamp release…', false);

		try {
			const res = await fetch(cfg.restUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce || '',
				},
				body: JSON.stringify({ input: raw }),
			});
			const data = await res.json();
			if (!res.ok) {
				throw new Error(data && data.message ? data.message : 'Failed to resolve Bandcamp URL.');
			}
			playlist.push(data);
			inputEl.value = '';
			renderPlaylist();
			const count = Array.isArray(data && data.tracks) ? data.tracks.length : 0;
			setStatus(
				(count > 0 ? 'Album resolved with ' + count + ' songs. ' : '') + (i18n.added || 'Added to playlist.'),
				false
			);
		} catch (err) {
			setStatus(err && err.message ? err.message : 'Error resolving Bandcamp URL.', true);
		} finally {
			if (resolveBtn) resolveBtn.disabled = false;
		}
	}

	if (resolveBtn) {
		resolveBtn.addEventListener('click', handleResolve);
	}

	if (themeSelect && customColorsBox) {
		themeSelect.addEventListener('change', function () {
			customColorsBox.hidden = themeSelect.value !== 'custom';
		});
	}

	renderPlaylist();
})();

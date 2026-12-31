(function () {
	'use strict';

	if (!window.wp || !window.wp.blocks || !window.wp.element) {
		return;
	}

	const el = window.wp.element.createElement;
	const Fragment = window.wp.element.Fragment;
	const useState = window.wp.element.useState;
	const __ = window.wp.i18n ? window.wp.i18n.__ : function (s) { return s; };
	const registerBlockType = window.wp.blocks.registerBlockType;
	const blockEditor = window.wp.blockEditor || {};
	const components = window.wp.components || {};
	const apiFetch = window.wp.apiFetch;

	const useBlockProps = blockEditor.useBlockProps || function (x) { return x || {}; };
	const InspectorControls = blockEditor.InspectorControls;
	const PanelBody = components.PanelBody;
	const TextControl = components.TextControl;
	const TextareaControl = components.TextareaControl;
	const SelectControl = components.SelectControl;
	const ToggleControl = components.ToggleControl;
	const Button = components.Button;
	const Notice = components.Notice;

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

	function parseEmbedSnippet(raw) {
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

	registerBlockType('cthulhu-audio/bandcamp-player', {
		title: __('Cthulhu Bandcamp Player', 'cthulhu-audio-player'),
		icon: 'format-audio',
		category: 'media',
		attributes: {
			heading: { type: 'string', default: '' },
			mode: { type: 'string', default: 'inline' },
			layout: { type: 'string', default: 'standard' },
			showStickyButton: { type: 'boolean', default: true },
			items: { type: 'array', default: [] },
		},
		edit: function (props) {
			const attributes = props.attributes || {};
			const setAttributes = props.setAttributes;
			const items = Array.isArray(attributes.items) ? attributes.items : [];
			const blockProps = useBlockProps({ className: 'cthulhu-audio-block' });

			const inputState = useState('');
			const rawInput = inputState[0];
			const setRawInput = inputState[1];

			const busyState = useState(false);
			const isBusy = busyState[0];
			const setIsBusy = busyState[1];

			const errorState = useState('');
			const errorMsg = errorState[0];
			const setErrorMsg = errorState[1];

			function handleAddRelease() {
				const trimmed = (rawInput || '').trim();
				if (!trimmed) {
					setErrorMsg(__('Paste a Bandcamp album/track URL or embed iframe code.', 'cthulhu-audio-player'));
					return;
				}
				setErrorMsg('');

				const local = parseEmbedSnippet(trimmed);
				if (local) {
					setAttributes({ items: items.concat([local]) });
					setRawInput('');
					return;
				}

				if (!apiFetch) {
					setErrorMsg(__('Could not parse Bandcamp embed code.', 'cthulhu-audio-player'));
					return;
				}

				setIsBusy(true);
				apiFetch({
					path: '/cthulhu-audio/v1/resolve-bandcamp',
					method: 'POST',
					data: { input: trimmed },
				})
					.then(function (resolved) {
						setAttributes({ items: items.concat([resolved]) });
						setRawInput('');
					})
					.catch(function (err) {
						setErrorMsg((err && err.message) || __('Failed to resolve Bandcamp URL.', 'cthulhu-audio-player'));
					})
					.finally(function () {
						setIsBusy(false);
					});
			}

			function removeItem(idx) {
				setAttributes({
					items: items.filter(function (_, i) { return i !== idx; }),
				});
			}

			function moveItem(idx, delta) {
				const target = idx + delta;
				if (target < 0 || target >= items.length) return;
				const next = items.slice();
				const tmp = next[target];
				next[target] = next[idx];
				next[idx] = tmp;
				setAttributes({ items: next });
			}

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('Bandcamp Player Settings', 'cthulhu-audio-player'), initialOpen: true },
						el(TextControl, {
							label: __('Optional Heading', 'cthulhu-audio-player'),
							value: attributes.heading || '',
							onChange: function (val) { setAttributes({ heading: val }); },
						}),
						el(SelectControl, {
							label: __('Display Mode', 'cthulhu-audio-player'),
							value: attributes.mode || 'inline',
							options: [
								{ label: __('Inline Bandcamp Embed', 'cthulhu-audio-player'), value: 'inline' },
								{ label: __('Sticky Bar Playlist List', 'cthulhu-audio-player'), value: 'playlist' },
							],
							onChange: function (val) { setAttributes({ mode: val }); },
						}),
						attributes.mode !== 'playlist'
							? el(SelectControl, {
								label: __('Embed Layout', 'cthulhu-audio-player'),
								value: attributes.layout || 'standard',
								options: [
									{ label: __('Slim bar (42px)', 'cthulhu-audio-player'), value: 'slim' },
									{ label: __('Standard with artwork (120px)', 'cthulhu-audio-player'), value: 'standard' },
									{ label: __('Full album tracklist (380px)', 'cthulhu-audio-player'), value: 'artwork-tracklist' },
								],
								onChange: function (val) { setAttributes({ layout: val }); },
							})
							: null,
						el(ToggleControl, {
							label: __('Show "Play in Sticky Bar" button', 'cthulhu-audio-player'),
							checked: attributes.showStickyButton !== false,
							onChange: function (val) { setAttributes({ showStickyButton: val }); },
						})
					),
					el(
						PanelBody,
						{ title: __('Add Bandcamp Release', 'cthulhu-audio-player'), initialOpen: true },
						el(TextareaControl, {
							label: __('Bandcamp URL or Embed Code', 'cthulhu-audio-player'),
							rows: 3,
							value: rawInput,
							placeholder: 'https://artist.bandcamp.com/album/...',
							onChange: setRawInput,
						}),
						errorMsg && Notice
							? el(Notice, { status: 'error', isDismissible: false }, errorMsg)
							: null,
						el(
							Button,
							{
								variant: 'secondary',
								isBusy: isBusy,
								disabled: isBusy,
								onClick: handleAddRelease,
							},
							__('Add Release', 'cthulhu-audio-player')
						)
					)
				),
				el(
					'div',
					blockProps,
					attributes.heading
						? el('h3', { className: 'cthulhu-audio-block-heading' }, attributes.heading)
						: null,
					items.length === 0
						? el(
							'div',
							{ style: { padding: '14px', border: '1px dashed currentColor', borderRadius: '4px', opacity: 0.85 } },
							el('strong', null, __('Cthulhu Bandcamp Player', 'cthulhu-audio-player')),
							el('p', { style: { margin: '6px 0 10px' } }, __('Paste a Bandcamp album or track URL (or embed code) in the block sidebar to add songs.', 'cthulhu-audio-player'))
						)
						: el(
							'ul',
							{ className: 'cthulhu-audio-block-playlist' },
							items.map(function (item, idx) {
								return el(
									'li',
									{ key: item.type + '-' + item.id + '-' + idx, className: 'cthulhu-audio-block-playlist-row' },
									el(
										'div',
										{ className: 'cthulhu-audio-block-meta' },
										el('strong', null, item.title || ('Bandcamp #' + item.id)),
										item.album && item.album !== item.title ? el('span', null, ' · ' + item.album) : null,
										item.artist ? el('span', null, ' — ' + item.artist) : null,
										Array.isArray(item.tracks) && item.tracks.length
											? el('span', { style: { marginLeft: '6px', opacity: 0.75 } }, '(' + item.tracks.length + ' tracks)')
											: (item.duration ? el('span', { style: { marginLeft: '6px', opacity: 0.75 } }, '(' + item.duration + ')') : null)
									),
									el(
										'div',
										{ style: { display: 'flex', gap: '6px' } },
										el(Button, { size: 'small', variant: 'secondary', disabled: idx === 0, onClick: function () { moveItem(idx, -1); } }, '↑'),
										el(Button, { size: 'small', variant: 'secondary', disabled: idx === items.length - 1, onClick: function () { moveItem(idx, 1); } }, '↓'),
										el(Button, { size: 'small', isDestructive: true, variant: 'secondary', onClick: function () { removeItem(idx); } }, __('Remove', 'cthulhu-audio-player'))
									)
								);
							})
						)
				)
			);
		},
		save: function () {
			return null;
		},
	});
})();

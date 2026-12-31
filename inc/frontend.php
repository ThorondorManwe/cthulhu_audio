<?php
/**
 * Frontend asset loading, persistent sticky Bandcamp bar markup, and runtime config.
 *
 * @package CthulhuAudioPlayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Determine whether the persistent player runtime should load on the current frontend request.
 *
 * @return bool
 */
function cthulhu_audio_should_boot_frontend() {
	if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return false;
	}

	$settings = cthulhu_audio_get_settings();
	if ( ! empty( $settings['enable_sticky_bar'] ) && ! empty( $settings['playlist'] ) ) {
		return true;
	}

	if ( function_exists( 'has_block' ) && is_singular() && has_block( 'cthulhu-audio/bandcamp-player' ) ) {
		return true;
	}

	return false;
}

/**
 * Enrich sanitized playlist items with pre-built Bandcamp slim, standard (120px), and full embed URLs.
 *
 * @param array<int, array<string, mixed>> $items    Sanitized playlist items.
 * @param array<string, mixed>             $settings Plugin settings.
 * @return array<int, array<string, mixed>>
 */
function cthulhu_audio_prepare_client_playlist( $items, $settings ) {
	$colors   = cthulhu_audio_resolve_embed_colors( $settings );
	$prepared = array();

	foreach ( $items as $item ) {
		$clean = cthulhu_audio_sanitize_item( $item );
		if ( null === $clean ) {
			continue;
		}
		$clean['slim_embed_url']     = cthulhu_audio_build_embed_url(
			$clean,
			array(
				'layout'  => 'slim',
				'bgcol'   => $colors['bgcol'],
				'linkcol' => $colors['linkcol'],
			)
		);
		$clean['standard_embed_url'] = cthulhu_audio_build_embed_url(
			$clean,
			array(
				'layout'  => 'standard',
				'bgcol'   => $colors['bgcol'],
				'linkcol' => $colors['linkcol'],
			)
		);
		$clean['full_embed_url']     = cthulhu_audio_build_embed_url(
			$clean,
			array(
				'layout'  => 'artwork-tracklist',
				'bgcol'   => $colors['bgcol'],
				'linkcol' => $colors['linkcol'],
			)
		);
		$prepared[] = $clean;
	}

	return $prepared;
}

/**
 * Add body classes for sticky player spacing, player style, and dock position.
 *
 * @param string[] $classes Existing body classes.
 * @return string[]
 */
function cthulhu_audio_body_classes( $classes ) {
	$settings = cthulhu_audio_get_settings();
	if ( ! empty( $settings['enable_sticky_bar'] ) && ! empty( $settings['playlist'] ) && ! is_admin() ) {
		$classes[] = 'cthulhu-audio-has-bar';
		$classes[] = 'top' === $settings['bar_position'] ? 'cthulhu-audio-pos-top' : 'cthulhu-audio-pos-bottom';
		$classes[] = 'slim' === ( $settings['bar_player_style'] ?? 'standard' ) ? 'cthulhu-audio-style-slim' : 'cthulhu-audio-style-standard';
		if ( 'minimized' === ( $settings['desktop_initial'] ?? 'minimized' ) && 'minimized' === ( $settings['mobile_initial'] ?? 'minimized' ) ) {
			$classes[] = 'cthulhu-audio-is-minimized';
		}
	}
	return $classes;
}
add_filter( 'body_class', 'cthulhu_audio_body_classes' );

/**
 * Enqueue frontend CSS and JS assets when the sticky player or Bandcamp block is active.
 */
function cthulhu_audio_enqueue_frontend_assets() {
	if ( ! cthulhu_audio_should_boot_frontend() ) {
		return;
	}

	$settings = cthulhu_audio_get_settings();
	$colors   = cthulhu_audio_resolve_embed_colors( $settings );
	$playlist = cthulhu_audio_prepare_client_playlist( $settings['playlist'], $settings );

	wp_enqueue_style(
		'cthulhu-audio-player',
		CTHULHU_AUDIO_URL . 'assets/css/player.css',
		array(),
		CTHULHU_AUDIO_VERSION
	);

	wp_enqueue_script(
		'cthulhu-audio-player',
		CTHULHU_AUDIO_URL . 'assets/js/player.js',
		array(),
		CTHULHU_AUDIO_VERSION,
		array(
			'in_footer' => true,
			'strategy'  => 'defer',
		)
	);

	$enable_pjax = ! empty( $settings['enable_sticky_bar'] ) && ! empty( $settings['enable_pjax'] );
	if ( $enable_pjax ) {
		wp_enqueue_script(
			'cthulhu-audio-compat',
			CTHULHU_AUDIO_URL . 'assets/js/compat.js',
			array( 'cthulhu-audio-player' ),
			CTHULHU_AUDIO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_enqueue_script(
			'cthulhu-audio-router',
			CTHULHU_AUDIO_URL . 'assets/js/router.js',
			array( 'cthulhu-audio-player', 'cthulhu-audio-compat' ),
			CTHULHU_AUDIO_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	$home_parsed = wp_parse_url( home_url( '/' ) );
	$home_path   = isset( $home_parsed['path'] ) ? (string) $home_parsed['path'] : '/';

	wp_localize_script(
		'cthulhu-audio-player',
		'cthulhuAudioConfig',
		array(
			'playlist'        => $playlist,
			'colors'          => $colors,
			'enableStickyBar' => ! empty( $settings['enable_sticky_bar'] ),
			'enablePjax'      => $enable_pjax,
			'barPosition'     => 'top' === $settings['bar_position'] ? 'top' : 'bottom',
			'barPlayerStyle'  => 'slim' === ( $settings['bar_player_style'] ?? 'standard' ) ? 'slim' : 'standard',
			'desktopInitial'  => 'minimized' === $settings['desktop_initial'] ? 'minimized' : 'expanded',
			'mobileInitial'   => 'expanded' === $settings['mobile_initial'] ? 'expanded' : 'minimized',
			'barLabel'        => (string) $settings['bar_label'],
			'contentSelector' => '#main-content',
			'homeUrl'         => esc_url_raw( home_url( '/' ) ),
			'homePath'        => $home_path,
			'excludePaths'    => cthulhu_audio_parse_excluded_paths( $settings['pjax_exclude_paths'] ?? '' ),
			'i18n'            => array(
				'previous'        => __( 'Previous release', 'cthulhu-audio-player' ),
				'next'            => __( 'Next release', 'cthulhu-audio-player' ),
				'stop'            => __( 'Stop audio', 'cthulhu-audio-player' ),
				'loadPlayer'      => __( 'Load Bandcamp player', 'cthulhu-audio-player' ),
				'stoppedNotice'   => __( 'Playback stopped.', 'cthulhu-audio-player' ),
				'playlist'        => __( 'Playlist', 'cthulhu-audio-player' ),
				'minimize'        => __( 'Minimize player (music keeps playing)', 'cthulhu-audio-player' ),
				'expand'          => __( 'Expand audio player', 'cthulhu-audio-player' ),
				'moveToTop'       => __( 'Dock player at top', 'cthulhu-audio-player' ),
				'moveToBottom'    => __( 'Dock player at bottom', 'cthulhu-audio-player' ),
				'movedToTop'      => __( 'Audio player moved to top of page.', 'cthulhu-audio-player' ),
				'movedToBottom'   => __( 'Audio player moved to bottom of page.', 'cthulhu-audio-player' ),
				'tracklistView'   => __( 'Full tracklist', 'cthulhu-audio-player' ),
				'slimView'        => __( 'Compact bar', 'cthulhu-audio-player' ),
				'openBandcamp'    => __( 'Open on Bandcamp', 'cthulhu-audio-player' ),
				'nowLoaded'       => __( 'Loaded in audio player:', 'cthulhu-audio-player' ),
				'navigatedTo'     => __( 'Navigated to:', 'cthulhu-audio-player' ),
				'albumBadge'      => __( 'Album', 'cthulhu-audio-player' ),
				'trackBadge'      => __( 'Track', 'cthulhu-audio-player' ),
				'sentToStickyBar' => __( 'Loaded in sticky player bar:', 'cthulhu-audio-player' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'cthulhu_audio_enqueue_frontend_assets', 25 );

/**
 * Render the persistent sticky Bandcamp bar shell and PJAX helpers outside <main id="main-content">.
 */
function cthulhu_audio_render_persistent_bar() {
	if ( ! cthulhu_audio_should_boot_frontend() ) {
		return;
	}

	$settings    = cthulhu_audio_get_settings();
	$playlist    = cthulhu_audio_prepare_client_playlist( $settings['playlist'], $settings );
	$has_items   = ! empty( $playlist );
	$first       = $has_items ? $playlist[0] : null;
	$pos_class   = 'top' === $settings['bar_position'] ? 'is-pos-top' : 'is-pos-bottom';
	$is_standard = 'slim' !== ( $settings['bar_player_style'] ?? 'standard' );
	$style_class = $is_standard ? 'is-style-standard' : 'is-style-slim';
	$start_pill  = 'minimized' === ( $settings['desktop_initial'] ?? 'minimized' ) && 'minimized' === ( $settings['mobile_initial'] ?? 'minimized' );
	$bar_label   = (string) $settings['bar_label'];
	$hide_nav    = $is_standard && count( $playlist ) <= 1;
	$first_url   = '';
	if ( $first ) {
		$first_url = $is_standard ? ( $first['standard_embed_url'] ?? '' ) : ( $first['slim_embed_url'] ?? '' );
	}
	$badge_count = count( $playlist );
	if ( 1 === $badge_count && $first && ! empty( $first['tracks'] ) && is_array( $first['tracks'] ) ) {
		$badge_count = count( $first['tracks'] );
	}
	?>
	<div id="cthulhu-pjax-progress" class="cthulhu-pjax-progress" aria-hidden="true"></div>
	<div id="cthulhu-pjax-announcer" class="screen-reader-text" role="status" aria-live="polite" aria-atomic="true"></div>

	<aside
		id="cthulhu-audio-bar"
		class="cthulhu-audio-bar <?php echo esc_attr( $pos_class . ' ' . $style_class . ( $start_pill ? ' is-minimized' : '' ) ); ?><?php echo $has_items ? '' : ' is-empty'; ?>"
		aria-label="<?php echo esc_attr( $bar_label ); ?>"
		data-cthulhu-audio-bar
		<?php echo $has_items ? '' : 'hidden'; ?>
	>
		<div class="cthulhu-audio-drawer" id="cthulhu-audio-drawer" data-audio-drawer hidden>
			<div class="cthulhu-audio-drawer-head">
				<span class="cthulhu-audio-drawer-title"><?php echo esc_html( $bar_label ); ?></span>
				<div class="cthulhu-audio-drawer-tools">
					<button
						type="button"
						class="cthulhu-audio-btn cthulhu-audio-btn-text"
						data-audio-view-toggle
						aria-pressed="false"
					>
						<?php esc_html_e( 'Full tracklist', 'cthulhu-audio-player' ); ?>
					</button>
					<button
						type="button"
						class="cthulhu-audio-btn cthulhu-audio-btn-icon"
						data-audio-drawer-close
						aria-label="<?php echo esc_attr__( 'Close playlist drawer', 'cthulhu-audio-player' ); ?>"
					>
						<svg width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>
					</button>
				</div>
			</div>
			<div class="cthulhu-audio-drawer-body">
				<ul class="cthulhu-audio-playlist-items" data-audio-playlist-list></ul>
			</div>
		</div>

		<div class="cthulhu-audio-bar-inner" data-audio-bar-inner>
			<div class="cthulhu-audio-controls" role="group" aria-label="<?php echo esc_attr__( 'Playlist controls', 'cthulhu-audio-player' ); ?>">
				<span class="cthulhu-audio-brand" title="<?php echo esc_attr( $bar_label ); ?>">
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 18V5l12-2v13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="6" cy="18" r="3" stroke="currentColor" stroke-width="2"/><circle cx="18" cy="16" r="3" stroke="currentColor" stroke-width="2"/></svg>
					<span class="cthulhu-audio-brand-label"><?php echo esc_html( $bar_label ); ?></span>
				</span>

				<button
					type="button"
					class="cthulhu-audio-btn cthulhu-audio-btn-icon"
					data-audio-prev
					aria-label="<?php echo esc_attr__( 'Previous release', 'cthulhu-audio-player' ); ?>"
					title="<?php echo esc_attr__( 'Previous release', 'cthulhu-audio-player' ); ?>"
					<?php echo count( $playlist ) <= 1 ? 'disabled' : ''; ?>
					<?php echo $hide_nav ? 'hidden' : ''; ?>
				>
					<svg width="15" height="15" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M3 3h2v10H3V3zm3.5 5L13 3v10L6.5 8z"/></svg>
				</button>

				<button
					type="button"
					class="cthulhu-audio-btn cthulhu-audio-btn-icon"
					data-audio-stop
					aria-label="<?php echo esc_attr__( 'Stop audio', 'cthulhu-audio-player' ); ?>"
					title="<?php echo esc_attr__( 'Stop audio', 'cthulhu-audio-player' ); ?>"
				>
					<svg width="13" height="13" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><rect x="3" y="3" width="10" height="10" rx="1.5"/></svg>
				</button>

				<button
					type="button"
					class="cthulhu-audio-btn cthulhu-audio-btn-icon"
					data-audio-next
					aria-label="<?php echo esc_attr__( 'Next release', 'cthulhu-audio-player' ); ?>"
					title="<?php echo esc_attr__( 'Next release', 'cthulhu-audio-player' ); ?>"
					<?php echo count( $playlist ) <= 1 ? 'disabled' : ''; ?>
					<?php echo $hide_nav ? 'hidden' : ''; ?>
				>
					<svg width="15" height="15" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M11 3h2v10h-2V3zM3 3l6.5 5L3 13V3z"/></svg>
				</button>
			</div>

			<div class="cthulhu-audio-now-playing" data-audio-now-playing>
				<div class="cthulhu-audio-song-row">
					<span class="cthulhu-audio-song-title" data-audio-song-title>
						<?php echo $first ? esc_html( $first['title'] ) : esc_html( $bar_label ); ?>
					</span>
					<span
						class="cthulhu-audio-song-duration"
						data-audio-song-duration
						<?php echo ( $first && ! empty( $first['duration'] ) ) ? '' : 'hidden'; ?>
					><?php echo $first && ! empty( $first['duration'] ) ? esc_html( $first['duration'] ) : ''; ?></span>
				</div>
				<div class="cthulhu-audio-song-sub" data-audio-song-sub>
					<?php
					if ( $first ) {
						$album_txt  = ! empty( $first['album'] ) ? $first['album'] : '';
						$artist_txt = ! empty( $first['artist'] ) ? $first['artist'] : '';
						if ( '' !== $album_txt && '' !== $artist_txt ) {
							echo '<span class="cthulhu-audio-album-name">' . esc_html( $album_txt ) . '</span>';
							echo '<span class="cthulhu-audio-sep" aria-hidden="true"> · </span>';
							echo '<span class="cthulhu-audio-artist-name">' . esc_html( $artist_txt ) . '</span>';
						} elseif ( '' !== $album_txt ) {
							echo '<span class="cthulhu-audio-album-name">' . esc_html( $album_txt ) . '</span>';
						} elseif ( '' !== $artist_txt ) {
							echo '<span class="cthulhu-audio-artist-name">' . esc_html( $artist_txt ) . '</span>';
						}
					}
					?>
				</div>
			</div>

			<div class="cthulhu-audio-stage" data-audio-stage>
				<div class="cthulhu-audio-iframe-wrap" data-audio-iframe-wrap>
					<?php if ( $first && '' !== $first_url && ! $start_pill ) : ?>
						<iframe
							class="cthulhu-audio-iframe"
							data-audio-iframe
							src="<?php echo esc_url( $first_url ); ?>"
							title="<?php echo esc_attr( $first['title'] ); ?>"
							referrerpolicy="strict-origin-when-cross-origin"
							seamless
							allow="autoplay; encrypted-media"
						></iframe>
					<?php else : ?>
						<iframe
							class="cthulhu-audio-iframe"
							data-audio-iframe
							src="about:blank"
							data-audio-deferred="1"
							title="<?php echo esc_attr( $first ? $first['title'] : $bar_label ); ?>"
							referrerpolicy="strict-origin-when-cross-origin"
							seamless
							allow="autoplay; encrypted-media"
						></iframe>
					<?php endif; ?>
				</div>

				<div class="cthulhu-audio-stopped-bar" data-audio-stopped-bar hidden>
					<span class="cthulhu-audio-stopped-meta" data-audio-stopped-meta>
						<?php echo $first ? esc_html( $first['title'] ) : ''; ?>
					</span>
					<button
						type="button"
						class="cthulhu-audio-btn cthulhu-audio-btn-primary"
						data-audio-reload
					>
						<svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M4 2.5v11l9.5-5.5L4 2.5z"/></svg>
						<span><?php esc_html_e( 'Load player', 'cthulhu-audio-player' ); ?></span>
					</button>
				</div>
			</div>

			<div class="cthulhu-audio-meta-actions">
				<button
					type="button"
					class="cthulhu-audio-btn cthulhu-audio-btn-text"
					data-audio-drawer-toggle
					aria-expanded="false"
					aria-controls="cthulhu-audio-drawer"
				>
					<svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M2 4h12M2 8h12M2 12h8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>
					<span class="cthulhu-audio-playlist-label"><?php esc_html_e( 'Playlist', 'cthulhu-audio-player' ); ?></span>
					<span class="cthulhu-audio-count" data-audio-count><?php echo esc_html( (string) $badge_count ); ?></span>
				</button>

				<a
					class="cthulhu-audio-btn cthulhu-audio-btn-icon cthulhu-audio-bc-link"
					data-audio-ext-link
					href="<?php echo $first && ! empty( $first['source_url'] ) ? esc_url( $first['source_url'] ) : '#'; ?>"
					target="_blank"
					rel="noopener noreferrer"
					aria-label="<?php echo esc_attr__( 'Open on Bandcamp', 'cthulhu-audio-player' ); ?>"
					title="<?php echo esc_attr__( 'Open on Bandcamp', 'cthulhu-audio-player' ); ?>"
					<?php echo ( $first && ! empty( $first['source_url'] ) ) ? '' : 'hidden'; ?>
				>
					<svg width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M6.5 3.5H3.5v9h9v-3M9.5 2.5h4v4M13.5 2.5L7.5 8.5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</a>

				<button
					type="button"
					class="cthulhu-audio-btn cthulhu-audio-btn-icon cthulhu-audio-pos-btn"
					data-audio-position-toggle
					aria-pressed="<?php echo 'top' === $settings['bar_position'] ? 'true' : 'false'; ?>"
					aria-label="<?php echo 'top' === $settings['bar_position'] ? esc_attr__( 'Dock player at bottom', 'cthulhu-audio-player' ) : esc_attr__( 'Dock player at top', 'cthulhu-audio-player' ); ?>"
					title="<?php echo 'top' === $settings['bar_position'] ? esc_attr__( 'Dock player at bottom', 'cthulhu-audio-player' ) : esc_attr__( 'Dock player at top', 'cthulhu-audio-player' ); ?>"
				>
					<svg class="cthulhu-audio-pos-icon" width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M2.5 3h11M8 6v7M5 8.5L8 5.5l3 3" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</button>

				<button
					type="button"
					class="cthulhu-audio-btn cthulhu-audio-btn-icon cthulhu-audio-min-btn"
					data-audio-minimize
					aria-label="<?php echo esc_attr__( 'Minimize player (music keeps playing)', 'cthulhu-audio-player' ); ?>"
					title="<?php echo esc_attr__( 'Minimize player (music keeps playing)', 'cthulhu-audio-player' ); ?>"
				>
					<svg class="cthulhu-audio-min-icon" width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true"><path d="M3 6l5 5 5-5" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
				</button>
			</div>
		</div>

		<button
			type="button"
			class="cthulhu-audio-pill"
			data-audio-expand
			aria-label="<?php echo esc_attr__( 'Expand audio player', 'cthulhu-audio-player' ); ?>"
			<?php echo $start_pill ? '' : 'hidden'; ?>
		>
			<svg width="15" height="15" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 18V5l12-2v13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><circle cx="6" cy="18" r="3" stroke="currentColor" stroke-width="2"/><circle cx="18" cy="16" r="3" stroke="currentColor" stroke-width="2"/></svg>
			<span class="cthulhu-audio-pill-text" data-audio-pill-text><?php echo esc_html( $first ? $first['title'] : $bar_label ); ?></span>
		</button>

		<span class="screen-reader-text" role="status" aria-live="polite" data-audio-live></span>
	</aside>
	<?php
}
add_action( 'wp_footer', 'cthulhu_audio_render_persistent_bar', 5 );

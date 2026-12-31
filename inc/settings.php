<?php
/**
 * Admin settings page, Settings API sanitization, and authenticated REST Bandcamp resolver.
 *
 * @package CthulhuAudioPlayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return default plugin settings.
 *
 * @return array<string, mixed>
 */
function cthulhu_audio_get_default_settings() {
	return array(
		'enable_sticky_bar'  => true,
		'enable_pjax'        => true,
		'bar_position'       => 'bottom',
		'bar_player_style'   => 'standard',
		'desktop_initial'    => 'minimized',
		'mobile_initial'     => 'minimized',
		'embed_theme'        => 'auto',
		'custom_bgcol'       => '#151a23',
		'custom_linkcol'     => '#2dd4bf',
		'bar_label'          => __( 'Soundtrack', 'cthulhu-audio-player' ),
		'pjax_exclude_paths' => '',
		'playlist'           => array(),
	);
}

/**
 * Read merged plugin settings.
 *
 * @return array<string, mixed>
 */
function cthulhu_audio_get_settings() {
	$defaults = cthulhu_audio_get_default_settings();
	$saved    = get_option( 'cthulhu_audio_player_settings', array() );
	if ( ! is_array( $saved ) ) {
		return $defaults;
	}

	$merged = wp_parse_args( $saved, $defaults );
	if ( ! is_array( $merged['playlist'] ) ) {
		$merged['playlist'] = array();
	}

	return $merged;
}

/**
 * Parse newline-separated excluded URL paths into clean leading-slash path prefixes.
 *
 * @param string $raw Raw textarea value.
 * @return string[]
 */
function cthulhu_audio_parse_excluded_paths( $raw ) {
	$lines  = preg_split( '/\r\n|\r|\n/', (string) $raw );
	$result = array();
	if ( ! is_array( $lines ) ) {
		return $result;
	}
	foreach ( $lines as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		if ( 0 !== strpos( $line, '/' ) ) {
			$line = '/' . $line;
		}
		$clean = preg_replace( '/\s+/', '', $line );
		if ( '' !== $clean && '/' !== $clean ) {
			$result[] = $clean;
		}
	}
	return array_values( array_unique( $result ) );
}

/**
 * Idempotent sanitizer for plugin settings.
 *
 * @param mixed $input Raw option input.
 * @return array<string, mixed>
 */
function cthulhu_audio_sanitize_settings( $input ) {
	$defaults = cthulhu_audio_get_default_settings();
	if ( ! is_array( $input ) ) {
		return $defaults;
	}

	$bar_position = isset( $input['bar_position'] ) ? sanitize_key( (string) $input['bar_position'] ) : 'bottom';
	if ( ! in_array( $bar_position, array( 'bottom', 'top' ), true ) ) {
		$bar_position = 'bottom';
	}

	$bar_player_style = isset( $input['bar_player_style'] ) ? sanitize_key( (string) $input['bar_player_style'] ) : 'standard';
	if ( ! in_array( $bar_player_style, array( 'standard', 'slim' ), true ) ) {
		$bar_player_style = 'standard';
	}

	$desktop_initial = isset( $input['desktop_initial'] ) ? sanitize_key( (string) $input['desktop_initial'] ) : 'minimized';
	if ( ! in_array( $desktop_initial, array( 'expanded', 'minimized' ), true ) ) {
		$desktop_initial = 'minimized';
	}

	$mobile_initial = isset( $input['mobile_initial'] ) ? sanitize_key( (string) $input['mobile_initial'] ) : 'minimized';
	if ( ! in_array( $mobile_initial, array( 'expanded', 'minimized' ), true ) ) {
		$mobile_initial = 'minimized';
	}

	$embed_theme = isset( $input['embed_theme'] ) ? sanitize_key( (string) $input['embed_theme'] ) : 'auto';
	if ( ! in_array( $embed_theme, array( 'auto', 'dark', 'light', 'custom' ), true ) ) {
		$embed_theme = 'auto';
	}

	$custom_bgcol   = '#' . cthulhu_audio_sanitize_hex_no_hash( $input['custom_bgcol'] ?? '', '151a23' );
	$custom_linkcol = '#' . cthulhu_audio_sanitize_hex_no_hash( $input['custom_linkcol'] ?? '', '2dd4bf' );

	$bar_label = isset( $input['bar_label'] ) ? sanitize_text_field( (string) $input['bar_label'] ) : $defaults['bar_label'];
	if ( '' === $bar_label ) {
		$bar_label = $defaults['bar_label'];
	}

	$exclude_lines = cthulhu_audio_parse_excluded_paths( $input['pjax_exclude_paths'] ?? '' );

	$raw_playlist = array();
	if ( isset( $input['playlist_json'] ) && is_string( $input['playlist_json'] ) ) {
		// WordPress options.php already runs wp_unslash(); decode directly first to avoid corrupting escaped quotes/backslashes.
		$decoded = json_decode( $input['playlist_json'], true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			$decoded = json_decode( wp_unslash( $input['playlist_json'] ), true );
		}
		if ( is_array( $decoded ) ) {
			$raw_playlist = $decoded;
		}
	} elseif ( isset( $input['playlist'] ) && is_array( $input['playlist'] ) ) {
		$raw_playlist = $input['playlist'];
	}

	$playlist = array();
	foreach ( $raw_playlist as $entry ) {
		$clean_item = cthulhu_audio_sanitize_item( $entry );
		if ( null !== $clean_item ) {
			$playlist[] = $clean_item;
		}
		if ( count( $playlist ) >= 50 ) {
			break;
		}
	}

	return array(
		'enable_sticky_bar'  => ! empty( $input['enable_sticky_bar'] ),
		'enable_pjax'        => ! empty( $input['enable_pjax'] ),
		'bar_position'       => $bar_position,
		'bar_player_style'   => $bar_player_style,
		'desktop_initial'    => $desktop_initial,
		'mobile_initial'     => $mobile_initial,
		'embed_theme'        => $embed_theme,
		'custom_bgcol'       => $custom_bgcol,
		'custom_linkcol'     => $custom_linkcol,
		'bar_label'          => $bar_label,
		'pjax_exclude_paths' => implode( "\n", $exclude_lines ),
		'playlist'           => $playlist,
	);
}

/**
 * Register plugin option with the Settings API.
 */
function cthulhu_audio_register_settings() {
	register_setting(
		'cthulhu_audio_player_group',
		'cthulhu_audio_player_settings',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'cthulhu_audio_sanitize_settings',
			'default'           => cthulhu_audio_get_default_settings(),
		)
	);
}
add_action( 'admin_init', 'cthulhu_audio_register_settings' );

/**
 * Register the Settings submenu page.
 */
function cthulhu_audio_add_settings_page() {
	add_options_page(
		__( 'Cthulhu Audio Player', 'cthulhu-audio-player' ),
		__( 'Cthulhu Audio Player', 'cthulhu-audio-player' ),
		'manage_options',
		'cthulhu-audio-player',
		'cthulhu_audio_render_settings_page'
	);
}
add_action( 'admin_menu', 'cthulhu_audio_add_settings_page' );

/**
 * Enqueue admin scripts & styles only on the plugin settings page.
 *
 * @param string $hook_suffix Current admin screen hook.
 */
function cthulhu_audio_enqueue_admin_assets( $hook_suffix ) {
	if ( 'settings_page_cthulhu-audio-player' !== $hook_suffix ) {
		return;
	}

	wp_enqueue_style(
		'cthulhu-audio-admin',
		CTHULHU_AUDIO_URL . 'assets/css/admin-settings.css',
		array(),
		CTHULHU_AUDIO_VERSION
	);

	wp_enqueue_script(
		'cthulhu-audio-admin',
		CTHULHU_AUDIO_URL . 'assets/js/admin-settings.js',
		array(),
		CTHULHU_AUDIO_VERSION,
		true
	);

	$settings       = cthulhu_audio_get_settings();
	$clean_playlist = array();
	foreach ( $settings['playlist'] as $item ) {
		$sanitized = cthulhu_audio_sanitize_item( $item );
		if ( null !== $sanitized ) {
			$clean_playlist[] = $sanitized;
		}
	}
	wp_localize_script(
		'cthulhu-audio-admin',
		'cthulhuAudioAdmin',
		array(
			'restUrl'  => esc_url_raw( rest_url( 'cthulhu-audio/v1/resolve-bandcamp' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'playlist' => $clean_playlist,
			'i18n'     => array(
				'fetching'      => __( 'Resolving Bandcamp release…', 'cthulhu-audio-player' ),
				'added'         => __( 'Added to playlist. Remember to click Save Changes.', 'cthulhu-audio-player' ),
				'invalidInput'  => __( 'Paste a Bandcamp /album/ or /track/ URL, or a Bandcamp Embed iframe code.', 'cthulhu-audio-player' ),
				'emptyPlaylist' => __( 'No Bandcamp albums or tracks yet. Paste a Bandcamp URL or embed code above to add your first release.', 'cthulhu-audio-player' ),
				'moveUp'        => __( 'Move up', 'cthulhu-audio-player' ),
				'moveDown'      => __( 'Move down', 'cthulhu-audio-player' ),
				'remove'        => __( 'Remove', 'cthulhu-audio-player' ),
				'albumBadge'    => __( 'Album', 'cthulhu-audio-player' ),
				'trackBadge'    => __( 'Track', 'cthulhu-audio-player' ),
				'titleLabel'    => __( 'Song Title', 'cthulhu-audio-player' ),
				'albumLabel'    => __( 'Album', 'cthulhu-audio-player' ),
				'artistLabel'   => __( 'Artist', 'cthulhu-audio-player' ),
				'openBandcamp'  => __( 'Open on Bandcamp', 'cthulhu-audio-player' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'cthulhu_audio_enqueue_admin_assets' );

/**
 * Register REST endpoint for resolving Bandcamp album/track URLs into embed IDs.
 */
function cthulhu_audio_register_rest_routes() {
	register_rest_route(
		'cthulhu-audio/v1',
		'/resolve-bandcamp',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => function () {
				return current_user_can( 'edit_posts' );
			},
			'args'                => array(
				'input' => array(
					'required'          => true,
					'type'              => 'string',
					'sanitize_callback' => 'trim',
				),
			),
			'callback'            => 'cthulhu_audio_rest_resolve_bandcamp',
		)
	);
}
add_action( 'rest_api_init', 'cthulhu_audio_register_rest_routes' );

/**
 * Atomically check and increment a per-user fixed-window rate-limit counter for Bandcamp lookups (F4).
 * Uses atomic wp_cache_add/wp_cache_incr on external object caches, or a MySQL advisory lock
 * (GET_LOCK / RELEASE_LOCK) on database-backed WordPress installs.
 *
 * @param int $user_id WordPress user ID.
 * @param int $limit   Maximum requests allowed per window.
 * @param int $window  Window size in seconds.
 * @return true|WP_Error True if admitted, WP_Error(429) if rate-limited or lock contention occurs.
 */
function cthulhu_audio_acquire_resolve_slot( $user_id, $limit = 20, $window = 60 ) {
	$user_id = (int) $user_id;
	if ( $user_id <= 0 ) {
		return true;
	}

	$limit  = max( 1, (int) $limit );
	$window = max( 1, (int) $window );
	$bucket = (int) floor( time() / $window );

	if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() && function_exists( 'wp_cache_add' ) && function_exists( 'wp_cache_incr' ) ) {
		$cache_key = 'rl_' . $user_id . '_' . $bucket;
		wp_cache_add( $cache_key, 0, 'cthulhu_audio', $window + 5 );
		$new_count = wp_cache_incr( $cache_key, 1, 'cthulhu_audio' );
		if ( false === $new_count || (int) $new_count > $limit ) {
			return new WP_Error(
				'cthulhu_audio_rate_limited',
				__( 'Too many Bandcamp lookup requests. Please wait a minute and try again.', 'cthulhu-audio-player' ),
				array( 'status' => 429 )
			);
		}
		return true;
	}

	global $wpdb;
	$rate_key = 'cthulhu_audio_rl_' . $user_id . '_' . $bucket;
	if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'get_var' ) && method_exists( $wpdb, 'prepare' ) ) {
		$lock_name = 'cthulhu_audio_rl_' . $user_id;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$locked = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 2 ) );
		if ( 1 !== $locked ) {
			return new WP_Error(
				'cthulhu_audio_rate_limited',
				__( 'Too many concurrent Bandcamp lookup requests. Please try again in a moment.', 'cthulhu-audio-player' ),
				array( 'status' => 429 )
			);
		}
		try {
			$count = (int) get_transient( $rate_key );
			if ( $count >= $limit ) {
				return new WP_Error(
					'cthulhu_audio_rate_limited',
					__( 'Too many Bandcamp lookup requests. Please wait a minute and try again.', 'cthulhu-audio-player' ),
					array( 'status' => 429 )
				);
			}
			set_transient( $rate_key, $count + 1, $window + 5 );
			return true;
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}
	}

	$count = (int) get_transient( $rate_key );
	if ( $count >= $limit ) {
		return new WP_Error(
			'cthulhu_audio_rate_limited',
			__( 'Too many Bandcamp lookup requests. Please wait a minute and try again.', 'cthulhu-audio-player' ),
			array( 'status' => 429 )
		);
	}
	set_transient( $rate_key, $count + 1, $window + 5 );
	return true;
}

/**
 * REST callback: parse pasted Bandcamp embed HTML or fetch & resolve a Bandcamp URL.
 *
 * @param WP_REST_Request $request REST request.
 * @return WP_REST_Response|WP_Error
 */
function cthulhu_audio_rest_resolve_bandcamp( WP_REST_Request $request ) {
	$raw = trim( (string) $request->get_param( 'input' ) );
	if ( '' === $raw ) {
		return new WP_Error(
			'cthulhu_audio_empty_input',
			__( 'Please enter a Bandcamp URL or embed code.', 'cthulhu-audio-player' ),
			array( 'status' => 400 )
		);
	}

	if ( strlen( $raw ) > 4096 ) {
		return new WP_Error(
			'cthulhu_audio_input_too_long',
			__( 'Input is too long. Please paste a Bandcamp URL or embed snippet under 4096 characters.', 'cthulhu-audio-player' ),
			array( 'status' => 400 )
		);
	}

	$slot = cthulhu_audio_acquire_resolve_slot( get_current_user_id(), 20, MINUTE_IN_SECONDS );
	if ( is_wp_error( $slot ) ) {
		return $slot;
	}

	// First try parsing as embed HTML or direct EmbeddedPlayer URL (no external HTTP needed).
	$parsed = cthulhu_audio_parse_bandcamp_embed( $raw );
	if ( null !== $parsed ) {
		return rest_ensure_response( $parsed );
	}

	// Otherwise resolve as a Bandcamp release page URL.
	$resolved = cthulhu_audio_resolve_bandcamp_url( $raw );
	if ( is_wp_error( $resolved ) ) {
		return $resolved;
	}

	return rest_ensure_response( $resolved );
}

/**
 * Render the Settings → Cthulhu Audio Player screen.
 */
function cthulhu_audio_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings = cthulhu_audio_get_settings();
	?>
	<div class="wrap cthulhu-audio-admin-wrap">
		<h1><?php esc_html_e( 'Cthulhu Audio Player', 'cthulhu-audio-player' ); ?></h1>
		<p class="description">
			<?php esc_html_e( 'Configure your site-wide persistent Bandcamp soundtrack bar and client-side navigation so visitors can listen to complete Bandcamp songs continuously while browsing.', 'cthulhu-audio-player' ); ?>
		</p>

		<form method="post" action="options.php" id="cthulhu-audio-settings-form">
			<?php settings_fields( 'cthulhu_audio_player_group' ); ?>

			<div class="cthulhu-audio-admin-card">
				<h2><?php esc_html_e( 'Bandcamp Playlist', 'cthulhu-audio-player' ); ?></h2>
				<p class="description">
					<?php esc_html_e( 'Paste a Bandcamp album or track URL (for example, https://artist.bandcamp.com/album/...) or paste Bandcamp\'s Share / Embed iframe HTML. Bandcamp albums automatically play through every track on the album.', 'cthulhu-audio-player' ); ?>
				</p>

				<div class="cthulhu-audio-add-box">
					<label for="cthulhu-audio-bandcamp-input" class="screen-reader-text">
						<?php esc_html_e( 'Bandcamp URL or Embed Code', 'cthulhu-audio-player' ); ?>
					</label>
					<textarea
						id="cthulhu-audio-bandcamp-input"
						rows="2"
						class="large-text code"
						placeholder="<?php echo esc_attr__( 'https://artist.bandcamp.com/album/your-album  OR  <iframe src="https://bandcamp.com/EmbeddedPlayer/...">', 'cthulhu-audio-player' ); ?>"
					></textarea>
					<div class="cthulhu-audio-add-actions">
						<button type="button" class="button button-secondary" id="cthulhu-audio-resolve-btn">
							<?php esc_html_e( 'Add Bandcamp Release', 'cthulhu-audio-player' ); ?>
						</button>
						<span class="cthulhu-audio-status" id="cthulhu-audio-resolve-status" role="status" aria-live="polite"></span>
					</div>
				</div>

				<input
					type="hidden"
					id="cthulhu-audio-playlist-json"
					name="cthulhu_audio_player_settings[playlist_json]"
					value="<?php echo esc_attr( (string) wp_json_encode( $settings['playlist'] ) ); ?>"
				/>

				<div id="cthulhu-audio-playlist-list" class="cthulhu-audio-playlist-list" aria-live="polite"></div>
			</div>

			<div class="cthulhu-audio-admin-card">
				<h2><?php esc_html_e( 'Persistent Player & Navigation', 'cthulhu-audio-player' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Sticky Player Bar', 'cthulhu-audio-player' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="cthulhu_audio_player_settings[enable_sticky_bar]" value="1" <?php checked( ! empty( $settings['enable_sticky_bar'] ) ); ?> />
								<?php esc_html_e( 'Display the persistent Bandcamp player bar across the site', 'cthulhu-audio-player' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Continuous Playback Navigation', 'cthulhu-audio-player' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="cthulhu_audio_player_settings[enable_pjax]" value="1" <?php checked( ! empty( $settings['enable_pjax'] ) ); ?> />
								<?php esc_html_e( 'Enable client-side navigation (PJAX) so music never stops when clicking internal links', 'cthulhu-audio-player' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Automatically falls back to full page loads for WP Admin, external links, downloads, and pages with Gravity Forms.', 'cthulhu-audio-player' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cthulhu-audio-bar-label"><?php esc_html_e( 'Player Label', 'cthulhu-audio-player' ); ?></label></th>
						<td>
							<input type="text" id="cthulhu-audio-bar-label" class="regular-text" name="cthulhu_audio_player_settings[bar_label]" value="<?php echo esc_attr( (string) $settings['bar_label'] ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cthulhu-audio-bar-position"><?php esc_html_e( 'Dock Position', 'cthulhu-audio-player' ); ?></label></th>
						<td>
							<select id="cthulhu-audio-bar-position" name="cthulhu_audio_player_settings[bar_position]">
								<option value="bottom" <?php selected( $settings['bar_position'], 'bottom' ); ?>><?php esc_html_e( 'Bottom of screen (Recommended)', 'cthulhu-audio-player' ); ?></option>
								<option value="top" <?php selected( $settings['bar_position'], 'top' ); ?>><?php esc_html_e( 'Top of screen', 'cthulhu-audio-player' ); ?></option>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cthulhu-audio-bar-style"><?php esc_html_e( 'Sticky Bar Player Style', 'cthulhu-audio-player' ); ?></label></th>
						<td>
							<select id="cthulhu-audio-bar-style" name="cthulhu_audio_player_settings[bar_player_style]">
								<option value="standard" <?php selected( $settings['bar_player_style'], 'standard' ); ?>><?php esc_html_e( 'Standard Album Player (120px) — Built-in auto-play Next/Prev & cover art (Recommended)', 'cthulhu-audio-player' ); ?></option>
								<option value="slim" <?php selected( $settings['bar_player_style'], 'slim' ); ?>><?php esc_html_e( 'Compact Slim Bar (42px) — Minimal height', 'cthulhu-audio-player' ); ?></option>
							</select>
							<p class="description">
								<?php esc_html_e( 'The 120px Standard Album Player displays Bandcamp\'s own |<< / >>| buttons so clicking Next immediately auto-plays the next song and albums auto-advance through every track.', 'cthulhu-audio-player' ); ?>
							</p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Initial State on First Visit', 'cthulhu-audio-player' ); ?></th>
						<td>
							<fieldset>
								<label for="cthulhu-audio-desktop-initial"><?php esc_html_e( 'Desktop:', 'cthulhu-audio-player' ); ?></label>
								<select id="cthulhu-audio-desktop-initial" name="cthulhu_audio_player_settings[desktop_initial]">
									<option value="minimized" <?php selected( $settings['desktop_initial'], 'minimized' ); ?>><?php esc_html_e( 'Collapsed floating pill (Recommended)', 'cthulhu-audio-player' ); ?></option>
									<option value="expanded" <?php selected( $settings['desktop_initial'], 'expanded' ); ?>><?php esc_html_e( 'Expanded sticky bar', 'cthulhu-audio-player' ); ?></option>
								</select>
								&nbsp;&nbsp;
								<label for="cthulhu-audio-mobile-initial"><?php esc_html_e( 'Mobile:', 'cthulhu-audio-player' ); ?></label>
								<select id="cthulhu-audio-mobile-initial" name="cthulhu_audio_player_settings[mobile_initial]">
									<option value="minimized" <?php selected( $settings['mobile_initial'], 'minimized' ); ?>><?php esc_html_e( 'Collapsed floating pill', 'cthulhu-audio-player' ); ?></option>
									<option value="expanded" <?php selected( $settings['mobile_initial'], 'expanded' ); ?>><?php esc_html_e( 'Expanded sticky bar', 'cthulhu-audio-player' ); ?></option>
								</select>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cthulhu-audio-embed-theme"><?php esc_html_e( 'Bandcamp Embed Colors', 'cthulhu-audio-player' ); ?></label></th>
						<td>
							<select id="cthulhu-audio-embed-theme" name="cthulhu_audio_player_settings[embed_theme]">
								<option value="auto" <?php selected( $settings['embed_theme'], 'auto' ); ?>><?php esc_html_e( 'Auto (Match active Cthulhu theme preset)', 'cthulhu-audio-player' ); ?></option>
								<option value="dark" <?php selected( $settings['embed_theme'], 'dark' ); ?>><?php esc_html_e( 'Dark Obsidian & Teal', 'cthulhu-audio-player' ); ?></option>
								<option value="light" <?php selected( $settings['embed_theme'], 'light' ); ?>><?php esc_html_e( 'Light Parchment & Crimson', 'cthulhu-audio-player' ); ?></option>
								<option value="custom" <?php selected( $settings['embed_theme'], 'custom' ); ?>><?php esc_html_e( 'Custom hex colors', 'cthulhu-audio-player' ); ?></option>
							</select>
							<div id="cthulhu-audio-custom-colors" class="cthulhu-audio-custom-colors" <?php echo 'custom' === $settings['embed_theme'] ? '' : 'hidden'; ?>>
								<label>
									<?php esc_html_e( 'Background:', 'cthulhu-audio-player' ); ?>
									<input type="color" name="cthulhu_audio_player_settings[custom_bgcol]" value="<?php echo esc_attr( (string) $settings['custom_bgcol'] ); ?>" />
								</label>
								<label>
									<?php esc_html_e( 'Accent / Links:', 'cthulhu-audio-player' ); ?>
									<input type="color" name="cthulhu_audio_player_settings[custom_linkcol]" value="<?php echo esc_attr( (string) $settings['custom_linkcol'] ); ?>" />
								</label>
							</div>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cthulhu-audio-exclude-paths"><?php esc_html_e( 'Excluded URL Paths', 'cthulhu-audio-player' ); ?></label></th>
						<td>
							<textarea id="cthulhu-audio-exclude-paths" name="cthulhu_audio_player_settings[pjax_exclude_paths]" rows="3" class="large-text code" placeholder="/contact/&#10;/shop/"><?php echo esc_textarea( (string) $settings['pjax_exclude_paths'] ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'Optional. One URL path prefix per line that should always trigger a normal full page load instead of client-side navigation. Note: these path prefixes are exposed in frontend JavaScript configuration, so do not list private or secret URLs here.', 'cthulhu-audio-player' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>

			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

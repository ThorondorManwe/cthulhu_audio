<?php
/**
 * Bandcamp embed parsing, URL & full-album tracklist resolution, color preset mapping, and strict URL builders.
 *
 * @package CthulhuAudioPlayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read the active Cthulhu theme style preset without coupling directly to the theme.
 *
 * @return string One of 'eldritch', 'pulp', 'astral'.
 */
function cthulhu_audio_get_active_preset() {
	if ( function_exists( 'cthulhu_get_theme_settings' ) ) {
		$theme_settings = cthulhu_get_theme_settings();
		if ( is_array( $theme_settings ) && ! empty( $theme_settings['preset'] ) && is_string( $theme_settings['preset'] ) ) {
			$preset = sanitize_key( $theme_settings['preset'] );
			if ( in_array( $preset, array( 'eldritch', 'pulp', 'astral' ), true ) ) {
				return $preset;
			}
		}
	}

	$saved = get_option( 'cthulhu_theme_settings', array() );
	if ( is_array( $saved ) && ! empty( $saved['preset'] ) && is_string( $saved['preset'] ) ) {
		$preset = sanitize_key( $saved['preset'] );
		if ( in_array( $preset, array( 'eldritch', 'pulp', 'astral' ), true ) ) {
			return $preset;
		}
	}

	return 'eldritch';
}

/**
 * Sanitize a 6-character hex color (without leading '#') for Bandcamp embed parameters.
 *
 * @param string $hex      Raw color value.
 * @param string $fallback 6-char hex fallback without '#'.
 * @return string
 */
function cthulhu_audio_sanitize_hex_no_hash( $hex, $fallback = '333333' ) {
	$clean = strtolower( ltrim( trim( (string) $hex ), '#' ) );
	if ( preg_match( '/^[0-9a-f]{6}$/', $clean ) ) {
		return $clean;
	}
	if ( preg_match( '/^[0-9a-f]{3}$/', $clean ) ) {
		return $clean[0] . $clean[0] . $clean[1] . $clean[1] . $clean[2] . $clean[2];
	}
	return $fallback;
}

/**
 * Map any hex background color to Bandcamp's officially supported embed bgcol ('333333' dark or 'ffffff' light)
 * so text contrast inside Bandcamp's iframe stays sharp and predictable.
 *
 * @param string $hex 6-character hex color without '#'.
 * @return string '333333' or 'ffffff'.
 */
function cthulhu_audio_normalize_bandcamp_bgcol( $hex ) {
	$clean = cthulhu_audio_sanitize_hex_no_hash( $hex, '333333' );
	$r     = hexdec( substr( $clean, 0, 2 ) );
	$g     = hexdec( substr( $clean, 2, 2 ) );
	$b     = hexdec( substr( $clean, 4, 2 ) );
	$luma  = ( 0.299 * $r ) + ( 0.587 * $g ) + ( 0.114 * $b );
	return $luma >= 150 ? 'ffffff' : '333333';
}

/**
 * Resolve Bandcamp embed bgcol & linkcol hex colors for the configured color mode and active preset.
 *
 * @param array<string, mixed> $settings Plugin settings.
 * @return array{bgcol: string, linkcol: string}
 */
function cthulhu_audio_resolve_embed_colors( $settings = array() ) {
	$mode = isset( $settings['embed_theme'] ) && is_string( $settings['embed_theme'] )
		? sanitize_key( $settings['embed_theme'] )
		: 'auto';

	if ( 'custom' === $mode ) {
		return array(
			'bgcol'   => cthulhu_audio_normalize_bandcamp_bgcol( $settings['custom_bgcol'] ?? '333333' ),
			'linkcol' => cthulhu_audio_sanitize_hex_no_hash( $settings['custom_linkcol'] ?? '', '2dd4bf' ),
		);
	}

	if ( 'dark' === $mode ) {
		return array(
			'bgcol'   => '333333',
			'linkcol' => '2dd4bf',
		);
	}

	if ( 'light' === $mode ) {
		return array(
			'bgcol'   => 'ffffff',
			'linkcol' => '8f1d2c',
		);
	}

	$preset = cthulhu_audio_get_active_preset();
	switch ( $preset ) {
		case 'pulp':
			return array(
				'bgcol'   => 'ffffff',
				'linkcol' => '8f1d2c',
			);
		case 'astral':
			return array(
				'bgcol'   => 'ffffff',
				'linkcol' => '4f2d9e',
			);
		case 'eldritch':
		default:
			return array(
				'bgcol'   => '333333',
				'linkcol' => '2dd4bf',
			);
	}
}

/**
 * Format duration seconds (or ISO-8601 duration like P00H06M11S) into mm:ss.
 *
 * @param mixed $raw Duration in seconds, mm:ss string, or ISO-8601 duration.
 * @return string
 */
function cthulhu_audio_format_duration( $raw ) {
	if ( is_numeric( $raw ) ) {
		$total = (int) round( (float) $raw );
		if ( $total <= 0 ) {
			return '';
		}
		$mins = (int) floor( $total / 60 );
		$secs = $total % 60;
		return sprintf( '%02d:%02d', $mins, $secs );
	}

	$str = trim( (string) $raw );
	if ( preg_match( '/^\d{1,2}:\d{2}$/', $str ) ) {
		return $str;
	}
	if ( preg_match( '/^P(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?$/i', $str, $m ) ) {
		$hours = isset( $m[1] ) && '' !== $m[1] ? (int) $m[1] : 0;
		$mins  = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
		$secs  = isset( $m[3] ) && '' !== $m[3] ? (int) $m[3] : 0;
		$mins += $hours * 60;
		if ( $mins > 0 || $secs > 0 ) {
			return sprintf( '%02d:%02d', $mins, $secs );
		}
	}

	return '';
}

/**
 * Determine whether a hostname is an allowed Bandcamp host (bandcamp.com or *.bandcamp.com,
 * plus any custom domains explicitly opted in via the cthulhu_audio_allowed_bandcamp_hosts filter).
 *
 * @param string $host Candidate hostname.
 * @return bool
 */
function cthulhu_audio_is_allowed_bandcamp_host( $host ) {
	$normalized = strtolower( rtrim( trim( (string) $host ), '.' ) );
	if ( '' === $normalized || strlen( $normalized ) > 253 ) {
		return false;
	}

	if ( 'bandcamp.com' === $normalized ) {
		return true;
	}

	if ( preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+bandcamp\.com$/', $normalized ) ) {
		return true;
	}

	$extra_hosts = function_exists( 'apply_filters' )
		? (array) apply_filters( 'cthulhu_audio_allowed_bandcamp_hosts', array(), $normalized )
		: array();

	foreach ( $extra_hosts as $allowed ) {
		$clean_allowed = strtolower( rtrim( trim( (string) $allowed ), '.' ) );
		if ( '' !== $clean_allowed && $clean_allowed === $normalized ) {
			return true;
		}
	}

	return false;
}

/**
 * Validate a Bandcamp source URL (must be https:// on port 443 with no credentials and an allowlisted Bandcamp host).
 *
 * @param string $url Raw URL.
 * @return string Sanitized URL or empty string if invalid.
 */
function cthulhu_audio_sanitize_source_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	$clean = esc_url_raw( $url, array( 'https' ) );
	if ( '' === $clean ) {
		return '';
	}
	$parts = wp_parse_url( $clean );
	if ( empty( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) || empty( $parts['host'] ) ) {
		return '';
	}
	if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return '';
	}
	if ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) {
		return '';
	}
	if ( ! cthulhu_audio_is_allowed_bandcamp_host( $parts['host'] ) ) {
		return '';
	}
	return $clean;
}

/**
 * Truncate sanitized display text to a safe maximum character length.
 *
 * @param string $text    Sanitized text.
 * @param int    $max_len Maximum character length.
 * @return string
 */
function cthulhu_audio_limit_text( $text, $max_len = 200 ) {
	$text = (string) $text;
	if ( $max_len <= 0 || '' === $text ) {
		return '';
	}
	if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
		return mb_strlen( $text, 'UTF-8' ) > $max_len ? mb_substr( $text, 0, $max_len, 'UTF-8' ) : $text;
	}
	return strlen( $text ) > $max_len ? substr( $text, 0, $max_len ) : $text;
}

/**
 * Sanitize an array of nested track metadata entries belonging to a Bandcamp album.
 *
 * @param mixed $raw_tracks Raw tracks array.
 * @return array<int, array<string, string|int>>
 */
function cthulhu_audio_sanitize_tracks( $raw_tracks ) {
	if ( ! is_array( $raw_tracks ) ) {
		return array();
	}
	$tracks = array();
	$idx    = 1;
	foreach ( $raw_tracks as $entry ) {
		if ( ! is_array( $entry ) ) {
			continue;
		}
		$title = isset( $entry['title'] ) ? cthulhu_audio_limit_text( sanitize_text_field( (string) $entry['title'] ), 200 ) : '';
		if ( '' === $title ) {
			continue;
		}
		$tid        = isset( $entry['track_id'] ) ? preg_replace( '/[^0-9]/', '', (string) $entry['track_id'] ) : '';
		$track_num  = isset( $entry['track_num'] ) && is_numeric( $entry['track_num'] ) ? max( 1, (int) $entry['track_num'] ) : $idx;
		$duration   = isset( $entry['duration'] ) ? cthulhu_audio_format_duration( $entry['duration'] ) : '';
		$source_url = isset( $entry['source_url'] ) ? cthulhu_audio_sanitize_source_url( (string) $entry['source_url'] ) : '';
		$tracks[]   = array(
			'track_num'  => $track_num,
			'track_id'   => strlen( $tid ) <= 20 ? $tid : '',
			'title'      => $title,
			'duration'   => $duration,
			'source_url' => $source_url,
		);
		$idx++;
		if ( count( $tracks ) >= 50 ) {
			break;
		}
	}
	return $tracks;
}

/**
 * Sanitize a single normalized Bandcamp playlist item.
 *
 * @param array<string, mixed> $item Raw item array.
 * @return array<string, mixed>|null Normalized item or null if invalid.
 */
function cthulhu_audio_sanitize_item( $item ) {
	if ( ! is_array( $item ) ) {
		return null;
	}

	$type = isset( $item['type'] ) ? sanitize_key( (string) $item['type'] ) : '';
	if ( ! in_array( $type, array( 'album', 'track' ), true ) ) {
		return null;
	}

	$id = isset( $item['id'] ) ? preg_replace( '/[^0-9]/', '', (string) $item['id'] ) : '';
	if ( '' === $id || strlen( $id ) > 20 ) {
		return null;
	}

	$track_id = '';
	if ( isset( $item['track_id'] ) ) {
		$track_id = preg_replace( '/[^0-9]/', '', (string) $item['track_id'] );
	} elseif ( isset( $item['trackId'] ) ) {
		$track_id = preg_replace( '/[^0-9]/', '', (string) $item['trackId'] );
	}
	if ( strlen( $track_id ) > 20 ) {
		$track_id = '';
	}

	$title = isset( $item['title'] ) ? cthulhu_audio_limit_text( sanitize_text_field( (string) $item['title'] ), 200 ) : '';
	if ( '' === $title ) {
		$title = 'album' === $type
			? sprintf( /* translators: %s: Bandcamp numeric album ID */ __( 'Bandcamp Album #%s', 'cthulhu-audio-player' ), $id )
			: sprintf( /* translators: %s: Bandcamp numeric track ID */ __( 'Bandcamp Track #%s', 'cthulhu-audio-player' ), $id );
	}

	$album      = isset( $item['album'] ) ? cthulhu_audio_limit_text( sanitize_text_field( (string) $item['album'] ), 200 ) : '';
	$artist     = isset( $item['artist'] ) ? cthulhu_audio_limit_text( sanitize_text_field( (string) $item['artist'] ), 200 ) : '';
	$duration   = isset( $item['duration'] ) ? cthulhu_audio_format_duration( $item['duration'] ) : '';
	$source_raw = isset( $item['source_url'] ) ? (string) $item['source_url'] : ( isset( $item['sourceUrl'] ) ? (string) $item['sourceUrl'] : '' );
	$source_url = cthulhu_audio_sanitize_source_url( $source_raw );
	$tracks     = 'album' === $type ? cthulhu_audio_sanitize_tracks( $item['tracks'] ?? array() ) : array();

	return array(
		'type'       => $type,
		'id'         => $id,
		'track_id'   => $track_id,
		'title'      => $title,
		'album'      => $album,
		'artist'     => $artist,
		'duration'   => $duration,
		'source_url' => $source_url,
		'tracks'     => $tracks,
	);
}

/**
 * Parse a Bandcamp embed iframe snippet or EmbeddedPlayer URL into a normalized item.
 *
 * @param string $raw Raw iframe HTML or Bandcamp EmbeddedPlayer URL.
 * @return array<string, string>|null Normalized item or null if not recognized.
 */
function cthulhu_audio_parse_bandcamp_embed( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return null;
	}

	$embed_url = '';
	if ( preg_match( '/src=["\'](https:\/\/bandcamp\.com\/EmbeddedPlayer\/[^"\']+)["\']/i', $raw, $m ) ) {
		$embed_url = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
	} elseif ( preg_match( '/(https:\/\/bandcamp\.com\/EmbeddedPlayer\/[^\s"\'<>]+)/i', $raw, $m ) ) {
		$embed_url = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
	}

	if ( '' === $embed_url ) {
		return null;
	}

	$album_id = '';
	$track_id = '';

	if ( preg_match( '/\/album=(\d+)/i', $embed_url, $m ) ) {
		$album_id = $m[1];
	}
	if ( preg_match( '/\/track=(\d+)/i', $embed_url, $m ) ) {
		$track_id = $m[1];
	}

	if ( '' !== $album_id ) {
		$type = 'album';
		$id   = $album_id;
	} elseif ( '' !== $track_id ) {
		$type     = 'track';
		$id       = $track_id;
		$track_id = '';
	} else {
		return null;
	}

	$source_url = '';
	$title      = '';
	$artist     = '';

	if ( preg_match( '/<a[^>]+href=["\'](https:\/\/[^"\']+)["\'][^>]*>(.*?)<\/a>/is', $raw, $a_match ) ) {
		$source_url = cthulhu_audio_sanitize_source_url( html_entity_decode( $a_match[1], ENT_QUOTES, 'UTF-8' ) );
		$link_text  = trim( wp_strip_all_tags( html_entity_decode( $a_match[2], ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' !== $link_text ) {
			$split  = cthulhu_audio_split_title_artist( $link_text );
			$title  = $split['title'];
			$artist = $split['artist'];
		}
	}

	return cthulhu_audio_sanitize_item(
		array(
			'type'       => $type,
			'id'         => $id,
			'track_id'   => $track_id,
			'title'      => $title,
			'album'      => ( 'album' === $type && '' === $track_id ) ? $title : '',
			'artist'     => $artist,
			'duration'   => '',
			'source_url' => $source_url,
		)
	);
}

/**
 * Split a Bandcamp "Title by Artist" or "Title, by Artist" string into title and artist.
 *
 * @param string $raw Raw Bandcamp title string.
 * @return array{title: string, artist: string}
 */
function cthulhu_audio_split_title_artist( $raw ) {
	$clean = trim( preg_replace( '/\s+/', ' ', (string) $raw ) );
	if ( preg_match( '/^(.+?)(?:,\s+|\s+)by\s+(.+)$/i', $clean, $m ) ) {
		return array(
			'title'  => trim( $m[1] ),
			'artist' => trim( $m[2] ),
		);
	}
	return array(
		'title'  => $clean,
		'artist' => '',
	);
}

/**
 * Build an absolute Bandcamp URL from a relative track link and base release URL.
 *
 * @param string $relative_link Relative path like "/track/el-gato-negro".
 * @param string $base_url      Base album URL.
 * @return string
 */
function cthulhu_audio_resolve_relative_url( $relative_link, $base_url ) {
	$link = trim( (string) $relative_link );
	if ( '' === $link ) {
		return cthulhu_audio_sanitize_source_url( $base_url );
	}
	if ( 0 === stripos( $link, 'https://' ) ) {
		return cthulhu_audio_sanitize_source_url( $link );
	}
	$parts = wp_parse_url( $base_url );
	if ( empty( $parts['host'] ) ) {
		return '';
	}
	if ( 0 !== strpos( $link, '/' ) ) {
		$link = '/' . $link;
	}
	return cthulhu_audio_sanitize_source_url( 'https://' . $parts['host'] . $link );
}

/**
 * Extract all playable song items from a Bandcamp album or track page's HTML.
 * For album pages with trackinfo/JSON-LD, returns one item per song (preserving song title, album name, artist, duration, and album+track IDs).
 *
 * @param string $html       HTML body from a Bandcamp release page.
 * @param string $source_url Original page URL.
 * @return array<int, array<string, string>> List of normalized items (empty if not found).
 */
function cthulhu_audio_extract_tracks_from_html( $html, $source_url = '' ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return array();
	}

	$base = cthulhu_audio_extract_metadata_from_html( $html, $source_url );
	$canonical = ( is_array( $base ) && '' !== $base['source_url'] ) ? $base['source_url'] : $source_url;

	// 1. Primary: Bandcamp's structured data-tralbum attribute (contains full album tracklist + track IDs + durations).
	if ( preg_match( '/data-tralbum=(["\'])(.*?)\1/is', $html, $m ) ) {
		$tralbum = json_decode( html_entity_decode( $m[2], ENT_QUOTES, 'UTF-8' ), true );
		if ( is_array( $tralbum ) && ! empty( $tralbum['trackinfo'] ) && is_array( $tralbum['trackinfo'] ) ) {
			$item_type  = isset( $tralbum['item_type'] ) ? strtolower( (string) $tralbum['item_type'] ) : ( $base['type'] ?? 'album' );
			$album_id   = preg_replace( '/[^0-9]/', '', (string) ( $tralbum['id'] ?? ( $base['id'] ?? '' ) ) );
			$album_name = isset( $tralbum['current']['title'] ) ? sanitize_text_field( (string) $tralbum['current']['title'] ) : ( $base['title'] ?? '' );
			$artist     = isset( $tralbum['artist'] ) ? sanitize_text_field( (string) $tralbum['artist'] ) : ( $base['artist'] ?? '' );

			if ( 'album' === $item_type && '' !== $album_id ) {
				$tracks = array();
				foreach ( $tralbum['trackinfo'] as $t ) {
					if ( ! is_array( $t ) ) {
						continue;
					}
					$tid = preg_replace( '/[^0-9]/', '', (string) ( $t['track_id'] ?? ( $t['id'] ?? '' ) ) );
					if ( '' === $tid ) {
						continue;
					}
					$song_title = isset( $t['title'] ) ? sanitize_text_field( (string) $t['title'] ) : '';
					$track_url  = cthulhu_audio_resolve_relative_url( $t['title_link'] ?? '', $canonical );
					$item       = cthulhu_audio_sanitize_item(
						array(
							'type'       => 'album',
							'id'         => $album_id,
							'track_id'   => $tid,
							'title'      => $song_title,
							'album'      => $album_name,
							'artist'     => $artist,
							'duration'   => $t['duration'] ?? '',
							'source_url' => '' !== $track_url ? $track_url : $canonical,
						)
					);
					if ( null !== $item ) {
						$tracks[] = $item;
					}
				}
				if ( ! empty( $tracks ) ) {
					return $tracks;
				}
			} elseif ( 'track' === $item_type && ! empty( $tralbum['trackinfo'][0] ) && is_array( $tralbum['trackinfo'][0] ) ) {
				$t          = $tralbum['trackinfo'][0];
				$tid        = preg_replace( '/[^0-9]/', '', (string) ( $t['track_id'] ?? ( $t['id'] ?? $album_id ) ) );
				$parent_alb = isset( $tralbum['album_title'] ) ? sanitize_text_field( (string) $tralbum['album_title'] ) : '';
				$single     = cthulhu_audio_sanitize_item(
					array(
						'type'       => 'track',
						'id'         => $tid,
						'track_id'   => '',
						'title'      => isset( $t['title'] ) ? (string) $t['title'] : ( $base['title'] ?? '' ),
						'album'      => $parent_alb,
						'artist'     => $artist,
						'duration'   => $t['duration'] ?? '',
						'source_url' => $canonical,
					)
				);
				if ( null !== $single ) {
					return array( $single );
				}
			}
		}
	}

	// 2. Fallback: JSON-LD MusicAlbum tracklist.
	if ( is_array( $base ) && 'album' === $base['type'] && preg_match_all( '/<script[^>]+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $html, $ld_matches ) ) {
		foreach ( $ld_matches[1] as $raw_ld ) {
			$ld = json_decode( trim( $raw_ld ), true );
			if ( ! is_array( $ld ) || empty( $ld['track']['itemListElement'] ) || ! is_array( $ld['track']['itemListElement'] ) ) {
				continue;
			}
			$album_name = isset( $ld['name'] ) ? sanitize_text_field( (string) $ld['name'] ) : $base['title'];
			$artist     = isset( $ld['byArtist']['name'] ) ? sanitize_text_field( (string) $ld['byArtist']['name'] ) : $base['artist'];
			$tracks     = array();
			foreach ( $ld['track']['itemListElement'] as $entry ) {
				$t   = isset( $entry['item'] ) && is_array( $entry['item'] ) ? $entry['item'] : array();
				$tid = '';
				if ( ! empty( $t['additionalProperty'] ) && is_array( $t['additionalProperty'] ) ) {
					foreach ( $t['additionalProperty'] as $prop ) {
						if ( isset( $prop['name'] ) && 'track_id' === $prop['name'] && isset( $prop['value'] ) ) {
							$tid = preg_replace( '/[^0-9]/', '', (string) $prop['value'] );
							break;
						}
					}
				}
				if ( '' === $tid ) {
					continue;
				}
				$item = cthulhu_audio_sanitize_item(
					array(
						'type'       => 'album',
						'id'         => $base['id'],
						'track_id'   => $tid,
						'title'      => isset( $t['name'] ) ? (string) $t['name'] : '',
						'album'      => $album_name,
						'artist'     => $artist,
						'duration'   => $t['duration'] ?? '',
						'source_url' => ! empty( $t['@id'] ) ? (string) $t['@id'] : $canonical,
					)
				);
				if ( null !== $item ) {
					$tracks[] = $item;
				}
			}
			if ( ! empty( $tracks ) ) {
				return $tracks;
			}
		}
	}

	return null !== $base ? array( $base ) : array();
}

/**
 * Extract primary Bandcamp album/track metadata from fetched Bandcamp page HTML.
 *
 * @param string $html       HTML body from a Bandcamp release page.
 * @param string $source_url Original page URL.
 * @return array<string, string>|null Normalized item or null if not found.
 */
function cthulhu_audio_extract_metadata_from_html( $html, $source_url = '' ) {
	$html = (string) $html;
	if ( '' === trim( $html ) ) {
		return null;
	}

	$type     = '';
	$id       = '';
	$track_id = '';

	// 1. Primary: Bandcamp's structured bc-page-properties meta tag.
	if ( preg_match( '/<meta[^>]+name=["\']bc-page-properties["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m )
		|| preg_match( '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+name=["\']bc-page-properties["\']/i', $html, $m ) ) {
		$decoded = json_decode( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ), true );
		if ( is_array( $decoded ) && ! empty( $decoded['item_id'] ) && ! empty( $decoded['item_type'] ) ) {
			$raw_type = strtolower( (string) $decoded['item_type'] );
			if ( 'a' === $raw_type || 'album' === $raw_type ) {
				$type = 'album';
				$id   = preg_replace( '/[^0-9]/', '', (string) $decoded['item_id'] );
			} elseif ( 't' === $raw_type || 'track' === $raw_type ) {
				$type = 'track';
				$id   = preg_replace( '/[^0-9]/', '', (string) $decoded['item_id'] );
			}
		}
	}

	// 2. Fallback: EmbeddedPlayer URL inside og:video / twitter:player meta tags.
	if ( '' === $id && preg_match( '/https:\/\/bandcamp\.com\/EmbeddedPlayer\/[^"\'\s<>]+/i', $html, $m ) ) {
		$parsed = cthulhu_audio_parse_bandcamp_embed( $m[0] );
		if ( null !== $parsed ) {
			$type     = $parsed['type'];
			$id       = $parsed['id'];
			$track_id = $parsed['track_id'];
		}
	}

	// 3. Fallback: HTML comment markers Bandcamp emits ("<!-- album id 123 -->").
	if ( '' === $id && preg_match( '/<!--\s*(album|track)\s+id\s+(\d+)\s*-->/i', $html, $m ) ) {
		$type = strtolower( $m[1] );
		$id   = $m[2];
	}

	if ( '' === $type || '' === $id ) {
		return null;
	}

	$title  = '';
	$artist = '';

	// Extract og:title ("Poe Is Dead EP, by Los Carniceros del Norte").
	if ( preg_match( '/<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m )
		|| preg_match( '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:title["\']/i', $html, $m ) ) {
		$og_title = html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' );
		$split    = cthulhu_audio_split_title_artist( $og_title );
		$title    = $split['title'];
		$artist   = $split['artist'];
	} elseif ( preg_match( '/<title[^>]*>(.*?)<\/title>/is', $html, $m ) ) {
		$doc_title = trim( wp_strip_all_tags( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) ) );
		$doc_title = preg_replace( '/\s*\|\s*[^|]+$/', '', $doc_title );
		$split     = cthulhu_audio_split_title_artist( $doc_title );
		$title     = $split['title'];
		$artist    = $split['artist'];
	}

	$canonical = $source_url;
	if ( preg_match( '/<meta[^>]+property=["\']og:url["\'][^>]+content=["\']([^"\']+)["\']/i', $html, $m )
		|| preg_match( '/<meta[^>]+content=["\']([^"\']+)["\'][^>]+property=["\']og:url["\']/i', $html, $m ) ) {
		$og_url = cthulhu_audio_sanitize_source_url( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
		if ( '' !== $og_url ) {
			$canonical = $og_url;
		}
	}

	return cthulhu_audio_sanitize_item(
		array(
			'type'       => $type,
			'id'         => $id,
			'track_id'   => $track_id,
			'title'      => $title,
			'album'      => 'album' === $type ? $title : '',
			'artist'     => $artist,
			'duration'   => '',
			'source_url' => $canonical,
		)
	);
}

/**
 * Extract a unified Bandcamp album item (with nested tracks[] metadata and empty track_id so
 * Bandcamp's 120px Standard Album Player enables native auto-playing Next/Prev & auto-advance),
 * or a single track item for /track/ pages.
 *
 * @param string $html       HTML body from a Bandcamp release page.
 * @param string $source_url Original page URL.
 * @return array<string, mixed>|null Normalized release item or null if not found.
 */
function cthulhu_audio_extract_album_bundle_from_html( $html, $source_url = '' ) {
	$base   = cthulhu_audio_extract_metadata_from_html( $html, $source_url );
	$tracks = cthulhu_audio_extract_tracks_from_html( $html, $source_url );

	if ( null === $base && empty( $tracks ) ) {
		return null;
	}

	if ( null !== $base && 'album' === $base['type'] ) {
		$nested = array();
		$num    = 1;
		foreach ( $tracks as $track ) {
			if ( empty( $track['track_id'] ) ) {
				continue;
			}
			$nested[] = array(
				'track_num'  => $num,
				'track_id'   => $track['track_id'],
				'title'      => $track['title'],
				'duration'   => $track['duration'],
				'source_url' => $track['source_url'],
			);
			$num++;
		}
		$album_title = '' !== $base['title'] ? $base['title'] : ( ! empty( $tracks[0]['album'] ) ? $tracks[0]['album'] : '' );
		$artist_name = '' !== $base['artist'] ? $base['artist'] : ( ! empty( $tracks[0]['artist'] ) ? $tracks[0]['artist'] : '' );

		return cthulhu_audio_sanitize_item(
			array(
				'type'       => 'album',
				'id'         => $base['id'],
				'track_id'   => '',
				'title'      => $album_title,
				'album'      => $album_title,
				'artist'     => $artist_name,
				'duration'   => '',
				'source_url' => $base['source_url'],
				'tracks'     => $nested,
			)
		);
	}

	if ( ! empty( $tracks ) ) {
		return $tracks[0];
	}

	return $base;
}

/**
 * Resolve and strictly validate a redirect Location header against the Bandcamp host allowlist
 * BEFORE issuing a follow-up outbound HTTP request (Hardening #1).
 *
 * @param string $location Raw Location header value.
 * @param string $base_url Current validated Bandcamp URL.
 * @return string Validated Bandcamp redirect URL, or empty string if disallowed.
 */
function cthulhu_audio_validate_redirect_target( $location, $base_url ) {
	$location = trim( (string) $location );
	if ( '' === $location ) {
		return '';
	}
	if ( 0 === stripos( $location, 'https://' ) ) {
		return cthulhu_audio_sanitize_source_url( $location );
	}
	if ( 0 === stripos( $location, 'http://' ) || 0 === strpos( $location, '//' ) ) {
		return '';
	}
	return cthulhu_audio_resolve_relative_url( $location, $base_url );
}

/**
 * Fetch a Bandcamp release page with redirection disabled on wp_safe_remote_get(),
 * manually validating at most 1 redirect hop against the Bandcamp allowlist before following it.
 *
 * @param string $clean_url Validated Bandcamp release URL.
 * @return array{response: array<string, mixed>, final_url: string}|WP_Error
 */
function cthulhu_audio_fetch_bandcamp_page( $clean_url ) {
	$request_args = array(
		'timeout'             => 10,
		'redirection'         => 0,
		'limit_response_size' => 1048576,
		'user-agent'          => 'WordPress/' . get_bloginfo( 'version' ) . '; CthulhuAudioPlayer/' . CTHULHU_AUDIO_VERSION,
		'headers'             => array(
			'Accept' => 'text/html,application/xhtml+xml',
		),
	);

	$current_url = $clean_url;
	for ( $hop = 0; $hop <= 1; $hop++ ) {
		$response = wp_safe_remote_get( $current_url, $request_args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'cthulhu_audio_fetch_failed',
				__( 'Could not reach Bandcamp right now. Check the URL or paste the Bandcamp Embed iframe code directly.', 'cthulhu-audio-player' ),
				array( 'status' => 502 )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
			if ( $hop >= 1 ) {
				return new WP_Error(
					'cthulhu_audio_too_many_redirects',
					__( 'Bandcamp redirected too many times. Check the URL or paste the Bandcamp Embed iframe code directly.', 'cthulhu-audio-player' ),
					array( 'status' => 502 )
				);
			}
			$location    = (string) wp_remote_retrieve_header( $response, 'location' );
			$next_target = cthulhu_audio_validate_redirect_target( $location, $current_url );
			if ( '' === $next_target ) {
				return new WP_Error(
					'cthulhu_audio_disallowed_redirect',
					__( 'Bandcamp URL redirected to a disallowed host.', 'cthulhu-audio-player' ),
					array( 'status' => 400 )
				);
			}
			$current_url = $next_target;
			continue;
		}

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'cthulhu_audio_http_error',
				__( 'Bandcamp did not return a valid release page. Check the URL or paste the Bandcamp Embed iframe code directly.', 'cthulhu-audio-player' ),
				array( 'status' => 502 )
			);
		}

		return array(
			'response'  => $response,
			'final_url' => $current_url,
		);
	}

	return new WP_Error(
		'cthulhu_audio_http_error',
		__( 'Bandcamp did not return a valid release page. Check the URL or paste the Bandcamp Embed iframe code directly.', 'cthulhu-audio-player' ),
		array( 'status' => 502 )
	);
}

/**
 * Fetch a Bandcamp release URL on the server (with SSRF protection, pre-hop redirect allowlisting,
 * and 5-minute result caching) and extract a unified album/track item.
 *
 * @param string $url Bandcamp album or track URL.
 * @return array<string, mixed>|WP_Error Normalized release item (with nested tracks[] for albums).
 */
function cthulhu_audio_resolve_bandcamp_url( $url ) {
	$clean_url = cthulhu_audio_sanitize_source_url( $url );
	if ( '' === $clean_url ) {
		return new WP_Error(
			'cthulhu_audio_invalid_url',
			__( 'Please enter a valid https://bandcamp.com or https://<artist>.bandcamp.com album or track URL.', 'cthulhu-audio-player' ),
			array( 'status' => 400 )
		);
	}

	// If the admin pasted a direct EmbeddedPlayer URL, parse it without any remote request.
	if ( false !== stripos( $clean_url, 'bandcamp.com/EmbeddedPlayer/' ) ) {
		$parsed = cthulhu_audio_parse_bandcamp_embed( $clean_url );
		if ( null !== $parsed ) {
			return $parsed;
		}
	}

	$parts = wp_parse_url( $clean_url );
	$path  = isset( $parts['path'] ) ? (string) $parts['path'] : '';
	if ( ! preg_match( '/^\/(album|track)\/[^\/]+/i', $path ) ) {
		return new WP_Error(
			'cthulhu_audio_unsupported_path',
			__( 'URL must point to a Bandcamp /album/... or /track/... page.', 'cthulhu-audio-player' ),
			array( 'status' => 400 )
		);
	}

	$cache_key = 'cthulhu_audio_bc_' . md5( $clean_url );
	if ( function_exists( 'get_transient' ) ) {
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			$sanitized_cached = cthulhu_audio_sanitize_item( $cached );
			if ( null !== $sanitized_cached ) {
				return $sanitized_cached;
			}
		}
	}

	$fetched = cthulhu_audio_fetch_bandcamp_page( $clean_url );
	if ( is_wp_error( $fetched ) ) {
		return $fetched;
	}

	$response  = $fetched['response'];
	$final_url = $fetched['final_url'];

	$content_type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
	if ( '' !== $content_type && false === strpos( $content_type, 'text/html' ) && false === strpos( $content_type, 'application/xhtml+xml' ) ) {
		return new WP_Error(
			'cthulhu_audio_invalid_content_type',
			__( 'Bandcamp did not return an HTML release page.', 'cthulhu-audio-player' ),
			array( 'status' => 422 )
		);
	}

	$body   = wp_remote_retrieve_body( $response );
	$bundle = cthulhu_audio_extract_album_bundle_from_html( $body, $final_url );

	if ( null === $bundle ) {
		return new WP_Error(
			'cthulhu_audio_parse_failed',
			__( 'No Bandcamp album or track ID was found at that URL. Verify it is a Bandcamp release page or paste the Bandcamp Embed code directly.', 'cthulhu-audio-player' ),
			array( 'status' => 422 )
		);
	}

	if ( function_exists( 'set_transient' ) ) {
		set_transient( $cache_key, $bundle, 5 * MINUTE_IN_SECONDS );
	}

	return $bundle;
}

/**
 * Build an official Bandcamp EmbeddedPlayer URL for a sanitized item.
 *
 * @param array<string, string> $item    Sanitized Bandcamp item.
 * @param array<string, mixed>  $options Optional layout & color overrides.
 * @return string Validated Bandcamp EmbeddedPlayer URL, or empty string if invalid.
 */
function cthulhu_audio_build_embed_url( $item, $options = array() ) {
	$clean = cthulhu_audio_sanitize_item( $item );
	if ( null === $clean ) {
		return '';
	}

	$layout = isset( $options['layout'] ) ? sanitize_key( (string) $options['layout'] ) : 'slim';
	if ( ! in_array( $layout, array( 'slim', 'standard', 'artwork-tracklist' ), true ) ) {
		$layout = 'slim';
	}

	$bgcol   = cthulhu_audio_normalize_bandcamp_bgcol( $options['bgcol'] ?? '333333' );
	$linkcol = cthulhu_audio_sanitize_hex_no_hash( $options['linkcol'] ?? '', '2dd4bf' );

	$segments = array();
	if ( 'album' === $clean['type'] ) {
		$segments[] = 'album=' . $clean['id'];
	} else {
		$segments[] = 'track=' . $clean['id'];
	}

	if ( 'slim' === $layout ) {
		$segments[] = 'size=small';
		$segments[] = 'bgcol=' . $bgcol;
		$segments[] = 'linkcol=' . $linkcol;
		if ( 'album' === $clean['type'] && '' !== $clean['track_id'] ) {
			$segments[] = 'track=' . $clean['track_id'];
		}
		$segments[] = 'transparent=true';
	} elseif ( 'standard' === $layout ) {
		$segments[] = 'size=large';
		$segments[] = 'bgcol=' . $bgcol;
		$segments[] = 'linkcol=' . $linkcol;
		$segments[] = 'tracklist=false';
		$segments[] = 'artwork=small';
		if ( 'album' === $clean['type'] && '' !== $clean['track_id'] ) {
			$segments[] = 'track=' . $clean['track_id'];
		}
		$segments[] = 'transparent=true';
	} else {
		$segments[] = 'size=large';
		$segments[] = 'bgcol=' . $bgcol;
		$segments[] = 'linkcol=' . $linkcol;
		$segments[] = 'tracklist=true';
		$segments[] = 'artwork=small';
		if ( 'album' === $clean['type'] && '' !== $clean['track_id'] ) {
			$segments[] = 'track=' . $clean['track_id'];
		}
		$segments[] = 'transparent=true';
	}

	return 'https://bandcamp.com/EmbeddedPlayer/' . implode( '/', $segments ) . '/';
}

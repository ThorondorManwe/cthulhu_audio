<?php
/**
 * PHP regression tests for Cthulhu Audio Player.
 * Can run standalone with PHP (mocking minimal WP helpers) or inside WP-CLI (`wp eval-file`).
 *
 * @package CthulhuAudioPlayer
 */

$is_wp = defined( 'ABSPATH' );

if ( ! $is_wp ) {
	define( 'ABSPATH', __DIR__ . '/' );
	define( 'CTHULHU_AUDIO_VERSION', '1.0.0' );
	if ( ! function_exists( '__' ) ) {
		function __( $text ) { return $text; }
	}
	if ( ! function_exists( 'sanitize_key' ) ) {
		function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
	}
	if ( ! function_exists( 'sanitize_text_field' ) ) {
		function sanitize_text_field( $str ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $str ) ) ); }
	}
	if ( ! function_exists( 'wp_strip_all_tags' ) ) {
		function wp_strip_all_tags( $str ) { return strip_tags( (string) $str ); }
	}
	if ( ! function_exists( 'wp_parse_url' ) ) {
		function wp_parse_url( $url ) { return parse_url( $url ); }
	}
	if ( ! function_exists( 'esc_url_raw' ) ) {
		function esc_url_raw( $url, $protocols = null ) {
			$u = filter_var( trim( (string) $url ), FILTER_VALIDATE_URL );
			if ( ! $u ) { return ''; }
			if ( is_array( $protocols ) ) {
				$scheme = strtolower( (string) parse_url( $u, PHP_URL_SCHEME ) );
				if ( ! in_array( $scheme, $protocols, true ) ) { return ''; }
			}
			return $u;
		}
	}
	if ( ! function_exists( 'wp_parse_args' ) ) {
		function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, is_array( $args ) ? $args : array() ); }
	}
	if ( ! function_exists( 'wp_unslash' ) ) {
		function wp_unslash( $value ) { return $value; }
	}
	if ( ! function_exists( 'get_option' ) ) {
		function get_option( $name, $default = false ) { return $default; }
	}
	if ( ! function_exists( 'add_action' ) ) {
		function add_action() {}
	}
	if ( ! class_exists( 'WP_Error' ) ) {
		class WP_Error {
			public $code;
			public $message;
			public $data;
			public function __construct( $code = '', $message = '', $data = '' ) {
				$this->code    = $code;
				$this->message = $message;
				$this->data    = $data;
			}
			public function get_error_code() { return $this->code; }
			public function get_error_message() { return $this->message; }
			public function get_error_data() { return $this->data; }
		}
	}
	if ( ! function_exists( 'is_wp_error' ) ) {
		function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
	}
	$GLOBALS['cthulhu_test_cache'] = array();
	if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
		function wp_using_ext_object_cache() { return true; }
	}
	if ( ! function_exists( 'wp_cache_add' ) ) {
		function wp_cache_add( $key, $data, $group = '', $expire = 0 ) {
			$k = $group . ':' . $key;
			if ( array_key_exists( $k, $GLOBALS['cthulhu_test_cache'] ) ) { return false; }
			$GLOBALS['cthulhu_test_cache'][ $k ] = $data;
			return true;
		}
	}
	if ( ! function_exists( 'wp_cache_incr' ) ) {
		function wp_cache_incr( $key, $offset = 1, $group = '' ) {
			$k = $group . ':' . $key;
			if ( ! array_key_exists( $k, $GLOBALS['cthulhu_test_cache'] ) ) { return false; }
			$GLOBALS['cthulhu_test_cache'][ $k ] += (int) $offset;
			return $GLOBALS['cthulhu_test_cache'][ $k ];
		}
	}
	require_once dirname( __DIR__ ) . '/inc/bandcamp.php';
	require_once dirname( __DIR__ ) . '/inc/settings.php';
}

$checks = 0;
function cthulhu_audio_assert( $condition, $message ) {
	global $checks;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
	$checks++;
}

// 1. Parse Bandcamp iframe embed HTML.
$embed_html = '<iframe style="border: 0; width: 100%; height: 42px;" src="https://bandcamp.com/EmbeddedPlayer/album=3829104455/size=small/bgcol=ffffff/linkcol=0687f5/transparent=true/" seamless><a href="https://loscarniceros.bandcamp.com/album/poe-is-dead-ep">Poe Is Dead EP by Los Carniceros del Norte</a></iframe>';
$parsed     = cthulhu_audio_parse_bandcamp_embed( $embed_html );
cthulhu_audio_assert( is_array( $parsed ), 'Parses valid Bandcamp iframe embed' );
cthulhu_audio_assert( 'album' === $parsed['type'] && '3829104455' === $parsed['id'], 'Extracts album type and numeric ID' );
cthulhu_audio_assert( 'Poe Is Dead EP' === $parsed['title'], 'Extracts release title' );
cthulhu_audio_assert( 'Los Carniceros del Norte' === $parsed['artist'], 'Extracts artist name' );
cthulhu_audio_assert( 'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' === $parsed['source_url'], 'Extracts source URL' );

// 2. Reject non-Bandcamp or javascript: embeds.
cthulhu_audio_assert( null === cthulhu_audio_parse_bandcamp_embed( '<iframe src="javascript:alert(1)"></iframe>' ), 'Rejects javascript: iframe' );
cthulhu_audio_assert( null === cthulhu_audio_parse_bandcamp_embed( '<iframe src="https://evil.example/EmbeddedPlayer/album=123/"></iframe>' ), 'Rejects non-Bandcamp domain' );

// 3. Extract metadata from Bandcamp page HTML (bc-page-properties + og:title + og:url).
$sample_html = '<html><head>'
	. '<meta name="bc-page-properties" content="{&quot;item_type&quot;:&quot;a&quot;,&quot;item_id&quot;:4251678901}">'
	. '<meta property="og:title" content="Poe Is Dead EP, by Los Carniceros del Norte">'
	. '<meta property="og:url" content="https://loscarniceros.bandcamp.com/album/poe-is-dead-ep">'
	. '</head><body></body></html>';
$meta        = cthulhu_audio_extract_metadata_from_html( $sample_html, 'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' );
cthulhu_audio_assert( is_array( $meta ) && 'album' === $meta['type'] && '4251678901' === $meta['id'], 'Extracts album ID from bc-page-properties' );
cthulhu_audio_assert( 'Poe Is Dead EP' === $meta['title'] && 'Los Carniceros del Norte' === $meta['artist'], 'Splits og:title into title and artist' );

// 4. Extract full multi-track album from data-tralbum attribute.
$tralbum_payload = htmlspecialchars(
	json_encode(
		array(
			'item_type' => 'album',
			'id'        => 4048883024,
			'artist'    => 'Los Carniceros del Norte',
			'current'   => array( 'title' => 'Poe is Dead EP' ),
			'trackinfo' => array(
				array( 'track_num' => 1, 'track_id' => 2196988183, 'title' => 'El Gato Negro', 'duration' => 371.6, 'title_link' => '/track/el-gato-negro' ),
				array( 'track_num' => 2, 'track_id' => 561472018, 'title' => 'El Cuervo', 'duration' => 361.9, 'title_link' => '/track/el-cuervo' ),
			),
		)
	),
	ENT_QUOTES,
	'UTF-8'
);
$tralbum_html = '<html><head><meta name="bc-page-properties" content="{&quot;item_type&quot;:&quot;a&quot;,&quot;item_id&quot;:4048883024}"></head><body><script data-tralbum="' . $tralbum_payload . '"></script></body></html>';
$tracks       = cthulhu_audio_extract_tracks_from_html( $tralbum_html, 'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' );
cthulhu_audio_assert( 2 === count( $tracks ), 'Extracts every individual track from Bandcamp album data-tralbum' );
cthulhu_audio_assert( 'El Gato Negro' === $tracks[0]['title'] && 'Poe is Dead EP' === $tracks[0]['album'] && 'Los Carniceros del Norte' === $tracks[0]['artist'], 'Populates song title, album name, and artist' );
cthulhu_audio_assert( '06:12' === $tracks[0]['duration'] && '2196988183' === $tracks[0]['track_id'], 'Formats duration and stores track_id' );

// 4b. Unified album bundle preserves nested tracks[] and leaves track_id empty for Bandcamp auto-play Next/Prev.
$bundle = cthulhu_audio_extract_album_bundle_from_html( $tralbum_html, 'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' );
cthulhu_audio_assert( is_array( $bundle ) && 'album' === $bundle['type'] && '4048883024' === $bundle['id'], 'Builds unified album bundle item' );
cthulhu_audio_assert( '' === $bundle['track_id'] && 2 === count( $bundle['tracks'] ), 'Album bundle keeps empty track_id and preserves nested tracks array' );
$std_url = cthulhu_audio_build_embed_url( $bundle, array( 'layout' => 'standard', 'bgcol' => '#151a23', 'linkcol' => '#2dd4bf' ) );
cthulhu_audio_assert(
	'https://bandcamp.com/EmbeddedPlayer/album=4048883024/size=large/bgcol=333333/linkcol=2dd4bf/tracklist=false/artwork=small/transparent=true/' === $std_url,
	'Builds 120px standard full-album embed URL without track= lock'
);

// 5. Build strict Bandcamp embed URLs (official bgcol 333333/ffffff & clean slim player without artwork=small).
$slim_url = cthulhu_audio_build_embed_url( $tracks[0], array( 'layout' => 'slim', 'bgcol' => '#151a23', 'linkcol' => '#2dd4bf' ) );
cthulhu_audio_assert(
	'https://bandcamp.com/EmbeddedPlayer/album=4048883024/size=small/bgcol=333333/linkcol=2dd4bf/track=2196988183/transparent=true/' === $slim_url,
	'Builds exact clean slim Bandcamp track embed URL without overlapping artwork=small'
);
$full_url = cthulhu_audio_build_embed_url( $meta, array( 'layout' => 'artwork-tracklist', 'bgcol' => 'invalid!', 'linkcol' => '8f1d2c' ) );
cthulhu_audio_assert(
	'https://bandcamp.com/EmbeddedPlayer/album=4251678901/size=large/bgcol=333333/linkcol=8f1d2c/tracklist=true/artwork=small/transparent=true/' === $full_url,
	'Falls back safely on invalid hex color and builds tracklist URL'
);

// 5. Settings sanitizer idempotency & path normalization.
$raw_settings = array(
	'enable_sticky_bar'  => '1',
	'enable_pjax'        => '1',
	'bar_position'       => 'bottom',
	'desktop_initial'    => 'expanded',
	'mobile_initial'     => 'minimized',
	'embed_theme'        => 'auto',
	'custom_bgcol'       => '#0c0f14',
	'custom_linkcol'     => '#2dd4bf',
	'bar_label'          => 'Soundtrack',
	'pjax_exclude_paths' => "contact/\n /shop/ \n\n/",
	'playlist'           => array(
		$meta,
		array( 'type' => 'invalid', 'id' => '999' ),
	),
);
$clean        = cthulhu_audio_sanitize_settings( $raw_settings );
cthulhu_audio_assert( 1 === count( $clean['playlist'] ), 'Drops invalid playlist entries' );
cthulhu_audio_assert( "/contact/\n/shop/" === $clean['pjax_exclude_paths'], 'Normalizes excluded URL paths' );
cthulhu_audio_assert( $clean === cthulhu_audio_sanitize_settings( $clean ), 'Settings sanitizer is idempotent' );

// 6. SECURITY MEDIUM-1: Bandcamp host allowlist blocks non-Bandcamp domains, non-443 ports, credentials, and spoofed og:url.
cthulhu_audio_assert( 'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' === cthulhu_audio_sanitize_source_url( 'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' ), 'Allows valid artist.bandcamp.com HTTPS URL' );
cthulhu_audio_assert( 'https://bandcamp.com/album/test' === cthulhu_audio_sanitize_source_url( 'https://bandcamp.com/album/test' ), 'Allows apex bandcamp.com HTTPS URL' );
cthulhu_audio_assert( '' === cthulhu_audio_sanitize_source_url( 'https://phishing.example/album/fake' ), 'Rejects arbitrary external host' );
cthulhu_audio_assert( '' === cthulhu_audio_sanitize_source_url( 'https://evilbandcamp.com/album/fake' ), 'Rejects suffix-spoofed domain' );
cthulhu_audio_assert( '' === cthulhu_audio_sanitize_source_url( 'https://loscarniceros.bandcamp.com:8080/album/poe-is-dead-ep' ), 'Rejects non-443 port' );
cthulhu_audio_assert( '' === cthulhu_audio_sanitize_source_url( 'https://user:pass@loscarniceros.bandcamp.com/album/poe-is-dead-ep' ), 'Rejects URL with embedded credentials' );

$spoofed_og_html = '<html><head>'
	. '<meta name="bc-page-properties" content="{&quot;item_type&quot;:&quot;a&quot;,&quot;item_id&quot;:4048883024}">'
	. '<meta property="og:title" content="Poe is Dead EP, by Los Carniceros del Norte">'
	. '<meta property="og:url" content="https://phishing.example/login">'
	. '</head><body></body></html>';
$spoofed_meta    = cthulhu_audio_extract_metadata_from_html( $spoofed_og_html, 'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' );
cthulhu_audio_assert( 'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' === $spoofed_meta['source_url'], 'Ignores non-Bandcamp og:url phishing override' );

// 7. SECURITY/INTEGRITY LOW-1: playlist_json with escaped quotes & backslashes survives sanitization intact.
$quoted_json  = json_encode(
	array(
		array(
			'type'   => 'album',
			'id'     => '4048883024',
			'title'  => 'Album "Quoted" & \\Backslash',
			'artist' => 'Los Carniceros del Norte',
		),
	)
);
$clean_quoted = cthulhu_audio_sanitize_settings( array( 'playlist_json' => $quoted_json ) );
cthulhu_audio_assert( 1 === count( $clean_quoted['playlist'] ), 'Preserves already-unslashed JSON with quotes and backslashes' );
cthulhu_audio_assert( 'Album "Quoted" & \\Backslash' === $clean_quoted['playlist'][0]['title'], 'Retains exact title characters after JSON decode' );

// 8. SECURITY F4: Atomic object-cache rate limiter enforces exact quota without lost increments.
for ( $i = 1; $i <= 20; $i++ ) {
	$slot = cthulhu_audio_acquire_resolve_slot( 4242, 20, 60 );
	cthulhu_audio_assert( true === $slot, "Atomic rate limiter admits request #{$i}" );
}
$over = cthulhu_audio_acquire_resolve_slot( 4242, 20, 60 );
cthulhu_audio_assert( is_wp_error( $over ) && 'cthulhu_audio_rate_limited' === $over->get_error_code(), 'Atomic rate limiter blocks request #21 with 429 error' );

// 9. HARDENING #1: Pre-hop redirect target validation blocks non-Bandcamp & scheme-downgrade redirects.
cthulhu_audio_assert(
	'https://loscarniceros.bandcamp.com/album/poe-is-dead-ep' === cthulhu_audio_validate_redirect_target( '/album/poe-is-dead-ep', 'https://loscarniceros.bandcamp.com/album/old' ),
	'Allows relative redirect on same Bandcamp host'
);
cthulhu_audio_assert(
	'https://otherartist.bandcamp.com/album/foo' === cthulhu_audio_validate_redirect_target( 'https://otherartist.bandcamp.com/album/foo', 'https://loscarniceros.bandcamp.com/album/old' ),
	'Allows HTTPS redirect to another allowlisted Bandcamp host'
);
cthulhu_audio_assert(
	'' === cthulhu_audio_validate_redirect_target( 'https://evil.example/album/ssrf', 'https://loscarniceros.bandcamp.com/album/old' ),
	'Rejects redirect to non-Bandcamp host before outbound hop'
);
cthulhu_audio_assert(
	'' === cthulhu_audio_validate_redirect_target( 'http://loscarniceros.bandcamp.com/album/poe-is-dead-ep', 'https://loscarniceros.bandcamp.com/album/old' ),
	'Rejects HTTP downgrade redirect'
);
cthulhu_audio_assert(
	'' === cthulhu_audio_validate_redirect_target( '//evil.example/album/x', 'https://loscarniceros.bandcamp.com/album/old' ),
	'Rejects protocol-relative external redirect'
);

// 10. HARDENING #2: Metadata text lengths are capped at 200 characters.
$long_str  = str_repeat( 'A', 350 );
$long_item = cthulhu_audio_sanitize_item(
	array(
		'type'   => 'album',
		'id'     => '4048883024',
		'title'  => $long_str,
		'album'  => $long_str,
		'artist' => $long_str,
		'tracks' => array(
			array( 'track_num' => 1, 'track_id' => '111', 'title' => $long_str ),
		),
	)
);
cthulhu_audio_assert( 200 === strlen( $long_item['title'] ) && 200 === strlen( $long_item['artist'] ) && 200 === strlen( $long_item['tracks'][0]['title'] ), 'Caps title, artist, and track titles to 200 characters' );

echo "PASS: {$checks} PHP assertions passed.\n";

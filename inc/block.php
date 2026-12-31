<?php
/**
 * Block registration for Cthulhu Bandcamp Player.
 *
 * @package CthulhuAudioPlayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register editor script, frontend stylesheet handle, and block type.
 */
function cthulhu_audio_register_blocks() {
	wp_register_style(
		'cthulhu-audio-player',
		CTHULHU_AUDIO_URL . 'assets/css/player.css',
		array(),
		CTHULHU_AUDIO_VERSION
	);

	wp_register_script(
		'cthulhu-audio-block-editor',
		CTHULHU_AUDIO_URL . 'assets/js/block-editor.js',
		array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n', 'wp-api-fetch' ),
		CTHULHU_AUDIO_VERSION,
		true
	);
	wp_set_script_translations( 'cthulhu-audio-block-editor', 'cthulhu-audio-player' );

	register_block_type( CTHULHU_AUDIO_DIR . 'blocks/bandcamp-player' );
}
add_action( 'init', 'cthulhu_audio_register_blocks', 25 );

<?php
/**
 * Plugin Name: Cthulhu Audio Player
 * Description: Persistent sticky Bandcamp audio player with client-side navigation and Gutenberg block for uninterrupted full-song playback while browsing.
 * Version: 1.1.2
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: Carlos Rangel
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cthulhu-audio-player
 * Domain Path: /languages
 *
 * @package CthulhuAudioPlayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CTHULHU_AUDIO_VERSION', '1.1.2' );
define( 'CTHULHU_AUDIO_FILE', __FILE__ );
define( 'CTHULHU_AUDIO_DIR', plugin_dir_path( __FILE__ ) );
define( 'CTHULHU_AUDIO_URL', plugin_dir_url( __FILE__ ) );

require_once CTHULHU_AUDIO_DIR . 'inc/bandcamp.php';
require_once CTHULHU_AUDIO_DIR . 'inc/settings.php';
require_once CTHULHU_AUDIO_DIR . 'inc/frontend.php';
require_once CTHULHU_AUDIO_DIR . 'inc/block.php';

/**
 * Load plugin translations.
 */
function cthulhu_audio_load_textdomain() {
	load_plugin_textdomain(
		'cthulhu-audio-player',
		false,
		dirname( plugin_basename( CTHULHU_AUDIO_FILE ) ) . '/languages'
	);
}
add_action( 'init', 'cthulhu_audio_load_textdomain', 5 );

/**
 * Add a convenient Settings link on the Plugins list table.
 *
 * @param string[] $links Existing plugin action links.
 * @return string[]
 */
function cthulhu_audio_plugin_action_links( $links ) {
	$settings_link = sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'options-general.php?page=cthulhu-audio-player' ) ),
		esc_html__( 'Settings', 'cthulhu-audio-player' )
	);
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( CTHULHU_AUDIO_FILE ), 'cthulhu_audio_plugin_action_links' );

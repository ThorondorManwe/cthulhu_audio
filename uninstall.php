<?php
/**
 * Uninstall handler for Cthulhu Audio Player.
 *
 * @package CthulhuAudioPlayer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'cthulhu_audio_player_settings' );

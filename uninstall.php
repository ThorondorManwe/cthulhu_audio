<?php
/**
 * Uninstall handler for Cthulhu Audio Player.
 *
 * @package CthulhuAudioPlayer
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( is_multisite() ) {
	$site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $site_ids as $site_id ) {
		switch_to_blog( (int) $site_id );
		delete_option( 'cthulhu_audio_player_settings' );
		restore_current_blog();
	}
} else {
	delete_option( 'cthulhu_audio_player_settings' );
}

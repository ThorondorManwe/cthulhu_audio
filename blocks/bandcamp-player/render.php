<?php
/**
 * Server-side render callback for the Cthulhu Bandcamp Player block.
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Block inner content.
 * @var WP_Block             $block      Block instance.
 *
 * @package CthulhuAudioPlayer
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$raw_items = isset( $attributes['items'] ) && is_array( $attributes['items'] ) ? $attributes['items'] : array();
$items     = array();
foreach ( $raw_items as $raw_item ) {
	$clean = cthulhu_audio_sanitize_item( $raw_item );
	if ( null !== $clean ) {
		$items[] = $clean;
	}
	if ( count( $items ) >= 50 ) {
		break;
	}
}

if ( empty( $items ) ) {
	return '';
}

$settings        = cthulhu_audio_get_settings();
$colors          = cthulhu_audio_resolve_embed_colors( $settings );
$mode            = isset( $attributes['mode'] ) && 'playlist' === $attributes['mode'] ? 'playlist' : 'inline';
$layout          = isset( $attributes['layout'] ) && in_array( $attributes['layout'], array( 'slim', 'standard', 'artwork-tracklist' ), true )
	? $attributes['layout']
	: 'standard';
$heading         = isset( $attributes['heading'] ) ? sanitize_text_field( (string) $attributes['heading'] ) : '';
$show_sticky_btn = ! empty( $attributes['showStickyButton'] ) && ! empty( $settings['enable_sticky_bar'] );
$wrapper_attrs   = get_block_wrapper_attributes( array( 'class' => 'cthulhu-audio-block' ) );

// Ensure frontend player styles/scripts are loaded even if rendered in a template part or widget.
if ( ! is_admin() ) {
	wp_enqueue_style( 'cthulhu-audio-player' );
	wp_enqueue_script( 'cthulhu-audio-player' );
}
?>
<div <?php echo $wrapper_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php if ( '' !== $heading ) : ?>
		<h3 class="cthulhu-audio-block-heading"><?php echo esc_html( $heading ); ?></h3>
	<?php endif; ?>

	<?php if ( 'playlist' === $mode ) : ?>
		<ul class="cthulhu-audio-block-playlist">
			<?php foreach ( $items as $item ) : ?>
				<?php
				$payload = array(
					'type'               => $item['type'],
					'id'                 => $item['id'],
					'track_id'           => $item['track_id'],
					'title'              => $item['title'],
					'album'              => $item['album'],
					'artist'             => $item['artist'],
					'duration'           => $item['duration'],
					'source_url'         => $item['source_url'],
					'tracks'             => $item['tracks'],
					'slim_embed_url'     => cthulhu_audio_build_embed_url(
						$item,
						array(
							'layout'  => 'slim',
							'bgcol'   => $colors['bgcol'],
							'linkcol' => $colors['linkcol'],
						)
					),
					'standard_embed_url' => cthulhu_audio_build_embed_url(
						$item,
						array(
							'layout'  => 'standard',
							'bgcol'   => $colors['bgcol'],
							'linkcol' => $colors['linkcol'],
						)
					),
					'full_embed_url'     => cthulhu_audio_build_embed_url(
						$item,
						array(
							'layout'  => 'artwork-tracklist',
							'bgcol'   => $colors['bgcol'],
							'linkcol' => $colors['linkcol'],
						)
					),
				);
				$has_album = '' !== $item['album'] && $item['album'] !== $item['title'];
				?>
				<li class="cthulhu-audio-block-playlist-row">
					<div class="cthulhu-audio-block-header">
						<div class="cthulhu-audio-block-song">
							<span><?php echo esc_html( $item['title'] ); ?></span>
							<?php if ( '' !== $item['duration'] ) : ?>
								<span class="cthulhu-audio-song-duration"><?php echo esc_html( $item['duration'] ); ?></span>
							<?php endif; ?>
						</div>
						<div class="cthulhu-audio-block-sub">
							<?php if ( $has_album ) : ?>
								<span class="cthulhu-audio-album-name"><?php echo esc_html( $item['album'] ); ?></span>
							<?php endif; ?>
							<?php if ( $has_album && '' !== $item['artist'] ) : ?>
								<span aria-hidden="true"> · </span>
							<?php endif; ?>
							<?php if ( '' !== $item['artist'] ) : ?>
								<span class="cthulhu-audio-artist-name"><?php echo esc_html( $item['artist'] ); ?></span>
							<?php endif; ?>
							<?php if ( '' !== $item['source_url'] ) : ?>
								<span aria-hidden="true"> · </span>
								<a href="<?php echo esc_url( $item['source_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Bandcamp', 'cthulhu-audio-player' ); ?></a>
							<?php endif; ?>
						</div>
					</div>
					<?php if ( $show_sticky_btn ) : ?>
						<button
							type="button"
							class="cthulhu-audio-btn cthulhu-audio-btn-primary cthulhu-audio-send-sticky-btn"
							data-cthulhu-audio-play-item="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>"
						>
							<?php esc_html_e( 'Play in Sticky Bar', 'cthulhu-audio-player' ); ?>
						</button>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php else : ?>
		<?php foreach ( $items as $item ) : ?>
			<?php
			$embed_url = cthulhu_audio_build_embed_url(
				$item,
				array(
					'layout'  => $layout,
					'bgcol'   => $colors['bgcol'],
					'linkcol' => $colors['linkcol'],
				)
			);
			$payload   = array(
				'type'               => $item['type'],
				'id'                 => $item['id'],
				'track_id'           => $item['track_id'],
				'title'              => $item['title'],
				'album'              => $item['album'],
				'artist'             => $item['artist'],
				'duration'           => $item['duration'],
				'source_url'         => $item['source_url'],
				'tracks'             => $item['tracks'],
				'slim_embed_url'     => cthulhu_audio_build_embed_url(
					$item,
					array(
						'layout'  => 'slim',
						'bgcol'   => $colors['bgcol'],
						'linkcol' => $colors['linkcol'],
					)
				),
				'standard_embed_url' => cthulhu_audio_build_embed_url(
					$item,
					array(
						'layout'  => 'standard',
						'bgcol'   => $colors['bgcol'],
						'linkcol' => $colors['linkcol'],
					)
				),
				'full_embed_url'     => cthulhu_audio_build_embed_url(
					$item,
					array(
						'layout'  => 'artwork-tracklist',
						'bgcol'   => $colors['bgcol'],
						'linkcol' => $colors['linkcol'],
					)
				),
			);
			$has_album = '' !== $item['album'] && $item['album'] !== $item['title'];
			$label     = '' !== $item['artist'] ? $item['title'] . ' — ' . $item['artist'] : $item['title'];
			?>
			<div class="cthulhu-audio-block-card">
				<div class="cthulhu-audio-block-header">
					<div class="cthulhu-audio-block-song">
						<span><?php echo esc_html( $item['title'] ); ?></span>
						<?php if ( '' !== $item['duration'] ) : ?>
							<span class="cthulhu-audio-song-duration"><?php echo esc_html( $item['duration'] ); ?></span>
						<?php endif; ?>
					</div>
					<div class="cthulhu-audio-block-sub">
						<?php if ( $has_album ) : ?>
							<span class="cthulhu-audio-album-name"><?php echo esc_html( $item['album'] ); ?></span>
						<?php endif; ?>
						<?php if ( $has_album && '' !== $item['artist'] ) : ?>
							<span aria-hidden="true"> · </span>
						<?php endif; ?>
						<?php if ( '' !== $item['artist'] ) : ?>
							<span class="cthulhu-audio-artist-name"><?php echo esc_html( $item['artist'] ); ?></span>
						<?php endif; ?>
					</div>
				</div>
				<iframe
					class="cthulhu-audio-block-frame is-<?php echo esc_attr( $layout ); ?>"
					src="<?php echo esc_url( $embed_url ); ?>"
					title="<?php echo esc_attr( $label ); ?>"
					loading="lazy"
					referrerpolicy="strict-origin-when-cross-origin"
					seamless
					allow="autoplay; encrypted-media"
				></iframe>
				<div class="cthulhu-audio-block-footer">
					<div class="cthulhu-audio-block-meta">
						<?php if ( '' !== $item['source_url'] ) : ?>
							<a href="<?php echo esc_url( $item['source_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open on Bandcamp', 'cthulhu-audio-player' ); ?></a>
						<?php endif; ?>
					</div>
					<?php if ( $show_sticky_btn ) : ?>
						<button
							type="button"
							class="cthulhu-audio-btn cthulhu-audio-btn-primary cthulhu-audio-send-sticky-btn"
							data-cthulhu-audio-play-item="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>"
						>
							<?php esc_html_e( 'Play in Sticky Bar', 'cthulhu-audio-player' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	<?php endif; ?>
</div>

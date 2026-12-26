<?php
/**
 * Photo story block template.
 *
 * @package MB\RealEstate
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var string               $content    Rendered inner blocks.
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

if ( '' === $attributes['photo'] ) {
	return;
}

$mbre_wrapper = array( 'class' => 'mbre-photo-story photo_story__js' );

// Without the data of the photo the block stays a photo with the first text over it.
if ( '' !== $attributes['map'] && '' !== $attributes['lines'] ) {
	$mbre_wrapper['data-mbre-map']   = esc_url( $attributes['map'] );
	$mbre_wrapper['data-mbre-lines'] = esc_url( $attributes['lines'] );
	$mbre_wrapper['class']          .= ' has-scene';
}
?>
<div <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<div class="mbre-photo-story__stage photo_story_stage__js">
		<img class="mbre-photo-story__photo photo_story_photo__js" src="<?php echo esc_url( $attributes['photo'] ); ?>" alt="" width="1920" height="1280" fetchpriority="high">
		<canvas class="mbre-photo-story__scene photo_story_scene__js" aria-hidden="true"></canvas>
	</div>
	<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered inner blocks. ?>
	<?php // The places lie over the photo, but come after the texts, where the keyboard looks for the links of the last picture. ?>
	<div class="mbre-photo-story__places">
		<div class="mbre-photo-story__screen">
			<?php foreach ( $attributes['places'] as $mbre_place ) { ?>
				<?php $mbre_url = (string) ( $mbre_place['url'] ?? '' ); ?>
				<<?php echo '' === $mbre_url ? 'span aria-hidden="true"' : 'a href="' . esc_url( $mbre_url ) . '"'; ?> class="mbre-photo-story__place<?php echo '' === $mbre_url ? '' : ' mbre-photo-story__place--link'; ?> photo_story_place__js" data-mbre-x="<?php echo (int) ( $mbre_place['x'] ?? 0 ); ?>" data-mbre-y="<?php echo (int) ( $mbre_place['y'] ?? 0 ); ?>">
					<span class="mbre-photo-story__label"><?php echo esc_html( (string) ( $mbre_place['text'] ?? '' ) ); ?>
						<?php if ( ! empty( $mbre_place['note'] ) ) { ?>
							<span class="mbre-photo-story__note"><?php echo esc_html( (string) $mbre_place['note'] ); ?></span>
						<?php } ?>
					</span>
				</<?php echo '' === $mbre_url ? 'span' : 'a'; ?>>
			<?php } ?>
		</div>
	</div>
</div>

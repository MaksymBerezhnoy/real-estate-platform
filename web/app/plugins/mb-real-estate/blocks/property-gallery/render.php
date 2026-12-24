<?php
/**
 * Property gallery block template.
 *
 * @package MB\RealEstate
 *
 * @var WP_Block $block Block instance.
 */

declare( strict_types=1 );

use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Media\PropertyPhotos;
use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

// get_post( 0 ) would return the current post of the loop.
$mbre_post_id = (int) ( $block->context['postId'] ?? 0 );
$mbre_post    = $mbre_post_id > 0 ? get_post( $mbre_post_id ) : null;

if ( ! $mbre_post instanceof WP_Post || ! Property::is_viewable( $mbre_post ) ) {
	return;
}

// No card, and so no badge, for a property with a password, even an entered one.
$mbre_card        = ( new PropertyCardFactory() )->create( $mbre_post_id );
$mbre_badge       = $mbre_card?->is_sold ? 'sold' : $mbre_card?->badge?->value;
$mbre_badge_label = $mbre_card?->is_sold ? __( 'Sold', 'mb-real-estate' ) : $mbre_card?->badge_label;

$mbre_title  = html_entity_decode( wp_strip_all_tags( $mbre_post->post_title ), ENT_QUOTES, 'UTF-8' );
$mbre_ids    = PropertyPhotos::find( $mbre_post_id );
$mbre_total  = count( $mbre_ids );
$mbre_tiles  = min( $mbre_total, 5 );
$mbre_photos = array();

foreach ( $mbre_ids as $mbre_index => $mbre_id ) {
	list( $mbre_src, $mbre_width, $mbre_height ) = wp_get_attachment_image_src( $mbre_id, 'full' );

	$mbre_alt = trim( wp_strip_all_tags( (string) get_post_meta( $mbre_id, '_wp_attachment_image_alt', true ) ) );
	/* translators: 1: number of the photo, 2: number of all photos, 3: what the photo shows, or the property title. */
	$mbre_label = sprintf( __( 'Photo %1$d of %2$d: %3$s', 'mb-real-estate' ), $mbre_index + 1, $mbre_total, '' !== $mbre_alt ? $mbre_alt : $mbre_title );

	$mbre_photos[] = array(
		'src'    => $mbre_src,
		// Null when unknown: a zero would hide the photo.
		'width'  => $mbre_width > 0 ? $mbre_width : null,
		'height' => $mbre_height > 0 ? $mbre_height : null,
		'srcset' => (string) wp_get_attachment_image_srcset( $mbre_id, 'full' ),
		// The viewer shows the whole photo, so a wide screen limits it by the height, and no screen needs
		// more than the file. This only chooses the file: Safari does not count it again when the screen changes.
		'sizes'  => $mbre_height > 0 ? sprintf( 'min(100vw, %dvh, %dpx)', round( 100 * $mbre_width / $mbre_height ), $mbre_width ) : '100vw',
		'alt'    => '' !== $mbre_alt ? $mbre_alt : $mbre_label,
		'label'  => $mbre_label,
	);
}

// The widths follow style.scss. A 3:2 photo that covers a narrow tile is wider than the tile.
// Below 600px only the first tile is in sight: "1px" makes the browser take the smallest file for the others.
$mbre_get_sizes = static fn ( int $index ): string => match ( true ) {
	1 === $mbre_tiles                     => '(min-width: 1320px) 1272px, 100vw',
	0 === $index                          => '(min-width: 1320px) 773px, (min-width: 900px) max(690px, 59vw), 100vw',
	2 === $mbre_tiles                     => '(min-width: 900px) 690px, (min-width: 600px) 100vw, 1px',
	3 === $mbre_tiles                     => '(min-width: 900px) 488px, (min-width: 600px) 50vw, 1px',
	4 === $mbre_tiles && 3 === $index     => '(min-width: 900px) 488px, (min-width: 600px) 100vw, 1px',
	default                               => '(min-width: 900px) 336px, (min-width: 600px) 50vw, 1px',
};

$mbre_context = array(
	'photos'  => $mbre_photos,
	'current' => 0,
	// Numbers of the photos that the viewer loads.
	'nearby'  => array(),
	'isOpen'  => false,
);
$mbre_id      = wp_unique_prefixed_id( 'mbre-property-gallery-' );
$mbre_wrapper = array(
	'class'      => 'mbre-property-gallery',
	'aria-label' => __( 'Property photos', 'mb-real-estate' ),
);
?>
<section <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?> data-wp-interactive="mbre/property-gallery" <?php echo wp_interactivity_data_wp_context( $mbre_context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Encodes quotes, tags and ampersands itself. ?>>
	<?php if ( null !== $mbre_badge ) { ?>
		<span class="mbre-property-gallery__badge mbre-property-gallery__badge--<?php echo esc_attr( $mbre_badge ); ?>"><?php echo esc_html( $mbre_badge_label ); ?></span>
	<?php } ?>
	<div class="mbre-property-gallery__mosaic">
		<?php if ( 0 === $mbre_total ) { ?>
			<div class="mbre-property-gallery__tile">
				<svg class="mbre-property-gallery__icon mbre-property-gallery__placeholder" aria-hidden="true" width="48" height="48" viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><circle cx="12" cy="13.5" r="3.5"/><path d="M8 7l1.5-3h5L16 7"/></svg>
			</div>
		<?php } ?>
		<?php foreach ( array_slice( $mbre_photos, 0, $mbre_tiles ) as $mbre_index => $mbre_photo ) { ?>
			<?php
			$mbre_has_more = 4 === $mbre_index && $mbre_total > $mbre_tiles;
			$mbre_image    = array(
				'class'   => 'mbre-property-gallery__image',
				// It names the link, so two bedrooms need their numbers. The text over the last tile is a name already.
				'alt'     => $mbre_has_more ? '' : $mbre_photo['label'],
				'sizes'   => $mbre_get_sizes( $mbre_index ),
				// The mosaic is at the top of the page. A lazy image would also get "auto" in its sizes.
				'loading' => false,
			);

			if ( 0 === $mbre_index ) {
				$mbre_image['fetchpriority'] = 'high';
			}
			?>
			<a class="mbre-property-gallery__tile" href="<?php echo esc_url( $mbre_photo['src'] ); ?>" data-mbre-index="<?php echo esc_attr( (string) $mbre_index ); ?>" data-wp-on--click="actions.open">
				<?php echo wp_get_attachment_image( $mbre_ids[ $mbre_index ], 'large', false, $mbre_image ); ?>
				<?php if ( 0 === $mbre_index && $mbre_total > 1 ) { ?>
					<?php /* translators: %d: number of photos. */ ?>
					<span class="mbre-property-gallery__count" aria-hidden="true"><?php echo esc_html( sprintf( _n( '%d photo', '%d photos', $mbre_total, 'mb-real-estate' ), $mbre_total ) ); ?></span>
				<?php } ?>
				<?php if ( $mbre_has_more ) { ?>
					<span class="mbre-property-gallery__more">
						<?php
						/* translators: %d: number of photos, always more than five. */
						echo esc_html( sprintf( _n( 'All %d photo', 'All %d photos', $mbre_total, 'mb-real-estate' ), $mbre_total ) );
						?>
					</span>
				<?php } ?>
			</a>
		<?php } ?>
	</div>
	<?php if ( $mbre_total > 0 ) { ?>
		<dialog class="mbre-property-gallery__viewer" aria-label="<?php esc_attr_e( 'Property photos', 'mb-real-estate' ); ?>" aria-describedby="<?php echo esc_attr( "$mbre_id-label" ); ?>" data-wp-watch="callbacks.syncViewer" data-wp-on--close="actions.handleClose" data-wp-on--keydown="actions.handleKey">
			<div class="mbre-property-gallery__bar">
				<span aria-hidden="true" data-wp-text="state.counter"></span>
				<span class="screen-reader-text" id="<?php echo esc_attr( "$mbre_id-label" ); ?>" aria-live="polite" aria-atomic="true" data-wp-text="state.label"></span>
				<button class="mbre-property-gallery__button" type="button" aria-label="<?php esc_attr_e( 'Close', 'mb-real-estate' ); ?>" data-wp-on--click="actions.close">
					<svg class="mbre-property-gallery__icon" aria-hidden="true" width="24" height="24" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6L6 18"/></svg>
				</button>
			</div>
			<div class="mbre-property-gallery__stage">
				<template data-wp-each--index="context.nearby">
					<img class="mbre-property-gallery__photo" data-wp-bind--hidden="!state.isCurrent" data-wp-bind--alt="state.photo.alt" data-wp-bind--width="state.photo.width" data-wp-bind--height="state.photo.height" data-wp-bind--sizes="state.photo.sizes" data-wp-bind--srcset="state.photo.srcset" data-wp-bind--src="state.photo.src">
				</template>
				<?php if ( $mbre_total > 1 ) { ?>
					<button class="mbre-property-gallery__button mbre-property-gallery__button--previous" type="button" aria-label="<?php esc_attr_e( 'Previous photo', 'mb-real-estate' ); ?>" data-wp-on--click="actions.showPrevious">
						<svg class="mbre-property-gallery__icon" aria-hidden="true" width="24" height="24" viewBox="0 0 24 24"><path d="M15 5l-7 7 7 7"/></svg>
					</button>
					<button class="mbre-property-gallery__button mbre-property-gallery__button--next" type="button" aria-label="<?php esc_attr_e( 'Next photo', 'mb-real-estate' ); ?>" data-wp-on--click="actions.showNext">
						<svg class="mbre-property-gallery__icon" aria-hidden="true" width="24" height="24" viewBox="0 0 24 24"><path d="M9 5l7 7-7 7"/></svg>
					</button>
				<?php } ?>
			</div>
		</dialog>
	<?php } ?>
</section>

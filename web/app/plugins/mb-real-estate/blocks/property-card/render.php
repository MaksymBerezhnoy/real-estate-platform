<?php
/**
 * Property card block template.
 *
 * @package MB\RealEstate
 *
 * @var WP_Block $block Block instance.
 */

declare( strict_types=1 );

use MB\RealEstate\Card\PropertyCardFactory;

defined( 'ABSPATH' ) || exit;

$mbre_card = ( new PropertyCardFactory() )->create( (int) ( $block->context['postId'] ?? 0 ) );

if ( null === $mbre_card ) {
	return;
}

$mbre_badge       = $mbre_card->is_sold ? 'sold' : $mbre_card->badge?->value;
$mbre_badge_label = $mbre_card->is_sold ? __( 'Sold', 'mb-real-estate' ) : $mbre_card->badge_label;
$mbre_class       = $mbre_card->is_sold ? 'mbre-property-card mbre-property-card--sold' : 'mbre-property-card';
$mbre_level       = $block->context['mbre/headingLevel'] ?? null;
$mbre_heading     = in_array( $mbre_level, array( 2, 3, 4, 5, 6 ), true ) ? "h$mbre_level" : 'h3';
$mbre_sizes       = $block->context['mbre/imageSizes'] ?? null;
$mbre_image       = array(
	'class' => 'mbre-property-card__image',
	'alt'   => $mbre_card->image_alt,
);

// The photo beside the text, for a narrow list.
if ( 'row' === ( $block->context['mbre/cardLayout'] ?? null ) ) {
	$mbre_class .= ' mbre-property-card--row';
}

// Without it WordPress assumes that the photo is as wide as the screen.
if ( is_string( $mbre_sizes ) && '' !== $mbre_sizes ) {
	$mbre_image['sizes'] = $mbre_sizes;
}
?>
<article <?php echo get_block_wrapper_attributes( array( 'class' => $mbre_class ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<<?php echo tag_escape( $mbre_heading ); ?> class="mbre-property-card__title">
		<a class="mbre-property-card__link" href="<?php echo esc_url( $mbre_card->url ); ?>"><span class="screen-reader-text"><?php echo esc_html( $mbre_card->title ); ?></span></a>
	</<?php echo tag_escape( $mbre_heading ); ?>>
	<div class="mbre-property-card__media">
		<?php if ( $mbre_card->image_id > 0 && wp_attachment_is_image( $mbre_card->image_id ) ) { ?>
			<?php echo wp_get_attachment_image( $mbre_card->image_id, 'medium_large', false, $mbre_image ); ?>
		<?php } else { ?>
			<svg class="mbre-property-card__icon mbre-property-card__placeholder" aria-hidden="true" width="48" height="48" viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><circle cx="12" cy="13.5" r="3.5"/><path d="M8 7l1.5-3h5L16 7"/></svg>
		<?php } ?>
		<?php if ( null !== $mbre_badge ) { ?>
			<span class="mbre-property-card__badge mbre-property-card__badge--<?php echo esc_attr( $mbre_badge ); ?>"><?php echo esc_html( $mbre_badge_label ); ?></span>
		<?php } ?>
		<?php if ( $mbre_card->photo_count > 0 ) { ?>
			<span class="mbre-property-card__photos">
				<svg class="mbre-property-card__icon" aria-hidden="true" width="14" height="14" viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><circle cx="12" cy="13.5" r="3.5"/><path d="M8 7l1.5-3h5L16 7"/></svg>
				<span aria-hidden="true"><?php echo esc_html( (string) $mbre_card->photo_count ); ?></span>
				<span class="screen-reader-text">
					<?php
					/* translators: %d: number of photos. */
					echo esc_html( sprintf( _n( '%d photo', '%d photos', $mbre_card->photo_count, 'mb-real-estate' ), $mbre_card->photo_count ) );
					?>
				</span>
			</span>
		<?php } ?>
	</div>
	<div class="mbre-property-card__body">
		<?php if ( '' !== $mbre_card->price ) { ?>
			<p class="mbre-property-card__row">
				<span class="mbre-property-card__price"><?php echo esc_html( $mbre_card->price ); ?></span>
				<?php if ( '' !== $mbre_card->price_per_meter ) { ?>
					<span class="mbre-property-card__note"><?php echo esc_html( $mbre_card->price_per_meter ); ?></span>
				<?php } ?>
			</p>
		<?php } ?>
		<?php if ( '' !== $mbre_card->rooms . $mbre_card->area . $mbre_card->floor ) { ?>
			<ul class="mbre-property-card__facts" role="list">
				<?php if ( '' !== $mbre_card->rooms ) { ?>
					<li><svg class="mbre-property-card__icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="M3 18v-7a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v7"/><path d="M3 15h18"/><path d="M7 9V7h10v2"/></svg><?php echo esc_html( $mbre_card->rooms ); ?></li>
				<?php } ?>
				<?php if ( '' !== $mbre_card->area ) { ?>
					<li><svg class="mbre-property-card__icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="2"/><path d="M9 4v4"/><path d="M4 15h4"/></svg><?php echo esc_html( $mbre_card->area ); ?></li>
				<?php } ?>
				<?php if ( '' !== $mbre_card->floor ) { ?>
					<li><svg class="mbre-property-card__icon" aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><rect x="6" y="3" width="12" height="18" rx="1"/><path d="M10 8h4"/><path d="M10 12h4"/><path d="M10 16h4"/></svg><?php echo esc_html( $mbre_card->floor ); ?></li>
				<?php } ?>
			</ul>
		<?php } ?>
		<?php if ( '' !== $mbre_card->address ) { ?>
			<p class="mbre-property-card__address"><?php echo esc_html( $mbre_card->address ); ?></p>
		<?php } ?>
		<?php if ( '' !== $mbre_card->agency . $mbre_card->age ) { ?>
			<p class="mbre-property-card__row mbre-property-card__footer">
				<?php if ( '' !== $mbre_card->agency ) { ?>
					<span><?php echo esc_html( $mbre_card->agency ); ?></span>
				<?php } ?>
				<?php if ( '' !== $mbre_card->age ) { ?>
					<span class="mbre-property-card__note"><?php echo esc_html( $mbre_card->age ); ?></span>
				<?php } ?>
			</p>
		<?php } ?>
	</div>
</article>

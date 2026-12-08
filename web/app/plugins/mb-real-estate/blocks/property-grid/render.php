<?php
/**
 * Property grid block template.
 *
 * @package MB\RealEstate
 *
 * @var array<string, mixed> $attributes Block attributes.
 * @var WP_Block             $block      Block instance.
 */

declare( strict_types=1 );

use MB\RealEstate\Card\CardCache;
use MB\RealEstate\Grid\GridImageSizes;
use MB\RealEstate\Grid\GridSort;
use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

$mbre_ids = ( new PropertyGridQuery() )->ids( (int) ( $attributes['count'] ?? 0 ), GridSort::from_attribute( $attributes['sort'] ?? null ) );

// The editor preview shows its own placeholder when the response is empty.
if ( array() === $mbre_ids && wp_is_serving_rest_request() ) {
	return;
}

CardCache::prime( $mbre_ids );

// The saved card is the template of every item. A grid without one, such as the editor preview, gets a default card.
$mbre_cards   = array_filter( $block->parsed_block['innerBlocks'] ?? array(), static fn ( array $inner_block ): bool => 'mbre/property-card' === $inner_block['blockName'] );
$mbre_card    = array_values( $mbre_cards )[0] ?? array(
	'blockName'    => 'mbre/property-card',
	'attrs'        => array(),
	'innerBlocks'  => array(),
	'innerHTML'    => '',
	'innerContent' => array(),
);
$mbre_context = array(
	'postType'          => Property::POST_TYPE,
	'mbre/headingLevel' => $attributes['headingLevel'] ?? null,
	'mbre/imageSizes'   => GridImageSizes::for_align( (string) ( $attributes['align'] ?? '' ) ),
);
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'mbre-property-grid' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<?php if ( array() !== $mbre_ids ) { ?>
		<ul class="mbre-property-grid__list" role="list">
			<?php foreach ( $mbre_ids as $mbre_id ) { ?>
				<li class="mbre-property-grid__item"><?php echo ( new WP_Block( $mbre_card, array( 'postId' => $mbre_id ) + $mbre_context ) )->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The card escapes its own output. ?></li>
			<?php } ?>
		</ul>
	<?php } ?>
</div>

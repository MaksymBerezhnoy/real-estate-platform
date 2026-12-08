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

if ( array() === $mbre_ids ) {
	return;
}

CardCache::prime( $mbre_ids );

$mbre_template = $block->parsed_block;

// The editor preview and a self-closing block in a theme template come without inner blocks.
if ( empty( $mbre_template['innerBlocks'] ) ) {
	$mbre_template = parse_blocks( '<!-- wp:mbre/property-grid --><!-- wp:mbre/property-card /--><!-- /wp:mbre/property-grid -->' )[0];
}

// As in core/post-template: an unregistered name renders the inner blocks without the grid itself.
$mbre_template['blockName'] = 'core/null';

$mbre_context = array(
	'postType'          => Property::POST_TYPE,
	'mbre/headingLevel' => $attributes['headingLevel'] ?? null,
	'mbre/imageSizes'   => GridImageSizes::for_align( (string) ( $attributes['align'] ?? '' ) ),
);
?>
<ul <?php echo get_block_wrapper_attributes( array( 'class' => 'mbre-property-grid' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?> role="list">
	<?php foreach ( $mbre_ids as $mbre_id ) { ?>
		<?php $mbre_item = new WP_Block( $mbre_template, array( 'postId' => $mbre_id ) + $mbre_context ); ?>
		<li class="mbre-property-grid__item"><?php echo $mbre_item->render( array( 'dynamic' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every inner block escapes its own output. ?></li>
	<?php } ?>
</ul>

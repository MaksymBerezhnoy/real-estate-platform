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
use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Grid\GridImageSizes;
use MB\RealEstate\Grid\GridSort;
use MB\RealEstate\Grid\GridStatus;
use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\Grid\SimilarProperties;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;

defined( 'ABSPATH' ) || exit;

$mbre_count        = PropertyGridQuery::clamp_count( (int) ( $attributes['count'] ?? 0 ) );
$mbre_sort         = GridSort::from_attribute( $attributes['sort'] ?? null );
$mbre_is_similar   = ! empty( $attributes['similar'] );
$mbre_show_filters = ! $mbre_is_similar && ! empty( $attributes['showFilters'] );
$mbre_level        = $attributes['headingLevel'] ?? null;
$mbre_wrapper      = array( 'class' => 'mbre-property-grid' );

if ( $mbre_is_similar ) {
	$mbre_search  = new PropertySearch( new IndexTable(), new IndexState(), new IndexLanguage() );
	$mbre_similar = ( new SimilarProperties( $mbre_search ) )->find( (int) ( $block->context['postId'] ?? 0 ), $mbre_count );

	if ( null === $mbre_similar ) {
		return;
	}

	$mbre_ids     = $mbre_similar['ids'];
	$mbre_all_url = $mbre_similar['url'];
	// The heading above the cards must not be the first level: that is the title of the page.
	$mbre_level = in_array( $mbre_level, array( 3, 4, 5, 6 ), true ) ? $mbre_level : 3;
} elseif ( $mbre_show_filters ) {
	$mbre_filters         = new GridFilters( wp_unslash( $_GET ), $mbre_sort ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only filters in a shareable link: nothing to protect with a nonce.
	$mbre_criteria        = $mbre_filters->criteria( $mbre_count );
	$mbre_result          = ( new PropertySearch( new IndexTable(), new IndexState(), new IndexLanguage() ) )->search( $mbre_criteria );
	$mbre_ids             = array_values( $mbre_result->ids ?? array() );
	$mbre_id              = wp_unique_prefixed_id( 'mbre-property-grid-' );
	$mbre_is_out_of_range = $mbre_criteria->page > max( 1, $mbre_result->total_pages ?? 1 );
	$mbre_found           = __( 'The search is not available right now', 'mb-real-estate' );

	if ( null !== $mbre_result ) {
		/* translators: %s: number of properties. */
		$mbre_found = sprintf( __( 'Properties found: %s', 'mb-real-estate' ), number_format_i18n( $mbre_result->total ) );
	}

	// The router replaces the whole block with the one from the new page: the ID must be the same there.
	$mbre_wrapper += array(
		'data-wp-interactive'         => 'mbre/property-grid',
		'data-wp-router-region'       => $mbre_id,
		'data-wp-context'             => (string) wp_json_encode(
			array(
				'id'       => $mbre_id,
				'text'     => $mbre_filters->values['text'],
				'floorMin' => $mbre_filters->values['floor_min'],
				'floorMax' => $mbre_filters->values['floor_max'],
				'found'    => $mbre_found,
				'isBusy'   => false,
				'isLive'   => false,
				'focusOn'  => '',
			),
			JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
		),
		'data-wp-watch'               => 'callbacks.followServer',
		// A page restored from the back-forward cache may have been left while loading.
		'data-wp-on-window--pageshow' => 'actions.restore',
	);

	GridStatus::send( null === $mbre_result, $mbre_is_out_of_range );
} else {
	$mbre_ids = ( new PropertyGridQuery() )->ids( $mbre_count, $mbre_sort );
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
	'mbre/headingLevel' => $mbre_level,
	'mbre/imageSizes'   => GridImageSizes::for_align( (string) ( $attributes['align'] ?? '' ) ),
);

// A card is empty when its property was unpublished after the index had been written.
$mbre_items = array_filter( array_map( static fn ( int $post_id ): string => ( new WP_Block( $mbre_card, array( 'postId' => $post_id ) + $mbre_context ) )->render(), $mbre_ids ) );

if ( $mbre_is_similar && array() === $mbre_items ) {
	return;
}
?>
<div <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<?php
	if ( $mbre_is_similar ) {
		require __DIR__ . '/header.php';
	}

	if ( $mbre_show_filters ) {
		require __DIR__ . '/filters.php';
		?>
		<div class="mbre-property-grid__results" role="region" tabindex="-1" aria-label="<?php esc_attr_e( 'Found properties', 'mb-real-estate' ); ?>" data-wp-bind--aria-busy="context.isBusy" data-wp-watch="callbacks.focusResults">
		<?php
		require __DIR__ . '/message.php';
	}
	?>
	<?php if ( array() !== $mbre_items ) { ?>
		<ul class="mbre-property-grid__list" role="list">
			<?php foreach ( $mbre_items as $mbre_item ) { ?>
				<li class="mbre-property-grid__item"><?php echo $mbre_item; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The card escapes its own output. ?></li>
			<?php } ?>
		</ul>
	<?php } ?>
	<?php
	if ( $mbre_show_filters ) {
		require __DIR__ . '/pagination.php';
		echo '</div>';
	}
	?>
</div>

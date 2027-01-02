<?php
/**
 * Property grid block template.
 *
 * @package MB\RealEstate
 *
 * @var MB\RealEstate\Grid\GridView $mbre_grid Data of the grid, see MB\RealEstate\Grid\PropertyGrid.
 */

declare( strict_types=1 );

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Meta\MetaKey;

defined( 'ABSPATH' ) || exit;

$mbre_items   = $mbre_grid->items;
$mbre_panel   = $mbre_grid->panel;
$mbre_all_url = $mbre_grid->all_url;
$mbre_wrapper = array( 'class' => 'mbre-property-grid' );

if ( null !== $mbre_panel ) {
	$mbre_id              = $mbre_panel->id;
	$mbre_filters         = $mbre_panel->filters;
	$mbre_criteria        = $mbre_panel->criteria;
	$mbre_result          = $mbre_panel->result;
	$mbre_found           = $mbre_panel->found();
	$mbre_map_url         = $mbre_panel->map_url();
	$mbre_is_out_of_range = $mbre_panel->is_out_of_range();

	$mbre_max_floor     = MetaKey::Floor->range()[1];
	$mbre_wrong_floors  = $mbre_filters->wrong_floors();
	$mbre_floors        = array(
		'floor_min' => array(
			'key'   => 'floorMin',
			'label' => _x( 'from', 'floor range', 'mb-real-estate' ),
			/* translators: %d: highest floor. "from" is the label of the field. */
			'error' => sprintf( __( 'Floor “from”: enter a whole number from 1 to %d.', 'mb-real-estate' ), $mbre_max_floor ),
		),
		'floor_max' => array(
			'key'   => 'floorMax',
			'label' => _x( 'to', 'floor range', 'mb-real-estate' ),
			/* translators: %d: highest floor. "to" is the label of the field. */
			'error' => sprintf( __( 'Floor “to”: enter a whole number from 1 to %d.', 'mb-real-estate' ), $mbre_max_floor ),
		),
	);
	$mbre_floor_context = array();

	foreach ( $mbre_floors as $mbre_field => $mbre_floor ) {
		$mbre_is_wrong = isset( $mbre_wrong_floors[ $mbre_field ] );

		// The panel shows a refused floor next to its error; the search and the links do not get it.
		$mbre_floor_context[ $mbre_floor['key'] ]            = $mbre_wrong_floors[ $mbre_field ] ?? $mbre_filters->values[ $mbre_field ];
		$mbre_floor_context['errors'][ $mbre_floor['key'] ]  = $mbre_is_wrong ? $mbre_floor['error'] : '';
		$mbre_floor_context['invalid'][ $mbre_floor['key'] ] = $mbre_is_wrong ? true : null;
	}

	// What the AI mode of the search form can say about the catalog it has opened. Never a text from its answer.
	wp_interactivity_state(
		'mbre/property-grid',
		array(
			'notices' => array(
				'parsed'       => __( 'Your request was turned into the filters below. Change any of them if they are not what you meant.', 'mb-real-estate' ),
				'unrecognised' => __( 'No filters were found in your request, so it was searched as text.', 'mb-real-estate' ),
				'unavailable'  => __( 'The AI search is not available right now, so your request was searched as text.', 'mb-real-estate' ),
				'plain'        => __( 'Your request was searched as text.', 'mb-real-estate' ),
				'empty'        => __( 'Nothing to search by was found in your request, so the whole catalog is shown.', 'mb-real-estate' ),
			),
		)
	);

	$mbre_lists = array();

	foreach ( array( 'type', 'district', 'price_min', 'price_max', 'area_min', 'area_max', 'rooms', 'sort' ) as $mbre_field ) {
		$mbre_lists[ GridFilters::name( $mbre_field ) ] = $mbre_filters->values[ $mbre_field ];
	}

	// The router replaces the whole block with the one from the new page: the ID must be the same there.
	$mbre_wrapper += array(
		'data-wp-interactive'         => 'mbre/property-grid',
		'data-wp-router-region'       => $mbre_id,
		'data-wp-context'             => (string) wp_json_encode(
			array(
				'id'      => $mbre_id,
				'text'    => $mbre_filters->values['text'],
				'lists'   => $mbre_lists,
				'found'   => $mbre_found,
				'isBusy'  => false,
				'isLive'  => false,
				// The visitor has to see the error of a floor.
				'isOpen'  => array() !== $mbre_wrong_floors,
				'focusOn' => '',
				// How the search form of another page has understood a phrase, see callbacks.showNotice.
				'notice'  => '',
			) + $mbre_floor_context,
			JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
		),
		'data-wp-watch'               => 'callbacks.followServer',
		// A page restored from the back-forward cache may have been left while loading.
		'data-wp-on-window--pageshow' => 'actions.restore',
		'data-wp-on-window--popstate' => 'actions.leave',
	);
}
?>
<div <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<?php
	if ( null !== $mbre_all_url ) {
		$mbre_level = $mbre_grid->heading_level;
		require __DIR__ . '/header.php';
	}

	if ( null !== $mbre_panel ) {
		require __DIR__ . '/filters.php';
		?>
		<div class="mbre-property-grid__results" role="region" tabindex="-1" aria-label="<?php esc_attr_e( 'Found properties', 'mb-real-estate' ); ?>" data-wp-bind--aria-busy="context.isBusy" data-wp-watch="callbacks.focusResults">
			<?php // Shown by the shared style while the region is busy. ?>
			<div class="mbre-waiting-bar" aria-hidden="true"></div>
		<?php
		require __DIR__ . '/message.php';
	}
	?>
	<?php if ( array() !== $mbre_items ) { ?>
		<ul class="mbre-property-grid__list" role="list" data-mbre-cards<?php echo $mbre_grid->is_row ? ' data-wp-interactive="mbre/property-grid" data-wp-on--focusin="actions.showCard"' : ''; ?>>
			<?php foreach ( $mbre_items as $mbre_item ) { ?>
				<li class="mbre-property-grid__item"><?php echo $mbre_item; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The card escapes its own output. ?></li>
			<?php } ?>
		</ul>
	<?php } ?>
	<?php
	if ( null !== $mbre_panel ) {
		require __DIR__ . '/pagination.php';
		echo '</div>';
	}
	?>
</div>

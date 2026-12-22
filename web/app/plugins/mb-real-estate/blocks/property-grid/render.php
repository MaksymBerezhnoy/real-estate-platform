<?php
/**
 * Property grid block template.
 *
 * @package MB\RealEstate
 *
 * @var MB\RealEstate\Grid\GridView $mbre_grid Data of the grid, see MB\RealEstate\Grid\PropertyGrid.
 */

declare( strict_types=1 );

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
	$mbre_is_out_of_range = $mbre_panel->is_out_of_range();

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
		<?php
		require __DIR__ . '/message.php';
	}
	?>
	<?php if ( array() !== $mbre_items ) { ?>
		<ul class="mbre-property-grid__list" role="list" data-mbre-cards>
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

<?php
/**
 * Message of the property grid with the filter panel, shown instead of an empty list.
 *
 * @package MB\RealEstate
 *
 * @var MB\RealEstate\Grid\GridFilters         $mbre_filters  Filters.
 * @var bool                                   $mbre_is_out_of_range Whether the page is after the last one.
 * @var MB\RealEstate\Search\SearchResult|null $mbre_result   Search result, null when the index cannot answer.
 * @var array<int, string>                     $mbre_items    Rendered cards.
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

if ( array() !== $mbre_items ) {
	return;
}
?>
<div class="mbre-property-grid__message">
	<?php if ( null === $mbre_result ) { ?>
		<p class="mbre-property-grid__message-title"><?php esc_html_e( 'Please try again in a few minutes', 'mb-real-estate' ); ?></p>
	<?php } elseif ( $mbre_is_out_of_range ) { ?>
		<p class="mbre-property-grid__message-title"><?php esc_html_e( 'This page does not exist', 'mb-real-estate' ); ?></p>
		<p><a href="<?php echo esc_url( $mbre_filters->url( 1 ) ); ?>" data-wp-on--click="actions.changePage"><?php esc_html_e( 'Go to the first page', 'mb-real-estate' ); ?></a></p>
	<?php } elseif ( $mbre_result->total > 0 ) { ?>
		<p class="mbre-property-grid__message-title"><?php esc_html_e( 'The properties on this page are no longer available', 'mb-real-estate' ); ?></p>
	<?php } elseif ( $mbre_filters->is_active() ) { ?>
		<p class="mbre-property-grid__message-title"><?php esc_html_e( 'No properties match these filters', 'mb-real-estate' ); ?></p>
		<?php if ( '' !== $mbre_filters->values['price_max'] . $mbre_filters->values['district'] ) { ?>
			<p><?php esc_html_e( 'Try a higher price or another district.', 'mb-real-estate' ); ?></p>
		<?php } elseif ( '' !== $mbre_filters->values['text'] ) { ?>
			<p><?php esc_html_e( 'Try other words or fewer filters.', 'mb-real-estate' ); ?></p>
		<?php } else { ?>
			<p><?php esc_html_e( 'Try fewer filters.', 'mb-real-estate' ); ?></p>
		<?php } ?>
		<p><a href="<?php echo esc_url( $mbre_filters->reset_url() ); ?>" data-wp-on--click="actions.reset"><?php esc_html_e( 'Reset the filters', 'mb-real-estate' ); ?></a></p>
	<?php } else { ?>
		<p class="mbre-property-grid__message-title"><?php esc_html_e( 'There are no properties yet', 'mb-real-estate' ); ?></p>
	<?php } ?>
</div>

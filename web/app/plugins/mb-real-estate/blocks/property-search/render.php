<?php
/**
 * Property search block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

$mbre_url = get_post_type_archive_link( Property::POST_TYPE );

if ( ! $mbre_url ) {
	return;
}

// With plain permalinks the archive is ?post_type=..., and a GET form replaces the query string of its address.
wp_parse_str( (string) wp_parse_url( $mbre_url, PHP_URL_QUERY ), $mbre_hidden );

// The labels are hidden here, so the first option of each list says what it is about.
$mbre_selects = array(
	'district'  => array(
		'label'   => __( 'District', 'mb-real-estate' ),
		'options' => GridFilters::districts(),
	),
	'type'      => array(
		'label'   => __( 'Property type', 'mb-real-estate' ),
		'options' => GridFilters::types(),
	),
	'rooms'     => array(
		'label'   => __( 'Number of rooms', 'mb-real-estate' ),
		'options' => array( '' => __( 'Rooms: all', 'mb-real-estate' ) ) + GridFilters::rooms(),
	),
	'price_max' => array(
		'label'   => __( 'Price to', 'mb-real-estate' ),
		'options' => GridFilters::highest_prices(),
	),
);

$mbre_id      = wp_unique_prefixed_id( 'mbre-property-search-' );
$mbre_wrapper = array(
	'class'           => 'mbre-property-search',
	'aria-labelledby' => "$mbre_id-title",
);
?>
<form <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?> role="search" method="get" action="<?php echo esc_url( $mbre_url ); ?>">
	<p class="mbre-property-search__title" id="<?php echo esc_attr( "$mbre_id-title" ); ?>"><?php esc_html_e( 'Search by parameters', 'mb-real-estate' ); ?></p>
	<?php foreach ( $mbre_hidden as $mbre_name => $mbre_value ) { ?>
		<input type="hidden" name="<?php echo esc_attr( (string) $mbre_name ); ?>" value="<?php echo esc_attr( $mbre_value ); ?>">
	<?php } ?>
	<div class="mbre-property-search__fields">
		<label class="screen-reader-text" for="<?php echo esc_attr( "$mbre_id-text" ); ?>"><?php esc_html_e( 'Search by district, street or title', 'mb-real-estate' ); ?></label>
		<input class="mbre-property-search__control" id="<?php echo esc_attr( "$mbre_id-text" ); ?>" type="search" name="<?php echo esc_attr( GridFilters::PREFIX . 'text' ); ?>" placeholder="<?php esc_attr_e( 'District, street or title', 'mb-real-estate' ); ?>">
		<?php foreach ( $mbre_selects as $mbre_field => $mbre_select ) { ?>
			<label class="screen-reader-text" for="<?php echo esc_attr( "$mbre_id-$mbre_field" ); ?>"><?php echo esc_html( $mbre_select['label'] ); ?></label>
			<select class="mbre-property-search__control" id="<?php echo esc_attr( "$mbre_id-$mbre_field" ); ?>" name="<?php echo esc_attr( GridFilters::PREFIX . $mbre_field ); ?>">
				<?php foreach ( $mbre_select['options'] as $mbre_value => $mbre_text ) { ?>
					<option value="<?php echo esc_attr( (string) $mbre_value ); ?>"><?php echo esc_html( $mbre_text ); ?></option>
				<?php } ?>
			</select>
		<?php } ?>
		<button class="mbre-property-search__button wp-element-button" type="submit"><?php esc_html_e( 'Search', 'mb-real-estate' ); ?></button>
	</div>
</form>

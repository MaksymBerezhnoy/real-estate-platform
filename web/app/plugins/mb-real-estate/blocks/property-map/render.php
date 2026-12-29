<?php
/**
 * Property map block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Search\IndexLanguage;

defined( 'ABSPATH' ) || exit;

// The search refuses an area outside this box, so the map never leaves it.
list( $mbre_west, $mbre_south, $mbre_east, $mbre_north ) = PropertiesController::POLYGON_BOUNDS;

$mbre_wrapper = array(
	'class'               => 'mbre-property-map',
	'data-wp-interactive' => 'mbre/property-map',
	'data-wp-context'     => (string) wp_json_encode(
		array(
			// The centre of Kyiv, latitude and longitude.
			'center'   => array( 50.4501, 30.5234 ),
			'zoom'     => 11,
			// The last zoom level the tile server has.
			'maxZoom'  => 19,
			// The south-west and the north-east corners, latitude first.
			'bounds'   => array( array( $mbre_south, $mbre_west ), array( $mbre_north, $mbre_east ) ),
			'restUrl'  => rest_url( 'mbre/v1/properties' ),
			'language' => ( new IndexLanguage() )->current(),
			// For the numbers in the texts.
			'locale'   => str_replace( '_', '-', determine_locale() ),
			// Markers of one answer: more price labels than this cover each other.
			'perPage'  => 50,
			'texts'    => array(
				'zoomIn'      => __( 'Zoom in', 'mb-real-estate' ),
				'zoomOut'     => __( 'Zoom out', 'mb-real-estate' ),
				// The library prints it as HTML.
				'attribution' => sprintf(
					/* translators: %s: OpenStreetMap, a link. */
					esc_html__( '© %s contributors', 'mb-real-estate' ),
					'<a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
				),
				'library'     => __( 'A JavaScript library for interactive maps', 'mb-real-estate' ),
				/* translators: %s: price in thousands of dollars, a whole number. */
				'thousands'   => __( '$%sK', 'mb-real-estate' ),
				/* translators: %s: price in millions of dollars, such as 1.2. */
				'millions'    => __( '$%sM', 'mb-real-estate' ),
				/* translators: 1: number of properties in the visible area, 2: number of them shown on the map. */
				'capped'      => __( 'Properties in this area: %1$s, %2$s shown. Zoom in to see the others.', 'mb-real-estate' ),
				/* translators: %s: number of properties. */
				'found'       => __( 'Properties in this area: %s.', 'mb-real-estate' ),
				'none'        => __( 'No properties in this area. Move the map or zoom out.', 'mb-real-estate' ),
				'failed'      => __( 'The properties could not be loaded.', 'mb-real-estate' ),
				'failedKept'  => __( 'The properties of this area could not be loaded. The map still shows the previous ones.', 'mb-real-estate' ),
			),
		),
		JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
	),
);
?>
<div <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<div class="mbre-property-map__main">
		<?php // The library makes this element a keyboard stop, so it has the role and the name. ?>
		<div class="mbre-property-map__canvas" role="region" aria-label="<?php esc_attr_e( 'Map', 'mb-real-estate' ); ?>" data-wp-init="callbacks.showMap" data-wp-watch="callbacks.drawMarkers" data-wp-bind--aria-busy="state.isLoading"></div>
		<?php // Says how many properties the area has. Empty until the first answer. ?>
		<div class="mbre-property-map__status">
			<p class="mbre-property-map__notice" role="status" data-wp-text="state.notice"></p>
			<button class="mbre-property-map__retry" type="button" hidden data-wp-init="callbacks.keepRetry" data-wp-bind--hidden="!state.hasFailed" data-wp-on--click="actions.retry"><?php esc_html_e( 'Try again', 'mb-real-estate' ); ?></button>
		</div>
	</div>
	<aside class="mbre-property-map__list" aria-label="<?php esc_attr_e( 'Properties on the map', 'mb-real-estate' ); ?>">
		<p class="mbre-property-map__empty"><?php esc_html_e( 'The properties on the map will be listed here.', 'mb-real-estate' ); ?></p>
	</aside>
</div>

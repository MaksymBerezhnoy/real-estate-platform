<?php
/**
 * Property map block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

$mbre_wrapper = array(
	'class'               => 'mbre-property-map',
	'data-wp-interactive' => 'mbre/property-map',
	'data-wp-context'     => (string) wp_json_encode(
		array(
			// The centre of Kyiv, latitude and longitude.
			'center'  => array( 50.4501, 30.5234 ),
			'zoom'    => 11,
			// The last zoom level the tile server has.
			'maxZoom' => 19,
			'texts'   => array(
				'zoomIn'      => __( 'Zoom in', 'mb-real-estate' ),
				'zoomOut'     => __( 'Zoom out', 'mb-real-estate' ),
				// The library prints it as HTML.
				'attribution' => sprintf(
					/* translators: %s: OpenStreetMap, a link. */
					esc_html__( '© %s contributors', 'mb-real-estate' ),
					'<a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
				),
			),
		),
		JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
	),
);
?>
<div <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<?php // The library makes this element a keyboard stop, so it has the role and the name. ?>
	<div class="mbre-property-map__canvas" role="region" aria-label="<?php esc_attr_e( 'Map', 'mb-real-estate' ); ?>" data-wp-init="callbacks.showMap"></div>
	<aside class="mbre-property-map__list" aria-label="<?php esc_attr_e( 'Properties on the map', 'mb-real-estate' ); ?>">
		<p class="mbre-property-map__empty"><?php esc_html_e( 'The properties on the map will be listed here.', 'mb-real-estate' ); ?></p>
	</aside>
</div>

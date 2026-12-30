<?php
/**
 * Property map block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Search\IndexLanguage;

defined( 'ABSPATH' ) || exit;

// The search refuses an area outside this box, so the map never leaves it.
list( $mbre_west, $mbre_south, $mbre_east, $mbre_north ) = PropertiesController::POLYGON_BOUNDS;

// The cards of the list come from the search, after the page: their stylesheet has to be on it already.
array_map( 'wp_enqueue_style', WP_Block_Type_Registry::get_instance()->get_registered( 'mbre/property-card' )->style_handles ?? array() );

// What the server knows of the state: without it the "Draw area" button would lose aria-pressed until the script starts.
wp_interactivity_state( 'mbre/property-map', array( 'isDrawing' => false ) );

$mbre_wrapper = array(
	'class'               => 'mbre-property-map',
	'data-wp-interactive' => 'mbre/property-map',
	// Escape drops a drawing, Enter on the map marks a corner.
	'data-wp-on--keydown' => 'actions.pressKey',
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
				'capped'      => __( 'Properties in this area: %1$s, %2$s shown on the map. Zoom in to see the others.', 'mb-real-estate' ),
				/* translators: %s: number of properties. */
				'found'       => __( 'Properties in this area: %s.', 'mb-real-estate' ),
				'none'        => __( 'No properties in this area. Move the map or zoom out.', 'mb-real-estate' ),
				'failed'      => __( 'The properties could not be loaded.', 'mb-real-estate' ),
				/* translators: %s: number of properties in the list. */
				'showAll'     => __( 'Show all %s', 'mb-real-estate' ),
				'failedKept'  => __( 'The properties of this area could not be loaded. The map still shows the previous ones.', 'mb-real-estate' ),
				// The same three texts while the search is limited to a drawn area.
				'area'        => array(
					/* translators: 1: number of properties in the drawn area, 2: number of them shown on the map. */
					'capped' => __( 'Properties in the drawn area: %1$s, the %2$s newest shown on the map. Draw a smaller area to see the others.', 'mb-real-estate' ),
					/* translators: %s: number of properties. */
					'found'  => __( 'Properties in the drawn area: %s.', 'mb-real-estate' ),
					'none'   => __( 'No properties in the drawn area. Draw a larger area or clear it.', 'mb-real-estate' ),
				),
				'drawTouch'   => __( 'Tap the map to mark the corners of the area, then choose “Done”.', 'mb-real-estate' ),
				'drawHint'    => __( 'Mark the corners of the area: click the map, or move it with the arrow keys and press Enter to mark its centre. Then choose “Done”. Escape cancels.', 'mb-real-estate' ),
				/* translators: %s: number of corners of the area marked so far. */
				'drawPoints'  => __( 'Corners marked: %s. Choose “Done” after the last one.', 'mb-real-estate' ),
				'tooFew'      => __( 'An area needs at least three corners, so the search has not changed.', 'mb-real-estate' ),
				'crossing'    => __( 'The outline crosses itself, so the search has not changed. Draw the area again.', 'mb-real-estate' ),
			),
		),
		JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
	),
);
?>
<div <?php echo get_block_wrapper_attributes( $mbre_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escapes every attribute itself. ?>>
	<div class="mbre-property-map__main">
		<?php // The class is not on the map element: the directive would rewrite the classes the library puts there. ?>
		<div class="mbre-property-map__stage" data-wp-class--mbre-property-map__stage--drawing="state.isDrawing">
			<?php // Before the map in the page, so the keyboard reaches the button first. ?>
			<div class="mbre-property-map__tools">
				<button class="mbre-property-map__tool" type="button" aria-pressed="false" data-wp-init="callbacks.keepDrawButton" data-wp-bind--aria-pressed="state.isDrawing" data-wp-on--click="actions.draw"><?php esc_html_e( 'Draw area', 'mb-real-estate' ); ?></button>
			</div>
			<?php // The library makes this element a keyboard stop, so it has the role and the name. A second "watch" needs an ID after three hyphens. ?>
			<div class="mbre-property-map__canvas" role="region" aria-label="<?php esc_attr_e( 'Map', 'mb-real-estate' ); ?>" data-wp-init="callbacks.showMap" data-wp-watch="callbacks.drawMarkers" data-wp-watch---area="callbacks.drawArea" data-wp-bind--aria-busy="state.isLoading"></div>
			<?php // After the map in the page: the Tab key goes from the map on to "Done". ?>
			<div class="mbre-property-map__tools mbre-property-map__tools--below">
				<button class="mbre-property-map__tool mbre-property-map__tool--primary" type="button" hidden data-wp-init="callbacks.keepTool" data-wp-bind--hidden="!state.isDrawing" data-wp-on--click="actions.finish"><?php esc_html_e( 'Done', 'mb-real-estate' ); ?></button>
				<button class="mbre-property-map__tool" type="button" hidden data-wp-init="callbacks.keepClearButton" data-wp-bind--hidden="!state.canClear" data-wp-on--click="actions.clear"><?php esc_html_e( 'Clear area', 'mb-real-estate' ); ?></button>
				<?php // About a drawing, where the visitor looks. A copy for the eyes: the same text is announced by the status below. A press on it does not take the focus away from the block, which hears Escape. ?>
				<p class="mbre-property-map__hint" aria-hidden="true" hidden data-wp-init="callbacks.keepTool" data-wp-bind--hidden="!state.hint" data-wp-on--mousedown="actions.keepFocus" data-wp-text="state.hint"></p>
			</div>
		</div>
	</div>
	<aside class="mbre-property-map__list" aria-label="<?php esc_attr_e( 'Properties on the map', 'mb-real-estate' ); ?>">
		<?php // Says how many properties the area has and how many of them are listed. Empty until the first answer. ?>
		<div class="mbre-property-map__status">
			<?php // The first part is shown over the map, and here it is only announced. ?>
			<p class="mbre-property-map__notice" role="status"><span class="mbre-property-map__spoken" data-wp-text="state.hint"></span> <span data-wp-text="state.notice"></span></p>
			<button class="mbre-property-map__retry" type="button" hidden data-wp-init="callbacks.keepRetry" data-wp-bind--hidden="!state.canRetry" data-wp-on--click="actions.retry"><?php esc_html_e( 'Try again', 'mb-real-estate' ); ?></button>
		</div>
		<p class="mbre-property-map__waiting" hidden data-wp-bind--hidden="!state.isWaiting"><?php esc_html_e( 'Loading the properties…', 'mb-real-estate' ); ?></p>
		<?php // The script fills it with the cards of the answer that draws the markers. ?>
		<ul class="mbre-property-map__cards" role="list" aria-label="<?php esc_attr_e( 'Properties in this area', 'mb-real-estate' ); ?>" hidden data-wp-watch="callbacks.drawList" data-wp-bind--hidden="!state.hasCards" data-wp-bind--aria-busy="state.isLoading" data-wp-class--mbre-property-map__cards--stale="state.isLoading"></ul>
		<?php // Under the map the list starts with its first cards; beside it the stylesheet hides the button. ?>
		<button class="mbre-property-map__more" type="button" hidden data-wp-init="callbacks.keepMore" data-wp-bind--hidden="!state.hasMore" data-wp-on--click="actions.showAll" data-wp-text="state.moreLabel"></button>
		<noscript>
			<p class="mbre-property-map__empty"><?php esc_html_e( 'The map and the list of its properties need JavaScript.', 'mb-real-estate' ); ?> <a href="<?php echo esc_url( (string) get_post_type_archive_link( Property::POST_TYPE ) ); ?>"><?php esc_html_e( 'Open the catalog', 'mb-real-estate' ); ?></a></p>
		</noscript>
	</aside>
</div>

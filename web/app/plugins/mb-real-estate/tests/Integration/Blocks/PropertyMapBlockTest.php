<?php
/**
 * Tests for the property map block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Rest\PropertiesController;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\SearchCriteria;
use WP_Block_Type_Registry;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Property map block tests. They render the source template, so no build is needed.
 */
final class PropertyMapBlockTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Registers the source blocks.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();
	}

	/**
	 * Puts the built blocks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		parent::tear_down();
	}

	/**
	 * The block is registered with a script module and the stylesheet of the map, both only for the front end.
	 *
	 * @return void
	 */
	public function test_registration(): void {
		$block = WP_Block_Type_Registry::get_instance()->get_registered( 'mbre/property-map' );

		$this->assertNotNull( $block );
		$this->assertTrue( $block->supports['interactivity'] );
		$this->assertCount( 1, $block->view_script_module_ids );
		$this->assertCount( 1, $block->view_style_handles );
	}

	/**
	 * The wrapper names the store and carries what the script needs: where Kyiv is, the box and the address of the search, and the texts.
	 *
	 * @return void
	 */
	public function test_context(): void {
		$tags = new WP_HTML_Tag_Processor( do_blocks( '<!-- wp:mbre/property-map /-->' ) );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'wp-block-mbre-property-map' ) ) );
		$this->assertTrue( $tags->has_class( 'alignwide' ) );
		$this->assertSame( 'mbre/property-map', $tags->get_attribute( 'data-wp-interactive' ) );
		$this->assertSame( 'actions.pressKey', $tags->get_attribute( 'data-wp-on--keydown' ), 'Escape and Enter are heard in the whole block.' );

		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		$this->assertSame( array( 'center', 'zoom', 'maxZoom', 'bounds', 'restUrl', 'language', 'locale', 'perPage', 'texts' ), array_keys( $context ) );
		$this->assertEqualsWithDelta( array( 50.45, 30.52 ), $context['center'], 0.01, 'Latitude, then longitude, of Kyiv.' );

		list( $west, $south, $east, $north ) = PropertiesController::POLYGON_BOUNDS;
		$this->assertSame( array( array( $south, $west ), array( $north, $east ) ), $context['bounds'], 'The box of the search, latitude first.' );
		$this->assertTrue( $south < $context['center'][0] && $context['center'][0] < $north && $west < $context['center'][1] && $context['center'][1] < $east, 'The map starts inside the box.' );

		$this->assertSame( rest_url( 'mbre/v1/properties' ), $context['restUrl'] );
		$this->assertSame( ( new IndexLanguage() )->current(), $context['language'] );
		$this->assertSame( 'en-US', $context['locale'] );
		$this->assertGreaterThan( 0, $context['perPage'] );
		$this->assertLessThanOrEqual( SearchCriteria::MAX_PER_PAGE, $context['perPage'], 'The search gives the markers in one page.' );
		$this->assertSame(
			array(
				'zoomIn'      => 'Zoom in',
				'zoomOut'     => 'Zoom out',
				'attribution' => '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
				'library'     => 'A JavaScript library for interactive maps',
				'thousands'   => '$%sK',
				'millions'    => '$%sM',
				'capped'      => 'Properties in this area: %1$s, %2$s shown on the map. Zoom in to see the others.',
				'found'       => 'Properties in this area: %s.',
				'none'        => 'No properties in this area. Move the map or zoom out.',
				'failed'      => 'The properties could not be loaded.',
				'showAll'     => 'Show all %s',
				'failedKept'  => 'The properties of this area could not be loaded. The map still shows the previous ones.',
				'area'        => array(
					'capped' => 'Properties in the drawn area: %1$s, the %2$s newest shown on the map. Draw a smaller area to see the others.',
					'found'  => 'Properties in the drawn area: %s.',
					'none'   => 'No properties in the drawn area. Draw a larger area or clear it.',
				),
				'drawTouch'   => 'Tap the map to mark the corners of the area, then choose “Done”.',
				'drawHint'    => 'Mark the corners of the area: click the map, or move it with the arrow keys and press Enter to mark its centre. Then choose “Done”. Escape cancels.',
				'drawPoints'  => 'Corners marked: %s. Choose “Done” after the last one.',
				'tooFew'      => 'An area needs at least three corners, so the search has not changed.',
				'crossing'    => 'The outline crosses itself, so the search has not changed. Draw the area again.',
			),
			$context['texts']
		);
	}

	/**
	 * The buttons of the area come before the map: one starts a drawing and says whether it is on, two are hidden until they apply.
	 *
	 * @return void
	 */
	public function test_area_buttons(): void {
		$html = do_blocks( '<!-- wp:mbre/property-map /-->' );
		$tags = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-property-map__stage' ) ) );
		$this->assertSame( 'state.isDrawing', $tags->get_attribute( 'data-wp-class--mbre-property-map__stage--drawing' ) );

		$buttons = array(
			'Draw area'  => array( 'actions.draw', null, 'callbacks.keepDrawButton' ),
			'Done'       => array( 'actions.finish', '!state.isDrawing', 'callbacks.keepTool' ),
			'Clear area' => array( 'actions.clear', '!state.canClear', 'callbacks.keepClearButton' ),
		);

		foreach ( $buttons as $name => list( $action, $hidden, $init ) ) {
			$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'button' ) ) );
			$this->assertSame( array( 'button', $action ), array( $tags->get_attribute( 'type' ), $tags->get_attribute( 'data-wp-on--click' ) ), $name );
			$this->assertSame( $hidden, $tags->get_attribute( 'data-wp-bind--hidden' ), $name );
			$this->assertSame( null !== $hidden, null !== $tags->get_attribute( 'hidden' ), $name );
			$this->assertSame( $init, $tags->get_attribute( 'data-wp-init' ), $name . ': no price label goes under the button.' );
			$this->assertStringContainsString( '>' . $name . '</button>', $html );
		}

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-property-map__hint' ) ) );
		$this->assertSame( array( 'state.hint', '!state.hint', 'callbacks.keepTool' ), array( $tags->get_attribute( 'data-wp-text' ), $tags->get_attribute( 'data-wp-bind--hidden' ), $tags->get_attribute( 'data-wp-init' ) ) );
		$this->assertSame( 'actions.keepFocus', $tags->get_attribute( 'data-wp-on--mousedown' ), 'A press on the text leaves the focus in the block.' );
		$this->assertSame( array( 'true', true ), array( $tags->get_attribute( 'aria-hidden' ), $tags->get_attribute( 'hidden' ) ), 'A copy for the eyes: the text under the map is the one announced.' );

		$this->assertStringContainsString( 'aria-pressed="false" data-wp-init="callbacks.keepDrawButton" data-wp-bind--aria-pressed="state.isDrawing"', $html, 'The server knows that nothing is drawn yet.' );
		$this->assertSame( 1, substr_count( $html, 'role="status"' ) );
		$this->assertLessThan( strpos( $html, 'mbre-property-map__canvas' ), strpos( $html, '>Draw area<' ), 'The keyboard reaches "Draw area" before the map.' );
		$this->assertGreaterThan( strpos( $html, 'mbre-property-map__canvas' ), strpos( $html, '>Done<' ), 'The Tab key goes from the map on to "Done".' );
	}

	/**
	 * The map element starts the script and follows the state, and the text at the top of the list is announced.
	 *
	 * @return void
	 */
	public function test_markup(): void {
		$html = do_blocks( '<!-- wp:mbre/property-map /-->' );
		$tags = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-property-map__canvas' ) ) );
		$this->assertSame( array( 'region', 'Map' ), array( $tags->get_attribute( 'role' ), $tags->get_attribute( 'aria-label' ) ), 'The keyboard stop of the map has a role and a name.' );
		$this->assertSame( 'callbacks.showMap', $tags->get_attribute( 'data-wp-init' ) );
		$this->assertSame( 'callbacks.drawMarkers', $tags->get_attribute( 'data-wp-watch' ) );
		$this->assertSame( 'callbacks.drawArea', $tags->get_attribute( 'data-wp-watch---area' ), 'A second callback needs an ID, not a suffix.' );
		$this->assertSame( 'state.isLoading', $tags->get_attribute( 'data-wp-bind--aria-busy' ) );

		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'aside' ) ) );
		$this->assertSame( 'Properties on the map', $tags->get_attribute( 'aria-label' ) );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-property-map__notice' ) ) );
		$this->assertSame( 'status', $tags->get_attribute( 'role' ), 'The one text that is announced, at the top of the list.' );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-property-map__spoken' ) ) );
		$this->assertSame( 'state.hint', $tags->get_attribute( 'data-wp-text' ), 'What is shown over the map is announced here.' );
		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'span' ) ) );
		$this->assertSame( 'state.notice', $tags->get_attribute( 'data-wp-text' ) );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-property-map__retry' ) ) );
		$this->assertTrue( $tags->get_attribute( 'hidden' ), 'No button to repeat a request that has not failed.' );
		$this->assertSame( array( '!state.canRetry', 'actions.retry' ), array( $tags->get_attribute( 'data-wp-bind--hidden' ), $tags->get_attribute( 'data-wp-on--click' ) ) );
		$this->assertSame( 'callbacks.keepRetry', $tags->get_attribute( 'data-wp-init' ), 'The script knows the button, to move the focus before it hides.' );
		$this->assertStringContainsString( '>Try again</button>', $html );
	}

	/**
	 * The list column: a text while the first answer is on its way, a named list that the script fills, and a link to the catalog without the script.
	 *
	 * @return void
	 */
	public function test_list(): void {
		$html = do_blocks( '<!-- wp:mbre/property-map /-->' );
		$tags = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-property-map__waiting' ) ) );
		$this->assertSame( array( true, '!state.isWaiting' ), array( $tags->get_attribute( 'hidden' ), $tags->get_attribute( 'data-wp-bind--hidden' ) ), 'Hidden until the script starts: without it nothing is loading.' );
		$this->assertStringContainsString( '>Loading the properties…</p>', $html );

		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'ul' ) ) );
		$this->assertSame( array( 'list', 'Properties in this area' ), array( $tags->get_attribute( 'role' ), $tags->get_attribute( 'aria-label' ) ) );
		$this->assertSame( 'callbacks.drawList', $tags->get_attribute( 'data-wp-watch' ) );
		$this->assertSame( array( true, '!state.hasCards' ), array( $tags->get_attribute( 'hidden' ), $tags->get_attribute( 'data-wp-bind--hidden' ) ), 'An empty list is not on the page.' );
		$this->assertSame( 'state.isLoading', $tags->get_attribute( 'data-wp-bind--aria-busy' ) );
		$this->assertSame( 'state.isLoading', $tags->get_attribute( 'data-wp-class--mbre-property-map__cards--stale' ) );
		$this->assertStringContainsString( '></ul>', $html, 'The cards come from the answer that draws the markers.' );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-property-map__more' ) ) );
		$this->assertSame( array( 'button', true, '!state.hasMore' ), array( $tags->get_attribute( 'type' ), $tags->get_attribute( 'hidden' ), $tags->get_attribute( 'data-wp-bind--hidden' ) ), 'Under the map the list starts with its first cards.' );
		$this->assertSame( array( 'actions.showAll', 'state.moreLabel' ), array( $tags->get_attribute( 'data-wp-on--click' ), $tags->get_attribute( 'data-wp-text' ) ) );

		$styles = WP_Block_Type_Registry::get_instance()->get_registered( 'mbre/property-card' )->style_handles;
		$this->assertNotSame( array(), $styles );
		$this->assertSame( array(), array_filter( $styles, static fn ( string $handle ): bool => ! wp_style_is( $handle ) ), 'The stylesheet of the cards is on the page before the script asks for them.' );

		$catalog = esc_url( (string) get_post_type_archive_link( 'mbre_property' ) );
		$this->assertNotSame( '', $catalog );
		$this->assertMatchesRegularExpression( '#<noscript>\s*<p class="mbre-property-map__empty">The map and the list of its properties need JavaScript\. <a href="' . preg_quote( $catalog, '#' ) . '">Open the catalog</a></p>\s*</noscript>#', $html );
	}
}

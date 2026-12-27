<?php
/**
 * Tests for the property map block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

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
	 * The wrapper names the store, where Kyiv is and the texts of the map, the map element starts the script, and the list says it is empty.
	 *
	 * @return void
	 */
	public function test_markup(): void {
		$html = do_blocks( '<!-- wp:mbre/property-map /-->' );
		$tags = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'wp-block-mbre-property-map' ) ) );
		$this->assertTrue( $tags->has_class( 'alignwide' ) );
		$this->assertSame( 'mbre/property-map', $tags->get_attribute( 'data-wp-interactive' ) );

		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		$this->assertSame( array( 'center', 'zoom', 'maxZoom', 'texts' ), array_keys( $context ) );
		$this->assertEqualsWithDelta( array( 50.45, 30.52 ), $context['center'], 0.01, 'Latitude, then longitude, of Kyiv.' );
		$this->assertSame(
			array(
				'zoomIn'      => 'Zoom in',
				'zoomOut'     => 'Zoom out',
				'attribution' => '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
			),
			$context['texts']
		);

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-property-map__canvas' ) ) );
		$this->assertSame( array( 'region', 'Map' ), array( $tags->get_attribute( 'role' ), $tags->get_attribute( 'aria-label' ) ), 'The keyboard stop of the map has a role and a name.' );
		$this->assertSame( 'callbacks.showMap', $tags->get_attribute( 'data-wp-init' ) );

		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'aside' ) ) );
		$this->assertSame( 'Properties on the map', $tags->get_attribute( 'aria-label' ) );
		$this->assertStringContainsString( 'mbre-property-map__empty">The properties on the map will be listed here.</p>', $html );
	}
}

<?php
/**
 * Tests for block registration.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Blocks\BlockFinder;
use MB\RealEstate\Blocks\BlockRegistrar;
use WP_Block_Type_Registry;
use WP_UnitTestCase;

/**
 * Block registration tests.
 */
final class BlockRegistrarTest extends WP_UnitTestCase {

	private const FIXTURES = __DIR__ . '/../../fixtures/blocks';

	private const FIXTURE_BLOCKS = array( 'mbre/sample-one', 'mbre/sample-two' );

	/**
	 * Removes the fixture blocks after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( self::FIXTURE_BLOCKS as $block_name ) {
			if ( $registry->is_registered( $block_name ) ) {
				$registry->unregister( $block_name );
			}
		}

		parent::tear_down();
	}

	/**
	 * Registering the service hooks block registration on init.
	 *
	 * @return void
	 */
	public function test_register_hooks_register_blocks_on_init(): void {
		$registrar = new BlockRegistrar( new BlockFinder( self::FIXTURES ) );

		$registrar->register();

		$this->assertSame( 10, has_action( 'init', array( $registrar, 'register_blocks' ) ) );
	}

	/**
	 * The booted plugin has its block registrar on init.
	 *
	 * @return void
	 */
	public function test_booted_plugin_hooks_registrar_on_init(): void {
		$this->assertContains( BlockRegistrar::class, $this->get_init_callback_classes() );
	}

	/**
	 * Every block in the build directory is registered.
	 *
	 * @return void
	 */
	public function test_register_blocks_registers_every_built_block(): void {
		( new BlockRegistrar( new BlockFinder( self::FIXTURES ) ) )->register_blocks();

		foreach ( self::FIXTURE_BLOCKS as $block_name ) {
			$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( $block_name ) );
		}
	}

	/**
	 * Every block has a preview in the inserter, and its example uses only attributes of the block.
	 *
	 * @return void
	 */
	public function test_blocks_have_an_example(): void {
		$files = glob( __DIR__ . '/../../../blocks/*/block.json' );

		$this->assertNotEmpty( $files );

		foreach ( $files as $file ) {
			$metadata = wp_json_file_decode( $file, array( 'associative' => true ) );

			$this->assertArrayHasKey( 'example', $metadata, $metadata['name'] );
			$this->assertSame( array(), array_diff_key( $metadata['example']['attributes'] ?? array(), $metadata['attributes'] ?? array() ), $metadata['name'] );
		}
	}

	/**
	 * The style of the waiting indicator is registered, and the blocks that wait name it.
	 *
	 * @return void
	 */
	public function test_register_blocks_registers_the_waiting_style(): void {
		wp_deregister_style( BlockRegistrar::WAITING_STYLE );

		( new BlockRegistrar( new BlockFinder( self::FIXTURES ) ) )->register_blocks();

		$this->assertTrue( wp_style_is( BlockRegistrar::WAITING_STYLE, 'registered' ) );
		$this->assertStringEndsWith( '/waiting.css', wp_styles()->registered[ BlockRegistrar::WAITING_STYLE ]->src );

		foreach ( array( 'property-search', 'property-grid' ) as $block ) {
			$metadata = wp_json_file_decode( __DIR__ . "/../../../blocks/$block/block.json", array( 'associative' => true ) );

			$this->assertContains( BlockRegistrar::WAITING_STYLE, (array) $metadata['style'], $block );
		}
	}

	/**
	 * A render callback replaces the template of its block only.
	 *
	 * @return void
	 */
	public function test_render_callback(): void {
		$render = static fn (): string => 'From the callback';

		( new BlockRegistrar( new BlockFinder( self::FIXTURES ), array( 'sample-one' => $render ) ) )->register_blocks();

		$registry = WP_Block_Type_Registry::get_instance();
		$this->assertSame( $render, $registry->get_registered( 'mbre/sample-one' )->render_callback );
		$this->assertNotSame( $render, $registry->get_registered( 'mbre/sample-two' )->render_callback );
	}

	/**
	 * A missing build directory registers nothing and raises no errors.
	 *
	 * @return void
	 */
	public function test_register_blocks_ignores_missing_build_directory(): void {
		$registry = WP_Block_Type_Registry::get_instance();
		$before   = array_keys( $registry->get_all_registered() );

		( new BlockRegistrar( new BlockFinder( self::FIXTURES . '/missing' ) ) )->register_blocks();

		$this->assertSame( $before, array_keys( $registry->get_all_registered() ) );
	}

	/**
	 * Returns the classes of object callbacks hooked on init.
	 *
	 * @return list<string>
	 */
	private function get_init_callback_classes(): array {
		global $wp_filter;

		$classes = array();

		foreach ( $wp_filter['init']->callbacks as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && is_object( $callback['function'][0] ) ) {
					$classes[] = get_class( $callback['function'][0] );
				}
			}
		}

		return $classes;
	}
}

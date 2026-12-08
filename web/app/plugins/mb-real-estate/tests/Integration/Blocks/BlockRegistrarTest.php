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

		foreach ( array( ...self::FIXTURE_BLOCKS, 'mbre/sample-grid' ) as $block_name ) {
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
	 * Only the grid renders its inner blocks itself.
	 *
	 * @return void
	 */
	public function test_only_the_grid_skips_inner_blocks(): void {
		( new BlockRegistrar( new BlockFinder( self::FIXTURES ) ) )->register_blocks();
		( new BlockRegistrar( new BlockFinder( self::FIXTURES . '/../skip-inner-blocks' ) ) )->register_blocks();

		$registry = WP_Block_Type_Registry::get_instance();

		$this->assertFalse( get_object_vars( $registry->get_registered( 'mbre/sample-one' ) )['skip_inner_blocks'] );
		$this->assertTrue( get_object_vars( $registry->get_registered( 'mbre/sample-grid' ) )['skip_inner_blocks'] );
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

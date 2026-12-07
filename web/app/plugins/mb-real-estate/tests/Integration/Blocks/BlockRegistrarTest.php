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
	 * The booted plugin registers blocks on init.
	 *
	 * @return void
	 */
	public function test_booted_plugin_hooks_registrar_on_init(): void {
		global $wp_filter;

		$registrars = array_filter(
			$wp_filter['init']->callbacks[10],
			static fn ( array $callback ): bool => is_array( $callback['function'] )
				&& $callback['function'][0] instanceof BlockRegistrar
		);

		$this->assertCount( 1, $registrars );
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
}

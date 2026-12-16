<?php
/**
 * Source blocks for the block tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Blocks\BlockFinder;
use MB\RealEstate\Blocks\BlockRegistrar;
use WP_Block_Type;
use WP_Block_Type_Registry;

/**
 * Replaces the built blocks of the plugin with the source ones, so the tests need no build.
 */
trait SourceBlocks {

	/**
	 * Built blocks replaced by the source ones, none without a build.
	 *
	 * @var list<WP_Block_Type>
	 */
	private array $built_blocks = array();

	/**
	 * Registers the source blocks the way the plugin registers the built ones.
	 *
	 * @return void
	 */
	private function register_source_blocks(): void {
		$this->built_blocks = $this->unregister_plugin_blocks();

		( new BlockRegistrar( new BlockFinder( __DIR__ . '/../../../blocks' ) ) )->register_blocks();
	}

	/**
	 * Puts the built blocks back.
	 *
	 * @return void
	 */
	private function restore_built_blocks(): void {
		$this->unregister_plugin_blocks();

		array_map( array( WP_Block_Type_Registry::get_instance(), 'register' ), $this->built_blocks );
		$this->built_blocks = array();
	}

	/**
	 * Unregisters every block of the plugin.
	 *
	 * @return list<WP_Block_Type>
	 */
	private function unregister_plugin_blocks(): array {
		$registry = WP_Block_Type_Registry::get_instance();
		$removed  = array();

		foreach ( $registry->get_all_registered() as $name => $block ) {
			if ( str_starts_with( $name, 'mbre/' ) ) {
				$registry->unregister( $name );
				$removed[] = $block;
			}
		}

		return $removed;
	}
}

<?php
/**
 * Block registration.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Blocks;

use MB\RealEstate\Contracts\Service;

/**
 * Registers every built block.
 */
final class BlockRegistrar implements Service {

	/**
	 * Directories of blocks that render their inner blocks themselves. block.json has no field for this.
	 */
	private const SKIP_INNER_BLOCKS = array( 'property-grid' );

	/**
	 * Constructor.
	 *
	 * @param BlockFinder $finder Built block finder.
	 */
	public function __construct( private readonly BlockFinder $finder ) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Registers the blocks found in the build directory.
	 *
	 * @return void
	 */
	public function register_blocks(): void {
		foreach ( $this->finder->find() as $block_path ) {
			register_block_type( $block_path, array( 'skip_inner_blocks' => in_array( basename( $block_path ), self::SKIP_INNER_BLOCKS, true ) ) );
		}
	}
}

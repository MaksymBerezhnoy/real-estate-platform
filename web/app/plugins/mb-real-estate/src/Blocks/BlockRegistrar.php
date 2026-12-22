<?php
/**
 * Block registration.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Blocks;

use MB\RealEstate\Contracts\Service;

defined( 'ABSPATH' ) || exit;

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
	 * @param BlockFinder             $finder           Built block finder.
	 * @param array<string, callable> $render_callbacks Render callbacks by block directory, for blocks that need services.
	 */
	public function __construct(
		private readonly BlockFinder $finder,
		private readonly array $render_callbacks = array(),
	) {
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
			$directory = basename( $block_path );
			$settings  = array( 'skip_inner_blocks' => in_array( $directory, self::SKIP_INNER_BLOCKS, true ) );

			if ( isset( $this->render_callbacks[ $directory ] ) ) {
				$settings['render_callback'] = $this->render_callbacks[ $directory ];
			}

			register_block_type( $block_path, $settings );
		}
	}
}

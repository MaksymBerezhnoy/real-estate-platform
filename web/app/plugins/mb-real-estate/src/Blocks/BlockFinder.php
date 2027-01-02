<?php
/**
 * Built block finder.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Finds built blocks on disk.
 */
final class BlockFinder {

	/**
	 * Constructor.
	 *
	 * @param string $build_path Absolute path to the build directory.
	 */
	public function __construct( private readonly string $build_path ) {
	}

	/**
	 * Returns the directories that contain a block.json file, sorted by name.
	 *
	 * @return list<string>
	 */
	public function find(): array {
		$metadata_files = glob( $this->build_path . '/*/block.json' );

		return array_map( 'dirname', false === $metadata_files ? array() : $metadata_files );
	}

	/**
	 * Returns the path of a built file that belongs to no single block.
	 *
	 * @param string $name File name inside the build directory.
	 * @return string
	 */
	public function shared_file( string $name ): string {
		return $this->build_path . '/' . $name;
	}
}

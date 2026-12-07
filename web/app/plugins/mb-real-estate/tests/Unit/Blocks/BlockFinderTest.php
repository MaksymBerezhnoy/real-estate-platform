<?php
/**
 * Tests for the built block finder.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Blocks;

use MB\RealEstate\Blocks\BlockFinder;
use PHPUnit\Framework\TestCase;

/**
 * Built block finder tests.
 */
final class BlockFinderTest extends TestCase {

	private const FIXTURES = __DIR__ . '/../../fixtures/blocks';

	/**
	 * Only direct subdirectories with a block.json are returned, in name order.
	 *
	 * @return void
	 */
	public function test_find_returns_directories_with_block_json(): void {
		$finder = new BlockFinder( self::FIXTURES );

		$this->assertSame(
			array( self::FIXTURES . '/sample-one', self::FIXTURES . '/sample-two' ),
			$finder->find()
		);
	}

	/**
	 * A build directory without subdirectories gives an empty list.
	 *
	 * @return void
	 */
	public function test_find_returns_nothing_when_there_are_no_subdirectories(): void {
		$this->assertSame( array(), ( new BlockFinder( self::FIXTURES . '/not-a-block' ) )->find() );
	}

	/**
	 * A missing build directory gives an empty list.
	 *
	 * @return void
	 */
	public function test_find_returns_nothing_when_directory_is_missing(): void {
		$this->assertSame( array(), ( new BlockFinder( self::FIXTURES . '/missing' ) )->find() );
	}
}

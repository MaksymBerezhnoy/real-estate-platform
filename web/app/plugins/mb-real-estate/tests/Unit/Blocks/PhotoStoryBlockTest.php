<?php
/**
 * Tests the settings of the photo story block.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Blocks;

use PHPUnit\Framework\TestCase;

/**
 * Photo story block settings tests.
 */
final class PhotoStoryBlockTest extends TestCase {

	/**
	 * The block has no control for its photo, so only the pattern of the theme adds it.
	 *
	 * @return void
	 */
	public function test_block_is_not_offered_in_the_inserter(): void {
		$file     = dirname( __DIR__, 3 ) . '/blocks/photo-story/block.json';
		$settings = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

		self::assertFalse( $settings['supports']['inserter'] ?? true );
	}
}

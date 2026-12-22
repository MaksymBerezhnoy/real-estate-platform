<?php
/**
 * Tests for the alternative texts in the photo list.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use MB\RealEstate\Generator\JsonFile;
use PHPUnit\Framework\TestCase;

/**
 * Reads the real list, whose files are not needed for that.
 */
final class PhotoTextsTest extends TestCase {

	/**
	 * Every category has a text in both languages of the site, and there is no text without photos.
	 *
	 * @return void
	 */
	public function test_every_category_has_both_texts(): void {
		// Repository root: Generator -> Unit -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$list = JsonFile::read( dirname( __DIR__, 7 ) . '/data/photos.json' );

		$this->assertEqualsCanonicalizing( array_unique( array_column( $list['photos'], 'category' ) ), array_keys( $list['categories'] ) );

		foreach ( $list['categories'] as $category => $texts ) {
			$this->assertSame( array( 'alt_uk', 'alt_en' ), array_keys( $texts ), $category );
			$this->assertMatchesRegularExpression( "/^\\p{Cyrillic}[\\p{Cyrillic} '’ʼ-]+$/u", $texts['alt_uk'], $category );
			$this->assertMatchesRegularExpression( "/^[A-Z][A-Za-z '’-]+$/u", $texts['alt_en'], $category );
		}
	}
}

<?php
/**
 * Tests the list of translated block.json fields.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Checks the copy that "wp i18n make-pot" reads instead of downloading it.
 */
final class TranslationSchemaTest extends TestCase {

	/**
	 * The copy is the file of the installed WordPress. After an update that changes it, copy it again.
	 *
	 * @return void
	 */
	public function test_copy_is_current(): void {
		$root = dirname( __DIR__, 6 );

		self::assertFileEquals( "$root/web/wp/wp-includes/block-i18n.json", "$root/bin/block-i18n.json" );
	}
}

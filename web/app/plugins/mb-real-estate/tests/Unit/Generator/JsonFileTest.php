<?php
/**
 * Tests for the reference data reader.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use JsonException;
use MB\RealEstate\Generator\JsonFile;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Reference data reader tests.
 */
final class JsonFileTest extends TestCase {

	/**
	 * A file with broken JSON is named in the error, the parser's error is kept.
	 *
	 * @return void
	 */
	public function test_broken_json(): void {
		$path = (string) tempnam( sys_get_temp_dir(), 'mbre' );

		try {
			JsonFile::read( $path );
			$this->fail( 'The empty file was read.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( sprintf( 'Reference file "%s" is not valid JSON: Syntax error', $path ), $exception->getMessage() );
			$this->assertInstanceOf( JsonException::class, $exception->getPrevious() );
		} finally {
			unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- WordPress is not loaded here.
		}
	}
}

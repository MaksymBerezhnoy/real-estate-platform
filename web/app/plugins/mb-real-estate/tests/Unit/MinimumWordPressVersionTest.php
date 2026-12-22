<?php
/**
 * Tests for the minimum WordPress version.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Minimum WordPress version tests.
 */
final class MinimumWordPressVersionTest extends TestCase {

	/**
	 * The plugin, the theme and the coding standard name the same version: the theme cannot work without the plugin.
	 *
	 * @return void
	 */
	public function test_one_version_everywhere(): void {
		$root     = dirname( __DIR__, 6 );
		$versions = array();

		foreach ( array(
			'web/app/plugins/mb-real-estate/mb-real-estate.php' => '/^ \* Requires at least:\s+(\S+)$/',
			'web/app/themes/mb-real-estate-theme/style.css' => '/^Requires at least:\s+(\S+)$/',
			'phpcs.xml.dist' => '/^\s*<config name="minimum_wp_version" value="([^"]+)"\/>$/',
		) as $file => $pattern ) {
			$lines = preg_grep( $pattern, (array) file( "$root/$file", FILE_IGNORE_NEW_LINES ) );

			$this->assertCount( 1, (array) $lines, $file );
			$versions[ $file ] = preg_replace( $pattern, '$1', implode( '', (array) $lines ) );
		}

		$this->assertSame( array_fill_keys( array_keys( $versions ), reset( $versions ) ), $versions );
	}
}

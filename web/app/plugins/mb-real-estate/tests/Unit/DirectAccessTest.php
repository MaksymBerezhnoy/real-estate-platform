<?php
/**
 * Tests for the protection of the PHP files from direct requests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The plugin and the theme are inside the web root, so every file of theirs has an address.
 */
final class DirectAccessTest extends TestCase {

	/**
	 * What comes before the check: comments and lines that run nothing.
	 */
	private const HEADER = '~^<\?php(?:\s+|/\*.*?\*/|//[^\n]*\n|declare\( strict_types=1 \);|namespace [\w\\\\]+;|use [^;(]+;)*';

	/**
	 * Directories without the check.
	 */
	private const SKIPPED = array(
		'build',        // Copies of the templates from blocks/, and generated files that return an array.
		'languages',    // Generated files that return an array.
		'node_modules', // Not deployed.
		'tests',        // Not deployed. The bootstrap, which changes the database, has its own check.
		'vendor',       // Code of Composer.
	);

	/**
	 * The first thing that a file does is to stop without WordPress.
	 *
	 * @dataProvider data_files
	 *
	 * @param string $path Absolute path.
	 * @return void
	 */
	public function test_file_stops_without_wordpress( string $path ): void {
		// WordPress defines a constant of its own for the removal of a plugin.
		$constant = 'uninstall.php' === basename( $path ) ? 'WP_UNINSTALL_PLUGIN' : 'ABSPATH';
		$code     = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.

		$this->assertMatchesRegularExpression( self::HEADER . "defined\( '{$constant}' \) \|\| exit;~s", $code );
	}

	/**
	 * Data provider for the files.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_files(): array {
		// Tests: Unit -> tests -> mb-real-estate -> plugins -> app.
		$app   = dirname( __DIR__, 4 );
		$files = array();

		foreach ( array( 'plugins/mb-real-estate', 'themes/mb-real-estate-theme' ) as $directory ) {
			$tree = new RecursiveCallbackFilterIterator(
				new RecursiveDirectoryIterator( "{$app}/{$directory}", RecursiveDirectoryIterator::SKIP_DOTS ),
				static fn ( SplFileInfo $file ): bool => $file->isDir() ? ! in_array( $file->getFilename(), self::SKIPPED, true ) : 'php' === $file->getExtension()
			);

			foreach ( new RecursiveIteratorIterator( $tree ) as $file ) {
				$files[ substr( $file->getPathname(), strlen( $app ) + 1 ) ] = array( $file->getPathname() );
			}
		}

		return $files;
	}
}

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
	 * What comes before the check: comments and lines that run nothing. Possessive, or a comment could go on over code.
	 */
	private const HEADER = '~^<\?php(?:\s+|/\*.*?\*/|//[^\n]*\n|declare\( strict_types=1 \);|namespace [\w\\\\]+;|use [^;(]+;)*+';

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

		$this->assertTrue( $this->stops_first( $code, $constant ) );
	}

	/**
	 * The check counts only when nothing runs before it.
	 *
	 * @dataProvider data_code
	 *
	 * @param bool   $expected Whether the file is protected.
	 * @param string $code     Code after the opening tag.
	 * @return void
	 */
	public function test_check_has_to_come_first( bool $expected, string $code ): void {
		$this->assertSame( $expected, $this->stops_first( "<?php\n{$code}", 'ABSPATH' ) );
	}

	/**
	 * Data provider for the code.
	 *
	 * @return array<string, array{bool, string}>
	 */
	public static function data_code(): array {
		$check = "defined( 'ABSPATH' ) || exit;";

		return array(
			'after a header'              => array( true, "/** File. */\n\ndeclare( strict_types=1 );\n\nnamespace A\\B;\n\nuse C\\D;\n\n// Note.\n{$check}" ),
			'no check'                    => array( false, '/** File. */ echo 1;' ),
			'code before it'              => array( false, "echo 1; {$check}" ),
			'code between two comments'   => array( false, "/** File. */ echo 1; /** Note. */ {$check}" ),
			'only in a comment'           => array( false, "/* {$check} */ echo 1;" ),
			'only in a comment of a line' => array( false, "// {$check}\necho 1;" ),
		);
	}

	/**
	 * Checks whether the first thing that the code does is to stop without the constant.
	 *
	 * @param string $code     Code of a file.
	 * @param string $constant Constant that WordPress defines.
	 * @return bool
	 */
	private function stops_first( string $code, string $constant ): bool {
		return 1 === preg_match( self::HEADER . "defined\( '{$constant}' \) \|\| exit;~s", $code );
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

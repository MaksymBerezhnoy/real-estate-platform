<?php
/**
 * Tests for the protection of the PHP files from direct requests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PhpToken;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * The plugin and the theme are inside the web root, so every file of theirs has an address.
 */
final class DirectAccessTest extends TestCase {

	/**
	 * What may come before the check, as tokens with one space between them: nothing of it runs.
	 */
	private const HEADER = '~^<\?php (?:declare \( strict_types = 1 \) ; |namespace [\w\\\\]+ ; |use [\w\\\\,{} ]+ ; )*';

	/**
	 * A function `defined` declared in the file or imported: in a namespace it would run instead of the one of PHP.
	 */
	private const OWN_FUNCTION = '~\bfunction [\w\\\\,{}& ]*\bdefined [(;,}]~i';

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
	 * The list of files is not empty and has both the plugin and the theme.
	 *
	 * @return void
	 */
	public function test_files_are_found(): void {
		$files = self::data_files();

		$this->assertArrayHasKey( 'plugins/mb-real-estate/mb-real-estate.php', $files );
		$this->assertArrayHasKey( 'plugins/mb-real-estate/uninstall.php', $files );
		$this->assertArrayHasKey( 'themes/mb-real-estate-theme/patterns/footer.php', $files );
	}

	/**
	 * The check counts only when nothing runs before it.
	 *
	 * @dataProvider data_code
	 *
	 * @param bool   $expected Whether the file is protected.
	 * @param string $code     Code of the file.
	 * @return void
	 */
	public function test_check_has_to_come_first( bool $expected, string $code ): void {
		$this->assertSame( $expected, $this->stops_first( $code, 'ABSPATH' ) );
	}

	/**
	 * Data provider for the code.
	 *
	 * @return array<string, array{bool, string}>
	 */
	public static function data_code(): array {
		$check = "defined( 'ABSPATH' ) || exit;";

		return array(
			'after a header'                     => array( true, "<?php\n/** File. */\n\ndeclare( strict_types=1 );\n\nnamespace A\\B;\n\nuse C\\D;\nuse function E\\f;\n\n// Note.\n{$check}" ),
			'no check'                           => array( false, "<?php\n/** File. */ echo 1;" ),
			'code before it'                     => array( false, "<?php\necho 1; {$check}" ),
			'code between two comments'          => array( false, "<?php\n/** File. */ echo 1; /** Note. */ {$check}" ),
			'only in a comment'                  => array( false, "<?php\n/* {$check} */ echo 1;" ),
			'only in a comment of a line'        => array( false, "<?php\n// {$check}\necho 1;" ),
			'code after a tag in a comment'      => array( false, "<?php\n// a ?><?php echo 1;\n{$check}" ),
			'code after a carriage return'       => array( false, "<?php\n// a\recho 1;\n{$check}" ),
			'output in the place of a semicolon' => array( false, "<?php\nuse A\\B ?>HTML<?php echo 1;\n{$check}" ),
			'imported function of that name'     => array( false, "<?php\nnamespace A;\nuse function E\\defined;\n{$check}" ),
			'imported in a group'                => array( false, "<?php\nnamespace A;\nuse function E\\{f, g as Defined};\n{$check}" ),
			'imported under another name'        => array( true, "<?php\nnamespace A;\nuse function E\\defined as f;\n{$check}" ),
			// PHP knows a function before it runs the first line of the file.
			'own function of that name'          => array( false, "<?php\nnamespace A;\n{$check}\nfunction &DEFINED( \$name ) { return \$name; }" ),
			'the check inside a function'        => array( true, "<?php\nnamespace A;\n{$check}\nfunction f() { return defined( 'B' ); }" ),
			// Without a space it is not an opening tag, so the server prints the code.
			'no space after the opening tag'     => array( false, "<?php/**/{$check}" ),
		);
	}

	/**
	 * Checks whether the first thing that the code does is to stop without the constant. PHP itself finds the comments.
	 *
	 * @param string $code     Code of a file.
	 * @param string $constant Constant that WordPress defines.
	 * @return bool
	 */
	private function stops_first( string $code, string $constant ): bool {
		$tokens = array_filter( PhpToken::tokenize( $code ), static fn ( PhpToken $token ): bool => $token->is( T_OPEN_TAG ) || ! $token->isIgnorable() );
		$code   = implode( ' ', array_map( static fn ( PhpToken $token ): string => trim( $token->text ), $tokens ) );

		return 1 === preg_match( self::HEADER . "defined \( '{$constant}' \) \|\| exit ;~", $code )
			&& 0 === preg_match( self::OWN_FUNCTION, $code );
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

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
 *
 * phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DiscouragedPHPFunctions -- The unit tests run without WordPress and start the script.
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

	/**
	 * The command gets the list. An empty one stops it, because the command would download another.
	 *
	 * @dataProvider lists
	 *
	 * @param string $json     Content of block-i18n.json.
	 * @param string $expected Text that is printed.
	 * @return void
	 */
	public function test_list_reaches_the_command( string $json, string $expected ): void {
		$directory = sys_get_temp_dir() . '/' . uniqid( 'mbre-schema-' );
		mkdir( $directory );
		copy( dirname( __DIR__, 6 ) . '/bin/i18n-schema.php', "$directory/i18n-schema.php" );
		file_put_contents( "$directory/block-i18n.json", $json );
		file_put_contents(
			"$directory/run.php",
			'<?php
			namespace WP_CLI\I18n {
				class JsonSchemaExtractor {
					const BLOCK_JSON_SOURCE = "source";
					public static $schema_cache = array();
				}
			}
			namespace {
				class WP_CLI {
					public static function add_hook( $name, $callback ) {
						$callback();
					}
				}
				require __DIR__ . "/i18n-schema.php";
				echo json_encode( WP_CLI\I18n\JsonSchemaExtractor::$schema_cache );
			}'
		);

		exec( 'php ' . escapeshellarg( "$directory/run.php" ) . ' 2>&1', $lines );
		array_map( 'unlink', (array) glob( "$directory/*" ) );
		rmdir( $directory );

		self::assertStringContainsString( $expected, implode( "\n", $lines ) );
	}

	/**
	 * Returns contents of the file and what the command makes of them.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function lists(): array {
		return array(
			'fields'  => array( '{"title":"block title"}', '{"source":{"title":"block title"}}' ),
			'null'    => array( 'null', 'bin/block-i18n.json is not a JSON object.' ),
			'a list'  => array( '[]', 'bin/block-i18n.json is not a JSON object.' ),
			'no JSON' => array( '', 'JsonException' ),
		);
	}
}

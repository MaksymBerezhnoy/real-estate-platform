<?php
/**
 * Tests for the apostrophe of the Ukrainian translations.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The plugin and the theme stand on one page, so their texts have the same typographic apostrophe.
 */
final class UkrainianApostropheTest extends TestCase {

	/**
	 * No translation has another apostrophe between letters, also as an entity: in the files for PHP and in the ones for scripts.
	 *
	 * @dataProvider data_files
	 *
	 * @param string $file Path of the file.
	 * @return void
	 */
	public function test_translations( string $file ): void {
		$content = str_ends_with( $file, '.php' )
			? ( require $file )['messages']
			: json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR )['locale_data']['messages']; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$texts   = array();
		array_walk_recursive(
			$content,
			static function ( mixed $text ) use ( &$texts ): void {
				$texts[] = (string) $text;
			}
		);

		$this->assertNotEmpty( $texts );
		$this->assertSame( array(), array_values( (array) preg_grep( "/\p{Cyrillic}(?:['`\u{02BC}]|&#0?39;)\p{Cyrillic}/u", $texts ) ) );
	}

	/**
	 * Data for test_translations().
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_files(): array {
		$plugin = dirname( __DIR__, 2 );
		$theme  = dirname( $plugin, 2 ) . '/themes/mb-real-estate-theme';
		$files  = array(
			"$plugin/languages/mb-real-estate-uk.l10n.php",
			"$theme/languages/uk.l10n.php",
			...(array) glob( "$plugin/languages/mb-real-estate-uk-*.json" ),
		);

		return array_combine( array_map( 'basename', $files ), array_map( static fn ( string $file ): array => array( $file ), $files ) );
	}
}

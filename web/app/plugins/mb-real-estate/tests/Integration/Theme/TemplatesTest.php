<?php
/**
 * Tests for the texts and links of the theme's templates.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use WP_UnitTestCase;

/**
 * Template tests: the source files, the page of a missing address and the list of posts.
 */
final class TemplatesTest extends WP_UnitTestCase {

	/**
	 * Turns the theme off.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ProjectTheme::deactivate();
		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * A file has no text in Ukrainian and no address from the root of the domain, and WordPress runs every pattern.
	 *
	 * @return void
	 */
	public function test_files(): void {
		ProjectTheme::activate();
		$files = (array) glob( get_theme_file_path( '{functions.php,patterns/*.php,parts/*.html,templates/*.html}' ), GLOB_BRACE );
		$this->assertGreaterThan( 15, count( $files ) );

		foreach ( $files as $file ) {
			$content = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.

			$this->assertDoesNotMatchRegularExpression( '/\p{Cyrillic}/u', $content, $file );
			$this->assertStringNotContainsString( 'href="/', $content, $file );

			if ( str_ends_with( $file, '.php' ) ) {
				$this->assertStringContainsString( "defined( 'ABSPATH' ) || exit;", $content, $file );
			}

			// WordPress prints nothing for a slug with a mistake.
			preg_match_all( '/wp:pattern {"slug":"([^"]+)"/', $content, $slugs );

			foreach ( $slugs[1] as $slug ) {
				$this->assertTrue( \WP_Block_Patterns_Registry::get_instance()->is_registered( $slug ), "$slug in $file" );
			}
		}
	}

	/**
	 * The page of a missing address leads to the home page, in both languages.
	 *
	 * @dataProvider data_missing_page
	 *
	 * @param string $locale Locale.
	 * @param string $title  Main heading.
	 * @param string $link   Text of the link.
	 * @return void
	 */
	public function test_missing_page( string $locale, string $title, string $link ): void {
		update_option( 'home', 'http://example.org/kyiv-homes' );
		ProjectTheme::activate( $locale );

		$html = $this->render( '404' );

		$this->assertStringContainsString( ">$title</h1>", $html );
		$this->assertStringContainsString( "href=\"http://example.org/kyiv-homes/\">$link</a>", $html );
	}

	/**
	 * Data for test_missing_page().
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function data_missing_page(): array {
		return array(
			'English'   => array( 'en_US', 'Page not found', 'Go to the home page' ),
			'Ukrainian' => array( 'uk', 'Сторінку не знайдено', 'На головну' ),
		);
	}

	/**
	 * The list of posts has its pages in Ukrainian, and a text instead of an empty list.
	 *
	 * @return void
	 */
	public function test_posts(): void {
		ProjectTheme::activate( 'uk' );
		update_option( 'posts_per_page', 1 );
		$this->go_to( home_url( '/' ) );
		$this->assertStringContainsString( '>Публікацій поки немає.</p>', $this->render( 'index' ) );

		self::factory()->post->create_many( 3 );
		$this->go_to( home_url( '/?paged=2' ) );
		$html = $this->render( 'index' );

		$this->assertStringContainsString( '>Останні публікації</h1>', $html );
		$this->assertSame( 1, substr_count( $html, '<h2' ) );
		$this->assertMatchesRegularExpression( '/>Новіші<\/a>.*>Старіші<\/a>/s', $html );
		$this->assertStringNotContainsString( 'Публікацій поки немає', $html );
	}

	/**
	 * Renders the main element of a template.
	 *
	 * @param string $name File name without the extension.
	 * @return string
	 */
	private function render( string $name ): string {
		$html = do_blocks( (string) file_get_contents( get_theme_file_path( "templates/$name.html" ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertSame( 1, preg_match( '/<main.*<\/main>/s', $html, $matches ) );

		return $matches[0];
	}
}

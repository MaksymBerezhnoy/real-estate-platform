<?php
/**
 * Tests for the texts and links of the theme's templates.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use FilesystemIterator;
use PO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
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
		$directory = get_theme_file_path();
		$files     = array();

		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			$name = substr( (string) $file, strlen( $directory ) + 1 );

			if ( in_array( $file->getExtension(), array( 'php', 'html', 'json', 'css' ), true ) && ! str_starts_with( $name, 'languages/' ) ) {
				$files[ $name ] = (string) file_get_contents( (string) $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			}
		}

		foreach ( array( 'functions.php', 'patterns/hero.php', 'parts/header.html', 'templates/404.html', 'theme.json', 'styles/sections/section-contrast.json', 'style.css' ) as $name ) {
			$this->assertArrayHasKey( $name, $files );
		}

		foreach ( $files as $name => $content ) {
			$this->assertSame( array(), $this->find_untranslatable( $content ), $name );

			if ( str_ends_with( $name, '.php' ) ) {
				$this->assertStringContainsString( "defined( 'ABSPATH' ) || exit;", $content, $name );
			}

			// WordPress prints nothing for a slug with a mistake.
			preg_match_all( '/wp:pattern {"slug":"([^"]+)"/', $content, $slugs );

			foreach ( $slugs[1] as $slug ) {
				$this->assertTrue( \WP_Block_Patterns_Registry::get_instance()->is_registered( $slug ), "$slug in $name" );
			}
		}
	}

	/**
	 * The check of the files finds every kind of text and link that is the same in all languages.
	 *
	 * @dataProvider data_untranslatable
	 *
	 * @param string   $content Part of a file.
	 * @param string[] $found   What the check finds.
	 * @return void
	 */
	public function test_file_check( string $content, array $found ): void {
		$this->assertSame( $found, $this->find_untranslatable( $content ) );
	}

	/**
	 * Data for test_file_check().
	 *
	 * @return array<string, array{string, string[]}>
	 */
	public static function data_untranslatable(): array {
		return array(
			'link in the markup'       => array( '<a href="/properties/">', array( '"/properties/' ) ),
			'link to the home page'    => array( '<a href="/">', array( '"/' ) ),
			'link built in PHP'        => array( 'esc_url( "/location/kyiv/$mbre_slug/" )', array( '"/location/kyiv/$mbre_slug/' ) ),
			'path in an array'         => array( "array( 'Podil', '/location/kyiv/podilskyi/' )", array( "'/location/kyiv/podilskyi/" ) ),
			'link in block attributes' => array( '<!-- wp:navigation-link {"url":"/properties/"} /-->', array( '"/properties/' ) ),
			'link without quotes'      => array( '<a href=/properties/>', array( 'href=/properties/' ) ),
			'path of the home address' => array( "home_url( '/location/kyiv/podilskyi/' )", array( "'/location/kyiv/podilskyi/" ) ),
			'escaped link in JSON'     => array( '{"url":"\/properties\/"}', array( '"\/properties\/' ) ),
			'file of the theme'        => array( "get_theme_file_uri( '/assets/x.css' ) . get_theme_file_path( '/assets/x.css' )", array() ),
			'text'                     => array( '<h1>Page: Сторінка</h1>', array( 'Сторінка' ) ),
			'escaped text in JSON'     => array( '{"title":"\u0422\u0435\u043c\u043d\u0430"}', array( '\u0422\u0435\u043c\u043d\u0430' ) ),
			'correct file'             => array( '<img src="<?php echo esc_url( home_url( \'/\' ) ); ?>"/><a href="https://example.org/">', array() ),
			'encoded image'            => array( "url(\"data:image/svg+xml,%3Cpath d='M0 0'/%3E\")", array() ),
		);
	}

	/**
	 * Every text of the theme has a Ukrainian translation in the file that WordPress reads.
	 *
	 * @return void
	 */
	public function test_translation_is_complete(): void {
		require_once ABSPATH . 'wp-includes/pomo/po.php';

		$directory = get_theme_root() . '/' . ProjectTheme::SLUG . '/languages';
		$template  = new PO();
		$this->assertTrue( $template->import_from_file( "$directory/mb-real-estate-theme.pot" ) );
		$this->assertNotEmpty( $template->entries );

		$messages = ( require "$directory/uk.l10n.php" )['messages'];
		$missing  = array_filter( array_keys( $template->entries ), static fn ( string $key ): bool => '' === ( $messages[ $key ] ?? '' ) );

		$this->assertSame( array(), array_values( $missing ) );
	}

	/**
	 * The page of a missing address leads to the catalog and the home page, in both languages.
	 *
	 * @dataProvider data_missing_page
	 *
	 * @param string $locale  Locale.
	 * @param string $title   Main heading.
	 * @param string $catalog Text of the link to the catalog.
	 * @param string $link    Text of the link to the home page.
	 * @return void
	 */
	public function test_missing_page( string $locale, string $title, string $catalog, string $link ): void {
		update_option( 'home', 'http://example.org/kyiv-homes' );
		ProjectTheme::activate( $locale );

		$html = $this->render( '404' );

		$this->assertStringContainsString( ">$title</h1>", $html );
		$this->assertStringContainsString( "href=\"http://example.org/kyiv-homes/\">$link</a>", $html );
		$this->assertStringContainsString( 'href="' . esc_url( mbre_catalog_url() ) . "\">$catalog</a>", $html );
		$this->assertNotSame( home_url( '/' ), mbre_catalog_url() );
		$this->assertSame( 2, substr_count( $html, 'class="wp-block-button is-style-outline' ), 'The search is the main action.' );
	}

	/**
	 * Data for test_missing_page().
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function data_missing_page(): array {
		return array(
			'English'   => array( 'en_US', 'Page not found', 'Go to the catalog', 'Go to the home page' ),
			'Ukrainian' => array( 'uk', 'Сторінку не знайдено', 'До каталогу', 'На головну' ),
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
	 * Finds Ukrainian text and addresses from the root of the domain.
	 *
	 * The check reads the source and does not run it. It does not see an address after a variable in the same string, in
	 * url() without quotes, with the domain of the site or with "\u002f" for a slash, and text as numeric entities or
	 * "\u{0422}". A string in PHP that starts with a slash and is not an address would be reported: write it another way
	 * or extend the check.
	 *
	 * @param string $content Content of a file.
	 * @return string[]
	 */
	private function find_untranslatable( string $content ): array {
		$patterns = array(
			// The home page is the only path that Polylang moves to the other language.
			'home_url\( ["\']/["\'](*SKIP)(*FAIL)',
			'(?:\p{Cyrillic}|\\\\u04[0-9a-f]{2})+',
			// The end of a tag, "/> or '/%3E, is not an address, and these functions make a correct one from a path.
			'(?<!get_theme_file_uri\( |get_theme_file_path\( )["\']\\\\?/(?!>|%3E)[^"\'\s]*',
			'(?:href|src|action)=/[^"\'\s>]*',
		);
		preg_match_all( '~' . implode( '|', $patterns ) . '~iu', $content, $matches );

		return $matches[0];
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

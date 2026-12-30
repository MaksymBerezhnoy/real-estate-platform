<?php
/**
 * Tests for the pages of the site in two languages.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Polylang;

use MB\RealEstate\Cli\PagesCommand;
use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Grid\GridPanel;
use MB\RealEstate\Grid\PropertyGrid;
use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\Grid\SimilarProperties;
use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\I18n\TranslatedTerms;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Pages\ThemePage;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Search\SearchSort;
use MB\RealEstate\Seo\CatalogAlternates;
use MB\RealEstate\Seo\CatalogTitle;
use MB\RealEstate\Seo\PropertySchema;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use MB\RealEstate\Tests\Integration\Cli\FakeCli;
use MB\RealEstate\Tests\Integration\Search\BreaksQueries;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use PLL_Admin;
use PLL_Base;
use PLL_Filter_REST_Routes;
use PLL_Frontend;
use PLL_Model;
use PLL_REST_Request;
use Polylang;
use RuntimeException;
use WP_Block;
use WP_Block_Type_Registry;
use WP_Error;
use WP_HTML_Tag_Processor;
use WP_REST_Request;
use WP_REST_Response;
use WP_Syntex\Polylang\Model\Languages;
use WP_Syntex\Polylang\Options\Options;
use WP_UnitTestCase;

/**
 * Tests of the theme and the filters with the real Polylang, as a visitor sees them.
 */
final class SiteLanguagesTest extends WP_UnitTestCase {

	use BreaksQueries;
	use SourceBlocks;

	private const SWITCHER = 'polylang/language-switcher';

	/**
	 * File with the pages.
	 */
	private const PAGES = __DIR__ . '/../../../../../../data/pages.json';

	/**
	 * Terms by slug and language. Only the Pecherskyi district has no translation.
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $terms = array();

	/**
	 * Whether the next start of Polylang cannot read its languages.
	 *
	 * @var bool
	 */
	private bool $are_languages_lost = false;

	/**
	 * Creates the languages, terms in both and a property in Ukrainian.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! class_exists( Polylang::class ) ) {
			$this->markTestSkipped( 'The suite needs a process of its own: use "composer test:polylang".' );
		}

		$this->set_permalink_structure( '/%postname%/' );
		$this->start_polylang( PLL_Admin::class );
		( new LanguageSetup() )->run();
		$this->start_polylang( PLL_Admin::class );

		foreach ( array( 'kyiv', 'podilskyi', 'pecherskyi' ) as $slug ) {
			$this->create_term( Location::TAXONOMY, $slug, 'pecherskyi' !== $slug );
		}

		$this->create_term( PropertyType::TAXONOMY, 'apartment', true );
		$this->create_property( 'uk' );
	}

	/**
	 * Removes the switcher and the theme.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( self::SWITCHER ) ) {
			unregister_block_type( self::SWITCHER );
		}

		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();
		wp_clean_theme_json_cache();
	}

	/**
	 * The English type has a slug of its own, and the heading knows it all the same.
	 *
	 * @return void
	 */
	public function test_title_of_a_type(): void {
		$this->visit( 'en', '/en/' );
		$filters = new GridFilters( array( 'mbre_type' => (string) $this->terms['apartment']['en'] ), SearchSort::Newest, 'en' );

		$this->assertNotSame( 'apartment', get_term( $this->terms['apartment']['en'] )->slug );
		$this->assertSame( 'Apartments for sale in Kyiv', CatalogTitle::text( $filters ) );
	}

	/**
	 * An English page names the district in English, also when the address has the ID of the Ukrainian one.
	 *
	 * @return void
	 */
	public function test_title_of_a_district(): void {
		$this->visit( 'en', '/en/' );

		$name = get_term( $this->terms['podilskyi']['en'] )->name;
		$this->assertNotSame( get_term( $this->terms['podilskyi']['uk'] )->name, $name );

		foreach ( $this->terms['podilskyi'] as $term_id ) {
			$filters = new GridFilters( array( 'mbre_district' => (string) $term_id ), SearchSort::Newest, 'en' );

			$this->assertSame( "Real estate for sale in Kyiv: $name", CatalogTitle::text( $filters ) );
		}
	}

	/**
	 * The links of the theme stay in the language of the page, and a term without a translation has none.
	 *
	 * @return void
	 */
	public function test_links_of_the_theme(): void {
		$this->visit( 'en', '/en/' );

		foreach ( array( 'header', 'footer' ) as $part ) {
			$links = $this->links( ProjectTheme::render_part( $part ) );
			$this->assertNotEmpty( $links );

			foreach ( $links as $link ) {
				$this->assertMatchesRegularExpression( '~^(/en(/|$)|https://github\.com/)~', $link, $part );
			}
		}

		$this->assertContains( "/en/properties/?mbre_district={$this->terms['podilskyi']['en']}", $links );
		$this->assertContains( '/en/property-type/apartment-en/', $links );
		$this->assertStringNotContainsString( 'pecherskyi', implode( ' ', $links ) );

		$this->visit( 'uk', '/' );
		$links = array_column( mbre_term_links( Location::TAXONOMY, array_fill_keys( array( 'podilskyi', 'pecherskyi' ), 'Text' ) ), 1 );

		$this->assertSame( array( home_url( "/properties/?mbre_district={$this->terms['podilskyi']['uk']}" ), home_url( "/properties/?mbre_district={$this->terms['pecherskyi']['uk']}" ) ), $links );
	}

	/**
	 * Every page of the theme exists in both languages at an address of its own, and search engines get both.
	 *
	 * @dataProvider data_pages_of_the_theme
	 *
	 * @param string $ukrainian Ukrainian address.
	 * @param string $english   English address.
	 * @return void
	 */
	public function test_pages_of_the_theme( string $ukrainian, string $english ): void {
		ProjectTheme::activate();
		$this->run_setup();
		$addresses = array(
			'uk' => $ukrainian,
			'en' => $english,
		);

		foreach ( $addresses as $language => $address ) {
			$translations = $this->translations( $language, $address );

			$this->assertTrue( is_page(), $address );
			$this->assertSame( $language, pll_get_post_language( get_queried_object_id() ) );
			$this->assertNotSame( '', get_queried_object()->post_excerpt );
			$this->assertSame( $addresses, $translations );
		}
	}

	/**
	 * On a site without the pages the command creates all of them and links them in pairs.
	 *
	 * @return void
	 */
	public function test_setup_of_every_page(): void {
		ProjectTheme::activate();

		$output = $this->run_command();

		$created = array();
		foreach ( self::data_pages_of_the_theme() as list( $ukrainian, $english ) ) {
			$created[] = 'Success: Created ' . home_url( $ukrainian ) . ' and ' . home_url( $english );

			$pages = array(
				'uk' => get_page_by_path( basename( $ukrainian ) )->ID,
				'en' => get_page_by_path( basename( $english ) )->ID,
			);
			$this->assertEquals( $pages, pll_get_post_translations( $pages['uk'] ) );
			$this->assertEquals( $pages, pll_get_post_translations( $pages['en'] ) );
		}

		$this->assertSame( $created, $output );
		$this->assertCount( 8, get_pages( array( 'lang' => '' ) ) );
	}

	/**
	 * Data for test_pages_of_the_theme().
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_pages_of_the_theme(): array {
		return array(
			'about'    => array( '/about/', '/en/about-the-project/' ),
			'agencies' => array( '/agencies/', '/en/real-estate-agencies/' ),
			'map'      => array( '/map/', '/en/map-search/' ),
			'mortgage' => array( '/mortgage/', '/en/mortgage-calculator/' ),
		);
	}

	/**
	 * The page about the project exists in both languages, and each links to its own one.
	 *
	 * @return void
	 */
	public function test_page_about_the_project(): void {
		ProjectTheme::activate();
		$about = $this->about_page();
		$pages = $about->create();

		$this->assertSame( array( home_url( '/about/' ), home_url( '/en/about-the-project/' ) ), array_map( 'get_permalink', $pages ) );
		$this->assertSame( array( 'uk', 'en' ), array_map( 'pll_get_post_language', $pages ) );
		$this->assertSame( $pages[1], pll_get_post( $pages[0], 'en' ) );
		$this->assertNull( $about->create() );

		// An editor gives one of the pages another address.
		foreach ( array( array( $pages[0], 'pro-nas' ), array( $pages[0], 'about' ), array( $pages[1], 'about-us' ) ) as list( $page_id, $slug ) ) {
			wp_update_post(
				array(
					'ID'        => $page_id,
					'post_name' => $slug,
				)
			);
			$this->assertNull( $about->create() );
		}

		$this->visit( 'en', '/en/' );
		$this->assertContains( '/en/about-us/', $this->links( ProjectTheme::render_part( 'header' ) ) );
		$this->assertContains( '/en/about-us/', $this->links( ProjectTheme::render_part( 'footer' ) ) );

		$this->visit( 'uk', '/' );
		$this->assertContains( '/about/', $this->links( ProjectTheme::render_part( 'header' ) ) );

		wp_delete_post( $pages[1], true );
		$this->visit( 'en', '/en/' );
		$this->assertSame( array( '/en/properties/', '/en/#agencies', '/en/#mortgage' ), array_slice( $this->links( ProjectTheme::render_part( 'header' ) ), 1 ) );
	}

	/**
	 * The header and the footer lead to the pages in the language of the visitor, each one apart from the others.
	 *
	 * @dataProvider data_links_to_the_pages
	 *
	 * @param string   $language Language of the visitor.
	 * @param string   $home     Home page.
	 * @param string[] $pages    Addresses of the pages of agencies, the mortgage and the project.
	 * @return void
	 */
	public function test_links_to_the_pages_of_the_theme( string $language, string $home, array $pages ): void {
		ProjectTheme::activate();
		$this->run_command();
		list( $agencies, $mortgage, $about ) = $pages;

		$this->visit( $language, $agencies );
		$header = ProjectTheme::render_part( 'header' );
		// After the title of the site, the catalog and the map search. The switcher comes last.
		$this->assertSame( $pages, array_slice( $this->links( $header ), 3, 3 ) );
		$this->assertStringContainsString( 'href="' . home_url( $agencies ) . '" aria-current="page"', $header );
		$this->assertSame( 1, substr_count( $header, 'aria-current="page"' ) );
		$this->assertSame( array( $about, $agencies ), array_values( array_intersect( $this->links( ProjectTheme::render_part( 'footer' ) ), $pages ) ) );

		// A draft in the other language does not take the page away from this one.
		foreach ( array( $agencies, 'uk' === $language ? '/en/mortgage-calculator/' : '/mortgage/' ) as $address ) {
			wp_update_post(
				array(
					'ID'          => get_page_by_path( basename( $address ) )->ID,
					'post_status' => 'draft',
				)
			);
		}

		$this->visit( $language, $mortgage );
		$this->assertSame( array( "$home#agencies", $mortgage, $about ), array_slice( $this->links( ProjectTheme::render_part( 'header' ) ), 3, 3 ) );
		$this->assertContains( "$home#agencies", $this->links( ProjectTheme::render_part( 'footer' ) ) );
	}

	/**
	 * The catalog gets the map search page of its language, and none while that page is a draft.
	 *
	 * @testWith ["uk", "/properties/", "/map/", "/en/map-search/"]
	 *           ["en", "/en/properties/", "/en/map-search/", "/map/"]
	 *
	 * @param string $language Language of the visitor.
	 * @param string $catalog  Address of the catalog.
	 * @param string $map      Address of the map search page.
	 * @param string $other    Address of that page in the other language.
	 * @return void
	 */
	public function test_catalog_links_to_the_map( string $language, string $catalog, string $map, string $other ): void {
		ProjectTheme::activate();
		$this->run_command();
		$this->visit( $language, $catalog );
		$filters = new GridFilters( array( 'mbre_rooms' => '2' ), SearchSort::Newest, $language );
		$panel   = new GridPanel( 'grid-1', $filters, $filters->criteria( 12 ), null );

		// The filters of the catalog are not carried over.
		$this->assertSame( home_url( $map ), $panel->map_url() );

		foreach ( array(
			$other => home_url( $map ),
			$map   => '',
		) as $address => $expected ) {
			wp_update_post(
				array(
					'ID'          => get_page_by_path( basename( $address ) )->ID,
					'post_status' => 'draft',
				)
			);
			$this->assertSame( $expected, $panel->map_url(), $address );
		}
	}

	/**
	 * Data for test_links_to_the_pages_of_the_theme().
	 *
	 * @return array<string, array{string, string, string[]}>
	 */
	public static function data_links_to_the_pages(): array {
		return array(
			'Ukrainian' => array( 'uk', '/', array( '/agencies/', '/mortgage/', '/about/' ) ),
			'English'   => array( 'en', '/en/', array( '/en/real-estate-agencies/', '/en/mortgage-calculator/', '/en/about-the-project/' ) ),
		);
	}

	/**
	 * A repeated run finishes a failed one, and creates the English page of a site that had one language.
	 *
	 * @return void
	 */
	public function test_unfinished_page_about_the_project(): void {
		ProjectTheme::activate();
		$about  = $this->about_page();
		$refuse = static fn ( mixed $term, string $taxonomy ): mixed => 'post_translations' === $taxonomy ? new WP_Error( 'mbre_test', 'No group.' ) : $term;
		add_filter( 'pre_insert_term', $refuse, 10, 2 );

		try {
			$about->create();
			$this->fail( 'The failure of the link is not reported.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringContainsString( 'cannot be linked', $exception->getMessage() );
		}

		remove_filter( 'pre_insert_term', $refuse );
		$this->assertSame( array( 'Success: Linked the two pages "about".' ), $this->run_setup() );
		$this->assertSame( array( 'Success: Nothing to create.' ), $this->run_setup() );
		$english = pll_get_post( get_page_by_path( 'about' )->ID, 'en' );
		$this->assertSame( get_page_by_path( 'about-the-project' )->ID, $english );

		wp_delete_post( $english, true );
		$this->assertCount( 1, $about->create() );
		$this->assertCount( 2 * count( ThemePage::all( self::PAGES ) ), get_pages( array( 'lang' => '' ) ) );
	}

	/**
	 * A page that is not ready to be the page about the project gets no translation, and the message says why.
	 *
	 * @dataProvider data_wrong_pages
	 *
	 * @param string $content  Content.
	 * @param string $language Language.
	 * @param string $message  Part of the message.
	 * @return void
	 */
	public function test_wrong_page_about_the_project( string $content, string $language, string $message ): void {
		ProjectTheme::activate();
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_name'    => 'about',
				'post_content' => $content,
			)
		);
		pll_set_post_language( $page_id, $language );

		$this->assert_not_created( "the post $page_id $message" );
		$this->assertCount( 1, get_pages( array( 'lang' => '' ) ) );
		$this->assertSame( array( $language => $page_id ), pll_get_post_translations( $page_id ) );
	}

	/**
	 * Data for test_wrong_page_about_the_project().
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function data_wrong_pages(): array {
		return array(
			'text of its own'            => array( 'Text.', 'uk', 'has the address' ),
			'text of its own in English' => array( 'Text.', 'en', 'has to be in the language "uk"' ),
			'another language'           => array( '<!-- wp:pattern {"slug":"mb-real-estate-theme/about"} /-->', 'en', 'has to be in the language "uk"' ),
		);
	}

	/**
	 * A page saved in the editor has blocks in the place of the pattern. The setup leaves it alone and does not fail.
	 *
	 * @return void
	 */
	public function test_page_about_the_project_saved_in_the_editor(): void {
		ProjectTheme::activate();
		$pages = $this->about_page()->create();
		wp_update_post(
			array(
				'ID'           => $pages[0],
				'post_content' => '<!-- wp:paragraph --><p>Text.</p><!-- /wp:paragraph -->',
			)
		);
		$before = array_map( 'get_post', $pages );

		$this->assertSame( array( "Warning: The post $pages[0] has a text of its own and is left as it is.", 'Success: Nothing to create.' ), $this->run_setup() );
		$this->assertCount( 2 * count( ThemePage::all( self::PAGES ) ), get_pages( array( 'lang' => '' ) ) );
		$this->assertEquals( $before, array_map( 'get_post', $pages ) );

		// Without the link there is something to do, and a text of its own is an error.
		pll_save_post_translations( array( 'en' => $pages[1] ) );
		$this->assertSame( 0, (int) pll_get_post( $pages[0], 'en' ) );
		$this->assert_not_created( "the post $pages[0] has the address" );
		$this->assertSame( 0, (int) pll_get_post( $pages[0], 'en' ) );
		$this->assertEquals( $before, array_map( 'get_post', $pages ) );

		// The same without its translation.
		wp_delete_post( $pages[1], true );
		$this->assert_not_created( "the post $pages[0] has the address" );
	}

	/**
	 * Nobody can open a draft, so the setup names it.
	 *
	 * @return void
	 */
	public function test_draft_about_the_project(): void {
		ProjectTheme::activate();
		$pages = $this->about_page()->create();
		wp_update_post(
			array(
				'ID'          => $pages[0],
				'post_status' => 'draft',
			)
		);

		$this->assertSame( array( "Warning: The post $pages[0] is not published: visitors cannot open it.", 'Success: Nothing to create.' ), $this->run_setup() );
		$this->assertSame( 'draft', get_post_status( $pages[0] ) );
	}

	/**
	 * Polylang counts a page in the trash as a translation, so the command asks what to do with it.
	 *
	 * @return void
	 */
	public function test_page_about_the_project_in_the_trash(): void {
		ProjectTheme::activate();
		$pages = $this->about_page()->create();
		wp_trash_post( $pages[0] );

		$this->assert_not_created( "the post $pages[0] is in the trash" );
		$this->assertNull( get_page_by_path( 'about' ) );

		wp_delete_post( $pages[0], true );
		$created = $this->about_page()->create();
		$this->assertCount( 1, $created );
		$this->assertSame( $pages[1], pll_get_post( $created[0], 'en' ) );

		// WordPress changes the addresses of both, so the command does not find them.
		wp_trash_post( $created[0] );
		wp_trash_post( $pages[1] );
		$this->assertCount( 2, (array) $this->about_page()->create() );
	}

	/**
	 * Links to many terms take as many queries as a link to one: the translations are read at once.
	 *
	 * @return void
	 */
	public function test_queries_of_the_links(): void {
		$slugs = array( 'podilskyi', 'obolonskyi', 'holosiivskyi', 'darnytskyi' );

		foreach ( array_slice( $slugs, 1 ) as $slug ) {
			$this->create_term( Location::TAXONOMY, $slug, true );
		}

		$this->visit( 'en', '/en/' );
		$queries = array();

		foreach ( array( 1, 4 ) as $count ) {
			wp_cache_flush();
			PLL()->model->get_languages_list();
			$before = get_num_queries();
			$this->assertCount( $count, mbre_term_links( Location::TAXONOMY, array_fill_keys( array_slice( $slugs, 0, $count ), 'Text' ) ) );
			$queries[ $count ] = get_num_queries() - $before;
		}

		$this->assertSame( $queries[1], $queries[4] );
	}

	/**
	 * Links to three pages take as many queries as a link to one, and the footer repeats none of the header.
	 *
	 * @return void
	 */
	public function test_queries_of_the_links_to_pages(): void {
		ProjectTheme::activate();
		$this->run_command();
		$this->visit( 'en', '/en/' );
		$links   = array_fill_keys( array( 'about', 'agencies', 'mortgage' ), array( 'Text' ) );
		$queries = array();

		foreach ( array( 1, 3 ) as $count ) {
			wp_cache_flush();
			PLL()->model->get_languages_list();
			$before = get_num_queries();
			$this->assertCount( $count, mbre_page_links( array_slice( $links, 0, $count ) ) );
			$queries[ $count ] = get_num_queries() - $before;
		}

		$this->assertSame( $queries[1], $queries[3] );

		$before = get_num_queries();
		$this->assertCount( 2, mbre_page_links( array_slice( $links, 0, 2 ) ) );
		$this->assertSame( $before, get_num_queries() );
	}

	/**
	 * The switcher marks the current language and appears only when both languages have content.
	 *
	 * Its short labels are not codes of languages, so the names for screen readers have the languages in full.
	 *
	 * @return void
	 */
	public function test_switcher(): void {
		$this->visit( 'uk', '/' );
		$this->assertStringNotContainsString( 'pll-switcher', ProjectTheme::render_part( 'header' ) );

		$this->create_property( 'en' );
		$this->visit( 'uk', '/' );
		$html = ProjectTheme::render_part( 'header' );

		$this->assertMatchesRegularExpression( '~<a aria-label="UA, Українська" lang="uk" hreflang="uk" href="[^"]+/" aria-current="true"><span[^>]*>UA<~', $html );
		$this->assertMatchesRegularExpression( '~<a aria-label="EN, English" lang="en-US" hreflang="en-US" href="[^"]+/en/"><span[^>]*>EN<~', $html );

		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'mbre-languages' ) ) );
		$this->assertTrue( $tags->has_class( 'pll-switcher' ) );
		$this->assertSame( 'Language', $tags->get_attribute( 'aria-label' ) );

		// The router of WordPress updates it together with the catalog. The region needs both attributes on one tag.
		$this->assertSame( 'mbre/languages', $tags->get_attribute( 'data-wp-interactive' ) );
		$this->assertStringStartsWith( 'mbre-languages-', $tags->get_attribute( 'data-wp-router-region' ) );
	}

	/**
	 * In the catalog the switcher keeps the filters and starts from the first page.
	 *
	 * @return void
	 */
	public function test_switcher_in_the_catalog(): void {
		$this->create_property( 'en' );
		$this->visit( 'uk', '/properties/?mbre_rooms=2&mbre_page=3' );
		$this->assertTrue( is_post_type_archive( Property::POST_TYPE ) );

		$this->assertContains( '/en/properties/?mbre_rooms=2', $this->links( ProjectTheme::render_part( 'header' ) ) );

		// Polylang keeps unknown parameters too.
		$this->visit( 'uk', '/properties/?utm_source=x&other="><script>' );
		$html = ProjectTheme::render_part( 'header' );

		$this->assertStringContainsString( '/en/properties/?utm_source=x&#038;other=', $html );
		$this->assertStringNotContainsString( '<script>', $html );
	}

	/**
	 * A district or a type chosen in one language filters by its translation in the other.
	 *
	 * @return void
	 */
	public function test_filters(): void {
		foreach ( array( 'en', 'uk' ) as $language ) {
			$this->visit( $language, '/' );

			foreach ( array( 'uk', 'en' ) as $chosen ) {
				$filters = new GridFilters(
					array(
						'mbre_type'     => (string) $this->terms['apartment'][ $chosen ],
						'mbre_district' => (string) $this->terms['podilskyi'][ $chosen ],
					),
					SearchSort::Newest,
					$language
				);

				$this->assertSame( (string) $this->terms['apartment'][ $language ], $filters->values['type'] );
				$this->assertSame( (string) $this->terms['podilskyi'][ $language ], $filters->values['district'] );
				$this->assertArrayNotHasKey( $this->terms['podilskyi'][ 'uk' === $language ? 'en' : 'uk' ], $filters->options['district'] );
			}
		}

		// Without a translation the filter stays: ignoring it would show every property.
		$this->visit( 'en', '/en/' );
		$district = (string) $this->terms['pecherskyi']['uk'];
		$filters  = new GridFilters( array( 'mbre_district' => $district ), SearchSort::Newest, 'en' );

		$this->assertSame( $district, $filters->values['district'] );
	}

	/**
	 * Search engines get one address of a page, in its language: a district by the ID of the other one too.
	 *
	 * @return void
	 */
	public function test_canonical_addresses(): void {
		$this->fill_index();
		$this->register_source_blocks();

		foreach ( array(
			'uk' => '/',
			'en' => '/en/',
		) as $language => $home ) {
			$this->visit( $language, $home );
			$this->assertSame( array( $home ), $this->canonical_addresses() );

			foreach ( $this->terms['podilskyi'] as $term_id ) {
				$this->visit( $language, "{$home}properties/?mbre_district=$term_id" );
				get_post_type_archive_template();
				get_the_block_template_html();

				$this->assertSame( array( "{$home}properties/?mbre_district={$this->terms['podilskyi'][ $language ]}" ), $this->canonical_addresses() );
			}
		}

		$this->restore_built_blocks();
	}

	/**
	 * Search engines get the same page in the other language by its canonical address, and only when it is for the index.
	 *
	 * @return void
	 */
	public function test_translations_for_search_engines(): void {
		$this->fill_index();
		$this->register_source_blocks();
		$catalog = array(
			'uk' => '/properties/',
			'en' => '/en/properties/',
		);
		$pair    = array(
			'uk' => "/properties/?mbre_district={$this->terms['podilskyi']['uk']}",
			'en' => "/en/properties/?mbre_district={$this->terms['podilskyi']['en']}",
		);

		foreach ( $catalog as $language => $path ) {
			$this->assertSame( $catalog, $this->translations( $language, $path ) );
			$this->assertSame( $catalog, $this->translations( $language, "$path?mbre_page=1" ) );

			foreach ( $this->terms['podilskyi'] as $term_id ) {
				$this->assertSame( $pair, $this->translations( $language, "$path?mbre_district=$term_id" ) );
				$this->assertSame( array(), $this->translations( $language, "$path?mbre_district=$term_id&mbre_rooms=2" ) );
			}

			$this->assertSame( array(), $this->translations( $language, "$path?mbre_rooms=2" ) );
			$this->assertSame( array(), $this->translations( $language, "$path?mbre_page=2" ) );
		}

		$home = array(
			'uk' => '/',
			'en' => '/en/',
		);
		$this->assertSame( $home, $this->translations( 'en', '/en/' ) );
		$this->restore_built_blocks();
	}

	/**
	 * The preview of a link names the language of the page, and the other one only when search engines get it too.
	 *
	 * @return void
	 */
	public function test_languages_of_the_preview(): void {
		$this->fill_index();
		$this->register_source_blocks();

		// The page without a translation goes last: the other ones have left their languages by then.
		foreach ( array(
			array( 'uk', '/', array( 'uk_UA', 'en_US' ) ),
			array( 'en', '/en/', array( 'en_US', 'uk_UA' ) ),
			array( 'en', '/en/properties/', array( 'en_US', 'uk_UA' ) ),
			array( 'uk', '/properties/?mbre_rooms=2', array( 'uk_UA' ) ),
		) as list( $language, $path, $locales ) ) {
			$this->visit( $language, $path );

			if ( is_post_type_archive() ) {
				get_post_type_archive_template();
				get_the_block_template_html();
			}

			preg_match_all( '/<meta property="og:locale(?::alternate)?" content="([^"]+)"/', get_echo( 'wp_head' ), $matches );
			$this->assertSame( $locales, $matches[1], $path );
		}

		$this->restore_built_blocks();
	}

	/**
	 * A page that the other language does not have is not promised to search engines.
	 *
	 * @return void
	 */
	public function test_pages_without_a_translation(): void {
		$this->register_source_blocks();
		$district  = $this->terms['podilskyi'];
		$ukrainian = array();

		// One page of 20 properties and one more.
		for ( $number = 1; $number <= 21; $number++ ) {
			$ukrainian[] = $this->create_listing( 'uk' );
		}

		// A district without a translation, and a translated one without English properties.
		$other = $this->create_listing( 'uk' );
		wp_set_object_terms( $other, $this->terms['pecherskyi']['uk'], Location::TAXONOMY );
		$english = $this->create_listing( 'en' );
		wp_set_object_terms( $english, array(), Location::TAXONOMY );
		$this->write_index( array( ...$ukrainian, $other, $english ) );

		foreach ( array( "?mbre_district={$this->terms['pecherskyi']['uk']}", "?mbre_district={$district['uk']}", '?mbre_page=2' ) as $query ) {
			$this->assertSame( array(), $this->translations( 'uk', "/properties/$query" ), $query );
		}

		// Now the second pages exist in both languages.
		for ( $number = 1; $number <= 21; $number++ ) {
			$ukrainian[] = $this->create_listing( 'en' );
		}

		$this->write_index( $ukrainian );
		$this->assertSame(
			array(
				'uk' => '/properties/?mbre_page=2',
				'en' => '/en/properties/?mbre_page=2',
			),
			$this->translations( 'uk', '/properties/?mbre_page=2' )
		);
		$this->assertSame(
			array(
				'uk' => "/properties/?mbre_district={$district['uk']}&mbre_page=2",
				'en' => "/en/properties/?mbre_district={$district['en']}&mbre_page=2",
			),
			$this->translations( 'en', "/en/properties/?mbre_page=2&mbre_district={$district['uk']}" )
		);

		$this->restore_built_blocks();
	}

	/**
	 * The structured data of an English property is in English and takes no query in the theme: its menus have read the types.
	 *
	 * @return void
	 */
	public function test_structured_data(): void {
		$this->register_source_blocks();
		$post_id = $this->create_listing( 'en' );
		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Apartment',
			)
		);
		update_post_meta( $post_id, MetaKey::Address->value, 'Khoryva Street, 1' );
		wp_update_term( $this->terms['kyiv']['en'], Location::TAXONOMY, array( 'name' => 'Kyiv' ) );
		wp_update_term( $this->terms['podilskyi']['en'], Location::TAXONOMY, array( 'name' => 'Podilskyi District' ) );
		$this->visit( 'en', '/en/' );
		$url = (string) get_permalink( $post_id );
		wp_cache_flush();

		$this->visit( 'en', (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$this->assertSame( $post_id, get_queried_object_id() );
		$schema = new PropertySchema();
		add_filter( 'block_core_breadcrumbs_items', array( $schema, 'read_breadcrumbs' ), 20 );
		get_single_template();
		get_the_block_template_html();
		$before = get_num_queries();
		$html   = get_echo( array( $schema, 'print_schema' ) );

		$this->assertSame( $before, get_num_queries() );
		$this->assertSame( 1, preg_match( '/>(.*)<\/script>/s', $html, $matches ) );
		list( $listing, $breadcrumbs ) = json_decode( $matches[1], true, 512, JSON_THROW_ON_ERROR )['@graph'];

		$this->assertStringContainsString( '/en/', $url );
		$this->assertSame( array( $url, 'Apartment', 'en-US' ), array( $listing['url'], $listing['name'], $listing['inLanguage'] ) );
		$this->assertSame(
			array(
				'@type'   => 'Apartment',
				'@id'     => "$url#property",
				'name'    => 'Apartment',
				'address' => array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => 'Khoryva Street, 1',
					'addressLocality' => 'Kyiv',
					'addressCountry'  => 'UA',
				),
			),
			$listing['mainEntity']
		);
		$this->assertSame( array( 'All Properties', 'Kyiv', 'Podilskyi District', 'Apartment' ), array_column( $breadcrumbs['itemListElement'], 'name' ) );

		$catalog = home_url( '/en/properties/' );
		$this->assertSame( array( $catalog, $catalog, "$catalog?mbre_district={$this->terms['podilskyi']['en']}" ), array_column( $breadcrumbs['itemListElement'], 'item' ) );

		$this->restore_built_blocks();
	}

	/**
	 * While the search cannot answer, only the first page of the whole catalog is known to have a translation.
	 *
	 * @return void
	 */
	public function test_translations_without_the_index(): void {
		$this->fill_index();
		$this->register_source_blocks();
		$district = "/properties/?mbre_district={$this->terms['podilskyi']['uk']}";
		$this->assertCount( 2, $this->translations( 'uk', $district ) );

		( new IndexState() )->mark_not_filled();

		$this->assertSame( array(), $this->translations( 'uk', $district ) );
		$this->assertSame( array(), $this->translations( 'uk', '/properties/?mbre_page=2' ) );
		$this->assertCount( 2, $this->translations( 'uk', '/properties/' ) );
		$this->restore_built_blocks();
	}

	/**
	 * A catalog whose template has lost its grid has no canonical address, so it has no translations either.
	 *
	 * @return void
	 */
	public function test_translations_of_a_catalog_without_a_grid(): void {
		$alternates = new CatalogAlternates( new PropertySearch( new IndexTable(), new IndexState() ) );
		$addresses  = array(
			'uk' => home_url( '/properties/?mbre_rooms=2' ),
			'en' => home_url( '/en/properties/?mbre_rooms=2' ),
		);

		$this->visit( 'uk', '/properties/?mbre_rooms=2' );
		$this->assertSame( array(), $alternates->replace_addresses( $addresses ) );

		$this->visit( 'uk', '/' );
		$this->assertSame( $addresses, $alternates->replace_addresses( $addresses ), 'Another page.' );
	}

	/**
	 * The endpoint answers in the language of the address and understands the terms of both languages.
	 *
	 * @return void
	 */
	public function test_search_endpoint(): void {
		$properties = $this->fill_index();

		$this->assertSame( array( $properties['uk'] ), $this->search( array() ) );

		foreach ( $properties as $language => $property ) {
			$this->assertSame( array( $property ), $this->search( array( 'lang' => $language ) ) );

			foreach ( array( 'uk', 'en' ) as $chosen ) {
				foreach ( array(
					'type'     => 'apartment',
					'district' => 'podilskyi',
				) as $field => $slug ) {
					$found = $this->search(
						array(
							'lang' => $language,
							$field => $this->terms[ $slug ][ $chosen ],
						)
					);
					$this->assertSame( array( $property ), $found, "$field of $chosen in $language" );
				}
			}
		}

		// A term without a translation finds nothing instead of everything.
		$this->assertSame(
			array(),
			$this->search(
				array(
					'lang'     => 'en',
					'district' => $this->terms['pecherskyi']['uk'],
				)
			)
		);

		foreach ( array( 'xx', '', 'EN' ) as $unknown ) {
			$this->assertSame( 400, $this->search( array( 'lang' => $unknown ) ), "Language \"$unknown\"" );
		}

		$this->assertSame( 400, $this->search( array( 'lang' => array( 'en' ) ) ) );
	}

	/**
	 * The answer depends on the arguments alone, because a cache keeps it by them. Polylang may have chosen another
	 * language: it does not recognize an encoded address of the REST API and takes the request for a page.
	 *
	 * @dataProvider data_languages_of_polylang
	 *
	 * @param string $chosen Language chosen by Polylang, empty when it recognizes the REST API.
	 * @param string $lang   Argument, empty when it is missing.
	 * @param string $term   Language of the district in the arguments, empty for none.
	 * @return void
	 */
	public function test_search_does_not_follow_the_language_of_polylang( string $chosen, string $lang, string $term ): void {
		$properties = $this->fill_index();
		$arguments  = array_filter(
			array(
				'lang'     => $lang,
				'district' => $this->terms['podilskyi'][ $term ] ?? 0,
			)
		);

		$this->assertSame( array( $properties[ '' === $lang ? 'uk' : $lang ] ), $this->search( $arguments, $chosen ) );
	}

	/**
	 * Provides every combination.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function data_languages_of_polylang(): array {
		$cases = array();

		foreach ( array( '', 'uk', 'en' ) as $chosen ) {
			foreach ( array( '', 'uk', 'en' ) as $lang ) {
				foreach ( array( '', 'uk', 'en' ) as $term ) {
					$cases[ "Polylang: \"$chosen\", argument: \"$lang\", district: \"$term\"" ] = array( $chosen, $lang, $term );
				}
			}
		}

		return $cases;
	}

	/**
	 * Without the list of languages the endpoint does not know the argument: a cache must not keep a wrong answer.
	 *
	 * @return void
	 */
	public function test_search_without_the_languages(): void {
		$this->fill_index();
		$this->assertStringStartsWith( 'public', $this->request( array( 'lang' => 'en' ) )->get_headers()['Cache-Control'] );

		foreach ( array( array(), array( 'lang' => 'en' ) ) as $arguments ) {
			$this->lose_languages();
			$response = $this->request( $arguments );

			$this->assertSame( array(), pll_languages_list() );
			$this->assertSame( 503, $response->get_status() );
			$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] ?? null );
		}
	}

	/**
	 * When the translation of a term cannot be read, nothing is cached, and the next request finds it again.
	 *
	 * @dataProvider data_term_filters
	 *
	 * @param string $field Filter.
	 * @param string $slug  Term.
	 * @return void
	 */
	public function test_search_without_the_translation_of_a_term( string $field, string $slug ): void {
		$properties = $this->fill_index();
		$arguments  = array(
			'lang' => 'en',
			$field => $this->terms[ $slug ]['uk'],
		);
		$response   = null;
		wp_cache_flush();

		$count = $this->with_broken_queries(
			"'term_translations'",
			function () use ( $arguments, &$response ): void {
				$response = $this->request( $arguments );
			}
		);

		$this->assertGreaterThan( 0, $count );
		$this->assertSame( 503, $response->get_status() );
		$this->assertArrayHasKey( 'Retry-After', $response->get_headers() );
		$this->assertSame( 'no-store', $response->get_headers()['Cache-Control'] ?? null );
		$this->assertSame( array( $properties['en'] ), $this->search( $arguments ) );
	}

	/**
	 * Provides the filters whose terms are translated.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_term_filters(): array {
		return array(
			'type'     => array( 'type', 'apartment' ),
			'district' => array( 'district', 'podilskyi' ),
		);
	}

	/**
	 * An earlier error of the database does not make a term without a translation an error.
	 *
	 * @return void
	 */
	public function test_earlier_error_is_not_of_the_translation(): void {
		global $wpdb;

		$term_id = $this->terms['pecherskyi']['uk'];
		$this->assertSame( $term_id, TranslatedTerms::read( $term_id, 'en' ) );

		$suppressed = $wpdb->suppress_errors( true );
		$wpdb->query( 'SELECT ID FROM mbre_missing' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Leaves an error.
		$wpdb->suppress_errors( $suppressed );

		$this->assertNotSame( '', $wpdb->last_error );
		$this->assertSame( $term_id, TranslatedTerms::read( $term_id, 'en' ) );
	}

	/**
	 * The editor script of Polylang gets the routes of our previews, to add the language to their requests.
	 *
	 * @return void
	 */
	public function test_routes_of_the_previews(): void {
		$this->register_source_blocks();

		try {
			wp_register_script( 'mbre-test-routes', 'https://example.org/test.js', array(), '1', true );
			( new PLL_Filter_REST_Routes( PLL()->model ) )->add_inline_script( 'mbre-test-routes' );
			$script = implode( '', array_filter( wp_scripts()->get_data( 'mbre-test-routes', 'before' ) ) );
			$routes = json_decode( str_replace( 'window.pllFilteredRoutes = ', '', $script ), true );

			$this->assertSame( 'wp/v2/block-renderer/mbre/property-grid', $routes['mbre/property-grid'] ?? null );
			$this->assertSame( 'wp/v2/search', $routes['search'] ?? null );
			$this->assertNotContains( 'wp/v2/block-renderer/core/archives', $routes );
		} finally {
			wp_deregister_script( 'mbre-test-routes' );
			$this->restore_built_blocks();
		}
	}

	/**
	 * The preview of the grid shows the language of its request, and without one the default language.
	 *
	 * @return void
	 */
	public function test_preview_of_the_grid(): void {
		$properties = $this->fill_index();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->register_source_blocks();

		try {
			foreach ( array(
				'en' => 'en',
				'uk' => 'uk',
				''   => 'uk',
			) as $requested => $shown ) {
				$this->start_polylang( PLL_REST_Request::class );
				$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- As in request().
				$request                   = new WP_REST_Request( 'GET', '/wp/v2/block-renderer/mbre/property-grid' );
				$request->set_query_params( array( 'context' => 'edit' ) + array_filter( array( 'lang' => $requested ) ) );
				$html = rest_do_request( $request )->get_data()['rendered'] ?? '';

				$this->assertSame( 1, substr_count( $html, '<article' ), "Language \"$requested\"" );
				$this->assertStringContainsString( 'href="' . esc_url( (string) get_permalink( $properties[ $shown ] ) ) . '"', $html );
			}
		} finally {
			$this->restore_built_blocks();
		}
	}

	/**
	 * The grids with and without the filters show the language of the page.
	 *
	 * @return void
	 */
	public function test_grids(): void {
		$properties = $this->fill_index();
		$search     = new PropertySearch( new IndexTable(), new IndexState() );
		$query      = new PropertyGridQuery( $search );
		$grid       = new PropertyGrid( $search, $query, new SimilarProperties( $search ), '' );
		$block      = new WP_Block( array( 'blockName' => 'mbre/property-grid' ) );

		foreach ( $properties as $language => $property ) {
			$this->visit( $language, '/' );
			$this->assertSame( array( $property ), $query->ids( 3, SearchSort::Newest ) );

			foreach ( $this->terms['podilskyi'] as $district ) {
				$view = $grid->view( array( 'showFilters' => true ), $block, array( 'mbre_district' => (string) $district ) );
				$this->assertSame( array( $property ), $view?->panel?->result?->ids );
			}
		}
	}

	/**
	 * While the index is not complete, the grid keeps to one language too: that of the page, in the editor the default one.
	 *
	 * @return void
	 */
	public function test_grid_without_the_index(): void {
		$query     = $this->grid_without_the_index();
		$languages = static fn (): array => array_values( array_unique( array_map( 'pll_get_post_language', $query->ids( 5, SearchSort::Newest ) ) ) );

		// First: Polylang filters every query after a page was opened.
		$this->start_polylang( PLL_REST_Request::class );
		$this->assertFalse( pll_current_language() );
		$this->assertSame( array( 'uk' ), $languages() );

		foreach ( array( 'en', 'uk' ) as $language ) {
			$this->visit( $language, '/' );
			$this->assertSame( array( $language ), $languages() );
		}
	}

	/**
	 * Before Polylang has languages, the grid shows every property.
	 *
	 * @return void
	 */
	public function test_grid_without_the_index_and_languages(): void {
		$query = $this->grid_without_the_index();

		/**
		 * The stubs of Polylang lose the namespace of the class.
		 *
		 * @var Languages $languages
		 */
		$languages = PLL()->model->languages;

		foreach ( $languages->get_list() as $item ) {
			$languages->delete( $item->term_id );
		}

		$this->assertSame( array(), pll_languages_list() );
		$this->assertCount( 3, $query->ids( 5, SearchSort::Newest ) );
	}

	/**
	 * Similar properties are in the language of the property.
	 *
	 * @return void
	 */
	public function test_similar_properties(): void {
		$english = $this->create_listing( 'en' );
		$other   = $this->create_listing( 'en' );
		$this->write_index( array( $english, $other, $this->create_listing( 'uk' ) ) );
		$similar = new SimilarProperties( new PropertySearch( new IndexTable(), new IndexState() ) );

		foreach ( array( 'en', 'uk' ) as $page ) {
			$this->visit( $page, '/' );
			$this->assertSame( array( $other ), $similar->find( $english, 3 )['ids'] ?? null, $page );
		}
	}

	/**
	 * A page without the list of languages has no similar properties, but it is a page.
	 *
	 * @return void
	 */
	public function test_similar_properties_without_the_languages(): void {
		$english = $this->fill_index()['en'];
		$similar = new SimilarProperties( new PropertySearch( new IndexTable(), new IndexState() ) );
		$this->lose_languages();
		$this->start_polylang( PLL_Frontend::class );

		$this->assertNull( $similar->find( $english, 3 ) );
	}

	/**
	 * Creates properties in both languages and a grid that cannot use the index.
	 *
	 * @return PropertyGridQuery
	 */
	private function grid_without_the_index(): PropertyGridQuery {
		$this->fill_index();
		( new IndexState() )->mark_incomplete( 'Test.' );

		return new PropertyGridQuery( new PropertySearch( new IndexTable(), new IndexState() ) );
	}

	/**
	 * Creates a property in each language and writes them to the index.
	 *
	 * @return array<string, int> Property IDs by language.
	 */
	private function fill_index(): array {
		$properties = array(
			'uk' => $this->create_listing( 'uk' ),
			'en' => $this->create_listing( 'en' ),
		);
		$this->write_index( array_values( $properties ) );

		return $properties;
	}

	/**
	 * Creates an apartment with a price in the Podilskyi district.
	 *
	 * @param string $language Language.
	 * @return int Property ID.
	 */
	private function create_listing( string $language ): int {
		$post_id = $this->create_property( $language );
		wp_set_object_terms( $post_id, $this->terms['apartment'][ $language ], PropertyType::TAXONOMY );
		wp_set_object_terms( $post_id, $this->terms['podilskyi'][ $language ], Location::TAXONOMY );
		update_post_meta( $post_id, MetaKey::Price->value, 100000 );

		return $post_id;
	}

	/**
	 * Makes the index hold these properties and no others.
	 *
	 * @param int[] $post_ids Property IDs.
	 * @return void
	 */
	private function write_index( array $post_ids ): void {
		global $wpdb;

		$table = new IndexTable();
		// The plugin writes changed properties in batches and counts them over all tests, so any of them may get its rows.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', $table->name() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The table of the plugin, rolled back after the test.
		$table->write( $table->name(), ( new RowBuilder() )->build_many( $post_ids ) );
		( new IndexState() )->mark_complete( microtime( true ) );
	}

	/**
	 * Makes the next start of Polylang fail to read its languages.
	 *
	 * @return void
	 */
	private function lose_languages(): void {
		PLL()->model->clean_languages_cache();
		wp_cache_flush();
		wp_load_alloptions();
		$this->are_languages_lost = true;
	}

	/**
	 * Sends a request to the search endpoint and returns what a client needs of the answer.
	 *
	 * @param array<string, int|string|string[]> $arguments Arguments.
	 * @param string                             $page      Language in which Polylang takes the request for a page.
	 * @return int[]|int Property IDs, or the status of an error.
	 */
	private function search( array $arguments, string $page = '' ): array|int {
		$response = $this->request( $arguments, $page );

		return 200 === $response->get_status() ? array_column( $response->get_data(), 'id' ) : $response->get_status();
	}

	/**
	 * Sends a request to the search endpoint, as a new process of the site would answer it.
	 *
	 * @param array<string, int|string|string[]> $arguments Arguments.
	 * @param string                             $page      Language in which Polylang takes the request for a page.
	 * @return WP_REST_Response
	 */
	private function request( array $arguments, string $page = '' ): WP_REST_Response {
		if ( '' === $page ) {
			$this->start_polylang( PLL_REST_Request::class );
		} else {
			$polylang          = $this->start_polylang( PLL_Frontend::class );
			$polylang->curlang = $polylang->model->get_language( $page );
		}

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- The routes are registered for the languages of this test.

		$request = new WP_REST_Request( 'GET', '/mbre/v1/properties' );
		$request->set_query_params( $arguments );

		return rest_do_request( $request );
	}

	/**
	 * Starts Polylang as the site does, opens a page and turns the theme on.
	 *
	 * @param string $language Language of the page.
	 * @param string $path     Address from the home page.
	 * @return void
	 */
	private function visit( string $language, string $path ): void {
		$polylang = $this->start_polylang( PLL_Frontend::class );

		// Polylang finds the language in the address only once per process.
		$polylang->curlang = $polylang->model->get_language( $language );
		$polylang->pll_language_defined();

		// The init hook has already run.
		if ( WP_Block_Type_Registry::get_instance()->is_registered( self::SWITCHER ) ) {
			unregister_block_type( self::SWITCHER );
		}
		call_user_func( array( $GLOBALS['polylang']->switcher_block, 'register' ) );

		// The rules of the languages are only added while pretty permalinks are on.
		( new PropertyType() )->register_taxonomy();
		( new Location() )->register_taxonomy();
		( new Property() )->register_post_type();
		flush_rewrite_rules( false );
		$this->go_to( home_url( $path ) );
		// Polylang changes the address of the home page only after this hook.
		$GLOBALS['wp_actions']['template_redirect'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress restores it after the test.

		ProjectTheme::deactivate();
		ProjectTheme::activate();
	}

	/**
	 * Starts Polylang with the stored languages.
	 *
	 * @template T of PLL_Base
	 *
	 * @param string $context Class for a part of the site: the admin or the pages.
	 * @phpstan-param class-string<T> $context
	 * @return PLL_Base
	 * @phpstan-return T
	 */
	private function start_polylang( string $context ): PLL_Base {
		$options = new Options();
		$model   = new PLL_Model( $options );

		if ( $this->are_languages_lost ) {
			$this->are_languages_lost = false;
			$model->set_languages_ready();
			// The model keeps the empty list until the end of the process.
			$this->with_broken_queries( "'term_language'", static fn (): array => $model->get_languages_list() );
		}

		return ( new Polylang() )->init_context( $context, $model );
	}

	/**
	 * Runs the command that sets the pages up, with every page but the one about the project in place.
	 *
	 * @return array<int, string> Its output.
	 */
	private function run_setup(): array {
		foreach ( array_diff_key( ThemePage::all( self::PAGES ), array( 'about' => true ) ) as $page ) {
			$page->create();
		}

		return $this->run_command();
	}

	/**
	 * Runs the command that sets the pages up.
	 *
	 * @return array<int, string> Its output.
	 */
	private function run_command(): array {
		require_once dirname( __DIR__ ) . '/fixtures/wp-cli.php';

		FakeCli::take();
		( new PagesCommand( self::PAGES ) )->setup();

		return FakeCli::take();
	}

	/**
	 * Checks that the page about the project is not created.
	 *
	 * @param string $message Part of the message.
	 * @return void
	 */
	private function assert_not_created( string $message ): void {
		try {
			$this->about_page()->create();
			$this->fail( 'The problem is not reported.' );
		} catch ( RuntimeException $exception ) {
			$this->assertStringContainsString( $message, $exception->getMessage() );
		}
	}

	/**
	 * Returns the page about the project with its real texts.
	 *
	 * @return ThemePage
	 */
	private function about_page(): ThemePage {
		return ThemePage::all( self::PAGES )['about'];
	}

	/**
	 * Creates a term, in both languages when it has a translation.
	 *
	 * @param string $taxonomy        Taxonomy.
	 * @param string $slug            Slug in Ukrainian.
	 * @param bool   $has_translation Whether to create it in English too.
	 * @return void
	 */
	private function create_term( string $taxonomy, string $slug, bool $has_translation ): void {
		foreach ( $has_translation ? array( 'uk', 'en' ) : array( 'uk' ) as $language ) {
			$term_id = self::factory()->term->create(
				array(
					'taxonomy' => $taxonomy,
					'slug'     => 'uk' === $language ? $slug : "$slug-en",
					'parent'   => Location::TAXONOMY === $taxonomy ? $this->terms['kyiv'][ $language ] ?? 0 : 0,
				)
			);
			pll_set_term_language( $term_id, $language );
			$this->terms[ $slug ][ $language ] = $term_id;
		}

		pll_save_term_translations( $this->terms[ $slug ] );
	}

	/**
	 * Creates a published property.
	 *
	 * @param string $language Language.
	 * @return int Property ID.
	 */
	private function create_property( string $language ): int {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		pll_set_post_language( $post_id, $language );
		// The switcher reads the number of posts from the cached list of languages.
		PLL()->model->clean_languages_cache();

		return $post_id;
	}

	/**
	 * Opens a page and returns the addresses of its translations for search engines.
	 *
	 * @param string $language Language.
	 * @param string $path     Address from the site root.
	 * @return array<string, string> Addresses by language.
	 */
	private function translations( string $language, string $path ): array {
		$this->visit( $language, $path );

		if ( is_post_type_archive() ) {
			get_post_type_archive_template();
			get_the_block_template_html();
		}

		// Not the whole head: it has the hooks of every Polylang that this test has started.
		$polylang = PLL();
		$this->assertInstanceOf( PLL_Frontend::class, $polylang );
		$html = get_echo( array( $polylang->filters_links, 'wp_head' ) );
		preg_match_all( '/ hreflang="([^"]+)"/', $html, $languages );

		return array_combine( $languages[1], $this->links( $html ) );
	}

	/**
	 * Returns the canonical addresses in the head of the page.
	 *
	 * @return string[]
	 */
	private function canonical_addresses(): array {
		preg_match_all( '/<link rel="canonical"[^>]+>/', get_echo( 'wp_head' ), $matches );

		return $this->links( implode( '', $matches[0] ) );
	}

	/**
	 * Returns the addresses of the links without the address of the site.
	 *
	 * @param string $html Markup.
	 * @return string[]
	 */
	private function links( string $html ): array {
		preg_match_all( '/ href="([^"]+)"/', $html, $matches );

		return array_map( static fn ( string $url ): string => str_replace( 'http://example.org', '', html_entity_decode( $url ) ), $matches[1] );
	}
}

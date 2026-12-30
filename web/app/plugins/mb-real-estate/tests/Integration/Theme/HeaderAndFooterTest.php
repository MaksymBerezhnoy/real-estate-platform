<?php
/**
 * Tests for the header and the footer of the theme.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Grid\GridPanel;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\SearchSort;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Block_Patterns_Registry;
use WP_UnitTestCase;

/**
 * Header and footer tests: texts in both languages and addresses built by WordPress.
 */
final class HeaderAndFooterTest extends WP_UnitTestCase {

	/**
	 * Registers the addresses of the catalog.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->set_permalink_structure( '/%postname%/' );
		( new PropertyType() )->register_taxonomy();
		( new Location() )->register_taxonomy();
		( new Property() )->register_post_type();
	}

	/**
	 * Turns the theme off and puts plain permalinks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The texts follow the language of the request.
	 *
	 * @dataProvider data_texts
	 *
	 * @param string   $locale Locale.
	 * @param string   $menu   Name of the main menu.
	 * @param string[] $header Links of the header.
	 * @param string[] $footer Some texts of the footer.
	 * @return void
	 */
	public function test_texts( string $locale, string $menu, array $header, array $footer ): void {
		$this->create_terms();
		ProjectTheme::activate( $locale );

		$html = ProjectTheme::render_part( 'header' );
		preg_match_all( '/navigation-item__label">([^<]+)/', $html, $matches );
		$this->assertSame( $header, $matches[1] );
		// WordPress numbers the menus with the same name, and other tests have the same menu.
		$this->assertStringContainsString( "<nav aria-label=\"$menu", preg_replace( '/<nav [^>]*(?=aria-label)/', '<nav ', $html ) );
		// The pattern, not the page: WordPress prints nothing for a block that is not registered.
		$pattern = WP_Block_Patterns_Registry::get_instance()->get_registered( 'mb-real-estate-theme/header' );
		$this->assertStringContainsString( '<!-- wp:site-title', $pattern['content'] );
		$this->assertStringNotContainsString( 'wp:polylang/', $pattern['content'], 'There is no language switcher without Polylang.' );

		$html = ProjectTheme::render_part( 'footer' );
		foreach ( $footer as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	/**
	 * Data for test_texts().
	 *
	 * @return array<string, array{string, string, string[], string[]}>
	 */
	public static function data_texts(): array {
		return array(
			'English'   => array(
				'en_US',
				'Main navigation',
				array( 'Buy', 'Agencies', 'Mortgage' ),
				array( '>Districts</h2>', 'aria-label="Districts"', '>All properties<', '>Podilskyi<', 'The property data is generated.' ),
			),
			'Ukrainian' => array(
				'uk',
				'Головна навігація',
				array( 'Купити', 'Агентства', 'Іпотека' ),
				array( '>Райони</h2>', 'aria-label="Райони"', '>Усі об’єкти<', '>Подільський<', 'Дані об’єктів згенеровані.' ),
			),
		);
	}

	/**
	 * The visitor sees typographic apostrophes. WordPress prints some as entities, and an escaped straight one stays straight.
	 *
	 * @return void
	 */
	public function test_apostrophes(): void {
		ProjectTheme::activate( 'uk' );

		$html = html_entity_decode( wptexturize( ProjectTheme::render_part( 'footer' ) ) );

		foreach ( array( 'Києві. Об’єкти агентств', '>Усі об’єкти<', 'Дані об’єктів' ) as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	/**
	 * Every link starts with the address of the site, also in a subdirectory.
	 *
	 * @return void
	 */
	public function test_addresses(): void {
		update_option( 'home', 'http://example.org/kyiv-homes' );
		$term_ids = $this->create_terms();
		ProjectTheme::activate();

		$this->assertSame( array( '', '/properties/', '/#agencies', '/#mortgage' ), $this->paths( 'header' ) );
		$this->assertSame(
			array(
				'/property-type/apartment/',
				'/property-type/house/',
				'/properties/',
				// Without the redirect of the archive. The first ID is the city.
				"/properties/?mbre_district=$term_ids[1]",
				"/properties/?mbre_district=$term_ids[2]",
				"/properties/?mbre_district=$term_ids[3]",
				'https://github.com/MaksymBerezhnoy/real-estate-platform',
				'/#agencies',
			),
			$this->paths( 'footer' )
		);
	}

	/**
	 * A new site without terms has no links to them, and no title above an empty list.
	 *
	 * @return void
	 */
	public function test_site_without_terms(): void {
		ProjectTheme::activate();
		$this->go_to( home_url( '/properties/' ) );

		$html = ProjectTheme::render_part( 'footer' );

		preg_match_all( '/navigation-item__label">([^<]+)/', $html, $matches );
		$this->assertSame( array( 'All properties', 'Code on GitHub', 'Agencies' ), $matches[1] );
		$this->assertSame( 1, substr_count( $html, 'aria-current="page"' ) );
		$this->assertStringNotContainsString( 'Districts', $html );
	}

	/**
	 * Only the missing term is left out, and the others keep the order of the menu.
	 *
	 * @return void
	 */
	public function test_missing_term(): void {
		ProjectTheme::activate();
		$this->create_term( Location::TAXONOMY, 'pecherskyi' );
		$this->create_term( Location::TAXONOMY, 'podilskyi' );

		$texts = array(
			'podilskyi'  => 'First',
			'obolonskyi' => 'Missing',
			'pecherskyi' => 'Last',
		);

		$this->assertSame( array( 'First', 'Last' ), array_column( mbre_term_links( Location::TAXONOMY, $texts ), 0 ) );
		$this->assertSame( array(), mbre_term_links( 'missing_taxonomy', $texts ) );
	}

	/**
	 * A link leads to its page only while visitors can read it. Before that it leads to the home page or is not there.
	 *
	 * @dataProvider data_pages
	 *
	 * @param string                $slug     Slug of the page.
	 * @param array<string, string> $names    Names of the link by template part.
	 * @param string|null           $fallback Address of the link without the page.
	 * @return void
	 */
	public function test_links_to_pages( string $slug, array $names, ?string $fallback ): void {
		$expect = function ( ?string $address ) use ( $names ): void {
			foreach ( $names as $part => $name ) {
				$this->assertSame( $address, $this->addresses( $part )[ $name ] ?? null, $part );
			}
		};
		$expect( $fallback );

		$file_id = self::factory()->attachment->create( array( 'post_name' => $slug ) );
		$this->assertNotNull( get_page_by_path( $slug ) );
		$expect( $fallback );
		wp_delete_attachment( $file_id, true );

		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => $slug,
				'post_status' => 'draft',
			)
		);
		$expect( $fallback );

		wp_publish_post( $page_id );
		$expect( "http://example.org/$slug/" );

		$this->go_to( "http://example.org/$slug/" );

		foreach ( array_keys( $names ) as $part ) {
			$this->activate_again();
			preg_match_all( '~<a [^>]*href="([^"]+)" aria-current="page">~', ProjectTheme::render_part( $part ), $matches );
			$this->assertSame( array( "http://example.org/$slug/" ), $matches[1], $part );
		}

		// The page is published, but visitors get a form for the password.
		foreach ( array(
			'secret' => $fallback,
			''       => "http://example.org/$slug/",
		) as $password => $address ) {
			wp_update_post(
				array(
					'ID'            => $page_id,
					'post_password' => $password,
				)
			);
			$expect( $address );
		}

		wp_trash_post( $page_id );
		$expect( $fallback );
	}

	/**
	 * Data for test_links_to_pages().
	 *
	 * @return array<string, array{string, array<string, string>, string|null}>
	 */
	public static function data_pages(): array {
		return array(
			'about'    => array(
				'about',
				array(
					'header' => 'About the project',
					'footer' => 'About the project',
				),
				null,
			),
			'agencies' => array(
				'agencies',
				array(
					'header' => 'Agencies',
					'footer' => 'Agencies',
				),
				'http://example.org/#agencies',
			),
			'map'      => array(
				'map',
				array(
					'header' => 'Map',
					'footer' => 'Map search',
				),
				null,
			),
			'mortgage' => array( 'mortgage', array( 'header' => 'Mortgage' ), 'http://example.org/#mortgage' ),
		);
	}

	/**
	 * The catalog gets the address of the map search page from the theme, and nothing while visitors cannot open it.
	 *
	 * @return void
	 */
	public function test_map_address_for_the_catalog(): void {
		$this->assertSame( '', $this->map_url() );

		ProjectTheme::activate();
		$this->assertSame( '', $this->map_url() );

		$page_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'map',
				'post_status' => 'draft',
			)
		);
		$this->assertSame( '', $this->map_url() );
		// What another callback has found stays.
		$this->assertSame( 'http://example.org/other/', $this->map_url( 'http://example.org/other/' ) );

		wp_publish_post( $page_id );
		$this->assertSame( 'http://example.org/map/', $this->map_url() );

		wp_update_post(
			array(
				'ID'            => $page_id,
				'post_password' => 'secret',
			)
		);
		$this->assertSame( '', $this->map_url() );
	}

	/**
	 * A callback that runs before the theme and returns no address does not break the catalog.
	 *
	 * @testWith [null]
	 *           [["http://example.org/other/"]]
	 *
	 * @param mixed $earlier What the earlier callback returns.
	 * @return void
	 */
	public function test_map_address_after_a_wrong_callback( mixed $earlier ): void {
		ProjectTheme::activate();
		add_filter( 'mbre_map_url', static fn (): mixed => $earlier, 5 );
		$filters = new GridFilters( array(), SearchSort::Newest, 'en' );
		$panel   = new GridPanel( 'grid-1', $filters, $filters->criteria( 12 ), null );

		$this->assertSame( $earlier, $this->map_url() );
		$this->assertSame( '', $panel->map_url() );

		self::factory()->post->create(
			array(
				'post_type' => 'page',
				'post_name' => 'map',
			)
		);
		$this->assertSame( 'http://example.org/map/', $panel->map_url() );
	}

	/**
	 * A page with the same slug under another page is not the page of the menu.
	 *
	 * @return void
	 */
	public function test_page_under_another_page(): void {
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_name'   => 'agencies',
				'post_parent' => self::factory()->post->create( array( 'post_type' => 'page' ) ),
			)
		);

		$this->assertSame( 'http://example.org/#agencies', $this->addresses( 'header' )['Agencies'] );
	}

	/**
	 * The links keep their order when only some of the pages exist.
	 *
	 * @return void
	 */
	public function test_order_of_the_links(): void {
		foreach ( array( 'about', 'map', 'mortgage' ) as $slug ) {
			self::factory()->post->create(
				array(
					'post_type' => 'page',
					'post_name' => $slug,
				)
			);
		}

		$this->assertSame( array( 'Buy', 'Map', 'Agencies', 'Mortgage', 'About the project' ), array_keys( $this->addresses( 'header' ) ) );
		$this->assertSame( array( 'All properties', 'Map search', 'About the project', 'Code on GitHub', 'Agencies' ), array_keys( $this->addresses( 'footer' ) ) );
	}

	/**
	 * A language without a label of its own in the switcher gets its code.
	 *
	 * @return void
	 */
	public function test_label_of_another_language(): void {
		ProjectTheme::activate();

		$link = '<li><a lang="%1$s" hreflang="%1$s" href="/"><span class="pll-switcher-label">%2$s</span></a></li>';
		$html = '<nav class="pll-switcher"><ul>' . sprintf( $link, 'uk', 'Українська' ) . sprintf( $link, 'pt-BR', 'Português &amp; more' ) . '</ul></nav>';
		$html = mbre_prepare_language_switcher( $html );

		$this->assertStringContainsString( '<a aria-label="UA, Українська" lang="uk" hreflang="uk" href="/"><span class="pll-switcher-label">UA</span></a>', $html );
		$this->assertStringContainsString( '<a aria-label="PT, Português &amp; more" lang="pt-BR" hreflang="pt-BR" href="/"><span class="pll-switcher-label">PT</span></a>', $html );
	}

	/**
	 * A link without a label, which another plugin may print, does not take the label of the next one.
	 *
	 * @return void
	 */
	public function test_link_without_a_label(): void {
		ProjectTheme::activate();

		$flag = '<a lang="uk" hreflang="uk" href="/"><img src="uk.png" alt="Українська"></a>';
		$html = mbre_prepare_language_switcher( '<nav class="pll-switcher">' . $flag . '<a lang="en-US" hreflang="en-US" href="/en/"><span class="pll-switcher-label">English</span></a></nav>' );

		$this->assertStringContainsString( $flag . '<a aria-label="EN, English" lang="en-US" hreflang="en-US" href="/en/"><span class="pll-switcher-label">EN</span></a>', $html );
	}

	/**
	 * Without the plugin the catalog link leads to the home page.
	 *
	 * @return void
	 */
	public function test_missing_catalog(): void {
		ProjectTheme::activate();
		add_filter( 'post_type_archive_link', '__return_false' );

		$this->assertSame( home_url( '/' ), mbre_catalog_url() );
	}

	/**
	 * The footer reads the terms of a taxonomy together, not one by one.
	 *
	 * @return void
	 */
	public function test_queries(): void {
		$term_ids = $this->create_terms();
		ProjectTheme::activate();
		wp_cache_delete_multiple( $term_ids, 'terms' );

		$queries = array();
		add_filter(
			'query',
			static function ( string $query ) use ( &$queries ): string {
				// WordPress also looks for a saved copy of a part, by the name of the theme.
				if ( str_contains( $query, $GLOBALS['wpdb']->terms ) && ! str_contains( $query, 'wp_theme' ) ) {
					$queries[] = $query;
				}

				return $query;
			}
		);
		// The first time: WordPress runs the file of a pattern once per request.
		ProjectTheme::render_part( 'footer' );

		// WordPress reads the IDs and then the terms, for each of the two taxonomies, and the city once.
		$this->assertCount( 5, $queries, implode( "\n", $queries ) );
	}

	/**
	 * Asks for the address of the map search page, the way the catalog does.
	 *
	 * @param string $url Address known so far.
	 * @return mixed
	 *
	 * @phpstan-impure
	 */
	private function map_url( string $url = '' ): mixed {
		return apply_filters( 'mbre_map_url', $url );
	}

	/**
	 * Runs the patterns again: WordPress runs the file of each once.
	 *
	 * @return void
	 */
	private function activate_again(): void {
		ProjectTheme::deactivate();
		ProjectTheme::activate();
	}

	/**
	 * Returns the menu links of a template part as they are now.
	 *
	 * @param string $part Template part.
	 * @return array<string, string> Addresses by name.
	 */
	private function addresses( string $part ): array {
		$this->activate_again();
		preg_match_all( '/ href="([^"]+)"[^>]*><span class="wp-block-navigation-item__label">([^<]+)/', ProjectTheme::render_part( $part ), $matches );

		return array_combine( $matches[2], $matches[1] );
	}

	/**
	 * Returns the links of a template part without the address of the site.
	 *
	 * @param string $part Template part.
	 * @return string[]
	 */
	private function paths( string $part ): array {
		preg_match_all( '/ href="([^"]+)"/', ProjectTheme::render_part( $part ), $matches );

		return array_map( static fn ( string $url ): string => str_replace( 'http://example.org/kyiv-homes', '', $url ), $matches[1] );
	}

	/**
	 * Creates the terms that the footer links to.
	 *
	 * @return int[] Term IDs.
	 */
	private function create_terms(): array {
		$city     = $this->create_term( Location::TAXONOMY, 'kyiv' );
		$term_ids = array( $city );

		foreach ( array( 'podilskyi', 'pecherskyi', 'dniprovskyi' ) as $slug ) {
			$term_ids[] = $this->create_term( Location::TAXONOMY, $slug, $city );
		}

		$term_ids[] = $this->create_term( PropertyType::TAXONOMY, 'apartment' );
		$term_ids[] = $this->create_term( PropertyType::TAXONOMY, 'house' );

		return $term_ids;
	}

	/**
	 * Creates a term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Slug.
	 * @param int    $city     Parent term ID.
	 * @return int
	 */
	private function create_term( string $taxonomy, string $slug, int $city = 0 ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'slug'     => $slug,
				'parent'   => $city,
			)
		);
	}
}

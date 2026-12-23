<?php
/**
 * Tests for what search engines read in the head of a page.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Seo;

use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Grid\GridPanel;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Search\SearchResult;
use MB\RealEstate\Search\SearchSort;
use MB\RealEstate\Seo\SearchEngineTags;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Search engine tags tests. Pages are opened by their address and rendered from the theme's templates.
 */
final class SearchEngineTagsTest extends WP_UnitTestCase {

	use SourceBlocks;

	private const CATALOG = 'http://example.org/properties/';

	private const NO_INDEX = array( null, 'follow, max-image-preview:large, noindex', null );

	/**
	 * Term IDs by slug.
	 *
	 * @var array<string, int>
	 */
	private array $locations = array();

	/**
	 * Creates 21 properties in the Podilskyi district, one page and one more, and an empty district.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();
		ProjectTheme::activate();
		$this->use_permalinks( '/%postname%/' );

		foreach ( array(
			'kyiv'       => '',
			'podilskyi'  => 'kyiv',
			'obolonskyi' => 'kyiv',
			'vynohradar' => 'podilskyi',
		) as $slug => $above ) {
			$this->locations[ $slug ] = self::factory()->term->create(
				array(
					'taxonomy' => Location::TAXONOMY,
					'slug'     => $slug,
					'name'     => ucfirst( $slug ) . ' & "Co"',
					'parent'   => $this->locations[ $above ] ?? 0,
				)
			);
		}

		$ids = self::factory()->post->create_many( 21, array( 'post_type' => Property::POST_TYPE ) );

		foreach ( $ids as $post_id ) {
			wp_set_object_terms( $post_id, $this->locations['podilskyi'], Location::TAXONOMY );
		}

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder( new IndexLanguage() ) )->build_many( $ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );
	}

	/**
	 * Puts the built blocks, plain permalinks and the theme settings back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		$_GET = array();
		// The head of a property adds it, and the tests of the theme would find it.
		wp_dequeue_style( 'mbre-property' );
		wp_deregister_style( 'mbre-property' );
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The catalog and the page of one district are for the index, each under one address.
	 *
	 * @dataProvider data_indexed
	 *
	 * @param string $query     Query string; a slug in braces stands for a term ID.
	 * @param string $canonical Query string of the canonical address.
	 * @param string $text      Beginning of the description.
	 * @return void
	 */
	public function test_indexed_catalog_pages( string $query, string $canonical, string $text ): void {
		list( $url, $robots, $description ) = $this->open_catalog( self::CATALOG . $this->fill( $query ) );

		$this->assertSame( self::CATALOG . $this->fill( $canonical ), $url );
		$this->assertStringNotContainsString( 'noindex', $robots );
		$this->assertStringStartsWith( $text, (string) $description );
	}

	/**
	 * Data for test_indexed_catalog_pages().
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function data_indexed(): array {
		$catalog  = 'All apartments and houses for sale in Kyiv';
		$district = 'Podilskyi & "Co", Kyiv: 21 properties for sale.';

		return array(
			'catalog'                       => array( '', '', $catalog ),
			'catalog, first page'           => array( '?mbre_page=1', '', $catalog ),
			'catalog, second page'          => array( '?mbre_page=2', '?mbre_page=2', $catalog ),
			'district'                      => array( '?mbre_district={podilskyi}', '?mbre_district={podilskyi}', $district ),
			'district, first page'          => array( '?mbre_page=1&mbre_district={podilskyi}', '?mbre_district={podilskyi}', $district ),
			'district, second page'         => array( '?mbre_district={podilskyi}&mbre_page=2', '?mbre_district={podilskyi}&mbre_page=2', $district ),
			'district, other order'         => array( '?mbre_page=2&mbre_district={podilskyi}', '?mbre_district={podilskyi}&mbre_page=2', $district ),
			'district, name in percentages' => array( '?mbre%5Fdistrict={podilskyi}', '?mbre_district={podilskyi}', $district ),
		);
	}

	/**
	 * The heading and the title of the catalog name the chosen type and district, and the title also the page.
	 *
	 * @dataProvider data_titles
	 *
	 * @param string $query   Query string; a slug in braces stands for a term ID.
	 * @param string $heading Expected heading.
	 * @param string $page    Expected part of the title with the page number.
	 * @return void
	 */
	public function test_titles_of_the_catalog( string $query, string $heading, string $page = '' ): void {
		foreach ( array( 'apartment', 'house', 'castle' ) as $slug ) {
			$this->locations[ $slug ] = self::factory()->term->create(
				array(
					'taxonomy' => PropertyType::TAXONOMY,
					'slug'     => $slug,
					'name'     => ucfirst( $slug ),
				)
			);
		}

		$this->open_catalog( self::CATALOG . $this->fill( $query ) );

		$html = get_the_block_template_html();
		$this->assertSame( 1, preg_match( '~<h1[^>]*>([^<]*)</h1>~', $html, $matches ) );
		$this->assertSame( $heading, html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5 ) );

		$title = html_entity_decode( wp_get_document_title(), ENT_QUOTES | ENT_HTML5 );
		// WordPress makes the quotes and the dash of a title typographic.
		$this->assertSame( str_replace( '"Co"', '“Co”', $heading ) . "$page – " . get_bloginfo( 'name' ), $title );
	}

	/**
	 * Data for test_titles_of_the_catalog().
	 *
	 * @return array<string, array{0: string, 1: string, 2?: string}>
	 */
	public static function data_titles(): array {
		$all      = 'Real estate for sale in Kyiv';
		$district = ': Podilskyi & "Co"';

		return array(
			'catalog'                       => array( '', $all ),
			'second page'                   => array( '?mbre_page=2', $all, ' – Page 2' ),
			'apartments'                    => array( '?mbre_type={apartment}', 'Apartments for sale in Kyiv' ),
			'houses'                        => array( '?mbre_type={house}', 'Houses for sale in Kyiv' ),
			'type without a text'           => array( '?mbre_type={castle}', $all ),
			'type that does not exist'      => array( '?mbre_type=999999', $all ),
			'district'                      => array( '?mbre_district={podilskyi}', $all . $district ),
			'district, second page'         => array( '?mbre_district={podilskyi}&mbre_page=2', $all . $district, ' – Page 2' ),
			'district and type'             => array( '?mbre_district={podilskyi}&mbre_type={apartment}', 'Apartments for sale in Kyiv' . $district ),
			'other filters are not named'   => array( '?mbre_type={house}&mbre_rooms=2&mbre_text=street', 'Houses for sale in Kyiv' ),
			'city, which is not a district' => array( '?mbre_district={kyiv}', $all ),
			'district as a list'            => array( '?mbre_district[]={podilskyi}', $all ),
			// WordPress would add the number to the title, and the grid shows the first page.
			'page of WordPress'             => array( '?page=2', $all ),
		);
	}

	/**
	 * Any other address of the catalog is not for the index, and its links are still followed.
	 *
	 * @dataProvider data_not_indexed
	 *
	 * @param string $query Query string; a slug in braces stands for a term ID.
	 * @return void
	 */
	public function test_other_catalog_pages_are_not_indexed( string $query ): void {
		$this->assertSame( self::NO_INDEX, $this->open_catalog( self::CATALOG . $this->fill( $query ) ) );
	}

	/**
	 * Data for test_other_catalog_pages_are_not_indexed().
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_not_indexed(): array {
		return array(
			'text'                         => array( '?mbre_text=street' ),
			'type'                         => array( '?mbre_type=1' ),
			'rooms'                        => array( '?mbre_rooms=2' ),
			'price'                        => array( '?mbre_price_max=100000' ),
			'floor'                        => array( '?mbre_floor_min=2' ),
			'agency'                       => array( '?mbre_agency_id=1' ),
			'sort order'                   => array( '?mbre_sort=price_asc' ),
			'unknown parameter'            => array( '?utm_source=letter' ),
			'search of WordPress'          => array( '?s=street' ),
			'district and rooms'           => array( '?mbre_district={podilskyi}&mbre_rooms=2' ),
			'district and sort order'      => array( '?mbre_district={podilskyi}&mbre_sort=price_asc' ),
			'district and empty text'      => array( '?mbre_text=&mbre_district={podilskyi}' ),
			'district and unknown'         => array( '?mbre_district={podilskyi}&utm_source=letter' ),
			'no district'                  => array( '?mbre_district=' ),
			'district that does not exist' => array( '?mbre_district=999999' ),
			'district with a zero'         => array( '?mbre_district=0{podilskyi}' ),
			'district as a list'           => array( '?mbre_district[]={podilskyi}' ),
			'district without properties'  => array( '?mbre_district={obolonskyi}' ),
			'city'                         => array( '?mbre_district={kyiv}' ),
			'part of a district'           => array( '?mbre_district={vynohradar}' ),
			'page that is not a number'    => array( '?mbre_page=two' ),
			'page with a zero'             => array( '?mbre_page=02' ),
			'page zero'                    => array( '?mbre_page=0' ),
			'page as a list'               => array( '?mbre_page[]=2' ),
			'page after the last one'      => array( '?mbre_page=3' ),
			'district, after the last one' => array( '?mbre_district={podilskyi}&mbre_page=3' ),
		);
	}

	/**
	 * The page itself is a parameter when permalinks are plain.
	 *
	 * @return void
	 */
	public function test_plain_permalinks(): void {
		$this->use_permalinks( '' );
		$catalog = 'http://example.org/?post_type=mbre_property';

		$this->assertSame( $catalog, $this->open_catalog( $catalog )[0] );
		$this->assertSame( $this->fill( "$catalog&mbre_district={podilskyi}" ), $this->open_catalog( $this->fill( "$catalog&mbre_district={podilskyi}" ) )[0] );
		$this->assertSame( self::NO_INDEX, $this->open_catalog( "$catalog&mbre_rooms=2" ) );
	}

	/**
	 * A search that cannot answer for a minute does not take a page out of the index.
	 *
	 * @return void
	 */
	public function test_unavailable_search(): void {
		( new IndexState() )->mark_not_filled();
		list( $url, $robots, $description ) = $this->open_catalog( self::CATALOG . $this->fill( '?mbre_district={podilskyi}&mbre_page=2' ) );

		$this->assertSame( self::CATALOG . $this->fill( '?mbre_district={podilskyi}&mbre_page=2' ), $url );
		$this->assertStringNotContainsString( 'noindex', $robots );
		$this->assertSame( 'Podilskyi & "Co", Kyiv: apartments and houses for sale, with prices and photos.', $description );
	}

	/**
	 * The tags of the catalog take no query: the grid has found and counted the properties.
	 *
	 * @return void
	 */
	public function test_catalog_tags_take_no_query(): void {
		$this->open_catalog( self::CATALOG . $this->fill( '?mbre_district={podilskyi}' ) );
		$before = get_num_queries();
		$this->read_head();

		$this->assertSame( $before, get_num_queries() );
	}

	/**
	 * The number in the description of a district has the space of the Ukrainian WordPress as a character.
	 *
	 * @testWith ["&nbsp;"]
	 *           ["\u00A0"]
	 *
	 * @param string $thousands_separator Separator in the locale: WordPress makes the entity from a usual space.
	 * @return void
	 */
	public function test_district_with_thousands_of_properties( string $thousands_separator ): void {
		$separator = $GLOBALS['wp_locale']->number_format['thousands_sep'];
		$this->open_catalog( self::CATALOG . $this->fill( '?mbre_district={podilskyi}' ) );
		$filters = new GridFilters( wp_unslash( $_GET ), SearchSort::Newest, 'en' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The address of the test.

		try {
			$GLOBALS['wp_locale']->number_format['thousands_sep'] = $thousands_separator;
			do_action( 'mbre_grid_page_shown', new GridPanel( 'grid-1', $filters, $filters->criteria( 20 ), new SearchResult( array(), 8325, 417, true ) ) );

			// The HTML as it is: the tag processor of read_head() would turn the entity into the same space.
			$head = get_echo( 'wp_head' );
			$this->assertStringContainsString( "Kyiv: 8\u{00A0}325 properties for sale.", $head );
			$this->assertStringNotContainsString( '&nbsp;', $head );
		} finally {
			$GLOBALS['wp_locale']->number_format['thousands_sep'] = $separator;
		}
	}

	/**
	 * A property is described by its fields.
	 *
	 * @return void
	 */
	public function test_property(): void {
		$post_id = $this->create_property();
		$text    = "2 rooms, 54.5 m², 5/9 fl., \$85\u{00A0}000, Khoryva St, 1 \"A\", Podilskyi & \"Co\".";

		$this->assertSame( array( get_permalink( $post_id ), "For sale: $text" ), $this->open_property( $post_id ) );

		update_post_meta( $post_id, MetaKey::Sold->value, true );
		$this->assertSame( "Sold: $text", $this->open_property( $post_id )[1] );
	}

	/**
	 * Search results cut a long description, so the address, the longest field, is the one that gets shorter.
	 *
	 * @return void
	 */
	public function test_long_address(): void {
		$post_id = $this->create_property();
		update_post_meta( $post_id, MetaKey::Address->value, str_repeat( 'вулиця ', 28 ) );
		$text = (string) $this->open_property( $post_id )[1];

		$this->assertSame( 160, mb_strlen( $text ) );
		$this->assertStringStartsWith( "For sale: 2 rooms, 54.5 m², 5/9 fl., \$85\u{00A0}000, вулиця вулиця", $text );
		$this->assertStringEndsWith( '…', $text );
	}

	/**
	 * The description takes no query of its own: the blocks of the page have read the same fields.
	 *
	 * @return void
	 */
	public function test_property_description_takes_no_query(): void {
		$post_id = $this->create_property();
		$this->open_property( $post_id );
		wp_cache_flush();
		$this->go_to( get_permalink( $post_id ) );
		( new PropertyCardFactory() )->create( $post_id );
		$before = get_num_queries();

		$this->assertStringContainsString( 'For sale', get_echo( array( new SearchEngineTags(), 'print_tags' ) ) );
		$this->assertSame( $before, get_num_queries() );
	}

	/**
	 * Without fields there is nothing to say.
	 *
	 * @return void
	 */
	public function test_property_without_fields(): void {
		$this->assertNull( $this->open_property( self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ) )[1] );
	}

	/**
	 * A password hides the fields in the head too, also from those who have entered it.
	 *
	 * @return void
	 */
	public function test_property_with_a_password(): void {
		$post_id = $this->create_property( array( 'post_password' => 'secret' ) );
		$this->assertNull( $this->open_property( $post_id )[1] );

		add_filter( 'post_password_required', '__return_false' );
		$this->assertNull( $this->open_property( $post_id )[1] );
	}

	/**
	 * The home page has its own description and one address, and a post of the blog has no description.
	 *
	 * @return void
	 */
	public function test_other_pages(): void {
		foreach ( array( '/', '/?utm_source=letter' ) as $url ) {
			$this->go_to( home_url( $url ) );
			list( $canonical, , $description ) = $this->read_head();

			$this->assertSame( home_url( '/' ), $canonical );
			$this->assertStringStartsWith( 'Apartments and houses for sale in Kyiv from', (string) $description );
		}

		// WordPress prints the address of a page that is chosen as the home page. There must not be two.
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		$this->go_to( home_url( '/' ) );
		$this->assertSame( home_url( '/' ), $this->read_head()[0] );

		$this->go_to( get_permalink( self::factory()->post->create() ) );
		$this->assertNull( $this->read_head()[2] );
	}

	/**
	 * The excerpt of a page is its description, unless the page has a password. WordPress prints the address itself.
	 *
	 * @return void
	 */
	public function test_page_with_an_excerpt(): void {
		$page_id = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_excerpt' => "About <b>\"Kyiv\"</b>\n& us",
			)
		);
		$this->assertTrue( post_type_supports( 'page', 'excerpt' ) );

		$this->go_to( get_permalink( $page_id ) );
		list( $canonical, , $description ) = $this->read_head();
		$this->assertSame( get_permalink( $page_id ), $canonical );
		$this->assertSame( 'About "Kyiv" & us', $description );

		foreach ( array(
			array( array( 'post_excerpt' => str_repeat( 'я', 161 ) ), str_repeat( 'я', 159 ) . '…' ),
			array( array( 'post_password' => 'secret' ), null ),
			array(
				array(
					'post_password' => '',
					'post_excerpt'  => '',
				),
				null,
			),
		) as list( $changes, $expected ) ) {
			wp_update_post( array( 'ID' => $page_id ) + $changes );
			$this->go_to( get_permalink( $page_id ) );
			// A block of the page may leave another post behind.
			$GLOBALS['post'] = self::factory()->post->create_and_get(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress restores it after the test.
			$this->assertSame( $expected, $this->read_head()[2] );
		}
	}

	/**
	 * Opens a page of the catalog the way the template loader does.
	 *
	 * @param string $url Address.
	 * @return array{string|null, string, string|null} Canonical address, robots and description.
	 */
	private function open_catalog( string $url ): array {
		global $wp_actions;

		$this->go_to( $url );
		$this->assertFalse( is_404() );
		$wp_actions['template_redirect'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Running the action would redirect.
		get_post_type_archive_template();
		get_the_block_template_html();

		return $this->read_head();
	}

	/**
	 * Opens the page of a property.
	 *
	 * @param int $post_id Property ID.
	 * @return array{string|null, string|null} Canonical address and description.
	 */
	private function open_property( int $post_id ): array {
		$this->go_to( get_permalink( $post_id ) );
		list( $url, , $description ) = $this->read_head();

		return array( $url, $description );
	}

	/**
	 * Prints the head and reads its tags. None of them may come twice.
	 *
	 * @return array{string|null, string, string|null} Canonical address, robots and description.
	 */
	private function read_head(): array {
		$tags  = new WP_HTML_Tag_Processor( get_echo( 'wp_head' ) );
		$found = array();

		while ( $tags->next_tag() ) {
			$name = $tags->get_attribute( 'LINK' === $tags->get_tag() ? 'rel' : 'name' );

			if ( in_array( $name, array( 'canonical', 'robots', 'description' ), true ) ) {
				$this->assertArrayNotHasKey( $name, $found );
				$found[ $name ] = $tags->get_attribute( 'canonical' === $name ? 'href' : 'content' );
			}
		}

		// The order of the directives means nothing.
		$robots = explode( ', ', $found['robots'] ?? '' );
		sort( $robots );

		return array( $found['canonical'] ?? null, implode( ', ', $robots ), $found['description'] ?? null );
	}

	/**
	 * Creates a property with all the fields of the description.
	 *
	 * @param array<string, string> $args Post fields.
	 * @return int
	 */
	private function create_property( array $args = array() ): int {
		$post_id = self::factory()->post->create( $args + array( 'post_type' => Property::POST_TYPE ) );
		wp_set_object_terms( $post_id, $this->locations['podilskyi'], Location::TAXONOMY );

		foreach ( array(
			array( MetaKey::Price, 85000 ),
			array( MetaKey::Area, 54.5 ),
			array( MetaKey::Rooms, 2 ),
			array( MetaKey::Floor, 5 ),
			array( MetaKey::FloorsTotal, 9 ),
			array( MetaKey::Address, 'Khoryva St, 1 "A"' ),
		) as list( $key, $value ) ) {
			update_post_meta( $post_id, $key->value, $value );
		}

		return $post_id;
	}

	/**
	 * Puts term IDs in the place of slugs.
	 *
	 * @param string $query Query string with slugs in braces.
	 * @return string
	 */
	private function fill( string $query ): string {
		foreach ( $this->locations as $slug => $term_id ) {
			$query = str_replace( '{' . $slug . '}', (string) $term_id, $query );
		}

		return $query;
	}

	/**
	 * Sets the permalinks and registers the archive address for them.
	 *
	 * @param string $structure Permalink structure, empty for plain permalinks.
	 * @return void
	 */
	private function use_permalinks( string $structure ): void {
		$this->set_permalink_structure( $structure );
		( new Property() )->register_post_type();
		flush_rewrite_rules( false );
	}
}

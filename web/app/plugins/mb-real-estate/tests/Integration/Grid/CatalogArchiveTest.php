<?php
/**
 * Tests for the catalog page: the archive of the post type.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Grid;

use MB\RealEstate\I18n\TextDomain;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use MB\RealEstate\Tests\Integration\Theme\ProjectTheme;
use WP_Query;
use WP_Translation_Controller;
use WP_UnitTestCase;

/**
 * Catalog archive tests. The page is rendered from the theme's template and the source blocks.
 */
final class CatalogArchiveTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Turns on the theme, the source blocks and the archive address.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();

		ProjectTheme::activate();

		// The archive rule is only added while pretty permalinks are on.
		$this->set_permalink_structure( '/%postname%/' );
		( new Property() )->register_post_type();
		flush_rewrite_rules( false );
	}

	/**
	 * Puts the built blocks, plain permalinks and the theme settings back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		$_GET = array();

		unload_textdomain( TextDomain::DOMAIN, true );
		// A reloadable unload keeps the file in the controller.
		WP_Translation_Controller::get_instance()->unload_textdomain( TextDomain::DOMAIN );
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );

		parent::tear_down();
		self::load_plugin_translation();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The page has one heading, the filter panel and twenty cards, and no link to a missing page.
	 *
	 * @dataProvider data_page
	 *
	 * @param string $locale Locale of the theme and the plugin.
	 * @param string $title  Main heading.
	 * @param string $found  Number of found properties.
	 * @return void
	 */
	public function test_page( string $locale, string $title, string $found ): void {
		ProjectTheme::deactivate();
		ProjectTheme::activate( $locale );
		self::load_plugin_translation();
		$this->create_properties( 21 );

		list( $status, $html ) = $this->open( '/properties/' );

		$this->assertSame( 200, $status );
		$this->assertSame( 1, preg_match_all( '/<h1[^>]*>([^<]+)<\/h1>/', $html, $headings ) );
		$this->assertSame( array( $title ), $headings[1] );
		$this->assertStringContainsString( '<form', $html );
		$this->assertSame( 20, substr_count( $html, '<article' ) );
		$this->assertStringContainsString( esc_html( $found ), $html );
		$this->assertStringContainsString( 'href="' . home_url( '/properties/' ) . '" aria-current="page"', $html );
		$this->assertStringNotContainsString( '/about/', $html );
		// The region ID is a counter: a single grid has the same one on every page of the catalog.
		$this->assertSame( 1, substr_count( $html, 'data-wp-router-region="mbre-property-grid-' ) );
		$this->assertSame( 1, substr_count( $html, 'data-wp-router-region="mbre-catalog-title"' ) );
	}

	/**
	 * Data for test_page().
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function data_page(): array {
		return array(
			'English'   => array( 'en_US', 'Real estate for sale in Kyiv', 'Properties found: 21' ),
			'Ukrainian' => array( 'uk', 'Нерухомість на продаж у Києві', 'Знайдено об\'єктів: 21' ),
		);
	}

	/**
	 * Loads the plugin's translation for the locale of the request.
	 *
	 * @return void
	 */
	private static function load_plugin_translation(): void {
		unload_textdomain( TextDomain::DOMAIN, true );
		// An earlier unload without reloading turns off loading on demand for the domain.
		unset( $GLOBALS['l10n_unloaded'][ TextDomain::DOMAIN ] );
		( new TextDomain( dirname( plugin_basename( MBRE_PLUGIN_FILE ) ) . '/languages' ) )->load();
	}

	/**
	 * Filters and pages work through the address alone.
	 *
	 * @return void
	 */
	public function test_query_string(): void {
		$ids = $this->create_properties( 21, array( 1 => 2 ) );

		list( $status, $html ) = $this->open( '/properties/?mbre_rooms=2' );
		$this->assertSame( 200, $status );
		$this->assertStringContainsString( 'Properties found: 1<', $html );
		$this->assertStringContainsString( get_the_title( $ids[1] ), $html );
		$this->assertSame( 1, substr_count( $html, '<article' ) );

		list( $status, $html ) = $this->open( '/properties/?mbre_page=2' );
		$this->assertSame( 200, $status );
		$this->assertSame( 1, substr_count( $html, '<article' ) );
	}

	/**
	 * A page after the last one is missing, and an index that cannot answer is an error.
	 *
	 * @return void
	 */
	public function test_status_comes_from_the_grid(): void {
		$this->create_properties( 1 );

		$this->assertSame( 404, $this->open( '/properties/?mbre_page=2' )[0] );

		( new IndexState() )->mark_not_filled();
		$this->assertSame( 503, $this->open( '/properties/' )[0] );
	}

	/**
	 * A catalog without properties is still a page.
	 *
	 * @return void
	 */
	public function test_empty_catalog(): void {
		$this->create_properties( 0 );

		list( $status, $html ) = $this->open( '/properties/' );

		$this->assertSame( 200, $status );
		$this->assertStringContainsString( 'There are no properties yet', $html );
	}

	/**
	 * Pages of the main query do not exist: the grid has its own parameter.
	 *
	 * @return void
	 */
	public function test_pages_of_the_main_query_are_missing(): void {
		update_option( 'posts_per_page', 1 );
		$this->create_properties( 3 );

		foreach ( array( '/properties/page/2/', '/properties/page/2/?mbre_rooms=2', '/properties/page/2/?s=title', '/properties/?paged=2' ) as $url ) {
			$this->assertSame( 404, $this->open( $url )[0], $url );
			$this->assertNull( redirect_canonical( home_url( $url ), false ), $url );
		}
	}

	/**
	 * The main query neither selects nor counts properties, with or without filters.
	 *
	 * @return void
	 */
	public function test_main_query_does_not_read_posts(): void {
		global $wpdb;

		$this->create_properties( 2 );
		$queries = array();
		add_filter(
			'query',
			static function ( string $sql ) use ( &$queries ): string {
				$queries[] = $sql;

				return $sql;
			}
		);

		foreach ( array( '/properties/', '/properties/?mbre_rooms=2&mbre_page=2' ) as $url ) {
			$this->go_to( home_url( $url ) );

			$this->assertTrue( is_post_type_archive( Property::POST_TYPE ) );
			$this->assertSame( array(), $GLOBALS['wp_query']->posts );
		}

		$this->assertSame( array(), array_values( array_filter( $queries, static fn ( string $sql ): bool => str_contains( $sql, $wpdb->posts ) ) ) );
	}

	/**
	 * The feed, a single property, a draft preview and a term archive keep their posts.
	 *
	 * @return void
	 */
	public function test_other_pages_keep_their_posts(): void {
		$ids  = $this->create_properties( 2 );
		$term = self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) );
		wp_set_object_terms( $ids[0], $term, PropertyType::TAXONOMY );

		foreach ( array(
			array( home_url( '/properties/feed/' ), 2 ),
			array( get_permalink( $ids[0] ), 1 ),
			array( home_url( '/?post_type=' . Property::POST_TYPE . '&p=' . $ids[0] ), 1 ),
			array( home_url( '/?' . PropertyType::TAXONOMY . '=' . get_term( $term )->slug ), 1 ),
		) as list( $url, $expected ) ) {
			$this->go_to( $url );

			$this->assertCount( $expected, $GLOBALS['wp_query']->posts, $url );
			$this->assertFalse( is_404(), $url );
		}
	}

	/**
	 * A second query on the catalog page and the list table in the admin keep their posts.
	 *
	 * @return void
	 */
	public function test_other_queries_keep_their_posts(): void {
		$this->create_properties( 2 );
		$arguments = array(
			'post_type'      => Property::POST_TYPE,
			'posts_per_page' => 1,
		);

		$this->go_to( home_url( '/properties/' ) );
		$this->assertSame( 2, ( new WP_Query( $arguments ) )->found_posts );

		set_current_screen( 'edit-' . Property::POST_TYPE );
		$GLOBALS['wp_the_query'] = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The main query of an admin page.
		$GLOBALS['wp_the_query']->query( $arguments );

		$this->assertTrue( $GLOBALS['wp_the_query']->is_post_type_archive() );
		$this->assertSame( 2, $GLOBALS['wp_the_query']->found_posts );
	}

	/**
	 * Opens an address the way the template loader does.
	 *
	 * @param string $url Address from the site root.
	 * @return array{int, string} Status code and markup, empty when WordPress finds no page.
	 */
	private function open( string $url ): array {
		global $wp_actions;

		$status = 0;
		$listen = static function ( string $header, int $code ) use ( &$status ): string {
			$status = $code;

			return $header;
		};
		add_filter( 'status_header', $listen, 10, 2 );
		$this->go_to( home_url( $url ) );
		$html = '';

		if ( ! is_404() ) {
			$wp_actions['template_redirect'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Running the action would redirect.
			get_post_type_archive_template();
			$html = get_the_block_template_html();
		}

		remove_filter( 'status_header', $listen );

		return array( $status, $html );
	}

	/**
	 * Creates indexed properties.
	 *
	 * @param int             $count Number of properties.
	 * @param array<int, int> $rooms Rooms by the number of the property, from zero.
	 * @return list<int>
	 */
	private function create_properties( int $count, array $rooms = array() ): array {
		$ids = array_values( self::factory()->post->create_many( $count, array( 'post_type' => Property::POST_TYPE ) ) );

		foreach ( $rooms as $number => $value ) {
			update_post_meta( $ids[ $number ], MetaKey::Rooms->value, $value );
		}

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder( new IndexLanguage() ) )->build_many( $ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		return $ids;
	}
}

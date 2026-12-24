<?php
/**
 * Tests for the pages whose text is a pattern of the theme.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Theme;

use MB\RealEstate\Generator\JsonFile;
use MB\RealEstate\Pages\ThemePage;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use WP_Post;
use WP_UnitTestCase;

/**
 * Tests of the pages of agencies and mortgage, rendered from the theme's templates and the source blocks.
 */
final class PagesTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Turns on the theme, the source blocks and every address of the catalog.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();
		ProjectTheme::activate( 'uk' );

		$this->set_permalink_structure( '/%postname%/' );
		( new PropertyType() )->register_taxonomy();
		( new Location() )->register_taxonomy();
		( new Agency() )->register_taxonomy();
		( new Feature() )->register_taxonomy();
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
		ProjectTheme::deactivate();
		$this->set_permalink_structure( '' );
		parent::tear_down();

		// The theme is switched back with the database, so WordPress does not clear its theme.json cache.
		wp_clean_theme_json_cache();
	}

	/**
	 * The page of agencies shows every agency of the demo catalog.
	 *
	 * @return void
	 */
	public function test_agencies(): void {
		$names = array_column( JsonFile::read( $this->data_file( 'market' ) )['agencies'], 'name_uk' );
		$ids   = self::factory()->post->create_many( count( $names ), array( 'post_type' => Property::POST_TYPE ) );

		foreach ( $names as $key => $name ) {
			wp_set_object_terms( $ids[ $key ], $name, Agency::TAXONOMY );
		}

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder() )->build_many( $ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		$headings = $this->headings( $this->open( 'agencies' ) );

		$this->assertSame( 'wide-page', get_page_template_slug(), 'The title stands above the first card.' );
		$this->assertSame( '1 Агентства', $headings[0] );
		$this->assertEqualsCanonicalizing( array_map( static fn ( string $name ): string => "2 $name", $names ), array_slice( $headings, 1 ) );
	}

	/**
	 * The page of the mortgage has the calculator with a price field and a link to the catalog.
	 *
	 * @return void
	 */
	public function test_mortgage(): void {
		$html = $this->open( 'mortgage' );

		// Only the texts of the theme are translated here.
		$this->assertSame( array( '1 Іпотека', '2 Mortgage calculator' ), $this->headings( $html ) );
		$this->assertMatchesRegularExpression( '/<input [^>]*type="number"/', $html );
		$this->assertStringContainsString( '__title screen-reader-text', $html, 'The title of the page is enough.' );
		$this->assertSame( 1, substr_count( $html, 'bank' ), 'One note that this is not an offer.' );
		$this->assertStringNotContainsString( 'банк', $html );
		$this->assertStringContainsString( 'href="' . home_url( '/properties/' ) . '"', $html );
	}

	/**
	 * Opens a page of the theme and returns its main part.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	private function open( string $slug ): string {
		foreach ( ThemePage::all( $this->data_file( 'pages' ) ) as $page ) {
			$page->create();
		}

		$this->go_to( home_url( "/$slug/" ) );
		$this->assertInstanceOf( WP_Post::class, get_queried_object(), 'No other address of the site takes it.' );
		$this->assertSame( $slug, get_queried_object()->post_name );
		$this->assertStringEndsWith( 'template-canvas.php', get_page_template() );

		$html = get_the_block_template_html();
		// The home page has sections with these anchors.
		$this->assertStringNotContainsString( "id=\"$slug\"", $html );
		$this->assertSame( 1, preg_match( '/<main.*<\/main>/s', $html, $matches ) );

		return $matches[0];
	}

	/**
	 * Returns the levels and the texts of the headings.
	 *
	 * @param string $html Markup.
	 * @return list<string>
	 */
	private function headings( string $html ): array {
		preg_match_all( '/<h([1-6])[^>]*>(.*?)<\/h\1>/s', $html, $matches, PREG_SET_ORDER );

		return array_map( static fn ( array $heading ): string => $heading[1] . ' ' . html_entity_decode( $heading[2] ), $matches );
	}

	/**
	 * Returns the path to a data file.
	 *
	 * @param string $name Name without the extension.
	 * @return string
	 */
	private function data_file( string $name ): string {
		return dirname( WP_CONTENT_DIR, 2 ) . "/data/$name.json";
	}
}

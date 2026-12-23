<?php
/**
 * Tests for the data of the property grid block.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Grid;

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Grid\GridPanel;
use MB\RealEstate\Grid\GridView;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Search\SearchResult;
use MB\RealEstate\Search\SearchSort;
use MB\RealEstate\Tests\Integration\Blocks\SourceBlocks;
use WP_Block;
use WP_UnitTestCase;

/**
 * Property grid data tests. The markup is tested with the block.
 */
final class PropertyGridTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Registers the source blocks and creates three properties for 1000, 2000 and 3000 dollars.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();

		$ids = array();

		foreach ( array( 1, 2, 3 ) as $number ) {
			$ids[] = self::factory()->post->create(
				array(
					'post_type'  => Property::POST_TYPE,
					'post_title' => "Property $number",
					'post_date'  => "2024-01-0$number 12:00:00",
					'meta_input' => array( MetaKey::Price->value => $number * 1000 ),
				)
			);
		}

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder() )->build_many( $ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );
	}

	/**
	 * Puts the built blocks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * A plain grid has only cards and does not read the query string.
	 *
	 * @return void
	 */
	public function test_plain_grid(): void {
		$view = $this->view( array( 'count' => 2 ), array( 'mbre_page' => '2' ) );

		$this->assertNotNull( $view );
		$this->assertSame( array( 'Property 3', 'Property 2' ), $this->titles( $view ) );
		$this->assertNull( $view->panel );
		$this->assertNull( $view->all_url );
	}

	/**
	 * The panel takes the query string from the argument, not from the global.
	 *
	 * @return void
	 */
	public function test_panel(): void {
		$_GET = array( 'mbre_sort' => 'price-desc' );
		$view = $this->view(
			array(
				'count'       => 2,
				'showFilters' => true,
			),
			array(
				'mbre_sort' => 'price-asc',
				'mbre_page' => '2',
			)
		);

		$this->assertNotNull( $view?->panel );
		$this->assertSame( array( 'Property 3' ), $this->titles( $view ) );
		$this->assertSame( 'price-asc', $view->panel->filters->values['sort'] );
		$this->assertSame( 2, $view->panel->criteria->page );
		$this->assertSame( 'Properties found: 3', $view->panel->found() );
		$this->assertFalse( $view->panel->is_out_of_range() );
	}

	/**
	 * A page after the last one has a panel but no cards.
	 *
	 * @return void
	 */
	public function test_page_after_the_last_one(): void {
		$view = $this->view( array( 'showFilters' => true ), array( 'mbre_page' => '2' ) );

		$this->assertNotNull( $view?->panel );
		$this->assertSame( array(), $view->items );
		$this->assertTrue( $view->panel->is_out_of_range() );
	}

	/**
	 * A script reads the number aloud as it is, so it has a space and not the "&nbsp;" of the Ukrainian WordPress.
	 *
	 * @testWith ["&nbsp;"]
	 *           ["\u00A0"]
	 *
	 * @param string $thousands_separator Separator in the locale: WordPress makes the entity from a usual space.
	 * @return void
	 */
	public function test_found_has_no_html_entities( string $thousands_separator ): void {
		$separator = $GLOBALS['wp_locale']->number_format['thousands_sep'];
		$filters   = new GridFilters( array(), SearchSort::Newest, 'en' );
		$panel     = new GridPanel( 'grid-1', $filters, $filters->criteria( 12 ), new SearchResult( array(), 8325, 694, true ) );

		try {
			$GLOBALS['wp_locale']->number_format['thousands_sep'] = $thousands_separator;

			$this->assertSame( "Properties found: 8\u{00A0}325", $panel->found() );
		} finally {
			$GLOBALS['wp_locale']->number_format['thousands_sep'] = $separator;
		}
	}

	/**
	 * Without an answer of the index only the first page exists and nothing is counted.
	 *
	 * @return void
	 */
	public function test_panel_without_an_answer(): void {
		foreach ( array( false, true ) as $index => $is_out_of_range ) {
			$filters = new GridFilters( array( 'mbre_page' => (string) ( $index + 1 ) ), SearchSort::Newest, 'en' );
			$panel   = new GridPanel( 'grid-1', $filters, $filters->criteria( 12 ), null );

			$this->assertSame( 'The search is not available right now', $panel->found() );
			$this->assertSame( $is_out_of_range, $panel->is_out_of_range() );
		}
	}

	/**
	 * Similar properties need a current property.
	 *
	 * @return void
	 */
	public function test_similar_without_a_property(): void {
		$this->assertNull( $this->view( array( 'similar' => true ) ) );
	}

	/**
	 * Text printed while the cards are rendered, such as a database error, stays inside the block.
	 *
	 * @return void
	 */
	public function test_printed_text_stays_in_the_block(): void {
		add_filter(
			'render_block_mbre/property-card',
			static function ( string $html ): string {
				echo 'Printed by a filter';

				return $html;
			}
		);

		ob_start();
		$html    = do_blocks( '<!-- wp:mbre/property-grid /-->' );
		$printed = ob_get_clean();

		$this->assertSame( '', $printed );
		$this->assertSame( 3, substr_count( $html, 'Printed by a filter' ) );
		$this->assertSame( 3, substr_count( $html, '<article' ) );
	}

	/**
	 * A grid without anything to show returns what was printed too.
	 *
	 * @return void
	 */
	public function test_printed_text_without_a_grid(): void {
		$block = new WP_Block( array( 'blockName' => 'mbre/property-grid' ), array( 'postId' => (int) get_posts( array( 'post_type' => Property::POST_TYPE ) )[0]->ID ) );
		$level = ob_get_level();
		$print = static function ( mixed $value ): mixed {
			echo 'Printed by a filter';

			return $value;
		};
		add_filter( 'get_post_metadata', $print );

		ob_start();
		$html    = $this->create_grid( '' )->render( array( 'similar' => true ), '', $block );
		$printed = ob_get_clean();
		remove_filter( 'get_post_metadata', $print );

		$this->assertSame( '', $printed );
		$this->assertStringStartsWith( 'Printed by a filter', $html );
		$this->assertStringNotContainsString( '<', $html );
		$this->assertSame( $level, ob_get_level() );
	}

	/**
	 * Returns the data of a grid.
	 *
	 * @param array<string, mixed>  $attributes Block attributes.
	 * @param array<string, string> $query      Query string parameters.
	 * @return GridView|null
	 */
	private function view( array $attributes, array $query = array() ): ?GridView {
		$block = new WP_Block( array( 'blockName' => 'mbre/property-grid' ) );

		return $this->create_grid( '' )->view( $attributes + $block->attributes, $block, $query );
	}

	/**
	 * Returns the titles of the cards in their order.
	 *
	 * @param GridView $view Data of a grid.
	 * @return list<string>
	 */
	private function titles( GridView $view ): array {
		preg_match_all( '/>(Property \d)</', implode( '', $view->items ), $matches );

		return $matches[1];
	}
}

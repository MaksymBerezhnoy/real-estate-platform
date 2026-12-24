<?php
/**
 * Tests for the agencies block template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Grid\AgencyList;
use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use WP_HTML_Tag_Processor;
use WP_Term;
use WP_UnitTestCase;

/**
 * Agencies block tests. They render the source template, so no build is needed.
 */
final class AgenciesBlockTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Registers the source blocks. The index of the tests before this one does not count.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();
		( new IndexState() )->mark_not_filled();
	}

	/**
	 * Puts the built blocks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		parent::tear_down();
	}

	/**
	 * Agencies with more properties come first, equal ones go by name, and empty ones are skipped.
	 *
	 * @return void
	 */
	public function test_order(): void {
		$this->create_agency( 'Empty', 0 );
		$this->create_agency( 'Gamma', 1 );
		$this->create_agency( 'Beta', 1 );
		$this->create_agency( 'Alpha', 1 );
		$this->create_agency( 'Omega', 2 );
		$this->create_agency( 'Draft only', 1, 'draft' );

		$this->assertSame( array( 'Omega', 'Alpha', 'Beta' ), $this->names( $this->render() ) );
		$this->assertSame( array( 'Omega', 'Alpha', 'Beta', 'Gamma' ), $this->names( $this->render( '{"count":12}' ) ) );
	}

	/**
	 * With the index an agency shows how many properties its link opens, and sold ones do not count.
	 *
	 * @return void
	 */
	public function test_number_of_properties(): void {
		$big = $this->create_agency( 'Sold out', 3 );
		$this->create_agency( 'Small', 1 );
		$this->create_agency( 'Middle', 2 );

		$ids = get_posts(
			array(
				'post_type'      => Property::POST_TYPE,
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		foreach ( $ids as $post_id ) {
			if ( has_term( $big->term_id, Agency::TAXONOMY, $post_id ) ) {
				update_post_meta( $post_id, MetaKey::Sold->value, true );
			}
		}

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder() )->build_many( $ids ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		$html = $this->render();

		$this->assertSame( array( 'Middle', 'Small' ), $this->names( $html ) );
		$this->assertMatchesRegularExpression( '/>2 properties<.*>1 property</s', $html );

		// Without the index the order comes from WordPress, and a wrong number is worse than none.
		( new IndexState() )->mark_not_filled();
		$html = $this->render();

		$this->assertSame( array( 'Sold out', 'Middle', 'Small' ), $this->names( $html ) );
		$this->assertDoesNotMatchRegularExpression( '/\d propert/', $html );
	}

	/**
	 * The names have the chosen heading level, the third one by default and instead of a wrong one.
	 *
	 * @return void
	 */
	public function test_heading_level(): void {
		$this->create_agency( 'Agency', 1 );

		foreach ( array(
			'{}'                 => 'h3',
			'{"headingLevel":2}' => 'h2',
			'{"headingLevel":1}' => 'h3',
			'{"headingLevel":9}' => 'h3',
		) as $attributes => $tag ) {
			$this->assertMatchesRegularExpression( "/<$tag [^>]+>Agency<\/$tag>/", $this->render( $attributes ), $attributes );
		}
	}

	/**
	 * The number of agencies stays between 1 and the limit.
	 *
	 * @return void
	 */
	public function test_count_limits(): void {
		foreach ( range( 1, AgencyList::MAX_COUNT + 1 ) as $number ) {
			$this->create_agency( "Agency $number", 1 );
		}

		foreach ( array(
			'{"count":-5}'    => 1,
			'{"count":0}'     => 1,
			'{"count":2}'     => 2,
			// A number, not the constant: a new limit must be a decision.
			'{"count":99}'    => 24,
			'{"count":"bad"}' => 3,
			'{}'              => 3,
		) as $attributes => $expected ) {
			$this->assertCount( $expected, $this->names( $this->render( $attributes ) ), $attributes );
		}
	}

	/**
	 * A card has the initials, which a screen reader skips, the name and a link to the filtered catalog.
	 *
	 * @return void
	 */
	public function test_card(): void {
		$agency = $this->create_agency( 'Каштан Нерухомість', 2 );
		$html   = $this->render();
		$tags   = new WP_HTML_Tag_Processor( $html );

		$this->assertTrue( $tags->next_tag( array( 'tag_name' => 'a' ) ) );
		$this->assertSame( CatalogTerms::url( $agency ), $tags->get_attribute( 'href' ) );
		$this->assertFalse( $tags->next_tag( array( 'tag_name' => 'a' ) ) );

		$this->assertMatchesRegularExpression( '/<span [^>]*aria-hidden="true">КН<\/span>/', $html );
		$this->assertStringContainsString( 'All properties of the agency<span class="screen-reader-text"> Каштан Нерухомість</span></a>', $html );
		$this->assertDoesNotMatchRegularExpression( '/\d/', wp_strip_all_tags( $html ), 'Without the index the number is unknown.' );
	}

	/**
	 * A name is printed as text.
	 *
	 * @return void
	 */
	public function test_name_is_escaped(): void {
		$agency = $this->create_agency( 'Agency', 1 );
		// Past the filters that clean a name when it is saved.
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->terms, array( 'name' => 'Дім &amp; <img src=x onerror=alert(1)>' ), array( 'term_id' => $agency->term_id ) );
		clean_term_cache( $agency->term_id );

		$html = $this->render();

		$this->assertStringNotContainsString( '<img', $html );
		$this->assertSame( 2, substr_count( $html, 'Дім &amp; &lt;img' ) );
	}

	/**
	 * Without agencies, or with empty ones only, there is no markup at all.
	 *
	 * @return void
	 */
	public function test_nothing_without_agencies(): void {
		$this->assertSame( '', $this->render() );

		$this->create_agency( 'Empty', 0 );
		$this->assertSame( '', $this->render() );
	}

	/**
	 * The number of queries does not grow with the agencies, and a warm cache needs none.
	 *
	 * @return void
	 */
	public function test_queries(): void {
		$this->create_agency( 'One', 1 );
		$one = $this->count_queries();

		foreach ( range( 2, 10 ) as $number ) {
			$this->create_agency( "Agency $number", 1 );
		}

		$this->assertSame( $one, $this->count_queries() );
		// The IDs of the agencies, the agencies and the state of the index, which a real site loads with the other options.
		$this->assertSame( 3, $one );

		$before = get_num_queries();
		$this->render( '{"count":12}' );
		$this->assertSame( $before, get_num_queries() );
	}

	/**
	 * Counts the queries of the block with an empty cache.
	 *
	 * @return int
	 */
	private function count_queries(): int {
		wp_cache_flush();
		wp_load_alloptions();
		// The test site does not keep this option among the autoloaded ones.
		get_option( 'permalink_structure' );
		$before = get_num_queries();
		$this->render( '{"count":12}' );

		return get_num_queries() - $before;
	}

	/**
	 * Renders the block.
	 *
	 * @phpstan-impure The result depends on the database.
	 *
	 * @param string $attributes Attributes as JSON.
	 * @return string
	 */
	private function render( string $attributes = '{}' ): string {
		return trim( do_blocks( "<!-- wp:mbre/agencies $attributes /-->" ) );
	}

	/**
	 * Returns the names of the agencies in the order of the cards.
	 *
	 * @param string $html Markup.
	 * @return list<string>
	 */
	private function names( string $html ): array {
		preg_match_all( '/<h3[^>]*>(.*?)<\/h3>/s', $html, $matches );

		return $matches[1];
	}

	/**
	 * Creates an agency with properties.
	 *
	 * @param string $name   Name.
	 * @param int    $count  Number of properties.
	 * @param string $status Status of the properties.
	 * @return WP_Term
	 */
	private function create_agency( string $name, int $count, string $status = 'publish' ): WP_Term {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => Agency::TAXONOMY,
				'name'     => $name,
			)
		);

		foreach ( self::factory()->post->create_many(
			$count,
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => $status,
			)
		) as $post_id ) {
			wp_set_object_terms( $post_id, $term_id, Agency::TAXONOMY );
		}

		$term = get_term( $term_id, Agency::TAXONOMY );
		$this->assertInstanceOf( WP_Term::class, $term );

		return $term;
	}
}

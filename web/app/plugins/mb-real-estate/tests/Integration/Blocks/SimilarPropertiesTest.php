<?php
/**
 * Tests for the property grid with similar properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Blocks;

use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Block;
use WP_Term;
use WP_UnitTestCase;

/**
 * The current property is an apartment in the district of Podil for 100 000 dollars unless a test says otherwise.
 */
final class SimilarPropertiesTest extends WP_UnitTestCase {

	use SourceBlocks;

	/**
	 * Term IDs by slug.
	 *
	 * @var array<string, int>
	 */
	private array $terms = array();

	/**
	 * Day of the last created property: each one is newer than the one before.
	 *
	 * @var int
	 */
	private int $day = 0;

	/**
	 * Registers the source blocks and creates the terms.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->register_source_blocks();

		$this->terms['apartment'] = $this->create_term( PropertyType::TAXONOMY );
		$this->terms['house']     = $this->create_term( PropertyType::TAXONOMY );
		$this->terms['kyiv']      = $this->create_term( Location::TAXONOMY );
		$this->terms['podil']     = $this->create_term( Location::TAXONOMY, 'kyiv' );
		$this->terms['pechersk']  = $this->create_term( Location::TAXONOMY, 'kyiv' );
		$this->terms['vynohrad']  = $this->create_term( Location::TAXONOMY, 'podil' );
	}

	/**
	 * Puts the built blocks and the global post back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_built_blocks();
		$_GET            = array();
		$GLOBALS['post'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Set by render().
		parent::tear_down();
	}

	/**
	 * Same type, same district, a price from 70% to 130%, not sold, newest first, without the current property.
	 *
	 * @return void
	 */
	public function test_selection(): void {
		$this->create( 'Lowest', array( 'price' => 70_000 ) );
		$this->create( 'Too cheap', array( 'price' => 69_999 ) );
		$this->create( 'Highest', array( 'price' => 130_000 ) );
		$this->create( 'Too expensive', array( 'price' => 130_001 ) );
		$current = $this->create( 'Current' );
		$this->create( 'House', array( 'type' => 'house' ) );
		$this->create( 'Other district', array( 'location' => 'pechersk' ) );
		$this->create( 'City only', array( 'location' => 'kyiv' ) );
		$this->create( 'Sold', array( 'sold' => true ) );
		$this->create( 'Protected', array( 'password' => 'secret' ) );
		$this->create( 'Same' );

		$this->assertSame( array( 'Same', 'Highest', 'Lowest' ), $this->titles( $this->render( $current ) ) );
	}

	/**
	 * A limit with a fraction of a dollar is not widened to a whole one.
	 *
	 * @return void
	 */
	public function test_price_limits_are_not_rounded_outwards(): void {
		// From 69 999.3 to 129 998.7.
		$current = $this->create( 'Current', array( 'price' => 99_999 ) );

		foreach ( array( 69_999, 70_000, 129_998, 129_999 ) as $price ) {
			$this->create( "Price $price", array( 'price' => $price ) );
		}

		$this->assertSame( array( 'Price 129998', 'Price 70000' ), $this->titles( $this->render( $current ) ) );
	}

	/**
	 * The current property takes no place of a similar one, and the spare one that is asked for is not shown.
	 *
	 * @return void
	 */
	public function test_count(): void {
		foreach ( range( 1, 5 ) as $number ) {
			$this->create( "Similar $number" );
		}

		$expected = array( 'Similar 5', 'Similar 4', 'Similar 3' );

		// The search leaves out a sold property itself, so it finds one more than needed.
		$this->assertSame( $expected, $this->titles( $this->render( $this->create( 'Sold', array( 'sold' => true ) ), '{"similar":true,"count":3}' ) ) );
		$this->assertSame( $expected, $this->titles( $this->render( $this->create( 'Current' ), '{"similar":true,"count":3}' ) ) );
	}

	/**
	 * Cards with the same cover do not stand side by side: older properties with other covers go first.
	 *
	 * @dataProvider data_covers
	 *
	 * @param string $covers   Files of the covers from the newest property to the oldest one, X for no cover.
	 * @param string $expected Files of the covers of the cards.
	 * @return void
	 */
	public function test_covers( string $covers, string $expected ): void {
		foreach ( array_reverse( str_split( $covers ) ) as $index => $file ) {
			$post_id = $this->create( "$file $index" );

			// Every generated property has attachments of its own, and they share the files.
			if ( 'X' !== $file ) {
				$this->add_cover( $post_id, "$file.jpg" );
			}
		}

		$titles = $this->titles( $this->render( $this->create( 'Current' ), '{"similar":true,"count":4}' ) );

		$this->assertSame( $expected, implode( '', array_map( static fn ( string $title ): string => $title[0], $titles ) ) );
		$this->assertSame( $titles, array_unique( $titles ) );
	}

	/**
	 * Data for test_covers().
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function data_covers(): array {
		return array(
			'the order of the dates stays'  => array( 'ABCDEF', 'ABCD' ),
			'the same cover side by side'   => array( 'AABCDE', 'ABCD' ),
			'the same cover through a card' => array( 'ABACDE', 'ABCD' ),
			'too few covers'                => array( 'ABBA', 'ABAB' ),
			'one cover'                     => array( 'AAAAA', 'AAAA' ),
			'no covers'                     => array( 'XXXXX', 'XXXX' ),
			'other covers are too old'      => array( 'AAAAAAAAAAAAAAAB', 'AAAA' ),
		);
	}

	/**
	 * A part of a district counts as its district, for the current property, the similar ones and the link.
	 *
	 * @return void
	 */
	public function test_part_of_a_district(): void {
		$district = $this->create( 'In the district' );
		$part     = $this->create( 'In its part', array( 'location' => 'vynohrad' ) );
		$link     = $this->district_link( 'podil' );

		$html = $this->render( $part );
		$this->assertSame( array( 'In the district' ), $this->titles( $html ) );
		$this->assertStringContainsString( $link, $html );

		$html = $this->render( $district );
		$this->assertSame( array( 'In its part' ), $this->titles( $html ) );
		$this->assertStringContainsString( $link, $html );
	}

	/**
	 * The heading is one level above the cards and never the first level, which is the title of the page.
	 *
	 * @return void
	 */
	public function test_header(): void {
		$this->create( 'Similar' );
		$current = $this->create( 'Current' );

		foreach (
			array(
				'{"similar":true}'                    => 3,
				'{"similar":true,"headingLevel":5}'   => 5,
				'{"similar":true,"headingLevel":2}'   => 3,
				'{"similar":true,"headingLevel":"x"}' => 3,
			) as $attributes => $level
		) {
			$html  = $this->render( $current, $attributes );
			$above = $level - 1;

			$this->assertMatchesRegularExpression( "/^<div [^>]*class=\"[^\"]*mbre-property-grid[ \"][^>]*>\s*<div [^>]+>\s*<h$above [^>]+>Similar properties<\/h$above>/", $html, $attributes );
			$this->assertStringContainsString( "<h$level class=\"mbre-property-card__title\">", $html, $attributes );
			$this->assertSame( 2, substr_count( $html, '</h' ), $attributes );
			$this->assertStringContainsString( $this->district_link( 'podil' ), $html, $attributes );
		}
	}

	/**
	 * A sold property still leads to similar ones.
	 *
	 * @return void
	 */
	public function test_sold_property(): void {
		$this->create( 'Similar' );

		$this->assertSame( array( 'Similar' ), $this->titles( $this->render( $this->create( 'Current', array( 'sold' => true ) ) ) ) );
	}

	/**
	 * Without something to compare by there is no markup at all.
	 *
	 * @dataProvider data_nothing
	 *
	 * @param array<string, mixed> $current Differences of the current post.
	 * @return void
	 */
	public function test_nothing( array $current ): void {
		$this->create( 'Similar' );
		$this->create( 'In the city', array( 'location' => 'kyiv' ) );
		$this->create( 'Without type', array( 'type' => '' ) );
		$this->create( 'Without price', array( 'price' => 0 ) );

		$this->assertNotSame( '', $this->render( $this->create( 'Current' ) ) );
		$this->assertSame( '', $this->render( $this->create( 'Other', $current ) ) );
	}

	/**
	 * Posts that have no similar properties.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function data_nothing(): array {
		return array(
			'nothing similar' => array( array( 'price' => 900_000 ) ),
			'page'            => array( array( 'post_type' => 'page' ) ),
			'draft'           => array( array( 'status' => 'draft' ) ),
			'password'        => array( array( 'password' => 'secret' ) ),
			'no type'         => array( array( 'type' => '' ) ),
			'no location'     => array( array( 'location' => '' ) ),
			'city only'       => array( array( 'location' => 'kyiv' ) ),
			'no price'        => array( array( 'price' => 0 ) ),
		);
	}

	/**
	 * There is no markup outside a post and while the index cannot answer. An outdated index still answers.
	 *
	 * @return void
	 */
	public function test_nothing_without_a_post_or_the_index(): void {
		$this->create( 'Similar' );
		$current = $this->create( 'Current' );
		$state   = new IndexState();

		$this->assertSame( '', $this->render( 0 ) );

		// The global post without the context, as in a block that PHP code renders.
		$GLOBALS['post'] = get_post( $current ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- tear_down() puts it back.
		$this->assertSame( '', trim( ( new WP_Block( parse_blocks( '<!-- wp:mbre/property-grid {"similar":true} /-->' )[0] ) )->render() ) );

		$state->mark_incomplete( 'A failed write.' );
		$this->assertNotSame( '', $this->render( $current ) );

		$state->mark_not_filled();
		$this->assertSame( '', $this->render( $current ) );
	}

	/**
	 * The heading disappears together with the last card: the index may still have a property that was unpublished.
	 *
	 * @return void
	 */
	public function test_nothing_when_no_card_is_left(): void {
		$similar = $this->create( 'Similar' );
		$current = $this->create( 'Current' );
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => 'draft' ), array( 'ID' => $similar ) );
		clean_post_cache( $similar );

		$this->assertSame( '', $this->render( $current ) );
	}

	/**
	 * Similar properties win over the filter panel and the sort order, and ignore the query string.
	 *
	 * @return void
	 */
	public function test_other_settings_are_ignored(): void {
		$this->create( 'Expensive', array( 'price' => 120_000 ) );
		$this->create( 'Cheap', array( 'price' => 80_000 ) );
		$this->create( 'New', array( 'price' => 110_000 ) );
		$current = $this->create( 'Current' );

		$expected = $this->render( $current );
		$_GET     = array(
			'mbre_price_max' => '60000',
			'mbre_page'      => '9',
		);
		$html     = $this->render( $current, '{"similar":true,"showFilters":true,"sort":"price-asc"}' );

		$this->assertSame( $expected, $html );
		$this->assertSame( array( 'New', 'Cheap', 'Expensive' ), $this->titles( $html ) );
		$this->assertStringNotContainsString( '<form', $html );
		$this->assertStringNotContainsString( 'data-wp-', $html );
	}

	/**
	 * A grid without the setting does not look at the current property.
	 *
	 * @return void
	 */
	public function test_other_grids_do_not_depend_on_the_property(): void {
		$this->create( 'House', array( 'type' => 'house' ) );
		$current = $this->create( 'Current' );

		foreach ( array( '{}', '{"similar":false}', '{"showFilters":true}' ) as $attributes ) {
			$html = $this->render( $current, $attributes );

			$this->assertSame( array( 'Current', 'House' ), $this->titles( $html ), $attributes );
			$this->assertStringNotContainsString( 'Similar properties', $html, $attributes );
			$this->assertStringNotContainsString( 'mbre-property-grid__header', $html, $attributes );
		}
	}

	/**
	 * The number of queries does not grow with the cards, and with a warm cache only the search asks the database.
	 *
	 * @return void
	 */
	public function test_queries(): void {
		foreach ( range( 1, 10 ) as $number ) {
			// The block reads the cover of every candidate, also of the ones that it passes over.
			$this->add_cover( $this->create( "Similar $number" ), "cover-$number.jpg" );
		}

		$current = $this->create( 'Current' );

		$this->assertSame( $this->count_queries( $current, 2 ), $this->count_queries( $current, 9 ) );

		$before = get_num_queries();
		$this->render( $current, '{"similar":true,"count":9}' );
		$this->assertSame( 2, get_num_queries() - $before );
	}

	/**
	 * Counts the queries of the block on a property page, where WordPress has already loaded the property.
	 *
	 * @param int $post_id Property ID.
	 * @param int $count   Number of cards.
	 * @return int
	 */
	private function count_queries( int $post_id, int $count ): int {
		wp_cache_flush();
		wp_load_alloptions();
		_prime_post_caches( array( $post_id ) );

		$before = get_num_queries();
		$html   = $this->render( $post_id, "{\"similar\":true,\"count\":$count}" );

		$this->assertCount( $count, $this->titles( $html ) );

		return get_num_queries() - $before;
	}

	/**
	 * Renders the block on the page of a post.
	 *
	 * @param int    $post_id    Post ID, 0 for a page without a post.
	 * @param string $attributes Attributes as JSON.
	 * @return string
	 */
	private function render( int $post_id, string $attributes = '{"similar":true}' ): string {
		$GLOBALS['post'] = $post_id > 0 ? get_post( $post_id ) : null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Blocks take the current post from here.

		return trim( do_blocks( "<!-- wp:mbre/property-grid $attributes /-->" ) );
	}

	/**
	 * Returns the titles of the cards in their order.
	 *
	 * @param string $html Grid markup.
	 * @return list<string>
	 */
	private function titles( string $html ): array {
		preg_match_all( '/<span class="screen-reader-text">([^<]+)<\/span><\/a>/', $html, $matches );

		return $matches[1];
	}

	/**
	 * Returns the link to a district as it is printed.
	 *
	 * @param string $name Key of the term.
	 * @return string
	 */
	private function district_link( string $name ): string {
		$term = get_term( $this->terms[ $name ] );
		$this->assertInstanceOf( WP_Term::class, $term );

		return 'href="' . esc_url( (string) CatalogTerms::url( $term ) ) . '">All properties in the district</a>';
	}

	/**
	 * Creates a term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $parent_name Key of the parent term.
	 * @return int
	 */
	private function create_term( string $taxonomy, string $parent_name = '' ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => $taxonomy,
				'parent'   => $this->terms[ $parent_name ] ?? 0,
			)
		);
	}

	/**
	 * Gives a post a featured image of its own.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $file    File of the image, relative to the uploads.
	 * @return void
	 */
	private function add_cover( int $post_id, string $file ): void {
		set_post_thumbnail(
			$post_id,
			self::factory()->attachment->create_object(
				array(
					'file'           => $file,
					'post_parent'    => $post_id,
					'post_mime_type' => 'image/jpeg',
				)
			)
		);
	}

	/**
	 * Creates a post, by default a property like the current one, and writes it to the index.
	 *
	 * @param string               $title Title.
	 * @param array<string, mixed> $data  Differences: price, type, location, sold, status, password, post_type.
	 * @return int
	 */
	private function create( string $title, array $data = array() ): int {
		$data += array(
			'price'     => 100_000,
			'type'      => 'apartment',
			'location'  => 'podil',
			'sold'      => false,
			'status'    => 'publish',
			'password'  => '',
			'post_type' => Property::POST_TYPE,
		);

		$post_id = self::factory()->post->create(
			array(
				'post_type'     => $data['post_type'],
				'post_title'    => $title,
				'post_status'   => $data['status'],
				'post_password' => $data['password'],
				'post_date'     => sprintf( '2024-01-%02d 12:00:00', ++$this->day ),
				'meta_input'    => array(
					MetaKey::Price->value => $data['price'],
					MetaKey::Sold->value  => $data['sold'],
				),
			)
		);

		wp_set_object_terms( $post_id, array_filter( array( $this->terms[ $data['type'] ] ?? 0 ) ), PropertyType::TAXONOMY );
		wp_set_object_terms( $post_id, array_filter( array( $this->terms[ $data['location'] ] ?? 0 ) ), Location::TAXONOMY );

		$table = new IndexTable();
		$this->assertTrue( $table->write( $table->name(), ( new RowBuilder() )->build_many( array( $post_id ) ) ) );
		( new IndexState() )->mark_complete( microtime( true ) );

		return $post_id;
	}
}

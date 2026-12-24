<?php
/**
 * Tests for the filters of the property grid.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Grid;

use MB\RealEstate\Grid\GridFilters;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\SearchSort;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_UnitTestCase;

/**
 * Grid filters tests.
 */
final class GridFiltersTest extends WP_UnitTestCase {

	/**
	 * Types and districts come from the terms in use, a city is not a district.
	 *
	 * @return void
	 */
	public function test_options_from_terms(): void {
		list( $type, $city, $district ) = $this->create_terms();
		self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) );

		$filters = new GridFilters( array(), SearchSort::Newest, 'en' );

		$this->assertSame( array( '', $type ), array_keys( $filters->options['type'] ) );
		$this->assertSame( array( '', $district ), array_keys( $filters->options['district'] ) );
		$this->assertArrayNotHasKey( $city, $filters->options['district'] );
	}

	/**
	 * A part of a district is not an option, but its properties keep the district in the list.
	 *
	 * @return void
	 */
	public function test_only_the_second_level_is_a_district(): void {
		list( , $city, $district ) = $this->create_terms();

		$other = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $city,
			)
		);
		$part  = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $other,
			)
		);
		wp_set_object_terms( self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ), $part, Location::TAXONOMY );

		$this->assertEqualsCanonicalizing( array( '', $district, $other ), array_keys( ( new GridFilters( array(), SearchSort::Newest, 'en' ) )->options['district'] ) );
	}

	/**
	 * A parameter named like a query var of WordPress would change the main query.
	 *
	 * @return void
	 */
	public function test_parameters_are_not_query_vars(): void {
		$filters = new GridFilters( array(), SearchSort::Newest, 'en' );
		$names   = array_map( array( GridFilters::class, 'name' ), array( ...array_keys( $filters->values ), 'page' ) );

		// The test library drops the registered query vars from $wp.
		$query_vars = array_merge( $GLOBALS['wp']->public_query_vars, array_column( get_taxonomies( array(), 'objects' ), 'query_var' ), array_column( get_post_types( array(), 'objects' ), 'query_var' ) );

		$this->assertContains( 'mbre_agency', $query_vars );
		$this->assertSame( array(), array_intersect( $names, $query_vars ) );
	}

	/**
	 * A page that is not a positive number means the first one.
	 *
	 * @return void
	 */
	public function test_bad_page(): void {
		foreach ( array( 'abc', '-2', '0', '1.5', '', array( '2' ) ) as $page ) {
			$this->assertSame( 1, ( new GridFilters( array( 'mbre_page' => $page ), SearchSort::Newest, 'en' ) )->criteria( 12 )->page );
		}
	}

	/**
	 * Every filter reaches the search and the links.
	 *
	 * @return void
	 */
	public function test_known_values(): void {
		list( $type, , $district ) = $this->create_terms();
		$agency                    = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );

		$query    = array(
			'mbre_agency_id' => (string) $agency,
			'mbre_type'      => (string) $type,
			'mbre_district'  => (string) $district,
			'mbre_price_max' => '100000',
			'mbre_rooms'     => '4',
			'mbre_floor_min' => '3',
			'mbre_floor_max' => '9',
			'mbre_text'      => "Сім'ї <b>",
			'mbre_sort'      => 'price-asc',
		);
		$filters  = new GridFilters( $query + array( 'mbre_page' => '3' ), SearchSort::Newest, 'en' );
		$criteria = $filters->criteria( 6 );

		$this->assertSame( array( $type, $district, $agency, 100_000, 4, 3, 9 ), array( $criteria->type, $criteria->district, $criteria->agency, $criteria->price_max, $criteria->rooms, $criteria->floor_min, $criteria->floor_max ) );
		$this->assertNotSame( '', $criteria->text );
		$this->assertSame( array( SearchSort::PriceAscending, 3, 6 ), array( $criteria->sort, $criteria->page, $criteria->per_page ) );
		$this->assertSame( "Сім'ї <b>", $filters->values['text'] );
		$this->assertTrue( $filters->is_active() );

		parse_str( substr( $filters->url( 2 ), 1 ), $link );
		$this->assertEquals( $query + array( 'mbre_page' => '2' ), $link );
		$this->assertStringNotContainsString( 'mbre_page', $filters->url( 1 ) );
		$this->assertSame( '?mbre_sort=price-asc', $filters->reset_url() );

		parse_str( substr( $filters->url_without( 'agency' ), 1 ), $link );
		$this->assertEquals( array_diff_key( $query, array( 'mbre_agency_id' => '' ) ), $link );
	}

	/**
	 * A chosen term without properties stays chosen: ignoring it would show the whole catalog.
	 *
	 * @return void
	 */
	public function test_chosen_terms_without_properties(): void {
		list( , $city ) = $this->create_terms();

		$terms = array(
			'type'     => self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) ),
			'district' => self::factory()->term->create(
				array(
					'taxonomy' => Location::TAXONOMY,
					'parent'   => $city,
				)
			),
			'agency'   => self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) ),
		);

		foreach ( $terms as $field => $term_id ) {
			$filters = new GridFilters( array( GridFilters::name( $field ) => (string) $term_id ), SearchSort::Newest, 'en' );

			$this->assertSame( (string) $term_id, $filters->values[ $field ] );
			$this->assertSame( get_term( $term_id )->name, $filters->options[ $field ][ $term_id ] );
			$this->assertSame( $term_id, $filters->criteria( 12 )->$field );
			$this->assertTrue( $filters->is_active() );
			$this->assertArrayNotHasKey( $term_id, ( new GridFilters( array(), SearchSort::Newest, 'en' ) )->options[ $field ] );
		}
	}

	/**
	 * A term is chosen only by its own ID in the right taxonomy, and a city or a part of a district is not a district.
	 *
	 * @return void
	 */
	public function test_wrong_terms_are_ignored(): void {
		list( $type, $city, $district ) = $this->create_terms();

		$agency = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );
		$part   = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $district,
			)
		);

		foreach ( array(
			'type'     => array( $agency, $district ),
			'district' => array( $agency, $city, $part ),
			'agency'   => array( $type, $district, "0$agency", " $agency", "$agency.0", "-$agency", array( $agency ), $agency + 1000, '99999999999999999999' ),
		) as $field => $values ) {
			foreach ( $values as $value ) {
				$filters = new GridFilters( array( GridFilters::name( $field ) => is_int( $value ) ? (string) $value : $value ), SearchSort::Newest, 'en' );

				$this->assertFalse( $filters->is_active(), "$field: " . wp_json_encode( $value ) );
				$this->assertSame( 0, $filters->criteria( 12 )->$field );
			}
		}
	}

	/**
	 * A floor is written as a number, so the panel shows what is applied.
	 *
	 * @return void
	 */
	public function test_floor_is_a_plain_number(): void {
		$filters = new GridFilters(
			array(
				'mbre_floor_min' => '007',
				'mbre_floor_max' => '200',
			),
			SearchSort::Newest,
			'en'
		);

		$this->assertSame( array( '7', '200' ), array( $filters->values['floor_min'], $filters->values['floor_max'] ) );
		$this->assertSame( '?mbre_floor_min=7&mbre_floor_max=200', $filters->url( 1 ) );
	}

	/**
	 * A refused floor is known, so that the panel can say it. The script checks the same examples, see floor.test.mjs.
	 *
	 * @return void
	 */
	public function test_wrong_floors(): void {
		$examples = (array) wp_json_file_decode( dirname( __DIR__, 2 ) . '/fixtures/floors.json', array( 'associative' => true ) );
		$this->assertSame( MetaKey::Floor->range()[1], $examples['max'] );

		foreach ( $examples['right'] as $value ) {
			$this->assertSame( array(), ( new GridFilters( array( 'mbre_floor_min' => $value ), SearchSort::Newest, 'en' ) )->wrong_floors(), $value );
		}

		foreach ( $examples['wrong'] as $value ) {
			$filters = new GridFilters( array( 'mbre_floor_max' => $value ), SearchSort::Newest, 'en' );

			$this->assertSame( array( 'floor_max' ), array_keys( $filters->wrong_floors() ), $value );
			$this->assertSame( '', $filters->values['floor_max'] );
			$this->assertSame( '?', $filters->url( 1 ) );
		}
	}

	/**
	 * The panel gets back a number of a reasonable length, and nothing for other text.
	 *
	 * @return void
	 */
	public function test_wrong_floors_as_typed(): void {
		foreach ( array(
			'500'                  => '500',
			'-5'                   => '',
			'2.5'                  => '',
			'abc'                  => '',
			'5"><script>'          => '',
			"5\n"                  => '',
			str_repeat( '9', 100 ) => '',
		) as $value => $shown ) {
			$filters = new GridFilters( array( 'mbre_floor_min' => (string) $value ), SearchSort::Newest, 'en' );

			$this->assertSame( array( 'floor_min' => $shown ), $filters->wrong_floors(), (string) $value );
		}

		$this->assertSame( array( 'floor_min' => '' ), ( new GridFilters( array( 'mbre_floor_min' => array( '1' ) ), SearchSort::Newest, 'en' ) )->wrong_floors() );
	}

	/**
	 * A reversed floor range is put in order, so the panel and the links show what is searched for.
	 *
	 * @return void
	 */
	public function test_reversed_floor_range(): void {
		$query    = array(
			'mbre_floor_min' => '9',
			'mbre_floor_max' => '3',
		);
		$filters  = new GridFilters( $query, SearchSort::Newest, 'en' );
		$criteria = $filters->criteria( 12 );

		$this->assertSame( array( 3, 9 ), array( $criteria->floor_min, $criteria->floor_max ) );
		$this->assertSame( array( '3', '9' ), array( $filters->values['floor_min'], $filters->values['floor_max'] ) );
		$this->assertSame( '?mbre_floor_min=3&mbre_floor_max=9', $filters->url( 1 ) );
		$this->assertSame( array(), $filters->wrong_floors() );

		$one_bound = ( new GridFilters( array( 'mbre_floor_min' => '9' ), SearchSort::Newest, 'en' ) )->criteria( 12 );
		$this->assertSame( array( 9, 0 ), array( $one_bound->floor_min, $one_bound->floor_max ) );
	}

	/**
	 * A value that the panel cannot show is not applied, so the panel never hides an active filter.
	 *
	 * @dataProvider provide_bad_queries
	 *
	 * @param array<string, mixed> $query Query string parameters.
	 * @return void
	 */
	public function test_unknown_values_are_ignored( array $query ): void {
		$filters  = new GridFilters( $query, SearchSort::AreaDescending, 'en' );
		$criteria = $filters->criteria( 12 );

		$this->assertFalse( $filters->is_active() );
		$this->assertSame( '?', $filters->url( 1 ) );
		$this->assertSame( array( 0, 0, 0, 0, 0, 0, 0, '' ), array( $criteria->type, $criteria->district, $criteria->agency, $criteria->price_max, $criteria->rooms, $criteria->floor_min, $criteria->floor_max, $criteria->text ) );
		$this->assertSame( array( SearchSort::AreaDescending, 1, 12 ), array( $criteria->sort, $criteria->page, $criteria->per_page ) );
	}

	/**
	 * Provides query strings without a usable value.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function provide_bad_queries(): array {
		$names  = array( 'mbre_type', 'mbre_district', 'mbre_agency_id', 'mbre_price_max', 'mbre_rooms', 'mbre_floor_min', 'mbre_floor_max', 'mbre_sort', 'mbre_page' );
		$floors = array( 'mbre_floor_min', 'mbre_floor_max' );

		return array(
			'nothing'        => array( array() ),
			'empty form'     => array( array_fill_keys( $names, '' ) + array( 'mbre_text' => ' ' ) ),
			'unknown values' => array( array_fill_keys( $names, '-7' ) ),
			'words'          => array( array_fill_keys( $names, 'x"><script>' ) ),
			'arrays'         => array( array_fill_keys( array( ...$names, 'mbre_text' ), array( '1' ) ) ),
			'broken UTF-8'   => array( array( 'mbre_text' => "\xC3\x28" ) ),
			'no floor'       => array( array_fill_keys( $floors, '0' ) ),
			'too high'       => array( array_fill_keys( $floors, '201' ) ),
			'not whole'      => array( array_fill_keys( $floors, '2.5' ) ),
			'exponent'       => array( array_fill_keys( $floors, '1e2' ) ),
			'spaces'         => array( array_fill_keys( $floors, ' 3' ) ),
			'plus sign'      => array( array_fill_keys( $floors, '+5' ) ),
			'minus sign'     => array( array_fill_keys( $floors, '-5' ) ),
			'four digits'    => array( array_fill_keys( $floors, '0007' ) ),
			'line break'     => array( array_fill_keys( $floors, "5\n" ) ),
			'other digits'   => array( array_fill_keys( $floors, '٣' ) ),
			'other names'    => array(
				array(
					'rooms'         => '2',
					'mbre_per_page' => '100',
					'mbre_agency'   => '5',
				),
			),
		);
	}

	/**
	 * Creates a property with a type, a city and a district.
	 *
	 * @return array{int, int, int} Term IDs.
	 */
	private function create_terms(): array {
		$type     = self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) );
		$city     = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $city,
			)
		);
		$post_id  = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		wp_set_object_terms( $post_id, $type, PropertyType::TAXONOMY );
		wp_set_object_terms( $post_id, array( $city, $district ), Location::TAXONOMY );

		return array( $type, $city, $district );
	}
}

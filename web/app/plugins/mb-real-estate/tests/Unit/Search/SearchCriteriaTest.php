<?php
/**
 * Tests for the search criteria.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Search;

use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Search\SearchPolygon;
use PHPUnit\Framework\TestCase;

/**
 * Search criteria tests.
 */
final class SearchCriteriaTest extends TestCase {

	private const DEFAULTS = array(
		'type'      => 0,
		'district'  => 0,
		'agency'    => 0,
		'rooms'     => 0,
		'price_min' => 0,
		'price_max' => 0,
		'area_min'  => 0.0,
		'area_max'  => 0.0,
		'floor_min' => 0,
		'floor_max' => 0,
		'text'      => '',
		'sort'      => 'newest',
		'page'      => 1,
		'per_page'  => 12,
		'polygon'   => null,
	);

	/**
	 * The polygon comes built, never from the input.
	 *
	 * @return void
	 */
	public function test_polygon(): void {
		$vertices = array( array( 30.5, 50.4 ), array( 30.6, 50.4 ), array( 30.6, 50.5 ) );
		$polygon  = SearchPolygon::from_vertices( $vertices );

		$this->assertNotNull( $polygon );
		$this->assertSame( $polygon, SearchCriteria::from_input( array(), $polygon )->polygon );
		$this->assertNull( SearchCriteria::from_input( array( 'polygon' => $vertices ) )->polygon );
	}

	/**
	 * Input is cast, limited or ignored.
	 *
	 * @dataProvider provide_input
	 *
	 * @param array<string, mixed> $input    Input.
	 * @param array<string, mixed> $expected Criteria that differ from the defaults.
	 * @return void
	 */
	public function test_input_becomes_valid_criteria( array $input, array $expected ): void {
		$actual         = get_object_vars( SearchCriteria::from_input( $input ) );
		$actual['sort'] = $actual['sort']->value;

		$this->assertSame( array_merge( self::DEFAULTS, $expected ), $actual );
	}

	/**
	 * Provides input and criteria.
	 *
	 * @return array<string, array{array<string, mixed>, array<string, mixed>}>
	 */
	public static function provide_input(): array {
		$valid = array(
			'type'      => 3,
			'district'  => 10,
			'agency'    => 15,
			'rooms'     => 2,
			'price_min' => 50000,
			'price_max' => 100000,
			'area_min'  => 40.5,
			'area_max'  => 80.0,
			'floor_min' => 2,
			'floor_max' => 9,
			'text'      => 'садова',
			'sort'      => 'price-asc',
			'page'      => 3,
			'per_page'  => 24,
		);

		return array(
			'nothing'          => array( array( 'unknown' => 1 ), array() ),
			'typed values'     => array( $valid, $valid ),
			'a query string'   => array( array_map( 'strval', $valid ), $valid ),
			'an empty form'    => array( array_fill_keys( array_keys( self::DEFAULTS ), '' ), array() ),
			'arrays'           => array( array_fill_keys( array_keys( self::DEFAULTS ), array( '1' ) ), array() ),
			'nonsense'         => array( array_fill_keys( array_diff( array_keys( self::DEFAULTS ), array( 'text' ) ), '1 OR 1=1' ), array() ),
			'negative numbers' => array( array_fill_keys( array_diff( array_keys( self::DEFAULTS ), array( 'text' ) ), '-5' ), array() ),
			'large numbers'    => array(
				array(
					'rooms'     => '7',
					'price_max' => '99999999999',
					'area_max'  => '1e300',
					'floor_max' => '500',
					'page'      => '999999999',
					'per_page'  => '1000',
				),
				array(
					'rooms'     => 4,
					'price_max' => 1_000_000_000,
					'area_max'  => 100_000.0,
					'floor_max' => 200,
					'page'      => 100_000,
					'per_page'  => 100,
				),
			),
			'beyond integers'  => array( array( 'price_max' => '99999999999999999999' ), array() ),
			'a phrase'         => array( array( 'text' => "  Сім'ї   ХОХЛОВИХ " ), array( 'text' => "сім\u{02BC}ї хохлових" ) ),
			'a long phrase'    => array( array( 'text' => str_repeat( 'Ж', 300 ) ), array( 'text' => str_repeat( 'ж', 200 ) ) ),
		);
	}
}

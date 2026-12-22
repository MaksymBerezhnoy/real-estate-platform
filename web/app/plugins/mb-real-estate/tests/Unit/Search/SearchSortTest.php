<?php
/**
 * Tests for the sort orders.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Search;

use MB\RealEstate\Search\SearchSort;
use PHPUnit\Framework\TestCase;

/**
 * Sort order tests.
 */
final class SearchSortTest extends TestCase {

	/**
	 * A known sort order is kept, anything else means newest first.
	 *
	 * @return void
	 */
	public function test_from_value(): void {
		$this->assertSame( SearchSort::PriceAscending, SearchSort::from_value( 'price-asc' ) );

		foreach ( array( 'rand', '', null, 5, array( 'price-asc' ) ) as $value ) {
			$this->assertSame( SearchSort::Newest, SearchSort::from_value( $value ) );
		}
	}
}

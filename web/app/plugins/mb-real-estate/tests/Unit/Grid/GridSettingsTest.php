<?php
/**
 * Tests for the limits of the property grid settings.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Grid;

use MB\RealEstate\Grid\GridSort;
use MB\RealEstate\Grid\PropertyGridQuery;
use PHPUnit\Framework\TestCase;

/**
 * Grid settings tests.
 */
final class GridSettingsTest extends TestCase {

	/**
	 * A known sort order is kept, anything else means newest first.
	 *
	 * @return void
	 */
	public function test_sort_from_attribute(): void {
		$this->assertSame( GridSort::PriceAscending, GridSort::from_attribute( 'price-asc' ) );

		foreach ( array( 'rand', '', null, 5, array( 'price-asc' ) ) as $value ) {
			$this->assertSame( GridSort::Newest, GridSort::from_attribute( $value ) );
		}
	}

	/**
	 * The count stays between one and the maximum.
	 *
	 * @return void
	 */
	public function test_count_is_clamped(): void {
		$this->assertSame( 8, PropertyGridQuery::clamp_count( 8 ) );
		$this->assertSame( 24, PropertyGridQuery::clamp_count( 10_000 ) );

		// WP_Query reads -1 as "all posts" and 0 as the site default.
		$this->assertSame( 1, PropertyGridQuery::clamp_count( -1 ) );
		$this->assertSame( 1, PropertyGridQuery::clamp_count( 0 ) );
	}
}

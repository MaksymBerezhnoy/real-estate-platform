<?php
/**
 * Tests for how the property grid limits its attributes.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Grid;

use MB\RealEstate\Grid\PropertyGridQuery;
use PHPUnit\Framework\TestCase;

/**
 * Grid limits tests.
 */
final class GridLimitsTest extends TestCase {

	/**
	 * The count stays between one and the maximum.
	 *
	 * @return void
	 */
	public function test_count_is_clamped(): void {
		$this->assertSame( 8, PropertyGridQuery::clamp_count( 8 ) );
		$this->assertSame( PropertyGridQuery::MAX_COUNT, PropertyGridQuery::clamp_count( PropertyGridQuery::MAX_COUNT + 1 ) );

		// WP_Query reads -1 as "all posts" and 0 as the site default.
		$this->assertSame( 1, PropertyGridQuery::clamp_count( -1 ) );
		$this->assertSame( 1, PropertyGridQuery::clamp_count( 0 ) );
	}
}

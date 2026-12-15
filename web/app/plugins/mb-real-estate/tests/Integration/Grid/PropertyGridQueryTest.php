<?php
/**
 * Tests for the query behind the property grid.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Grid;

use MB\RealEstate\Grid\GridSort;
use MB\RealEstate\Grid\PropertyGridQuery;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use WP_UnitTestCase;

/**
 * Property grid query tests.
 */
final class PropertyGridQueryTest extends WP_UnitTestCase {

	/**
	 * Every sort order compares numbers, and equal values put the newer property first.
	 *
	 * @return void
	 */
	public function test_sort_orders(): void {
		$old    = $this->create_property( '2024-01-01', 90_000, 62.5 );
		$middle = $this->create_property( '2024-02-01', 100_000, 110 );
		$recent = $this->create_property( '2024-03-01', 100_000, 62.4 );
		$query  = new PropertyGridQuery();

		$this->assertSame( array( $recent, $middle, $old ), $query->ids( 8, GridSort::Newest ) );
		$this->assertSame( array( $old, $recent, $middle ), $query->ids( 8, GridSort::PriceAscending ) );
		$this->assertSame( array( $recent, $middle, $old ), $query->ids( 8, GridSort::PriceDescending ) );
		$this->assertSame( array( $middle, $old, $recent ), $query->ids( 8, GridSort::AreaDescending ) );
		$this->assertSame( array( $recent, $middle ), $query->ids( 2, GridSort::Newest ) );
	}

	/**
	 * Properties published at the same moment keep a fixed order: the later ID comes first.
	 *
	 * @return void
	 */
	public function test_same_date_is_ordered_by_id(): void {
		$ids = array_map( fn (): int => $this->create_property( '2024-01-01', 90_000, 50 ), range( 1, 3 ) );

		$this->assertSame( array_reverse( $ids ), ( new PropertyGridQuery() )->ids( 8, GridSort::Newest ) );
		$this->assertSame( array_reverse( $ids ), ( new PropertyGridQuery() )->ids( 8, GridSort::PriceAscending ) );
	}

	/**
	 * A property without any meta rows is listed by date.
	 *
	 * @return void
	 */
	public function test_property_without_meta(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );

		$this->assertSame( array(), get_post_meta( $post_id ) );
		$this->assertSame( array( $post_id ), ( new PropertyGridQuery() )->ids( 8, GridSort::Newest ) );
	}

	/**
	 * A property without a price is listed by date but not by price.
	 *
	 * @return void
	 */
	public function test_property_without_a_price(): void {
		$priced  = $this->create_property( '2024-01-01', 90_000, 50 );
		$zero    = $this->create_property( '2024-02-01', 0, 50 );
		$missing = $this->create_property( '2024-03-01', 0, 50 );
		delete_post_meta( $missing, MetaKey::Price->value );

		$query = new PropertyGridQuery();

		$this->assertSame( array( $missing, $zero, $priced ), $query->ids( 8, GridSort::Newest ) );
		$this->assertSame( array( $priced ), $query->ids( 8, GridSort::PriceAscending ) );
	}

	/**
	 * Only published properties without a password are listed, even for an administrator.
	 *
	 * @return void
	 */
	public function test_only_public_properties(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$public = $this->create_property( '2024-01-01', 90_000, 50 );
		$this->create_property( '2024-02-01', 90_000, 50, array( 'post_status' => 'draft' ) );
		$this->create_property( '2024-02-01', 90_000, 50, array( 'post_status' => 'private' ) );
		$this->create_property( '2024-02-01', 90_000, 50, array( 'post_password' => 'secret' ) );
		self::factory()->post->create();

		$this->assertSame( array( $public ), ( new PropertyGridQuery() )->ids( 8, GridSort::Newest ) );
	}

	/**
	 * A sold property stays published but is not for sale, whatever the sort order.
	 *
	 * @return void
	 */
	public function test_sold_properties_are_left_out(): void {
		$never_sold = $this->create_property( '2024-01-01', 90_000, 50 );
		$returned   = $this->create_property( '2024-02-01', 80_000, 50 );
		$sold       = $this->create_property( '2024-03-01', 70_000, 50 );
		update_post_meta( $returned, MetaKey::Sold->value, false );
		update_post_meta( $sold, MetaKey::Sold->value, true );

		$query = new PropertyGridQuery();

		$this->assertSame( array( $returned, $never_sold ), $query->ids( 8, GridSort::Newest ) );
		$this->assertSame( array( $returned, $never_sold ), $query->ids( 8, GridSort::PriceAscending ) );
	}

	/**
	 * A count out of range is not the "all posts" or the site default of WP_Query.
	 *
	 * @return void
	 */
	public function test_count_out_of_range(): void {
		$this->create_property( '2024-01-01', 90_000, 50 );
		$recent = $this->create_property( '2024-02-01', 90_000, 50 );

		$this->assertSame( array( $recent ), ( new PropertyGridQuery() )->ids( -1, GridSort::Newest ) );
		$this->assertSame( array( $recent ), ( new PropertyGridQuery() )->ids( 0, GridSort::Newest ) );
	}

	/**
	 * Creates a property.
	 *
	 * @param string                $date  Publication date.
	 * @param int                   $price Price.
	 * @param float                 $area  Area.
	 * @param array<string, string> $args  Post fields.
	 * @return int
	 */
	private function create_property( string $date, int $price, float $area, array $args = array() ): int {
		return self::factory()->post->create(
			$args + array(
				'post_type'  => Property::POST_TYPE,
				'post_date'  => $date . ' 12:00:00',
				'meta_input' => array(
					MetaKey::Price->value => $price,
					MetaKey::Area->value  => $area,
				),
			)
		);
	}
}

<?php
/**
 * Tests for the gallery composition.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Unit\Generator;

use MB\RealEstate\Generator\Dice;
use MB\RealEstate\Generator\GalleryPlanner;
use MB\RealEstate\Generator\PropertyDraft;
use PHPUnit\Framework\TestCase;

/**
 * Gallery planner tests.
 */
final class GalleryPlannerTest extends TestCase {

	/**
	 * Photos by category in the real photo set.
	 */
	private const PHOTO_SET = array(
		'apartment-building' => 25,
		'house-facade'       => 24,
		'living-room'        => 30,
		'kitchen'            => 24,
		'bedroom'            => 24,
		'bathroom'           => 20,
		'city-panorama'      => 4,
	);

	/**
	 * A gallery has 8 to 15 distinct photos, every room category and the right facade first or second.
	 *
	 * @return void
	 */
	public function test_gallery_is_complete_and_distinct(): void {
		$planner = new GalleryPlanner();
		$sizes   = array();

		for ( $index = 0; $index < 500; $index++ ) {
			$is_house = 0 === $index % 4;
			$draft    = $this->draft( $is_house ? 'house' : 'apartment', 3 );
			$plan     = $planner->plan( $draft, self::PHOTO_SET, Dice::stream( 42, $index, 'photos' ) );
			$sizes[]  = count( $plan );

			$this->assertGreaterThanOrEqual( GalleryPlanner::MIN_PHOTOS, count( $plan ) );
			$this->assertLessThanOrEqual( GalleryPlanner::MAX_PHOTOS, count( $plan ) );
			$this->assertSame( $plan, array_values( array_unique( $plan, SORT_REGULAR ) ) );

			$categories = array_column( $plan, 0 );

			$this->assertSame( $is_house ? 'house-facade' : 'living-room', $categories[0] );
			$this->assertSame( array(), array_diff( array( 'living-room', 'kitchen', 'bedroom', 'bathroom', GalleryPlanner::FACADES[ $draft->type ] ), $categories ) );
			$this->assertNotContains( 'city-panorama', $categories );
			$this->assertNotContains( GalleryPlanner::FACADES[ $is_house ? 'apartment' : 'house' ], $categories );
			$this->assertLessThanOrEqual( 3, count( array_keys( $categories, 'bedroom', true ) ) );

			foreach ( $plan as list( $category, $photo ) ) {
				$this->assertLessThan( self::PHOTO_SET[ $category ], $photo );
			}
		}

		$this->assertSame( GalleryPlanner::MIN_PHOTOS, min( $sizes ) );
		$this->assertSame( GalleryPlanner::MAX_PHOTOS, max( $sizes ) );
	}

	/**
	 * A small photo set gives a shorter gallery instead of repeated photos.
	 *
	 * @return void
	 */
	public function test_small_set_is_not_repeated(): void {
		$available = array(
			'apartment-building' => 1,
			'living-room'        => 2,
			'kitchen'            => 1,
			'bathroom'           => 1,
		);

		$plan = ( new GalleryPlanner() )->plan( $this->draft( 'apartment', 2 ), $available, Dice::stream( 1, 0, 'photos' ) );

		$this->assertCount( 5, $plan );
		$this->assertSame( $plan, array_values( array_unique( $plan, SORT_REGULAR ) ) );
	}

	/**
	 * A chosen cover opens the gallery, once, and the other photos stay the same.
	 *
	 * @return void
	 */
	public function test_cover(): void {
		$planner = new GalleryPlanner();

		foreach ( array(
			'house'     => 'house-facade',
			'apartment' => 'living-room',
		) as $type => $category ) {
			$draft = $this->draft( $type, 3 );
			$plan  = $planner->plan( $draft, self::PHOTO_SET, Dice::stream( 3, 9, 'photos' ) );

			for ( $cover = 0; $cover < self::PHOTO_SET[ $category ]; $cover++ ) {
				$with_cover = $planner->plan( $draft, self::PHOTO_SET, Dice::stream( 3, 9, 'photos' ), $cover );

				$this->assertSame( array( $category, $cover ), $with_cover[0] );
				$this->assertCount( count( $plan ), array_unique( $with_cover, SORT_REGULAR ) );
				$this->assertSame( array_column( $plan, 0 ), array_column( $with_cover, 0 ) );
			}
		}
	}

	/**
	 * The same stream gives the same gallery.
	 *
	 * @return void
	 */
	public function test_plan_is_reproducible(): void {
		$planner = new GalleryPlanner();
		$draft   = $this->draft( 'house', 5 );

		$this->assertSame(
			$planner->plan( $draft, self::PHOTO_SET, Dice::stream( 3, 9, 'photos' ) ),
			$planner->plan( $draft, self::PHOTO_SET, Dice::stream( 3, 9, 'photos' ) )
		);
	}

	/**
	 * Builds a property of the given type and room count.
	 *
	 * @param string $type  Property type slug.
	 * @param int    $rooms Number of rooms.
	 * @return PropertyDraft
	 */
	private function draft( string $type, int $rooms ): PropertyDraft {
		return new PropertyDraft( $type, 'podilskyi', 'svitlytsia', $rooms, 90.0, 120000, 'house' === $type ? 0 : 2, 'house' === $type ? 2 : 9 );
	}
}

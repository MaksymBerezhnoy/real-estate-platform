<?php
/**
 * Tests for the catalog cleanup.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Generator;

use DateTimeImmutable;
use MB\RealEstate\Generator\Descriptions;
use MB\RealEstate\Generator\Generator;
use MB\RealEstate\Generator\PhotoLibrary;
use MB\RealEstate\Generator\Purger;
use MB\RealEstate\Generator\Reference;
use MB\RealEstate\Generator\StreetMap;
use MB\RealEstate\Media\SharedPhotos;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_UnitTestCase;

/**
 * Purger tests, run with the placeholder images in tests/fixtures.
 */
final class PurgerTest extends WP_UnitTestCase {

	use TemporaryUploads;

	private const PROPERTIES = 5;

	/**
	 * Generates a few properties with galleries.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->use_temporary_uploads();

		// Repository root: Generator -> Integration -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$directory = dirname( __DIR__, 7 ) . '/data';
		$fixtures  = dirname( __DIR__, 2 ) . '/fixtures';
		$generator = new Generator(
			Reference::from_directory( $directory ),
			StreetMap::from_directory( $directory ),
			Descriptions::from_directory( $directory ),
			new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' )
		);

		$generator->run( self::PROPERTIES, 7, new DateTimeImmutable( '2026-12-01' ) );
	}

	/**
	 * Removes the copied files; the database is rolled back by the test case.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->delete_temporary_uploads();

		parent::tear_down();
	}

	/**
	 * Term counts are correct after a run although counting is deferred while it lasts.
	 *
	 * @return void
	 */
	public function test_term_counts_are_updated_after_the_run(): void {
		$published = (int) wp_count_posts( Property::POST_TYPE )->publish;
		$counts    = get_terms(
			array(
				'taxonomy'   => PropertyType::TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'id=>parent',
			)
		);

		$this->assertGreaterThan( 0, $published );
		$this->assertSame( $published, array_sum( array_map( static fn ( int $term_id ): int => get_term( $term_id )->count, array_keys( $counts ) ) ) );
		$this->assertFalse( wp_defer_term_counting() );
	}

	/**
	 * The purge deletes properties in every status with their galleries and keeps terms and files.
	 *
	 * @return void
	 */
	public function test_purge_deletes_properties_and_galleries(): void {
		wp_trash_post( get_posts( array( 'post_type' => Property::POST_TYPE ) )[0]->ID );

		$purger = new Purger();
		$ticks  = 0;

		$this->assertSame( self::PROPERTIES, $purger->count() );

		$purger->purge(
			static function () use ( &$ticks ): void {
				++$ticks;
			}
		);

		$this->assertSame( self::PROPERTIES, $ticks );
		$this->assertSame( 0, $purger->count() );
		$this->assertSame(
			array(),
			get_posts(
				array(
					'post_type'   => 'attachment',
					'post_status' => 'any',
				)
			)
		);
		$this->assertSame(
			11,
			(int) wp_count_terms(
				array(
					'taxonomy'   => Location::TAXONOMY,
					'hide_empty' => false,
				)
			)
		);
		$this->assertSame( 0, get_term_by( 'slug', 'apartment', PropertyType::TAXONOMY )->count + get_term_by( 'slug', 'house', PropertyType::TAXONOMY )->count );
		$this->assertFileExists( wp_upload_dir()['basedir'] . '/' . SharedPhotos::DIRECTORY . '/kitchen.jpg' );
	}
}

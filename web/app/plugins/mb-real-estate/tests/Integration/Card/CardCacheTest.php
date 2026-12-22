<?php
/**
 * Tests for the caches behind property cards.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Card;

use MB\RealEstate\Card\CardCache;
use MB\RealEstate\Card\PhotoCounter;
use MB\RealEstate\Card\PropertyCardFactory;
use MB\RealEstate\Media\PropertyPhotos;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use WP_UnitTestCase;

/**
 * Card cache tests.
 */
final class CardCacheTest extends WP_UnitTestCase {

	/**
	 * Puts plain permalinks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->set_permalink_structure( '' );
		parent::tear_down();
	}

	/**
	 * After priming, cards and their covers are built without a single query.
	 *
	 * @return void
	 */
	public function test_primed_cards_need_no_queries(): void {
		$ids = array( $this->create_property( 2 ), $this->create_property( 1 ), $this->create_property( 0 ), $this->create_property( 1, $this->attach( 0, 'image/jpeg' ) ) );

		$this->empty_cache();
		CardCache::prime( $ids );

		$before = get_num_queries();
		$counts = array();

		foreach ( $ids as $id ) {
			$card     = ( new PropertyCardFactory() )->create( $id );
			$counts[] = $card->photo_count;

			wp_attachment_is_image( $card->image_id );
			wp_get_attachment_image( $card->image_id, 'medium_large' );
		}

		$this->assertSame( array( 2, 1, 0, 2 ), $counts );
		$this->assertSame( $before, get_num_queries() );
	}

	/**
	 * The number of priming queries does not depend on the number of cards.
	 *
	 * @return void
	 */
	public function test_priming_cost_is_constant(): void {
		$ids = array_map( fn (): int => $this->create_property( 2 ), range( 1, 6 ) );

		$this->assertSame( 7, $this->priming_queries( array_slice( $ids, 0, 1 ) ) );
		$this->assertSame( 7, $this->priming_queries( $ids ) );
	}

	/**
	 * The parents of the locations cost one query per level, and then neither the cards nor the links need any.
	 *
	 * @testWith [1, 8]
	 *           [2, 9]
	 *           [3, 10]
	 *
	 * @param int $levels   Levels of the locations below the city.
	 * @param int $expected Number of queries.
	 * @return void
	 */
	public function test_priming_parents_of_locations( int $levels, int $expected ): void {
		$this->set_permalink_structure( '/%postname%/' );
		( new Location() )->register_taxonomy();

		$city = $this->create_location( 'Kyiv' );
		$ids  = array();

		foreach ( range( 1, 12 ) as $number ) {
			$location = $this->create_location( "District of Kyiv $number", $city );

			for ( $level = 2; $level <= $levels; $level++ ) {
				$location = $this->create_location( "Part $level of $number", $location );
			}

			$post_id = $this->create_property( 1 );
			$ids[]   = $post_id;
			wp_set_object_terms( $post_id, $location, Location::TAXONOMY );
		}

		$this->assertSame( $expected, $this->priming_queries( array_slice( $ids, 0, 3 ) ) );
		$this->assertSame( $expected, $this->priming_queries( $ids ) );

		$before = get_num_queries();

		foreach ( $ids as $number => $id ) {
			$this->assertSame( 'District of Kyiv ' . ( $number + 1 ), ( new PropertyCardFactory() )->create( $id )->address );
			$this->assertStringContainsString( '/location/kyiv/', (string) get_term_link( get_the_terms( $id, Location::TAXONOMY )[0] ) );
		}

		$this->assertSame( $before, get_num_queries() );
	}

	/**
	 * Only images attached to the property are counted, and a cached count follows every change.
	 *
	 * @return void
	 */
	public function test_photo_count_follows_changes(): void {
		$post_id = $this->create_property( 2 );
		$this->attach( $post_id, 'application/pdf' );
		$this->attach( $this->create_property( 1 ), 'image/jpeg' );

		$this->assertSame( array( $post_id => 2 ), PhotoCounter::count( array( $post_id ) ) );

		$photo_id = $this->attach( $post_id, 'image/jpeg' );
		$this->assertSame( array( $post_id => 3 ), PhotoCounter::count( array( $post_id ) ) );

		wp_delete_attachment( $photo_id, true );
		$this->assertSame( array( $post_id => 2 ), PhotoCounter::count( array( $post_id ) ) );
	}

	/**
	 * The card counts the photos that the gallery of the property page shows.
	 *
	 * @return void
	 */
	public function test_photo_count_is_the_size_of_the_gallery(): void {
		$library    = $this->attach( 0, 'image/jpeg' );
		$other      = $this->create_property( 1 );
		$foreign    = $this->attach( $other, 'image/jpeg' );
		$document   = $this->attach( 0, 'application/pdf' );
		$no_photos  = $this->create_property( 0 );
		$own_cover  = $this->create_property( 2 );
		$no_cover   = $this->create_property( 2, 0 );
		$only_cover = $this->create_property( 0, $library );
		$from_media = $this->create_property( 2, $library );
		$from_other = $this->create_property( 2, $foreign );
		$not_image  = $this->create_property( 2, $document );
		$gone_cover = $this->create_property( 2, 999_999 );
		$no_file    = $this->create_property( 2 );
		delete_post_meta( $this->attach( $no_file, 'image/jpeg' ), '_wp_attached_file' );
		update_post_meta( $this->attach( $no_file, 'image/jpeg' ), '_wp_attached_file', '' );

		$expected = array(
			$other      => 2,
			$no_photos  => 0,
			$own_cover  => 2,
			$no_cover   => 2,
			$only_cover => 1,
			$from_media => 3,
			$from_other => 3,
			$not_image  => 2,
			$gone_cover => 2,
			$no_file    => 2,
		);
		$ids      = array_keys( $expected );

		$this->assertSame( $expected, array_combine( $ids, array_map( static fn ( int $id ): int => count( PropertyPhotos::find( $id ) ), $ids ) ) );
		$this->assertSame( $expected, PhotoCounter::count( $ids ) );

		// A persistent object cache keeps the query, but not the counts, for the next request. Redis returns numbers as strings.
		$photo_ids = get_posts(
			array(
				'post_type'   => 'attachment',
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);

		foreach ( $photo_ids as $photo_id ) {
			wp_cache_set( "post_parent:$photo_id", (string) wp_get_post_parent_id( $photo_id ), 'posts' );
		}

		wp_cache_flush_group( 'mbre_photo_counts' );
		$before = get_num_queries();
		$this->assertSame( $expected, PhotoCounter::count( $ids ) );
		$this->assertSame( $before + 1, get_num_queries(), 'Only the featured image that does not exist needs a query.' );
	}

	/**
	 * A cached count follows a change of the featured image and its deletion from the media library.
	 *
	 * @return void
	 */
	public function test_photo_count_follows_the_featured_image(): void {
		$post_id = $this->create_property( 2 );
		$library = $this->attach( 0, 'image/jpeg' );
		$this->assertSame( array( $post_id => 2 ), PhotoCounter::count( array( $post_id ) ) );

		update_post_meta( $post_id, '_thumbnail_id', $library );
		$this->assertSame( array( $post_id => 3 ), PhotoCounter::count( array( $post_id ) ) );

		wp_delete_attachment( $library, true );
		$this->assertSame( array( $post_id => 2 ), PhotoCounter::count( array( $post_id ) ) );
	}

	/**
	 * An empty list, which WP_Query would read as "any parent", counts nothing.
	 *
	 * @return void
	 */
	public function test_empty_list(): void {
		$this->create_property( 1 );

		$before = get_num_queries();
		CardCache::prime( array() );

		$this->assertSame( array(), PhotoCounter::count( array() ) );
		$this->assertSame( $before, get_num_queries() );
	}

	/**
	 * Counts the queries that prime a cold cache.
	 *
	 * @param int[] $ids Property IDs.
	 * @return int
	 */
	private function priming_queries( array $ids ): int {
		$this->empty_cache();
		$before = get_num_queries();
		CardCache::prime( $ids );

		return get_num_queries() - $before;
	}

	/**
	 * Empties the cache except for the options, which every request loads anyway.
	 *
	 * @return void
	 */
	private function empty_cache(): void {
		wp_cache_flush();
		wp_load_alloptions();
	}

	/**
	 * Creates a property with terms and photos.
	 *
	 * @param int      $photos   Number of photos.
	 * @param int|null $cover_id Featured image, 0 for none, the first photo by default.
	 * @return int
	 */
	private function create_property( int $photos, ?int $cover_id = null ): int {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		wp_set_object_terms( $post_id, "Agency $post_id", Agency::TAXONOMY );
		wp_set_object_terms( $post_id, "District $post_id", Location::TAXONOMY );

		for ( $i = 0; $i < $photos; $i++ ) {
			$photo_id   = $this->attach( $post_id, 'image/jpeg' );
			$cover_id ??= $photo_id;
		}

		if ( $cover_id > 0 ) {
			update_post_meta( $post_id, '_thumbnail_id', $cover_id );
		}

		return $post_id;
	}

	/**
	 * Creates a location.
	 *
	 * @param string $name  Name.
	 * @param int    $above Parent term ID.
	 * @return int Term ID.
	 */
	private function create_location( string $name, int $above = 0 ): int {
		return self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'name'     => $name,
				'parent'   => $above,
			)
		);
	}

	/**
	 * Attaches a file to a property.
	 *
	 * @param int    $post_id   Property ID.
	 * @param string $mime_type MIME type.
	 * @return int
	 */
	private function attach( int $post_id, string $mime_type ): int {
		return self::factory()->attachment->create(
			array(
				'file'           => 'file',
				'post_parent'    => $post_id,
				'post_mime_type' => $mime_type,
			)
		);
	}
}

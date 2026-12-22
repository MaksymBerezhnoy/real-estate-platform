<?php
/**
 * Tests for the index row builder.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use RuntimeException;
use WP_UnitTestCase;

/**
 * Index row builder tests.
 */
final class RowBuilderTest extends WP_UnitTestCase {

	use BreaksQueries;

	/**
	 * Forgets the languages of the Polylang fixture.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		unset( $GLOBALS['mbre_test_default_language'], $GLOBALS['mbre_test_post_language'] );

		parent::tear_down();
	}

	/**
	 * Every column comes from the post, its meta and its terms.
	 *
	 * @return void
	 */
	public function test_row_of_a_complete_property(): void {
		$type     = self::factory()->term->create( array( 'taxonomy' => PropertyType::TAXONOMY ) );
		$agency   = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );
		$city     = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $city,
			)
		);

		update_option( 'timezone_string', 'Europe/Kyiv' );

		$post_id = self::factory()->post->create(
			array(
				'post_type'  => Property::POST_TYPE,
				'post_title' => "2-кімнатна квартира, вулиця Сім\u{2019}ї Хохлових, 8",
				'post_date'  => '2026-11-20 12:00:00',
				'meta_input' => array(
					MetaKey::Price->value       => 85000,
					MetaKey::Area->value        => 54.3,
					MetaKey::Rooms->value       => 2,
					MetaKey::Floor->value       => 3,
					MetaKey::FloorsTotal->value => 9,
					MetaKey::Sold->value        => true,
					MetaKey::Latitude->value    => 50.4621,
					MetaKey::Longitude->value   => 30.4789,
					MetaKey::Address->value     => "вулиця Сім\u{02BC}ї Хохлових, 8",
				),
			)
		);

		wp_set_object_terms( $post_id, $type, PropertyType::TAXONOMY );
		wp_set_object_terms( $post_id, $agency, Agency::TAXONOMY );
		wp_set_object_terms( $post_id, array( $city, $district ), Location::TAXONOMY );

		$this->assertSame(
			array(
				'post_id'      => $post_id,
				'lang'         => 'en',
				'type_id'      => $type,
				'district_id'  => $district,
				'agency_id'    => $agency,
				'price'        => 85000,
				'area'         => 54.3,
				'rooms'        => 2,
				'floor'        => 3,
				'floors_total' => 9,
				'is_sold'      => 1,
				'published_at' => '2026-11-20 10:00:00',
				'lat'          => 50.4621,
				'lng'          => 30.4789,
				'search_text'  => "2-кімнатна квартира, вулиця сім\u{02BC}ї хохлових, 8",
			),
			( new RowBuilder() )->build( get_post( $post_id ) )
		);
	}

	/**
	 * A property without meta and with a city only gets empty values, and no city as its district.
	 *
	 * @return void
	 */
	public function test_row_of_an_incomplete_property(): void {
		$city    = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$post_id = self::factory()->post->create(
			array(
				'post_type'  => Property::POST_TYPE,
				'post_title' => 'Будинок',
				'post_date'  => '2026-11-20 12:00:00',
			)
		);

		wp_set_object_terms( $post_id, $city, Location::TAXONOMY );

		$this->assertSame(
			array(
				'post_id'      => $post_id,
				'lang'         => 'en',
				'type_id'      => 0,
				'district_id'  => 0,
				'agency_id'    => 0,
				'price'        => 0,
				'area'         => 0.0,
				'rooms'        => 0,
				'floor'        => 0,
				'floors_total' => 0,
				'is_sold'      => 0,
				'published_at' => '2026-11-20 12:00:00',
				'lat'          => 0.0,
				'lng'          => 0.0,
				'search_text'  => 'будинок',
			),
			( new RowBuilder() )->build( get_post( $post_id ) )
		);
	}

	/**
	 * Of several terms the oldest one wins, whatever the names are.
	 *
	 * @return void
	 */
	public function test_oldest_of_several_terms_wins(): void {
		$city     = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$post     = self::factory()->post->create_and_get( array( 'post_type' => Property::POST_TYPE ) );
		$expected = array();

		foreach ( array( PropertyType::TAXONOMY, Location::TAXONOMY, Agency::TAXONOMY ) as $taxonomy ) {
			$parent = Location::TAXONOMY === $taxonomy ? $city : 0;
			$old    = wp_insert_term( 'Z', $taxonomy, array( 'parent' => $parent ) )['term_id'];
			$new    = wp_insert_term( 'A', $taxonomy, array( 'parent' => $parent ) )['term_id'];

			wp_set_object_terms( $post->ID, array( $new, $old ), $taxonomy );
			$expected[] = $old;
		}

		$row = ( new RowBuilder() )->build( $post );

		$this->assertSame( $expected, array( $row['type_id'], $row['district_id'], $row['agency_id'] ) );
	}

	/**
	 * A location below a district counts as that district.
	 *
	 * @return void
	 */
	public function test_third_location_level_belongs_to_its_district(): void {
		$city     = wp_insert_term( 'City', Location::TAXONOMY )['term_id'];
		$district = wp_insert_term( 'District', Location::TAXONOMY, array( 'parent' => $city ) )['term_id'];
		$block    = wp_insert_term( 'Block', Location::TAXONOMY, array( 'parent' => $district ) )['term_id'];
		$post     = self::factory()->post->create_and_get( array( 'post_type' => Property::POST_TYPE ) );

		wp_set_object_terms( $post->ID, $block, Location::TAXONOMY );

		$this->assertSame( $district, ( new RowBuilder() )->build( $post )['district_id'] );
	}

	/**
	 * With Polylang the language never depends on the locale of the current request.
	 *
	 * @return void
	 */
	public function test_language_comes_from_polylang(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/polylang.php';

		$post = self::factory()->post->create_and_get( array( 'post_type' => Property::POST_TYPE ) );

		$GLOBALS['mbre_test_default_language'] = 'uk';
		$without_language                      = ( new RowBuilder() )->build( $post )['lang'];
		$GLOBALS['mbre_test_post_language']    = 'pl';
		$with_language                         = ( new RowBuilder() )->build( $post )['lang'];

		$GLOBALS['mbre_test_post_language'] = 'pt-br';
		$this->setExpectedIncorrectUsage( IndexLanguage::class . '::code' );
		$reports = 0;
		add_action(
			'doing_it_wrong_run',
			static function () use ( &$reports ): void {
				++$reports;
			}
		);

		$builder = new RowBuilder();
		$builder->build( $post );
		$long = $builder->build( $post )['lang'];

		$this->assertSame( 1, $reports );

		$this->assertSame( array( 'uk', 'pl', 'pt' ), array( $without_language, $with_language, $long ) );
	}

	/**
	 * Data that cannot be read gives no rows. WordPress has cached it as missing: the next call reads it again.
	 *
	 * @dataProvider provide_reads
	 *
	 * @param string $part Part of the query that fails.
	 * @return void
	 */
	public function test_failed_read_gives_no_rows( string $part ): void {
		global $wpdb;

		$agency  = self::factory()->term->create( array( 'taxonomy' => Agency::TAXONOMY ) );
		$post_id = self::factory()->post->create(
			array(
				'post_type'  => Property::POST_TYPE,
				'meta_input' => array( MetaKey::Price->value => 85000 ),
			)
		);
		wp_set_object_terms( $post_id, $agency, Agency::TAXONOMY );

		clean_post_cache( $post_id );
		$suspended = wp_suspend_cache_invalidation( true );
		wp_suspend_cache_addition( true );

		try {
			$this->with_broken_queries( $part, static fn () => ( new RowBuilder() )->build_many( array( $post_id ) ) );
			$this->fail( 'The failure is hidden.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'The posts, the meta or the terms of the properties cannot be read.', $exception->getMessage() );
			$this->assertTrue( wp_suspend_cache_addition(), 'The setting is restored.' );
		} finally {
			wp_suspend_cache_addition( false );
			wp_suspend_cache_invalidation( $suspended );
		}

		// Everything is cached after the first call: the error of another query must not count.
		foreach ( array( '', 'Error of another query.' ) as $error ) {
			$wpdb->last_error = $error;
			$rows             = ( new RowBuilder() )->build_many( array( $post_id ) );
			$this->assertSame( array( array( 85000, $agency ) ), array_map( static fn ( array $row ): array => array( $row['price'], $row['agency_id'] ), $rows ) );
		}
	}

	/**
	 * An import may suspend additions to the cache. The meta is read once all the same: a later read could fail unseen.
	 *
	 * @return void
	 */
	public function test_meta_is_read_once_when_cache_additions_are_suspended(): void {
		global $wpdb;

		$post_id = self::factory()->post->create(
			array(
				'post_type'  => Property::POST_TYPE,
				'meta_input' => array( MetaKey::Price->value => 85000 ),
			)
		);
		$rows    = array();
		wp_suspend_cache_addition( true );

		try {
			$reads        = $this->with_broken_queries(
				"FROM $wpdb->postmeta",
				static function () use ( &$rows, $post_id ): void {
					$rows = ( new RowBuilder() )->build_many( array( $post_id ) );
				},
				2
			);
			$is_suspended = wp_suspend_cache_addition();
		} finally {
			wp_suspend_cache_addition( false );
		}

		$this->assertSame( array( 85000 ), array_column( $rows, 'price' ) );
		$this->assertSame( 1, $reads );
		$this->assertTrue( $is_suspended );
	}

	/**
	 * Provides the queries that WordPress sends for a whole batch.
	 *
	 * @return array<string, array{string}>
	 */
	public static function provide_reads(): array {
		return array(
			'posts' => array( "FROM {$GLOBALS['wpdb']->posts} WHERE ID" ),
			'meta'  => array( 'FROM ' . $GLOBALS['wpdb']->postmeta ),
			'terms' => array( 'tr.object_id' ),
		);
	}

	/**
	 * Only published properties are indexed.
	 *
	 * @return void
	 */
	public function test_only_published_properties_have_a_row(): void {
		$draft = self::factory()->post->create_and_get(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => 'draft',
			)
		);

		$this->assertNull( ( new RowBuilder() )->build( $draft ) );

		$protected = self::factory()->post->create_and_get(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_password' => 'secret',
			)
		);
		$this->assertNull( ( new RowBuilder() )->build( $protected ) );
		$this->assertNull( ( new RowBuilder() )->build( self::factory()->post->create_and_get() ) );
	}
}

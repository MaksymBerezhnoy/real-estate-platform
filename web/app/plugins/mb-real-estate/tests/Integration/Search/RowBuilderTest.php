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
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_UnitTestCase;

/**
 * Index row builder tests.
 */
final class RowBuilderTest extends WP_UnitTestCase {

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
				'search_text'  => "2-кімнатна квартира, вулиця сім\u{02BC}ї хохлових, 8 вулиця сім\u{02BC}ї хохлових, 8",
			),
			( new RowBuilder() )->build( get_post( $post_id ) )
		);
	}

	/**
	 * A property without meta and with a city only gets zeros, not the city.
	 *
	 * @return void
	 */
	public function test_row_of_an_incomplete_property(): void {
		$city    = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );

		wp_set_object_terms( $post_id, $city, Location::TAXONOMY );

		$row = ( new RowBuilder() )->build( get_post( $post_id ) );

		foreach ( array( 'type_id', 'district_id', 'agency_id', 'price', 'rooms', 'is_sold' ) as $column ) {
			$this->assertSame( 0, $row[ $column ], $column );
		}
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
		$this->assertNull( ( new RowBuilder() )->build( self::factory()->post->create_and_get() ) );
	}
}

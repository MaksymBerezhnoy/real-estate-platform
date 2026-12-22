<?php
/**
 * Tests for the property post type and its taxonomies.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\PostTypes;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Post;
use WP_UnitTestCase;

/**
 * Property post type tests.
 */
final class PropertyTest extends WP_UnitTestCase {

	/**
	 * The post type is public and exposed in the REST API under its own base.
	 *
	 * @return void
	 */
	public function test_post_type_is_public_and_in_rest(): void {
		$post_type = get_post_type_object( Property::POST_TYPE );

		$this->assertNotNull( $post_type );
		$this->assertTrue( $post_type->public );
		$this->assertTrue( $post_type->show_in_rest );
		$this->assertSame( 'properties', $post_type->rest_base );
		$this->assertSame( 'properties', $post_type->has_archive );
	}

	/**
	 * Only a published property without a password is public; an entered password makes it viewable.
	 *
	 * @return void
	 */
	public function test_visibility(): void {
		require_once ABSPATH . 'wp-includes/class-phpass.php';

		// Defined at run time by wp_cookie_constants(), so static analysis cannot see the constant.
		$cookie = 'wp-postpass_' . constant( 'COOKIEHASH' );
		$hash   = ( new \PasswordHash( 8, true ) )->HashPassword( 'secret' );

		foreach ( $this->create_matrix() as $case => $post ) {
			$this->assertSame( 'mbre_property, publish, ""' === $case, Property::is_public( $post ), $case );
			$this->assertSame( 'mbre_property, publish, ""' === $case, Property::is_viewable( $post ), $case );

			$_COOKIE[ $cookie ] = $hash;

			try {
				$is_public   = Property::is_public( $post );
				$is_viewable = Property::is_viewable( $post );
			} finally {
				unset( $_COOKIE[ $cookie ] );
			}

			$opened = array( 'mbre_property, publish, ""', 'mbre_property, publish, "secret"' );

			$this->assertSame( 'mbre_property, publish, ""' === $case, $is_public, "$case, password entered" );
			$this->assertSame( in_array( $case, $opened, true ), $is_viewable, "$case, password entered" );
		}
	}

	/**
	 * The SQL condition selects exactly the posts that is_public() accepts.
	 *
	 * @return void
	 */
	public function test_public_sql_matches_is_public(): void {
		global $wpdb;

		$posts    = $this->create_matrix();
		$expected = array_values( wp_list_pluck( array_filter( $posts, array( Property::class, 'is_public' ) ), 'ID' ) );
		$ids      = implode( ', ', wp_list_pluck( $posts, 'ID' ) );

		$this->assertCount( 1, $expected );

		$tables = array(
			'p'          => "{$wpdb->posts} p",
			$wpdb->posts => $wpdb->posts,
		);

		foreach ( $tables as $name => $table ) {
			// phpcs:ignore WordPress.DB -- Created IDs and a prepared condition.
			$found = $wpdb->get_col( "SELECT ID FROM $table WHERE ID IN ($ids) AND " . Property::public_sql( $name ) );

			$this->assertSame( $expected, array_map( 'intval', $found ), $table );
		}
	}

	/**
	 * Meta is only saved through the REST API when the post type supports custom fields.
	 *
	 * @return void
	 */
	public function test_post_type_supports_custom_fields(): void {
		$this->assertTrue( post_type_supports( Property::POST_TYPE, 'custom-fields' ) );
	}

	/**
	 * The four taxonomies are attached to the post type and exposed in the REST API.
	 *
	 * @return void
	 */
	public function test_taxonomies_are_attached_and_in_rest(): void {
		$expected = array( PropertyType::TAXONOMY, Location::TAXONOMY, Agency::TAXONOMY, Feature::TAXONOMY );
		$attached = get_object_taxonomies( Property::POST_TYPE );

		foreach ( $expected as $name ) {
			$this->assertContains( $name, $attached );

			$taxonomy = get_taxonomy( $name );

			$this->assertNotFalse( $taxonomy );
			$this->assertTrue( $taxonomy->show_in_rest, $name );
		}
	}

	/**
	 * A district can be nested under a city.
	 *
	 * @return void
	 */
	public function test_location_is_hierarchical(): void {
		$city     = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$district = self::factory()->term->create(
			array(
				'taxonomy' => Location::TAXONOMY,
				'parent'   => $city,
			)
		);

		$this->assertSame( $city, get_term( $district, Location::TAXONOMY )->parent );
	}

	/**
	 * Creates a post for every combination of a type, a status and a password.
	 *
	 * @return array<string, WP_Post> Posts by a description of the combination.
	 */
	private function create_matrix(): array {
		global $wpdb;

		$posts = array();

		foreach ( array( Property::POST_TYPE, 'post' ) as $type ) {
			foreach ( array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ) as $status ) {
				// MariaDB compares a password of spaces as equal to an empty one.
				foreach ( array( '', 'secret', ' ' ) as $password ) {
					$post_id = self::factory()->post->create( array( 'post_type' => $type ) );

					// wp_insert_post() would change some of the combinations.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->update(
						$wpdb->posts,
						array(
							'post_status'   => $status,
							'post_password' => $password,
						),
						array( 'ID' => $post_id )
					);
					clean_post_cache( $post_id );

					$posts[ "$type, $status, \"$password\"" ] = get_post( $post_id );
				}
			}
		}

		return $posts;
	}
}

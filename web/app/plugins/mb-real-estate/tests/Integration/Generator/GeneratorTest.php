<?php
/**
 * Tests for the data generator.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Generator;

use MB\RealEstate\Generator\Generator;
use MB\RealEstate\Generator\Reference;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_UnitTestCase;

/**
 * Generator tests, run against the reference data in the repository.
 */
final class GeneratorTest extends WP_UnitTestCase {

	/**
	 * Generator under test.
	 *
	 * @var Generator
	 */
	private Generator $generator;

	/**
	 * Builds the generator.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// Repository root: Generator -> Integration -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$this->generator = new Generator( Reference::from_directory( dirname( __DIR__, 7 ) . '/data' ) );
	}

	/**
	 * Reference terms are created once: the city with ten districts, two types, the agencies.
	 *
	 * @return void
	 */
	public function test_terms_are_seeded_once(): void {
		$first  = $this->generator->seed_terms();
		$second = $this->generator->seed_terms();

		$this->assertSame( $first, $second );
		$this->assertCount( 2, $first[ PropertyType::TAXONOMY ] );
		$this->assertCount( 10, $first[ Location::TAXONOMY ] );

		$kyiv = get_term_by( 'slug', 'kyiv', Location::TAXONOMY );

		$this->assertInstanceOf( \WP_Term::class, $kyiv );
		$this->assertSame( $kyiv->term_id, get_term( $first[ Location::TAXONOMY ]['pecherskyi'] )->parent );
		$this->assertSame(
			11,
			(int) wp_count_terms(
				array(
					'taxonomy'   => Location::TAXONOMY,
					'hide_empty' => false,
				)
			)
		);
	}

	/**
	 * Every property is published with its meta and one term per taxonomy.
	 *
	 * @return void
	 */
	public function test_properties_are_created_with_meta_and_terms(): void {
		$ticks = 0;

		$this->generator->run(
			12,
			7,
			static function () use ( &$ticks ): void {
				++$ticks;
			}
		);

		$posts = $this->properties();

		$this->assertSame( 12, $ticks );
		$this->assertCount( 12, $posts );

		foreach ( $posts as $post ) {
			$this->assertGreaterThan( 0, get_post_meta( $post->ID, MetaKey::Price->value, true ) );
			$this->assertGreaterThan( 0, get_post_meta( $post->ID, MetaKey::Area->value, true ) );
			$this->assertLessThanOrEqual(
				get_post_meta( $post->ID, MetaKey::FloorsTotal->value, true ),
				get_post_meta( $post->ID, MetaKey::Floor->value, true )
			);

			foreach ( array( PropertyType::TAXONOMY, Location::TAXONOMY, Agency::TAXONOMY ) as $taxonomy ) {
				$this->assertCount( 1, wp_get_object_terms( $post->ID, $taxonomy ) );
			}
		}
	}

	/**
	 * The same seed produces the same properties.
	 *
	 * @return void
	 */
	public function test_same_seed_repeats_the_data(): void {
		$this->generator->run( 6, 7 );
		$first = $this->snapshot();

		foreach ( $this->properties() as $post ) {
			wp_delete_post( $post->ID, true );
		}

		$this->generator->run( 6, 7 );

		$this->assertSame( $first, $this->snapshot() );
	}

	/**
	 * Returns the generated properties in creation order.
	 *
	 * @return array<int, \WP_Post>
	 */
	private function properties(): array {
		return get_posts(
			array(
				'post_type'   => Property::POST_TYPE,
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
	}

	/**
	 * Returns the slug, price and district of every generated property.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function snapshot(): array {
		return array_map(
			static fn ( \WP_Post $post ): array => array(
				$post->post_name,
				get_post_meta( $post->ID, MetaKey::Price->value, true ),
				wp_get_object_terms( $post->ID, Location::TAXONOMY, array( 'fields' => 'slugs' ) ),
			),
			$this->properties()
		);
	}
}

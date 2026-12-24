<?php
/**
 * Tests for the data generator.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Generator;

use DateTimeImmutable;
use MB\RealEstate\Generator\Descriptions;
use MB\RealEstate\Generator\Dice;
use MB\RealEstate\Generator\Generator;
use MB\RealEstate\Generator\HistorySampler;
use MB\RealEstate\Generator\PropertySampler;
use MB\RealEstate\Generator\Reference;
use MB\RealEstate\Generator\StreetMap;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\TermMetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use RuntimeException;
use WP_Error;
use WP_UnitTestCase;

/**
 * Generator tests, run against the reference data in the repository.
 */
final class GeneratorTest extends WP_UnitTestCase {

	private const TODAY = '2026-12-01';

	/**
	 * The first properties of this seed differ in every value.
	 */
	private const SAMPLES_SEED = 1460;
	private const SAMPLES      = 3;

	/**
	 * Generator under test.
	 *
	 * @var Generator
	 */
	private Generator $generator;

	/**
	 * Reference data of the generator.
	 *
	 * @var Reference
	 */
	private Reference $reference;

	/**
	 * Builds the generator.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		// Repository root: Generator -> Integration -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$directory       = dirname( __DIR__, 7 ) . '/data';
		$this->reference = Reference::from_directory( $directory );
		$this->generator = new Generator(
			$this->reference,
			StreetMap::from_directory( $directory ),
			Descriptions::from_directory( $directory )
		);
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
		$this->assertCount( 33, $first[ Feature::TAXONOMY ] );
		$this->assertSame( 'two-bathrooms', get_term( $first[ Feature::TAXONOMY ]['two_bathrooms'] )->slug );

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
	 * Districts get the names people use, agencies a phone. What an editor has changed stays.
	 *
	 * @return void
	 */
	public function test_terms_have_names_and_phones(): void {
		$terms  = $this->generator->seed_terms();
		$obolon = $terms[ Location::TAXONOMY ]['obolonskyi'];
		$agency = $terms[ Agency::TAXONOMY ]['kashtan-neruhomist'];

		$this->assertSame( 'Оболонь', TermMetaKey::OtherNames->of( $obolon ) );
		$this->assertFalse( metadata_exists( 'term', $terms[ Location::TAXONOMY ]['pecherskyi'], TermMetaKey::OtherNames->value ) );

		$phones = array_map( array( TermMetaKey::Phone, 'of' ), $terms[ Agency::TAXONOMY ] );
		$this->assertCount( 20, array_unique( $phones ) );

		foreach ( $phones as $phone ) {
			// No number in Kyiv begins with a zero, so nobody can have it.
			$this->assertMatchesRegularExpression( '/^\+380 44 000-\d\d-\d\d$/', $phone );
		}

		update_term_meta( $agency, TermMetaKey::Phone->value, '+380 44 000-99-99' );
		delete_term_meta( $obolon, TermMetaKey::OtherNames->value );
		$this->generator->seed_terms();

		$this->assertSame( '+380 44 000-99-99', TermMetaKey::Phone->of( $agency ) );
		$this->assertSame( 'Оболонь', TermMetaKey::OtherNames->of( $obolon ) );
	}

	/**
	 * Every property is published with its meta, address, description, features and one term per taxonomy.
	 *
	 * @return void
	 */
	public function test_properties_are_created_with_meta_and_terms(): void {
		$ticks = 0;

		$this->generator->run(
			12,
			7,
			new DateTimeImmutable( self::TODAY ),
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

			$price    = get_post_meta( $post->ID, MetaKey::Price->value, true );
			$previous = get_post_meta( $post->ID, MetaKey::PreviousPrice->value, true );

			$this->assertContains( $post->post_status, array( 'publish', 'draft' ) );
			$this->assertLessThan( self::TODAY, $post->post_date );
			$this->assertGreaterThan( '2024-11-30', $post->post_date );
			$this->assertTrue( 0 === (int) $previous || $previous > $price );
			$this->assertContains( get_post_meta( $post->ID, MetaKey::Sold->value, true ), array( '1', '', false ) );

			$this->assertStringStartsWith( '<!-- wp:paragraph -->', $post->post_content );
			$this->assertGreaterThan( 200, mb_strlen( wp_strip_all_tags( $post->post_content ) ) );
			$this->assertNotEmpty( wp_get_object_terms( $post->ID, Feature::TAXONOMY ) );

			$address = get_post_meta( $post->ID, MetaKey::Address->value, true );

			$this->assertNotSame( '', $address );
			$this->assertStringEndsWith( $address, $post->post_title );
			$this->assertEqualsWithDelta( 50.45, get_post_meta( $post->ID, MetaKey::Latitude->value, true ), 0.25 );
			$this->assertEqualsWithDelta( 30.55, get_post_meta( $post->ID, MetaKey::Longitude->value, true ), 0.35 );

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
		$this->generator->run( 6, 7, new DateTimeImmutable( self::TODAY ) );
		$first = $this->snapshot();

		foreach ( $this->properties() as $post ) {
			wp_delete_post( $post->ID, true );
		}

		$this->generator->run( 6, 7, new DateTimeImmutable( self::TODAY ) );

		$this->assertSame( $first, $this->snapshot() );
	}

	/**
	 * Every sampled value is the saved one.
	 *
	 * @return void
	 */
	public function test_sampled_values_are_saved(): void {
		$today    = new DateTimeImmutable( self::TODAY );
		$sampler  = new PropertySampler( $this->reference );
		$history  = new HistorySampler( $today );
		$expected = array();

		for ( $index = 0; $index < self::SAMPLES; $index++ ) {
			$draft      = $sampler->sample( Dice::stream( self::SAMPLES_SEED, $index, 'parameters' ) );
			$listing    = $history->sample( $draft, Dice::stream( self::SAMPLES_SEED, $index, 'history' ) );
			$expected[] = array(
				'type'           => array( $draft->type ),
				'district'       => array( $draft->district ),
				'agency'         => array( $draft->agency ),
				'rooms'          => $draft->rooms,
				'area'           => $draft->area,
				'price'          => $draft->price,
				'previous_price' => $listing->previous_price,
				'floor'          => $draft->floor,
				'floors_total'   => $draft->floors_total,
				'status'         => $listing->is_draft ? 'draft' : 'publish',
				'date'           => $listing->published->format( 'Y-m-d H:i:s' ),
				'is_sold'        => $listing->is_sold,
			);
		}

		// A value that is the same everywhere could be a constant.
		foreach ( array_keys( $expected[0] ) as $name ) {
			$this->assertGreaterThan( 1, count( array_unique( array_column( $expected, $name ), SORT_REGULAR ) ), $name );
		}

		$this->generator->run( self::SAMPLES, self::SAMPLES_SEED, $today );

		$meta  = static fn ( \WP_Post $post, MetaKey $key ): mixed => get_post_meta( $post->ID, $key->value, true );
		$slugs = static fn ( \WP_Post $post, string $taxonomy ): array => wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'slugs' ) );

		$this->assertSame(
			$expected,
			array_map(
				static fn ( \WP_Post $post ): array => array(
					'type'           => $slugs( $post, PropertyType::TAXONOMY ),
					'district'       => $slugs( $post, Location::TAXONOMY ),
					'agency'         => $slugs( $post, Agency::TAXONOMY ),
					'rooms'          => (int) $meta( $post, MetaKey::Rooms ),
					'area'           => (float) $meta( $post, MetaKey::Area ),
					'price'          => (int) $meta( $post, MetaKey::Price ),
					'previous_price' => (int) $meta( $post, MetaKey::PreviousPrice ),
					'floor'          => (int) $meta( $post, MetaKey::Floor ),
					'floors_total'   => (int) $meta( $post, MetaKey::FloorsTotal ),
					'status'         => $post->post_status,
					'date'           => $post->post_date,
					'is_sold'        => (bool) $meta( $post, MetaKey::Sold ),
				),
				$this->properties()
			)
		);
	}

	/**
	 * A term or a property that cannot be saved stops the run; term counting is not left deferred.
	 *
	 * @dataProvider provide_failures
	 *
	 * @param string $hook    Filter that makes WordPress refuse.
	 * @param mixed  $value   Its value.
	 * @param string $message Error.
	 * @return void
	 */
	public function test_failure_stops_the_run( string $hook, mixed $value, string $message ): void {
		add_filter( $hook, static fn (): mixed => $value );

		try {
			$this->generator->run( 1, 7, new DateTimeImmutable( self::TODAY ) );
			$this->fail( 'The run has not stopped.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( $message, $exception->getMessage() );
		}

		$this->assertFalse( wp_defer_term_counting() );
	}

	/**
	 * Provides failures.
	 *
	 * @return array<string, array{string, mixed, string}>
	 */
	public static function provide_failures(): array {
		return array(
			'term'     => array( 'pre_insert_term', new WP_Error( 'mbre_test', 'No term.' ), 'No term.' ),
			'property' => array( 'wp_insert_post_empty_content', true, 'Content, title, and excerpt are empty.' ),
		);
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
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
	}

	/**
	 * Returns the slug, price, address, text, features and district of every generated property.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function snapshot(): array {
		return array_map(
			static fn ( \WP_Post $post ): array => array(
				$post->post_name,
				get_post_meta( $post->ID, MetaKey::Price->value, true ),
				get_post_meta( $post->ID, MetaKey::Address->value, true ),
				$post->post_status,
				$post->post_date,
				get_post_meta( $post->ID, MetaKey::PreviousPrice->value, true ),
				get_post_meta( $post->ID, MetaKey::Sold->value, true ),
				$post->post_content,
				wp_get_object_terms( $post->ID, Feature::TAXONOMY, array( 'fields' => 'slugs' ) ),
				wp_get_object_terms( $post->ID, Location::TAXONOMY, array( 'fields' => 'slugs' ) ),
			),
			$this->properties()
		);
	}
}

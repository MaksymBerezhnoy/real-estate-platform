<?php
/**
 * Tests for the English versions of generated properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Polylang;

use DateTimeImmutable;
use MB\RealEstate\Cli\GenerateCommand;
use MB\RealEstate\Generator\Descriptions;
use MB\RealEstate\Generator\EnglishVersions;
use MB\RealEstate\Generator\Generator;
use MB\RealEstate\Generator\PhotoLibrary;
use MB\RealEstate\Generator\Purger;
use MB\RealEstate\Generator\Reference;
use MB\RealEstate\Generator\StreetMap;
use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\Media\PropertyPhotos;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexSync;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use MB\RealEstate\Tests\Integration\Cli\CommandStopped;
use MB\RealEstate\Tests\Integration\Cli\FakeCli;
use MB\RealEstate\Tests\Integration\Generator\TemporaryUploads;
use MB\RealEstate\Tests\Integration\Search\DetachSync;
use PLL_Admin;
use PLL_Model;
use Polylang;
use RuntimeException;
use WP_Error;
use WP_Post;
use WP_Syntex\Polylang\Model\Languages;
use WP_Syntex\Polylang\Options\Options;
use WP_UnitTestCase;

/**
 * Generator tests with the real Polylang and the reference data in the repository.
 */
final class GeneratorTest extends WP_UnitTestCase {

	use DetachSync;
	use TemporaryUploads;

	/**
	 * Six properties of this seed include a draft and a sold one.
	 */
	private const SEED = 87;

	private const TAXONOMIES = array( PropertyType::TAXONOMY, Location::TAXONOMY, Agency::TAXONOMY, Feature::TAXONOMY );

	/**
	 * Sets up the languages.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_temporary_uploads();

		if ( ! class_exists( Polylang::class ) ) {
			$this->markTestSkipped( 'The suite needs a process of its own: use "composer test:polylang".' );
		}

		$this->start_polylang();
		$this->assertFalse( EnglishVersions::are_possible() );
		( new LanguageSetup() )->run();
		$this->start_polylang();
		// Polylang adds its taxonomies to a post type that is registered after it, as on the site.
		( new Property() )->register_post_type();
		$this->assertTrue( EnglishVersions::are_possible() );
	}

	/**
	 * Deletes the photos.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->delete_temporary_uploads();
		parent::tear_down();
	}

	/**
	 * Both versions have the same numbers, flags and dates, and texts and terms of their own language.
	 *
	 * @return void
	 */
	public function test_english_versions(): void {
		$this->generate( 6 );
		$ukrainian = $this->properties( 'uk' );
		$this->assertCount( 6, $ukrainian );
		$this->assertContains( 'draft', wp_list_pluck( $ukrainian, 'post_status' ) );
		$this->assertNotEmpty( array_filter( $ukrainian, static fn ( WP_Post $post ): bool => (bool) get_post_meta( $post->ID, MetaKey::Sold->value, true ) ) );
		$this->assertCount( 6, $this->properties( 'en' ) );

		foreach ( $ukrainian as $original ) {
			$english = get_post( (int) pll_get_post( $original->ID, 'en' ) );
			$this->assertInstanceOf( WP_Post::class, $english );
			$this->assertSame( "$original->post_name-en", $english->post_name );

			foreach ( array( 'post_type', 'post_status', 'post_date', 'post_author' ) as $field ) {
				$this->assertSame( $original->$field, $english->$field, $field );
			}

			foreach ( MetaKey::cases() as $key ) {
				if ( MetaKey::Address !== $key ) {
					$this->assertSame( get_post_meta( $original->ID, $key->value, false ), get_post_meta( $english->ID, $key->value, false ), $key->value );
				}
			}

			$address = get_post_meta( $english->ID, MetaKey::Address->value, true );
			$this->assertMatchesRegularExpression( '/^(\d-room apartment|House [\d.]+ m²), /', $english->post_title );
			$this->assertStringEndsWith( ", $address", $english->post_title );
			$this->assertGreaterThan( 200, strlen( wp_strip_all_tags( $english->post_content ) ) );
			$this->assertDoesNotMatchRegularExpression( '/\p{Cyrillic}/u', $english->post_title . $english->post_content );
			$this->assertMatchesRegularExpression( '/\p{Cyrillic}/u', $original->post_title );

			foreach ( self::TAXONOMIES as $taxonomy ) {
				$terms      = $this->term_ids( $original->ID, $taxonomy );
				$translated = Agency::TAXONOMY === $taxonomy ? $terms : array_map( static fn ( int $term_id ): int => (int) pll_get_term( $term_id, 'en' ), $terms );
				$this->assertNotEmpty( $terms );
				$this->assertEqualsCanonicalizing( $translated, $this->term_ids( $english->ID, $taxonomy ), $taxonomy );
			}
		}
	}

	/**
	 * The Ukrainian properties are the same as without the English versions.
	 *
	 * @return void
	 */
	public function test_ukrainian_properties_do_not_change(): void {
		$snapshot = fn (): array => array_map(
			fn ( WP_Post $post ): array => array(
				$post->post_name,
				$post->post_title,
				$post->post_content,
				$post->post_date,
				$post->post_status,
				$this->meta( $post->ID ),
				array_map( fn ( string $taxonomy ): array => $this->term_ids( $post->ID, $taxonomy ), self::TAXONOMIES ),
			),
			$this->properties( 'uk' )
		);

		$this->generator( false )->run( 4, self::SEED, new DateTimeImmutable( '2026-12-01' ) );
		$expected = $snapshot();
		$this->assertCount( 4, $expected );
		$this->assertSame( array(), $this->properties( 'en' ) );
		( new Purger() )->purge();

		$this->generate( 4 );
		$this->assertSame( $expected, $snapshot() );
	}

	/**
	 * Both versions have the same gallery in the same order, each with its own attachments and texts, and a reset deletes them.
	 *
	 * @return void
	 */
	public function test_photos_of_both_languages(): void {
		$fixtures = dirname( __DIR__ ) . '/fixtures';
		$texts    = array_column( wp_json_file_decode( "$fixtures/photos.json", array( 'associative' => true ) )['categories'], 'alt_en', 'alt_uk' );
		$count    = static fn (): int => (int) array_sum( (array) wp_count_posts( 'attachment' ) );

		$this->generator( true, $this->photos() )->run( 2, self::SEED, new DateTimeImmutable( '2026-12-01' ) );
		$total = 0;

		foreach ( $this->properties( 'uk' ) as $original ) {
			$english = (int) pll_get_post( $original->ID, 'en' );
			$gallery = PropertyPhotos::find( $original->ID );
			$other   = PropertyPhotos::find( $english );
			$total  += count( $gallery ) + count( $other );

			$this->assertGreaterThan( 1, count( $gallery ) );
			$this->assertSame( array(), array_intersect( $gallery, $other ) );
			$this->assertSame( array_map( 'get_attached_file', $gallery ), array_map( 'get_attached_file', $other ) );
			$this->assertSame( array( $gallery[0], $other[0] ), array( get_post_thumbnail_id( $original->ID ), get_post_thumbnail_id( $english ) ) );
			$this->assertSame( get_the_title( $english ), get_the_title( $other[0] ) );
			$this->assertSame( array_map( static fn ( int $id ): string => $texts[ self::alt( $id ) ], $gallery ), array_map( array( self::class, 'alt' ), $other ) );
		}

		$this->assertSame( $total, $count() );
		( new Purger() )->purge();
		$this->assertSame( 0, $count() );
	}

	/**
	 * The index gets a row in the right language for every published version, and the search finds it.
	 *
	 * @return void
	 */
	public function test_index_of_both_languages(): void {
		global $wpdb;

		$table = new IndexTable();
		$sync  = new IndexSync( $table, new IndexState(), new RowBuilder() );
		$this->detach_sync();
		$sync->register();
		$this->generate( 6 );
		$sync->flush();
		( new IndexState() )->mark_complete( microtime( true ) );

		$expected = array();

		foreach ( array( 'uk', 'en' ) as $language ) {
			$published = wp_list_filter( $this->properties( $language ), array( 'post_status' => 'publish' ) );
			$expected += array_fill_keys( wp_list_pluck( $published, 'ID' ), $language );
			$unsold    = array_filter( wp_list_pluck( $published, 'ID' ), static fn ( int $post_id ): bool => ! get_post_meta( $post_id, MetaKey::Sold->value, true ) );
			$found     = ( new PropertySearch( $table, new IndexState() ) )->search( SearchCriteria::from_input( array() ), $language );

			$this->assertCount( 5, $published );
			$this->assertEqualsCanonicalizing( $unsold, $found?->ids );
		}

		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, lang FROM %i', $table->name() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The table of the plugin.
		$this->assertEqualsCanonicalizing( array_keys( $expected ), array_map( 'intval', array_column( $rows, 'post_id' ) ) );
		$this->assertEquals( $expected, array_column( $rows, 'lang', 'post_id' ) );
	}

	/**
	 * With English as the default language there are no English versions: a new Ukrainian term would be an English one.
	 *
	 * @return void
	 */
	public function test_default_language_must_be_ukrainian(): void {
		/**
		 * The stubs of Polylang lose the namespace of the class.
		 *
		 * @var Languages $languages
		 */
		$languages = PLL()->model->languages;
		$languages->update_default( 'en' );

		$this->assertSame( array( 'en', array() ), array( pll_default_language(), array_diff( array( 'uk', 'en' ), pll_languages_list() ) ) );
		$this->assertFalse( EnglishVersions::are_possible() );
	}

	/**
	 * A second run finds the terms and their English versions.
	 *
	 * @return void
	 */
	public function test_terms_are_translated_once(): void {
		$count = fn (): array => array_map( array( $this, 'count_terms' ), array( ...self::TAXONOMIES, 'term_translations' ) );

		$this->generate( 1 );
		$terms = $count();
		$kyiv  = get_term_by( 'slug', 'kyiv-en', Location::TAXONOMY );
		$this->assertSame( array( 'Kyiv', $kyiv->term_id ), array( $kyiv->name, get_term_by( 'slug', 'pecherskyi-en', Location::TAXONOMY )->parent ) );
		// Two types, the city with ten districts and the features, each twice.
		$this->assertSame( array( 4, 22, 66 ), array( $terms[0], $terms[1], $terms[3] ) );

		$this->generate( 1 );
		$this->assertSame( $terms, $count() );

		// As after a run that was stopped between the term and its link.
		wp_delete_object_term_relationships( $kyiv->term_id, 'term_translations' );
		wp_delete_object_term_relationships( get_term_by( 'slug', 'kyiv', Location::TAXONOMY )->term_id, 'term_translations' );
		$this->generate( 1 );
		$this->assertSame( array_slice( $terms, 0, 4 ), array_slice( $count(), 0, 4 ) );
	}

	/**
	 * A run that stops in the middle leaves properties without a link, the Ukrainian one with all its photos.
	 *
	 * @dataProvider data_failures
	 *
	 * @param string $hook     Filter that makes WordPress refuse.
	 * @param int    $expected Number of properties left.
	 * @return void
	 */
	public function test_failure_leaves_no_half_of_a_pair( string $hook, int $expected ): void {
		$refuse = array(
			'wp_insert_post_empty_content' => static fn ( bool $is_empty, array $postarr ): bool => $is_empty || str_ends_with( $postarr['post_name'], '-en' ),
			'pre_insert_term'              => static fn ( mixed $term, string $taxonomy ): mixed => 'post_translations' === $taxonomy ? new WP_Error( 'mbre_test', 'No group.' ) : $term,
			// The alternative text of the first English photo.
			'add_post_metadata'            => static fn ( ?bool $check, int $post_id, string $key, mixed $value ): ?bool => '_wp_attachment_image_alt' === $key && 1 === preg_match( '/^[ -~]+$/', $value ) ? false : $check,
		);
		add_filter( $hook, $refuse[ $hook ], 10, 4 );

		try {
			$this->generator( true, $this->photos() )->run( 2, self::SEED, new DateTimeImmutable( '2026-12-01' ) );
			$this->fail( 'The run has not stopped.' );
		} catch ( RuntimeException ) {
			$properties = array( ...$this->properties( 'uk' ), ...$this->properties( 'en' ) );
		}

		$this->assertCount( $expected, $properties );

		foreach ( $properties as $property ) {
			$this->assertSame( array( $property->ID ), array_values( pll_get_post_translations( $property->ID ) ) );
			$this->assertGreaterThan( 0, get_post_meta( $property->ID, MetaKey::Price->value, true ) );

			foreach ( self::TAXONOMIES as $taxonomy ) {
				$this->assertNotEmpty( $this->term_ids( $property->ID, $taxonomy ), $taxonomy );
			}
		}

		remove_filter( $hook, $refuse[ $hook ] );
		$this->generator( false, $this->photos() )->run( 1, self::SEED, new DateTimeImmutable( '2026-12-01' ) );
		$ukrainian = $this->properties( 'uk' );
		$files     = static fn ( WP_Post $post ): array => array_map( 'get_attached_file', PropertyPhotos::find( $post->ID ) );

		// The same seed gives the same property once more.
		$this->assertCount( 2, $ukrainian );
		$this->assertGreaterThan( 1, count( $files( $ukrainian[0] ) ) );
		$this->assertSame( $files( $ukrainian[1] ), $files( $ukrainian[0] ) );
	}

	/**
	 * Provides the step that fails.
	 *
	 * @return array<string, array{string, int}>
	 */
	public static function data_failures(): array {
		return array(
			'the English version' => array( 'wp_insert_post_empty_content', 1 ),
			'the English photos'  => array( 'add_post_metadata', 2 ),
			'the link'            => array( 'pre_insert_term', 2 ),
		);
	}

	/**
	 * Linking changes neither the properties nor a post of another type with the same slug, and shares no password.
	 *
	 * @return void
	 */
	public function test_only_new_properties_are_linked(): void {
		$this->generate( 1 );
		$slug = $this->properties( 'en' )[0]->post_name;
		( new Purger() )->purge();

		$other = self::factory()->post->create(
			array(
				'post_name'     => $slug,
				'post_password' => 'secret',
			)
		);
		pll_set_post_language( $other, 'en' );

		$updates = did_action( 'pre_post_update' );
		$this->generate( 3 );
		$this->assertSame( $updates, did_action( 'pre_post_update' ) );
		$this->assertSame( array( $other ), array_values( pll_get_post_translations( $other ) ) );
		$this->assertSame( 3, $this->count_terms( 'post_translations' ) );

		foreach ( $this->properties( 'uk' ) as $property ) {
			$pair = pll_get_post_translations( $property->ID );
			$this->assertCount( 2, $pair );
			$this->assertSame( array( Property::POST_TYPE ), array_values( array_unique( array_map( 'get_post_type', $pair ) ) ) );
			$this->assertSame( array( '' ), array_values( array_unique( array_map( static fn ( int $post_id ): string => get_post( $post_id )->post_password, $pair ) ) ) );
		}
	}

	/**
	 * A reset deletes both versions and their groups, and keeps the terms with their translations.
	 *
	 * @return void
	 */
	public function test_reset_leaves_no_groups(): void {
		$this->generate( 3 );
		$terms = $this->count_terms( 'term_translations' );
		$this->assertSame( 3, $this->count_terms( 'post_translations' ) );
		$purger = new Purger();
		$this->assertSame( 6, $purger->count() );

		// The question counts the versions, not the pairs.
		require_once dirname( __DIR__ ) . '/fixtures/wp-cli.php';
		FakeCli::take();

		try {
			( new GenerateCommand() )(
				array(),
				array(
					'reset' => true,
					'count' => '0',
					'seed'  => '7',
				)
			);
			$this->fail( 'The command has not asked.' );
		} catch ( CommandStopped ) {
			$this->assertSame( array( 'Delete all 6 properties in all languages with their galleries?' ), FakeCli::take() );
		}

		$purger->purge();

		$this->assertSame( 0, $purger->count() );
		$this->assertSame( 0, $this->count_terms( 'post_translations' ) );
		$this->assertSame( $terms, $this->count_terms( 'term_translations' ) );
	}

	/**
	 * Generates properties in both languages.
	 *
	 * @param int $count Number of properties.
	 * @return void
	 */
	private function generate( int $count ): void {
		$this->generator( true )->run( $count, self::SEED, new DateTimeImmutable( '2026-12-01' ) );
	}

	/**
	 * Builds the generator.
	 *
	 * @param bool              $has_english Whether to create the English versions.
	 * @param PhotoLibrary|null $photos      Photo set.
	 * @return Generator
	 */
	private function generator( bool $has_english, ?PhotoLibrary $photos = null ): Generator {
		// Repository root: Polylang -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$directory = dirname( __DIR__, 6 ) . '/data';

		return new Generator(
			Reference::from_directory( $directory ),
			StreetMap::from_directory( $directory ),
			Descriptions::from_directory( $directory ),
			$photos,
			$has_english ? Reference::from_directory( $directory, EnglishVersions::LANGUAGE ) : null
		);
	}

	/**
	 * Returns the properties of a language in creation order.
	 *
	 * @param string $language Language.
	 * @return WP_Post[]
	 */
	private function properties( string $language ): array {
		return get_posts(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'lang'        => $language,
			)
		);
	}

	/**
	 * Builds the photo library with the texts of both languages.
	 *
	 * @return PhotoLibrary
	 */
	private function photos(): PhotoLibrary {
		$fixtures = dirname( __DIR__ ) . '/fixtures';

		return new PhotoLibrary( "$fixtures/photos.json", "$fixtures/photos", array( 'uk', 'en' ) );
	}

	/**
	 * Returns the alternative text of a photo.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	private static function alt( int $attachment_id ): string {
		return (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
	}

	/**
	 * Returns the registered meta fields of a property.
	 *
	 * @param int $post_id Property ID.
	 * @return array<string, list<string>>
	 */
	private function meta( int $post_id ): array {
		$meta = get_post_meta( $post_id );
		$this->assertIsArray( $meta );

		return array_intersect_key( $meta, array_flip( array_column( MetaKey::cases(), 'value' ) ) );
	}

	/**
	 * Returns the terms of a property.
	 *
	 * @param int    $post_id  Property ID.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private function term_ids( int $post_id, string $taxonomy ): array {
		return wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
	}

	/**
	 * Counts the terms of a taxonomy in all languages.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return int
	 */
	private function count_terms( string $taxonomy ): int {
		return (int) wp_count_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'lang'       => '',
			)
		);
	}

	/**
	 * Starts Polylang with the stored languages, as in the admin.
	 *
	 * @return void
	 */
	private function start_polylang(): void {
		$options = new Options();
		( new Polylang() )->init_context( PLL_Admin::class, new PLL_Model( $options ) );
	}
}

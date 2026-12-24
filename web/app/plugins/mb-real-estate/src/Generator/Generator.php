<?php
/**
 * Data generator.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use DateTimeImmutable;
use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\TermMetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Support\BatchMemory;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Creates reference terms and properties from sampled parameters.
 */
final class Generator {

	/**
	 * Property parameter sampler.
	 *
	 * @var PropertySampler
	 */
	private readonly PropertySampler $sampler;

	/**
	 * Properties created between two flushes of the runtime object cache.
	 */
	private const BATCH = 500;

	/**
	 * Constructor.
	 *
	 * @param Reference         $reference    Reference data.
	 * @param StreetMap         $streets      Streets and boundaries.
	 * @param Descriptions      $descriptions Pre-written descriptions.
	 * @param PhotoLibrary|null $photos       Photo set, null to create properties without galleries.
	 * @param Reference|null    $english      Reference data in English, null to create no English versions.
	 */
	public function __construct(
		private readonly Reference $reference,
		private readonly StreetMap $streets,
		private readonly Descriptions $descriptions,
		private readonly ?PhotoLibrary $photos = null,
		private readonly ?Reference $english = null,
	) {
		$this->sampler = new PropertySampler( $reference );
	}

	/**
	 * Creates the given number of properties, each with its English version when there is English reference data.
	 *
	 * @param int               $count Number of properties.
	 * @param int               $seed  Random seed.
	 * @param DateTimeImmutable $today Reference date of the listing history.
	 * @param callable|null     $tick  Called after each created property.
	 * @return void
	 *
	 * @throws RuntimeException When a term, a property or a photo cannot be saved.
	 */
	public function run( int $count, int $seed, DateTimeImmutable $today, ?callable $tick = null ): void {
		$terms   = $this->seed_terms();
		$english = null === $this->english ? array() : $this->translate_terms( $terms, $this->english );
		$planner = new GalleryPlanner();
		$history = new HistorySampler( $today );

		$this->photos?->import();
		$covers = null === $this->photos ? array() : ( new CoverPlanner( $this->sampler, $history ) )->plan( $count, $seed, $this->photos->available() );

		// Term counts are recalculated once at the end instead of after every property.
		wp_defer_term_counting( true );

		try {
			for ( $index = 0; $index < $count; $index++ ) {
				$this->create( $seed, $index, $terms, $english, $planner, $history, $covers[ $index ] ?? null );

				if ( 0 === ( $index + 1 ) % self::BATCH ) {
					BatchMemory::release();
				}

				if ( null !== $tick ) {
					$tick();
				}
			}
		} finally {
			wp_defer_term_counting( false );
		}
	}

	/**
	 * Creates one property from its random streams.
	 *
	 * @param int                               $seed    Random seed.
	 * @param int                               $index   Zero-based property index.
	 * @param array<string, array<string, int>> $terms   Term IDs by taxonomy and slug.
	 * @param array<string, array<string, int>> $english English term IDs by taxonomy and the same slug.
	 * @param GalleryPlanner                    $planner Gallery planner.
	 * @param HistorySampler                    $history History sampler.
	 * @param int|null                          $cover   First photo, null for a random one.
	 * @return void
	 */
	private function create( int $seed, int $index, array $terms, array $english, GalleryPlanner $planner, HistorySampler $history, ?int $cover ): void {
		$draft   = $this->sampler->sample( Dice::stream( $seed, $index, 'parameters' ) );
		$address = $this->streets->locate( $draft->district, PropertySampler::HOUSE === $draft->type, Dice::stream( $seed, $index, 'address' ) );

		$description = $this->descriptions->pick( $draft, Dice::stream( $seed, $index, 'description' ) );

		$listing = $history->sample( $draft, Dice::stream( $seed, $index, 'history' ) );
		$post_id = $this->insert( $draft, $address, $description, $listing, $index, $terms, $this->reference );

		$gallery = null === $this->photos ? array() : $planner->plan( $draft, $this->photos->available(), Dice::stream( $seed, $index, 'photos' ), $cover );
		$this->photos?->attach( $post_id, $gallery );

		if ( null !== $this->english ) {
			$english_id = $this->insert( $draft, $address, $description, $listing, $index, $english, $this->english );
			$this->photos?->attach( $english_id, $gallery, EnglishVersions::LANGUAGE );
			// Linked last: a run that stops here leaves complete properties, not a pair with gaps.
			EnglishVersions::link_posts( $post_id, $english_id );
		}
	}

	/**
	 * Creates the missing reference terms.
	 *
	 * @return array<string, array<string, int>> Term IDs by taxonomy and slug.
	 */
	public function seed_terms(): array {
		$city  = $this->reference->city;
		$kyiv  = $this->ensure_term( Location::TAXONOMY, $city['slug'], $city['name'] );
		$terms = array();

		foreach ( $this->reference->property_types as $slug => $type ) {
			$terms[ PropertyType::TAXONOMY ][ $slug ] = $this->ensure_term( PropertyType::TAXONOMY, $slug, $type['name'] );
		}

		foreach ( $this->reference->districts as $slug => $district ) {
			$terms[ Location::TAXONOMY ][ $slug ] = $this->ensure_term( Location::TAXONOMY, $slug, $district['name'], $kyiv );
			$this->ensure_meta( $terms[ Location::TAXONOMY ][ $slug ], TermMetaKey::OtherNames, $district['other_names'] );
		}

		foreach ( $this->reference->agencies as $slug => $agency ) {
			$terms[ Agency::TAXONOMY ][ $slug ] = $this->ensure_term( Agency::TAXONOMY, $slug, $agency['name'] );
			$this->ensure_meta( $terms[ Agency::TAXONOMY ][ $slug ], TermMetaKey::Phone, $agency['phone'] );
		}

		foreach ( $this->reference->features as $key => $feature ) {
			$terms[ Feature::TAXONOMY ][ $key ] = $this->ensure_term( Feature::TAXONOMY, $feature['slug'], $feature['name'] );
		}

		return $terms;
	}

	/**
	 * Creates the missing English versions of the reference terms. Agencies have none: both languages share them.
	 *
	 * @param array<string, array<string, int>> $terms   Ukrainian term IDs by taxonomy and slug.
	 * @param Reference                         $english Reference data in English.
	 * @return array<string, array<string, int>> English term IDs by taxonomy and the same slug.
	 */
	private function translate_terms( array $terms, Reference $english ): array {
		$city = $english->city;
		$kyiv = $this->translate_term( $this->ensure_term( Location::TAXONOMY, $city['slug'], $city['name'] ), Location::TAXONOMY, $city['slug'], $city['name'] );

		foreach ( $english->property_types as $slug => $type ) {
			$terms[ PropertyType::TAXONOMY ][ $slug ] = $this->translate_term( $terms[ PropertyType::TAXONOMY ][ $slug ], PropertyType::TAXONOMY, $slug, $type['name'] );
		}

		foreach ( $english->districts as $slug => $district ) {
			$terms[ Location::TAXONOMY ][ $slug ] = $this->translate_term( $terms[ Location::TAXONOMY ][ $slug ], Location::TAXONOMY, $slug, $district['name'], $kyiv );
			$this->ensure_meta( $terms[ Location::TAXONOMY ][ $slug ], TermMetaKey::OtherNames, $district['other_names'] );
		}

		foreach ( $english->features as $key => $feature ) {
			$terms[ Feature::TAXONOMY ][ $key ] = $this->translate_term( $terms[ Feature::TAXONOMY ][ $key ], Feature::TAXONOMY, $feature['slug'], $feature['name'] );
		}

		return $terms;
	}

	/**
	 * Returns the English version of a term, creating it when there is none.
	 *
	 * @param int    $term_id   Ukrainian term ID.
	 * @param string $taxonomy  Taxonomy name.
	 * @param string $slug      Slug of the Ukrainian term.
	 * @param string $name      English name.
	 * @param int    $parent_id English parent term ID.
	 * @return int
	 */
	private function translate_term( int $term_id, string $taxonomy, string $slug, string $name, int $parent_id = 0 ): int {
		$english = EnglishVersions::of_term( $term_id );

		if ( 0 === $english ) {
			// It exists without a link when an earlier run was stopped between the two.
			$english = $this->ensure_term( $taxonomy, "$slug-en", $name, $parent_id );
			EnglishVersions::link_terms( $term_id, $english );
		}

		return $english;
	}

	/**
	 * Returns the ID of a term, creating the term when it does not exist.
	 *
	 * @param string $taxonomy  Taxonomy name.
	 * @param string $slug      Term slug.
	 * @param string $name      Term name.
	 * @param int    $parent_id Parent term ID.
	 * @return int
	 *
	 * @throws RuntimeException When the term cannot be created.
	 */
	private function ensure_term( string $taxonomy, string $slug, string $name, int $parent_id = 0 ): int {
		$existing = get_term_by( 'slug', $slug, $taxonomy );

		if ( $existing instanceof \WP_Term ) {
			return $existing->term_id;
		}

		$created = wp_insert_term(
			$name,
			$taxonomy,
			array(
				'slug'   => $slug,
				'parent' => $parent_id,
			)
		);

		if ( is_wp_error( $created ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( $created->get_error_message() );
		}

		return (int) $created['term_id'];
	}

	/**
	 * Gives a term the meta that it does not have yet.
	 *
	 * @param int         $term_id Term ID.
	 * @param TermMetaKey $key     Meta key.
	 * @param string      $value   Value, empty when there is none.
	 * @return void
	 */
	private function ensure_meta( int $term_id, TermMetaKey $key, string $value ): void {
		if ( '' !== $value && ! metadata_exists( 'term', $term_id, $key->value ) ) {
			update_term_meta( $term_id, $key->value, $value );
		}
	}

	/**
	 * Saves one property in one language with its meta and terms.
	 *
	 * @param PropertyDraft                                                      $draft Sampled parameters.
	 * @param Address                                                            $address Address with coordinates.
	 * @param array{text: string, text_en: string, features: array<int, string>} $description Description texts and feature keys.
	 * @param History                                                            $history Publication date, status and previous price.
	 * @param int                                                                $index Zero-based property index.
	 * @param array<string, array<string, int>>                                  $terms Term IDs by taxonomy and slug, in the same language.
	 * @param Reference                                                          $reference Reference data in the language of the property.
	 * @return int Property ID.
	 *
	 * @throws RuntimeException When the property cannot be saved.
	 */
	private function insert( PropertyDraft $draft, Address $address, array $description, History $history, int $index, array $terms, Reference $reference ): int {
		$is_english = $reference === $this->english;
		$label      = $is_english ? $address->label_en() : $address->label();
		$text       = $is_english ? $description['text_en'] : $description['text'];

		$post_id = wp_insert_post(
			array(
				'post_type'    => Property::POST_TYPE,
				'post_status'  => $history->is_draft ? 'draft' : 'publish',
				'post_date'    => $history->published->format( 'Y-m-d H:i:s' ),
				'post_title'   => sprintf( $reference->property_types[ $draft->type ]['title_format'], $draft->rooms, $label, $draft->area ),
				'post_content' => sprintf( "<!-- wp:paragraph -->\n<p>%s</p>\n<!-- /wp:paragraph -->", esc_html( $text ) ),
				'post_name'    => sprintf( '%s-%s-%06d%s', $draft->type, $draft->district, $index + 1, $is_english ? '-en' : '' ),
				'meta_input'   => array(
					MetaKey::Price->value         => $draft->price,
					MetaKey::PreviousPrice->value => $history->previous_price,
					MetaKey::Sold->value          => $history->is_sold,
					MetaKey::Area->value          => $draft->area,
					MetaKey::Rooms->value         => $draft->rooms,
					MetaKey::Floor->value         => $draft->floor,
					MetaKey::FloorsTotal->value   => $draft->floors_total,
					MetaKey::Address->value       => $label,
					MetaKey::Latitude->value      => $address->latitude,
					MetaKey::Longitude->value     => $address->longitude,
				),
			),
			true
		);

		if ( is_wp_error( $post_id ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( $post_id->get_error_message() );
		}

		if ( null !== $this->english ) {
			// Before the terms: Polylang replaces those of another language.
			pll_set_post_language( $post_id, $is_english ? EnglishVersions::LANGUAGE : LanguageSetup::DEFAULT_LANGUAGE );
		}

		wp_set_object_terms( $post_id, $terms[ PropertyType::TAXONOMY ][ $draft->type ], PropertyType::TAXONOMY );
		wp_set_object_terms( $post_id, $terms[ Location::TAXONOMY ][ $draft->district ], Location::TAXONOMY );
		wp_set_object_terms( $post_id, $terms[ Agency::TAXONOMY ][ $draft->agency ], Agency::TAXONOMY );
		wp_set_object_terms(
			$post_id,
			array_map( static fn ( string $key ): int => $terms[ Feature::TAXONOMY ][ $key ], $description['features'] ),
			Feature::TAXONOMY
		);

		return $post_id;
	}
}

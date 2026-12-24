<?php
/**
 * Property grid filters.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Card\Figures;
use MB\RealEstate\I18n\TranslatedTerms;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Search\SearchSort;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Filters of the grid: their options and the values chosen in the query string.
 */
final class GridFilters {

	/**
	 * Prefix of the query string parameters. The rest of the name is a field of SearchCriteria, see name().
	 */
	public const PREFIX = 'mbre_';

	private const PRICES = array( 60_000, 100_000, 150_000, 200_000, 300_000, 500_000 );

	/**
	 * Area limits in square meters.
	 */
	private const AREAS = array( 40, 60, 80, 100, 150, 200 );

	/**
	 * Fields with the lowest and the highest value of the same thing.
	 */
	private const RANGES = array(
		array( 'price_min', 'price_max' ),
		array( 'area_min', 'area_max' ),
		self::FLOORS,
	);

	/**
	 * Fields typed as a number rather than chosen from options.
	 */
	private const FLOORS = array( 'floor_min', 'floor_max' );

	/**
	 * Labels by field and value. An empty value means "any", for the sort order the default one.
	 *
	 * @var array<string, array<array-key, string>>
	 */
	public readonly array $options;

	/**
	 * Chosen values by field, an empty string when there is none. The text is as typed: escape it. The ranges are in order.
	 *
	 * @var array<string, string>
	 */
	public readonly array $values;

	/**
	 * Untrusted, unslashed query string parameters, with the terms in the language of the page.
	 *
	 * @var array<array-key, mixed>
	 */
	private readonly array $query;

	/**
	 * Constructor.
	 *
	 * @param array<array-key, mixed> $query        Untrusted, unslashed query string parameters.
	 * @param SearchSort              $default_sort Sort order when none is chosen.
	 * @param string                  $language     Language of the page.
	 */
	public function __construct( array $query, private readonly SearchSort $default_sort, string $language ) {
		$this->query   = self::translate( $query, $language );
		$this->options = array(
			'type'      => self::types() + $this->chosen_term( PropertyType::TAXONOMY, 'type' ),
			'district'  => self::districts() + $this->chosen_term( Location::TAXONOMY, 'district' ),
			// The panel has no list of agencies.
			'agency'    => $this->chosen_term( Agency::TAXONOMY, 'agency' ),
			'price_min' => self::lowest_prices(),
			'price_max' => self::highest_prices(),
			'area_min'  => self::lowest_areas(),
			'area_max'  => self::highest_areas(),
			'rooms'     => self::rooms(),
			'sort'      => $this->sorts(),
		);

		$text   = $this->query[ self::name( 'text' ) ] ?? '';
		$text   = is_string( $text ) ? mb_substr( wp_check_invalid_utf8( $text ), 0, SearchCriteria::MAX_TEXT_LENGTH, 'UTF-8' ) : '';
		$values = array( 'text' => '' === trim( $text ) ? '' : $text );

		// A value without an option is ignored: otherwise it would filter while the panel shows "any".
		foreach ( $this->options as $field => $options ) {
			$value            = $this->query[ self::name( $field ) ] ?? '';
			$values[ $field ] = is_string( $value ) && isset( $options[ $value ] ) ? $value : '';
		}

		foreach ( self::FLOORS as $field ) {
			$values[ $field ] = $this->floor( $this->query[ self::name( $field ) ] ?? '' );
		}

		// A reversed range means the values between the two.
		foreach ( self::RANGES as list( $min, $max ) ) {
			if ( '' !== $values[ $max ] && (int) $values[ $min ] > (int) $values[ $max ] ) {
				list( $values[ $min ], $values[ $max ] ) = array( $values[ $max ], $values[ $min ] );
			}
		}

		$this->values = $values;
	}

	/**
	 * Returns the query string parameter of a field.
	 *
	 * @param string $field Field.
	 * @return string
	 */
	public static function name( string $field ): string {
		// The key of a taxonomy is a query var: mbre_agency would change the main query.
		return self::PREFIX . ( 'agency' === $field ? 'agency_id' : $field );
	}

	/**
	 * Returns the property types in use, an empty value for any type.
	 *
	 * @return array<array-key, string> Names by term ID.
	 */
	public static function types(): array {
		return array( '' => __( 'All types', 'mb-real-estate' ) ) + self::terms( PropertyType::TAXONOMY );
	}

	/**
	 * Returns the districts in use, an empty value for any district.
	 *
	 * @return array<array-key, string> Names by term ID.
	 */
	public static function districts(): array {
		return array( '' => __( 'All districts', 'mb-real-estate' ) ) + self::terms( Location::TAXONOMY );
	}

	/**
	 * Returns the highest prices to choose from, an empty value for any price.
	 *
	 * @return array<array-key, string> Labels by value.
	 */
	public static function highest_prices(): array {
		return self::limits(
			__( 'Price to', 'mb-real-estate' ),
			/* translators: %s: highest price or area. */
			__( 'Up to %s', 'mb-real-estate' ),
			self::PRICES,
			array( Figures::class, 'money' )
		);
	}

	/**
	 * Returns the numbers of rooms, an empty value for any number.
	 *
	 * @return array<array-key, string> Labels by value.
	 */
	public static function rooms(): array {
		return array(
			''  => __( 'All', 'mb-real-estate' ),
			'1' => '1',
			'2' => '2',
			'3' => '3',
			'4' => '4+',
		);
	}

	/**
	 * Returns the search criteria.
	 *
	 * @param int $per_page Properties per page.
	 * @return SearchCriteria
	 */
	public function criteria( int $per_page ): SearchCriteria {
		return SearchCriteria::from_input(
			array(
				'sort'     => '' === $this->values['sort'] ? $this->default_sort->value : $this->values['sort'],
				'page'     => $this->query[ self::name( 'page' ) ] ?? 1,
				'per_page' => $per_page,
			) + $this->values
		);
	}

	/**
	 * Returns the floors that were given but refused.
	 *
	 * @return array<string, string> By field. Empty when it is not a number of up to nine digits.
	 */
	public function wrong_floors(): array {
		$wrong = array();

		foreach ( self::FLOORS as $field ) {
			$value = $this->query[ self::name( $field ) ] ?? '';

			if ( '' !== $value && '' === $this->values[ $field ] ) {
				$wrong[ $field ] = is_string( $value ) && 1 === preg_match( '/^[0-9]{1,9}\z/', $value ) ? $value : '';
			}
		}

		return $wrong;
	}

	/**
	 * Checks whether something is filtered out. The sort order is not a filter.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return '' !== implode( '', array_diff_key( $this->values, array( 'sort' => '' ) ) );
	}

	/**
	 * Counts the filters that a phone hides behind a button. The text and the agency stay in sight.
	 *
	 * @return int The two bounds of a range are one filter.
	 */
	public function count_hidden(): int {
		$values = $this->values;
		$hidden = array( $values['type'], $values['district'], $values['rooms'] );

		foreach ( self::RANGES as list( $min, $max ) ) {
			$hidden[] = $values[ $min ] . $values[ $max ];
		}

		return count( array_diff( $hidden, array( '' ) ) );
	}

	/**
	 * Returns the link to a page of the same search, relative to the current address.
	 *
	 * @param int $page Page number.
	 * @return string
	 */
	public function url( int $page ): string {
		return $this->build_url( $this->values + array( 'page' => $page > 1 ? (string) $page : '' ) );
	}

	/**
	 * Returns the link without filters. The sort order stays.
	 *
	 * @return string
	 */
	public function reset_url(): string {
		return $this->build_url( array( 'sort' => $this->values['sort'] ) );
	}

	/**
	 * Returns the link to the first page of the same search without one filter.
	 *
	 * @param string $field Field of the filter.
	 * @return string
	 */
	public function url_without( string $field ): string {
		return $this->build_url( array( $field => '' ) + $this->values );
	}

	/**
	 * Builds a relative link.
	 *
	 * @param array<string, string> $values Values by field.
	 * @return string
	 */
	private function build_url( array $values ): string {
		$query = array();

		foreach ( array_filter( $values, static fn ( string $value ): bool => '' !== $value ) as $field => $value ) {
			$query[ self::name( $field ) ] = $value;
		}

		return '?' . http_build_query( RouteParameters::all() + $query );
	}

	/**
	 * Reads a floor: one to three ASCII digits, leading zeros included (007), from 1 up.
	 *
	 * @param mixed $value Raw value.
	 * @return string Empty when there is no such floor.
	 */
	private function floor( mixed $value ): string {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{1,3}\z/', $value ) ) {
			return '';
		}

		$floor = (int) $value;

		return $floor >= 1 && $floor <= MetaKey::Floor->range()[1] ? (string) $floor : '';
	}

	/**
	 * Returns the names of the terms in use.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, string>
	 */
	private static function terms( string $taxonomy ): array {
		$terms = get_terms( array( 'taxonomy' => $taxonomy ) );
		$terms = is_array( $terms ) ? array_filter( $terms, array( self::class, 'is_filter' ) ) : array();

		return wp_list_pluck( $terms, 'name', 'term_id' );
	}

	/**
	 * Replaces the chosen terms with their translations: the address may come from a page in another language.
	 *
	 * @param array<array-key, mixed> $query    Query string parameters.
	 * @param string                  $language Language of the page.
	 * @return array<array-key, mixed>
	 */
	private static function translate( array $query, string $language ): array {
		foreach ( array( 'type', 'district' ) as $field ) {
			$name  = self::name( $field );
			$value = $query[ $name ] ?? '';

			if ( is_string( $value ) && (string) (int) $value === $value ) {
				$query[ $name ] = (string) TranslatedTerms::find( (int) $value, $language );
			}
		}

		return $query;
	}

	/**
	 * Returns the name of the term chosen in the query string, also of one without properties.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $field    Field.
	 * @return array<int, string> Empty when there is no such term.
	 */
	private function chosen_term( string $taxonomy, string $field ): array {
		$value = $this->query[ self::name( $field ) ] ?? '';
		$term  = is_string( $value ) && (string) (int) $value === $value ? get_term( (int) $value, $taxonomy ) : null;

		// Without its name the filter would be ignored, and the whole catalog shown instead of an empty result.
		return $term instanceof WP_Term && self::is_filter( $term ) ? array( $term->term_id => $term->name ) : array();
	}

	/**
	 * Checks whether the index can filter by a term.
	 *
	 * @param WP_Term $term Term.
	 * @return bool
	 */
	private static function is_filter( WP_Term $term ): bool {
		// A location is a district when its parent is a city.
		return Location::TAXONOMY !== $term->taxonomy || 1 === count( get_ancestors( $term->term_id, $term->taxonomy, 'taxonomy' ) );
	}

	/**
	 * Returns the lowest prices to choose from.
	 *
	 * @return array<array-key, string>
	 */
	private static function lowest_prices(): array {
		return self::limits(
			__( 'Price from', 'mb-real-estate' ),
			/* translators: %s: lowest price or area. */
			__( 'From %s', 'mb-real-estate' ),
			self::PRICES,
			array( Figures::class, 'money' )
		);
	}

	/**
	 * Returns the smallest areas to choose from.
	 *
	 * @return array<array-key, string>
	 */
	private static function lowest_areas(): array {
		return self::limits(
			__( 'Area from', 'mb-real-estate' ),
			/* translators: %s: lowest price or area. */
			__( 'From %s', 'mb-real-estate' ),
			self::AREAS,
			array( self::class, 'square_meters' )
		);
	}

	/**
	 * Returns the largest areas to choose from.
	 *
	 * @return array<array-key, string>
	 */
	private static function highest_areas(): array {
		return self::limits(
			__( 'Area to', 'mb-real-estate' ),
			/* translators: %s: highest price or area. */
			__( 'Up to %s', 'mb-real-estate' ),
			self::AREAS,
			array( self::class, 'square_meters' )
		);
	}

	/**
	 * Writes an area with its unit.
	 *
	 * @param int $area Area.
	 * @return string
	 */
	private static function square_meters( int $area ): string {
		/* translators: %s: area in square meters. */
		return sprintf( __( '%s m²', 'mb-real-estate' ), $area );
	}

	/**
	 * Builds a list of limits.
	 *
	 * @param string                $any    Label of the empty value: the list has no other visible one.
	 * @param string                $format Label of a limit with %s.
	 * @param array<int, int>       $values Limits.
	 * @param callable(int): string $figure Writes a limit with its unit.
	 * @return array<array-key, string>
	 */
	private static function limits( string $any, string $format, array $values, callable $figure ): array {
		$options = array( '' => $any );

		foreach ( $values as $value ) {
			$options[ $value ] = sprintf( $format, $figure( $value ) );
		}

		return $options;
	}

	/**
	 * Returns the sort orders, the default one with an empty value.
	 *
	 * @return array<string, string>
	 */
	private function sorts(): array {
		$options = array();

		foreach ( SearchSort::cases() as $sort ) {
			$options[ $sort === $this->default_sort ? '' : $sort->value ] = $sort->label();
		}

		return $options;
	}
}

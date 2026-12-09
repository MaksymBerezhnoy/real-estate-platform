<?php
/**
 * Property grid filters.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Card\Figures;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Term;

/**
 * Filters of the grid: their options and the values chosen in the query string.
 */
final class GridFilters {

	/**
	 * Prefix of the query string parameters. The rest of the name is a field of SearchCriteria.
	 *
	 * Reserved are the keys of the post type and the taxonomies, such as mbre_agency: these are
	 * query vars and would change the main query.
	 */
	public const PREFIX = 'mbre_';

	private const PRICES = array( 60_000, 100_000, 150_000, 200_000, 300_000 );

	/**
	 * Labels by field and value. An empty value means "any", for the sort order the default one.
	 *
	 * @var array<string, array<array-key, string>>
	 */
	public readonly array $options;

	/**
	 * Chosen values by field, an empty string when there is none. The text is as typed: escape it.
	 *
	 * @var array<string, string>
	 */
	public readonly array $values;

	/**
	 * Constructor.
	 *
	 * @param array<array-key, mixed> $query        Untrusted, unslashed query string parameters.
	 * @param GridSort                $default_sort Sort order when none is chosen.
	 */
	public function __construct( private readonly array $query, private readonly GridSort $default_sort ) {
		$this->options = array(
			'type'      => array( '' => __( 'All types', 'mb-real-estate' ) ) + $this->terms( PropertyType::TAXONOMY ),
			'district'  => array( '' => __( 'All districts', 'mb-real-estate' ) ) + $this->terms( Location::TAXONOMY ),
			'price_max' => $this->prices(),
			'rooms'     => array(
				''  => __( 'All', 'mb-real-estate' ),
				'1' => '1',
				'2' => '2',
				'3' => '3',
				'4' => '4+',
			),
			'sort'      => $this->sorts(),
		);

		$text   = $query[ self::PREFIX . 'text' ] ?? '';
		$text   = is_string( $text ) ? mb_substr( wp_check_invalid_utf8( $text ), 0, SearchCriteria::MAX_TEXT_LENGTH, 'UTF-8' ) : '';
		$values = array( 'text' => '' === trim( $text ) ? '' : $text );

		// A value without an option is ignored: otherwise it would filter while the panel shows "any".
		foreach ( $this->options as $field => $options ) {
			$value            = $query[ self::PREFIX . $field ] ?? '';
			$values[ $field ] = is_string( $value ) && isset( $options[ $value ] ) ? $value : '';
		}

		$this->values = $values;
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
				'page'     => $this->query[ self::PREFIX . 'page' ] ?? 1,
				'per_page' => $per_page,
			) + $this->values
		);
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
	 * Builds a relative link.
	 *
	 * @param array<string, string> $values Values by field.
	 * @return string
	 */
	private function build_url( array $values ): string {
		$query = array();

		foreach ( array_filter( $values, static fn ( string $value ): bool => '' !== $value ) as $field => $value ) {
			$query[ self::PREFIX . $field ] = $value;
		}

		return '?' . http_build_query( $query );
	}

	/**
	 * Returns the names of the terms in use. A location is a district when its parent is a city, as in the search index.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, string>
	 */
	private function terms( string $taxonomy ): array {
		$terms = get_terms( array( 'taxonomy' => $taxonomy ) );
		$terms = is_array( $terms ) ? array_filter( $terms, static fn ( WP_Term $term ): bool => Location::TAXONOMY !== $taxonomy || 1 === count( get_ancestors( $term->term_id, $taxonomy, 'taxonomy' ) ) ) : array();

		return wp_list_pluck( $terms, 'name', 'term_id' );
	}

	/**
	 * Returns the price limits.
	 *
	 * @return array<array-key, string>
	 */
	private function prices(): array {
		$options = array( '' => __( 'Any price', 'mb-real-estate' ) );

		foreach ( self::PRICES as $price ) {
			/* translators: %s: price. */
			$options[ $price ] = sprintf( __( 'Up to %s', 'mb-real-estate' ), Figures::money( $price ) );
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

		foreach ( GridSort::cases() as $sort ) {
			$options[ $sort === $this->default_sort ? '' : $sort->value ] = match ( $sort ) {
				GridSort::Newest          => __( 'Newest first', 'mb-real-estate' ),
				GridSort::PriceAscending  => __( 'Cheapest first', 'mb-real-estate' ),
				GridSort::PriceDescending => __( 'Most expensive first', 'mb-real-estate' ),
				GridSort::AreaDescending  => __( 'Largest first', 'mb-real-estate' ),
			};
		}

		return $options;
	}
}

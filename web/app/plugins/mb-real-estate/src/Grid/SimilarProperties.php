<?php
/**
 * Similar properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Search\SearchSort;
use RuntimeException;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Finds properties of the same type in the same district for a close price.
 */
final class SimilarProperties {

	/**
	 * Price limits in percent of the current price, both included.
	 */
	private const PRICE_MIN = 70;

	private const PRICE_MAX = 130;

	/**
	 * Properties to choose from for one card: the more, the fewer covers repeat.
	 */
	private const CHOICE = 3;

	/**
	 * Constructor.
	 *
	 * @param PropertySearch $search Search.
	 * @param RowBuilder     $rows   Row builder: the current property is compared by the values the index stores.
	 */
	public function __construct(
		private readonly PropertySearch $search,
		private readonly RowBuilder $rows = new RowBuilder(),
	) {
	}

	/**
	 * Returns the newest similar properties with different covers and the link to all properties of the district.
	 *
	 * @param int $post_id Current post, 0 for none.
	 * @param int $count   Number of properties.
	 * @return array{ids: list<int>, url: string}|null Null when the current post has nothing to compare by.
	 */
	public function find( int $post_id, int $count ): ?array {
		// get_post( 0 ) would return the global post. A post without a row is not public.
		$post = $post_id > 0 ? get_post( $post_id ) : null;

		try {
			$row = $post instanceof WP_Post ? $this->rows->build( $post ) : null;
		} catch ( RuntimeException ) {
			// Polylang cannot read its languages: the page is worth more than this block.
			$row = null;
		}

		// 0 means "any" in the search.
		if ( null === $row || 0 === $row['type_id'] || 0 === $row['district_id'] || 0 === $row['price'] ) {
			return null;
		}

		$price  = (int) $row['price'];
		$result = $this->search->search(
			SearchCriteria::from_input(
				array(
					'type'      => $row['type_id'],
					'district'  => $row['district_id'],
					// Whole dollars inside the limits. The criteria ignore a number with a fraction.
					'price_min' => intdiv( $price * self::PRICE_MIN + 99, 100 ),
					'price_max' => intdiv( $price * self::PRICE_MAX, 100 ),
					'sort'      => SearchSort::Newest->value,
					// The current property may be among the newest.
					'per_page'  => $count * self::CHOICE + 1,
				)
			),
			(string) $row['lang']
		);

		$ids      = $this->choose( array_diff( $result->ids ?? array(), array( $post_id ) ), $count );
		$district = get_term( (int) $row['district_id'] );
		$url      = $district instanceof WP_Term ? CatalogTerms::url( $district ) : null;

		return null === $url ? null : array(
			'ids' => $ids,
			'url' => $url,
		);
	}

	/**
	 * Chooses the newest properties whose covers do not repeat, or at least do not stand side by side.
	 *
	 * @param int[] $post_ids Property IDs, the newest first.
	 * @param int   $count    Number of properties.
	 * @return list<int>
	 */
	private function choose( array $post_ids, int $count ): array {
		$covers = $this->covers( $post_ids );
		$chosen = array();

		for ( $places = min( $count, count( $covers ) ); $places > 0; --$places ) {
			// Without a new cover any but the last one, and without that the same one again.
			foreach ( array( $chosen, array_slice( $chosen, -1 ), array() ) as $unwanted ) {
				$fresh = array_diff( $covers, $unwanted );

				if ( array() !== $fresh ) {
					break;
				}
			}

			$post_id            = (int) array_key_first( $fresh );
			$chosen[ $post_id ] = $covers[ $post_id ];
			unset( $covers[ $post_id ] );
		}

		return array_keys( $chosen );
	}

	/**
	 * Returns the files of the covers: generated properties have attachments of their own that share the files.
	 *
	 * @param int[] $post_ids Property IDs.
	 * @return array<int, string> Files by property ID, an empty string when there is no cover.
	 */
	private function covers( array $post_ids ): array {
		_prime_post_caches( $post_ids, false );
		$cover_ids = array_map( 'get_post_thumbnail_id', array_combine( $post_ids, $post_ids ) );
		_prime_post_caches( array_filter( $cover_ids ), false );

		return array_map( static fn ( int|false $cover_id ): string => (string) get_post_meta( (int) $cover_id, '_wp_attached_file', true ), $cover_ids );
	}
}

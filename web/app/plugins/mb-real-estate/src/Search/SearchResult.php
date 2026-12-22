<?php
/**
 * Search result.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

defined( 'ABSPATH' ) || exit;

/**
 * One page of found properties. Skip those that are not published any more or have a password.
 */
final class SearchResult {

	/**
	 * Constructor.
	 *
	 * @param array<int, int> $ids         Property IDs of the page in their order.
	 * @param int             $total       Number of properties on all pages, the skipped ones included.
	 * @param int             $total_pages Number of pages.
	 * @param bool            $is_complete False when the index may lack some properties.
	 */
	public function __construct(
		public readonly array $ids,
		public readonly int $total,
		public readonly int $total_pages,
		public readonly bool $is_complete,
	) {
	}
}

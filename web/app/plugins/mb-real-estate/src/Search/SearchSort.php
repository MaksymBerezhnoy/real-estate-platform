<?php
/**
 * Search sort orders.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

/**
 * Sort orders of the property search. The property grid saves the same values in posts: do not rename.
 */
enum SearchSort: string {

	case Newest          = 'newest';
	case PriceAscending  = 'price-asc';
	case PriceDescending = 'price-desc';
	case AreaDescending  = 'area-desc';

	/**
	 * Returns the ORDER BY clause. The post ID keeps equal properties in one order on every page.
	 *
	 * @return string
	 */
	public function order_by(): string {
		return match ( $this ) {
			self::Newest          => 'published_at DESC, post_id DESC',
			self::PriceAscending  => 'price, post_id',
			self::PriceDescending => 'price DESC, post_id DESC',
			self::AreaDescending  => 'area DESC, post_id DESC',
		};
	}
}

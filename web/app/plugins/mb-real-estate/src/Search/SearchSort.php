<?php
/**
 * Search sort orders.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Sort orders of the property search. The property grid saves the same values in posts: do not rename.
 */
enum SearchSort: string {

	case Newest          = 'newest';
	case PriceAscending  = 'price-asc';
	case PriceDescending = 'price-desc';
	case AreaDescending  = 'area-desc';

	/**
	 * Returns the sort order for a value from outside, newest first for an unknown one.
	 *
	 * @param mixed $value Value, such as a block attribute.
	 * @return self
	 */
	public static function from_value( mixed $value ): self {
		return is_string( $value ) ? self::tryFrom( $value ) ?? self::Newest : self::Newest;
	}

	/**
	 * Returns the name for visitors and editors.
	 *
	 * @return string
	 */
	public function label(): string {
		return match ( $this ) {
			self::Newest          => __( 'Newest first', 'mb-real-estate' ),
			self::PriceAscending  => __( 'Cheapest first', 'mb-real-estate' ),
			self::PriceDescending => __( 'Most expensive first', 'mb-real-estate' ),
			self::AreaDescending  => __( 'Largest first', 'mb-real-estate' ),
		};
	}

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

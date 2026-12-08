<?php
/**
 * Property grid sort orders.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Meta\MetaKey;

/**
 * Sort orders of the property grid. The values are saved in block attributes: do not rename.
 */
enum GridSort: string {

	case Newest          = 'newest';
	case PriceAscending  = 'price-asc';
	case PriceDescending = 'price-desc';
	case AreaDescending  = 'area-desc';

	/**
	 * Returns the sort order for a block attribute, newest first for an unknown value.
	 *
	 * @param mixed $value Attribute value.
	 * @return self
	 */
	public static function from_attribute( mixed $value ): self {
		return is_string( $value ) ? self::tryFrom( $value ) ?? self::Newest : self::Newest;
	}

	/**
	 * Returns the meta key to sort by, null to sort by date.
	 *
	 * @return MetaKey|null
	 */
	public function meta_key(): ?MetaKey {
		return match ( $this ) {
			self::Newest         => null,
			self::AreaDescending => MetaKey::Area,
			default              => MetaKey::Price,
		};
	}
}

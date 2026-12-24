<?php
/**
 * Data of the property grid template.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

defined( 'ABSPATH' ) || exit;

/**
 * Everything that the template of the property grid prints.
 */
final class GridView {

	/**
	 * Constructor.
	 *
	 * @param array<int, string> $items         Rendered cards.
	 * @param GridPanel|null     $panel         Filter panel, null for a grid without it.
	 * @param string|null        $all_url       Link to all properties of the district, only for similar properties.
	 * @param int                $heading_level Heading level of the cards, only for similar properties.
	 * @param bool               $is_row        Whether the cards are one row on a phone.
	 */
	public function __construct(
		public readonly array $items,
		public readonly ?GridPanel $panel = null,
		public readonly ?string $all_url = null,
		public readonly int $heading_level = 3,
		public readonly bool $is_row = false,
	) {
	}
}

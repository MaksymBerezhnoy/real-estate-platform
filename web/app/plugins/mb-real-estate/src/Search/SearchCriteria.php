<?php
/**
 * Search criteria.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Meta\MetaKey;

defined( 'ABSPATH' ) || exit;

/**
 * What to search for, always valid. 0 and an empty string mean "any".
 */
final class SearchCriteria {

	public const PER_PAGE = 12;

	public const MAX_PER_PAGE = 100;

	/**
	 * Last page that can be asked for.
	 */
	public const MAX_PAGE = 100_000;

	/**
	 * This number of rooms means "so many or more", smaller ones are exact.
	 */
	public const MAX_ROOMS = 4;

	/**
	 * Longest search phrase in characters.
	 */
	public const MAX_TEXT_LENGTH = 200;

	/**
	 * Constructor.
	 *
	 * @param int                $type      Property type term ID.
	 * @param int                $district  District term ID.
	 * @param int                $agency    Agency term ID.
	 * @param int                $rooms     Number of rooms, see MAX_ROOMS.
	 * @param int                $price_min Lowest price in US dollars.
	 * @param int                $price_max Highest price in US dollars.
	 * @param float              $area_min  Smallest area in square meters.
	 * @param float              $area_max  Largest area in square meters.
	 * @param int                $floor_min Lowest floor.
	 * @param int                $floor_max Highest floor.
	 * @param string             $text      Words from the title or the address.
	 * @param SearchSort         $sort      Sort order.
	 * @param int                $page      Page number from 1.
	 * @param int                $per_page  Properties per page.
	 * @param SearchPolygon|null $polygon   Area of the map, null for any place.
	 */
	private function __construct(
		public readonly int $type,
		public readonly int $district,
		public readonly int $agency,
		public readonly int $rooms,
		public readonly int $price_min,
		public readonly int $price_max,
		public readonly float $area_min,
		public readonly float $area_max,
		public readonly int $floor_min,
		public readonly int $floor_max,
		public readonly string $text,
		public readonly SearchSort $sort,
		public readonly int $page,
		public readonly int $per_page,
		public readonly ?SearchPolygon $polygon,
	) {
	}

	/**
	 * Builds the criteria from untrusted, unslashed input: limits numbers and ignores nonsense.
	 *
	 * @param array<array-key, mixed> $input   Input. Unknown keys are ignored.
	 * @param SearchPolygon|null      $polygon Area of the map, null for any place.
	 * @return self
	 */
	public static function from_input( array $input, ?SearchPolygon $polygon = null ): self {
		$max_price = (int) MetaKey::Price->range()[1];
		$max_area  = (float) MetaKey::Area->range()[1];
		$max_floor = (int) MetaKey::Floor->range()[1];
		$text      = $input['text'] ?? '';

		return new self(
			type: self::integer( $input['type'] ?? null, PHP_INT_MAX ),
			district: self::integer( $input['district'] ?? null, PHP_INT_MAX ),
			agency: self::integer( $input['agency'] ?? null, PHP_INT_MAX ),
			rooms: self::integer( $input['rooms'] ?? null, self::MAX_ROOMS ),
			price_min: self::integer( $input['price_min'] ?? null, $max_price ),
			price_max: self::integer( $input['price_max'] ?? null, $max_price ),
			area_min: self::number( $input['area_min'] ?? null, $max_area ),
			area_max: self::number( $input['area_max'] ?? null, $max_area ),
			floor_min: self::integer( $input['floor_min'] ?? null, $max_floor ),
			floor_max: self::integer( $input['floor_max'] ?? null, $max_floor ),
			text: is_string( $text ) ? mb_substr( SearchText::normalize( $text ), 0, self::MAX_TEXT_LENGTH, 'UTF-8' ) : '',
			sort: SearchSort::from_value( $input['sort'] ?? null ),
			page: max( 1, self::integer( $input['page'] ?? null, self::MAX_PAGE ) ),
			per_page: self::integer( $input['per_page'] ?? null, self::MAX_PER_PAGE ) ?: self::PER_PAGE, // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- 0 means that there is no value.
			polygon: $polygon,
		);
	}

	/**
	 * Returns the number of properties before the page.
	 *
	 * @return int
	 */
	public function offset(): int {
		return ( $this->page - 1 ) * $this->per_page;
	}

	/**
	 * Reads a positive integer.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max       Upper limit.
	 * @return int 0 for anything else, also for a number that PHP cannot hold as an integer.
	 */
	private static function integer( mixed $value, int $max ): int {
		return max( 0, min( $max, (int) filter_var( $value, FILTER_VALIDATE_INT ) ) );
	}

	/**
	 * Reads a positive number.
	 *
	 * @param mixed $value Raw value.
	 * @param float $max       Upper limit.
	 * @return float 0 when there is no such number.
	 */
	private static function number( mixed $value, float $max ): float {
		return max( 0.0, min( $max, (float) filter_var( $value, FILTER_VALIDATE_FLOAT ) ) );
	}
}

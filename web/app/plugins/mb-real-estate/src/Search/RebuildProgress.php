<?php
/**
 * Progress of an index rebuild.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Tells how far an index rebuild has got.
 */
final class RebuildProgress {

	/**
	 * Constructor.
	 *
	 * @param string          $token         Identifies the rebuild; every step needs it.
	 * @param float           $started       Time of the start.
	 * @param int             $processed     Properties processed so far.
	 * @param int             $total         Published properties to process.
	 * @param bool            $is_background Whether the rebuild was started in the background.
	 * @param bool            $is_abandoned  Whether nobody has continued the rebuild for a while.
	 * @param bool            $is_done       Whether the new index is in place.
	 * @param array<int, int> $skipped       IDs of the properties that could not be indexed.
	 */
	public function __construct(
		public readonly string $token,
		public readonly float $started,
		public readonly int $processed,
		public readonly int $total,
		public readonly bool $is_background = false,
		public readonly bool $is_abandoned = false,
		public readonly bool $is_done = false,
		public readonly array $skipped = array(),
	) {
	}
}

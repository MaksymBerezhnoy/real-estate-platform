<?php
/**
 * Progress of an index rebuild.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

/**
 * Tells how far an index rebuild has got.
 */
final class RebuildProgress {

	/**
	 * Constructor.
	 *
	 * @param int  $processed Properties processed so far.
	 * @param int  $total     Published properties when the rebuild started.
	 * @param bool $is_done   Whether the new index is in place.
	 */
	public function __construct(
		public readonly int $processed,
		public readonly int $total,
		public readonly bool $is_done = false,
	) {
	}
}

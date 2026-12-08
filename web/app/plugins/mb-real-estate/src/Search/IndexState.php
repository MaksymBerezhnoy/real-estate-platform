<?php
/**
 * Search index completeness.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

/**
 * Remembers whether the index may lack properties or hold outdated ones.
 */
final class IndexState {

	/**
	 * Holds the problem, absent while the index is complete. Autoloaded: the search reads it.
	 */
	private const OPTION = 'mbre_index_incomplete';

	/**
	 * Problem of a table that was just created.
	 */
	public const NOT_FILLED = 'The table was created again and is not filled yet.';

	/**
	 * Checks whether the search can rely on the index.
	 *
	 * @return bool
	 */
	public function is_complete(): bool {
		return null === $this->problem();
	}

	/**
	 * Returns the reason why the index is not complete.
	 *
	 * @return string|null Null when it is complete.
	 */
	public function problem(): ?string {
		$problem = get_option( self::OPTION, null );

		if ( null === $problem ) {
			return null;
		}

		// Any other value means that somebody has changed the option: better safe than sorry.
		return is_array( $problem ) && is_string( $problem['reason'] ?? null ) ? $problem['reason'] : 'Unknown problem.';
	}

	/**
	 * Marks the index as not complete.
	 *
	 * @param string $reason Reason for the status command.
	 * @return void
	 */
	public function mark_incomplete( string $reason ): void {
		update_option(
			self::OPTION,
			array(
				'reason' => $reason,
				'since'  => microtime( true ),
			)
		);
	}

	/**
	 * Marks the index as complete after a rebuild, unless a problem appeared while it was running.
	 *
	 * @param float $rebuild_started Time when the rebuild started.
	 * @return void
	 */
	public function mark_complete( float $rebuild_started ): void {
		$problem = get_option( self::OPTION );
		$since   = is_array( $problem ) ? (float) ( $problem['since'] ?? 0 ) : 0.0;

		if ( $since <= $rebuild_started ) {
			delete_option( self::OPTION );
		}
	}
}

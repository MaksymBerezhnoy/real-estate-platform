<?php
/**
 * Search index completeness.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

/**
 * Remembers whether the table was ever filled, and whether it may lack properties or hold outdated ones.
 */
final class IndexState {

	/**
	 * Holds the problem, absent while the index is complete. Autoloaded: the search reads it.
	 */
	private const OPTION = 'mbre_index_incomplete';

	/**
	 * Whether a rebuild has filled the table: 1 or 0. Autoloaded: the search reads it.
	 *
	 * Apart from the problem: a failed write reports one without knowing what else is stored.
	 */
	private const FILLED_OPTION = 'mbre_index_filled';

	/**
	 * Problem of a table that was just created.
	 */
	public const NOT_FILLED = 'The table was created again and is not filled yet.';

	/**
	 * Beginning of the problem of a table that the background runs could not fill.
	 */
	public const GAVE_UP = 'The background filling gave up: ';

	/**
	 * Checks whether the table holds the whole catalog, possibly with outdated rows.
	 *
	 * @return bool
	 */
	public function is_filled(): bool {
		$filled = get_option( self::FILLED_OPTION, null );

		if ( null !== $filled ) {
			return 1 === (int) $filled;
		}

		// A site updated from a version without the flag: only the problem tells.
		$problem = (string) $this->problem();

		return self::NOT_FILLED !== $problem && ! str_starts_with( $problem, self::GAVE_UP );
	}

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
	 * Marks the table as new and empty: the search must not answer from it.
	 *
	 * @return void
	 */
	public function mark_not_filled(): void {
		$this->mark_incomplete( self::NOT_FILLED );
		$this->save_filled( false );
	}

	/**
	 * Marks the index as not complete. A filled table keeps answering.
	 *
	 * @param string $reason Reason for the status command.
	 * @return void
	 */
	public function mark_incomplete( string $reason ): void {
		// On a site without the flag the old reason is the only sign that the table is not filled.
		if ( null === get_option( self::FILLED_OPTION, null ) && ! $this->is_filled() ) {
			$this->save_filled( false );
		}

		update_option(
			self::OPTION,
			array(
				'reason' => $reason,
				'since'  => microtime( true ),
			)
		);
	}

	/**
	 * Marks the table as filled after a rebuild, and the index as complete unless a problem appeared meanwhile.
	 *
	 * @param float $rebuild_started Time when the rebuild started.
	 * @return void
	 */
	public function mark_complete( float $rebuild_started ): void {
		$this->save_filled( true );

		$problem = get_option( self::OPTION );
		$since   = is_array( $problem ) ? (float) ( $problem['since'] ?? 0 ) : 0.0;

		if ( $since <= $rebuild_started ) {
			delete_option( self::OPTION );
		}
	}

	/**
	 * Saves the flag. update_option() skips a value equal to the cached one, which another process may have replaced.
	 *
	 * @param bool $is_filled Whether the table is filled.
	 * @return void
	 */
	private function save_filled( bool $is_filled ): void {
		wp_cache_delete_multiple( array( 'alloptions', 'notoptions' ), 'options' );
		update_option( self::FILLED_OPTION, (int) $is_filled, true );
	}
}

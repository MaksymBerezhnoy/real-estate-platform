<?php
/**
 * Search index completeness.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers whether the table was ever filled, and whether it may lack properties or hold outdated ones.
 */
final class IndexState {

	/**
	 * Holds the problem, absent while the index is complete. Autoloaded: the search reads it.
	 */
	public const OPTION = 'mbre_index_incomplete';

	/**
	 * Whether a rebuild has filled the table: 1 or 0. Autoloaded: the search reads it.
	 *
	 * Apart from the problem: a failed write reports one without knowing what else is stored.
	 */
	public const FILLED_OPTION = 'mbre_index_filled';

	/**
	 * Holds the IDs of the properties that the last rebuild could not index. The index counts as complete without them.
	 */
	public const SKIPPED_OPTION = 'mbre_index_skipped';

	/**
	 * Problem of a table that was just created.
	 */
	public const NOT_FILLED = 'The table was created again and is not filled yet.';

	/**
	 * Beginning of the problem of a table that the background runs could not fill.
	 */
	public const GAVE_UP = 'The background filling gave up: ';

	/**
	 * Characters of a problem that are stored: the message of an exception may hold a whole query.
	 */
	private const MAX_LENGTH = 500;

	/**
	 * Checks whether the table holds the whole catalog, possibly with outdated rows.
	 *
	 * @return bool
	 */
	public function is_filled(): bool {
		$problem = (string) $this->problem();

		// Stronger than the flag, which may not have been saved.
		if ( self::NOT_FILLED === $problem ) {
			return false;
		}

		$filled = $this->filled_flag();

		// A site updated from a version without the flag: only the problem tells.
		return null === $filled ? ! str_starts_with( $problem, self::GAVE_UP ) : 1 === $filled;
	}

	/**
	 * Stores the flag on a site updated from a version without it, before the problem that it follows from changes.
	 *
	 * @return void
	 */
	public function save_missing_flag(): void {
		if ( null !== $this->filled_flag() ) {
			return;
		}

		// Another process may have stored it since this one has read the options.
		$this->forget_cached();

		if ( null === $this->filled_flag() ) {
			$this->save_filled( $this->is_filled() );
		}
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
			// The problem could not be saved, or somebody has deleted it.
			return 0 === $this->filled_flag() ? self::NOT_FILLED : null;
		}

		// Any other value means that somebody has changed the option: better safe than sorry.
		return is_array( $problem ) && is_string( $problem['reason'] ?? null ) ? $problem['reason'] : 'Unknown problem.';
	}

	/**
	 * Checks whether the background runs could not rebuild the index, also when another problem was reported later.
	 *
	 * @return bool
	 */
	public function has_given_up(): bool {
		$problem      = get_option( self::OPTION );
		$has_given_up = is_array( $problem ) ? $problem['has_given_up'] ?? null : null;

		// A version without the key has stored only the text.
		return is_bool( $has_given_up ) ? $has_given_up : str_starts_with( (string) $this->problem(), self::GAVE_UP );
	}

	/**
	 * Returns the time when the last problem was reported.
	 *
	 * @return int|null Null when there is none or its time is not known.
	 */
	public function problem_timestamp(): ?int {
		$problem = get_option( self::OPTION );

		return is_array( $problem ) && is_numeric( $problem['since'] ?? null ) ? (int) $problem['since'] : null;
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
		$this->forget_cached();
		$this->save_missing_flag();

		// The old problem contradicts the flag and is about to be lost.
		if ( 1 === $this->filled_flag() && ! $this->is_filled() ) {
			$this->save_filled( false );
		}

		$problem = array(
			// WordPress refuses to save invalid UTF-8: the problem would be lost.
			'reason'       => mb_substr( wp_check_invalid_utf8( $reason, true ), 0, self::MAX_LENGTH ),
			'since'        => microtime( true ),
			// A new table starts with new attempts. Any other problem changes nothing for the repair.
			'has_given_up' => self::NOT_FILLED !== $reason && ( str_starts_with( $reason, self::GAVE_UP ) || $this->has_given_up() ),
		);

		// A rebuild that ends right now may delete the old problem before it is replaced: then no row is updated.
		if ( ! update_option( self::OPTION, $problem ) ) {
			$this->forget_cached();
			update_option( self::OPTION, $problem );
		}
	}

	/**
	 * Marks the table as filled after a rebuild, and the index as complete unless a problem appeared meanwhile.
	 *
	 * @param float $rebuild_started Time when the rebuild started.
	 * @return bool Whether the search may answer now. False when the options cannot be saved.
	 */
	public function mark_complete( float $rebuild_started ): bool {
		global $wpdb;

		if ( ! $this->save_filled( true ) ) {
			return false;
		}

		// Not delete_option(): it would also delete a problem that another process reports after this one was read.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- See above. The cached copies are removed below.
		// Not get_var() either: an empty value looks like a missing row there.
		$row     = $wpdb->get_row( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
		$problem = maybe_unserialize( $row->option_value ?? '' );
		$since   = is_array( $problem ) ? (float) ( $problem['since'] ?? 0 ) : 0.0;

		$where = array(
			'option_name'  => self::OPTION,
			'option_value' => $row->option_value ?? '',
		);

		if ( null !== $row && $since <= $rebuild_started ) {
			$wpdb->delete( $wpdb->options, $where );
		} elseif ( is_array( $problem ) && ! empty( $problem['has_given_up'] ) ) {
			// The problem stays, but the rebuild has just succeeded.
			$wpdb->update( $wpdb->options, array( 'option_value' => maybe_serialize( array( 'has_given_up' => false ) + $problem ) ), $where );
		}
		// phpcs:enable WordPress.DB.DirectDatabaseQuery

		$this->forget_cached();

		return $this->is_filled();
	}

	/**
	 * Remembers the properties that a finished rebuild could not index, instead of those of the one before.
	 *
	 * Not a problem of the index: another rebuild would only fail with them again.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return bool False when they are not saved.
	 */
	public function save_skipped( array $post_ids ): bool {
		// An unchanged option also gives false.
		return update_option( self::SKIPPED_OPTION, $post_ids, false ) || $this->skipped() === $post_ids;
	}

	/**
	 * Returns the properties that the last rebuild could not index. Some may have got their rows since.
	 *
	 * @return array<int, int> Property IDs.
	 */
	public function skipped(): array {
		return array_map( 'intval', array_values( (array) get_option( self::SKIPPED_OPTION, array() ) ) );
	}

	/**
	 * Returns the stored flag.
	 *
	 * @return int|null Null on a site updated from a version without it.
	 */
	private function filled_flag(): ?int {
		$filled = get_option( self::FILLED_OPTION, null );

		return null === $filled ? null : (int) $filled;
	}

	/**
	 * Saves the flag. update_option() skips a value equal to the cached one, which another process may have replaced.
	 *
	 * @param bool $is_filled Whether the table is filled.
	 * @return bool Whether the flag has this value now.
	 */
	private function save_filled( bool $is_filled ): bool {
		$this->forget_cached();
		update_option( self::FILLED_OPTION, (int) $is_filled, true );

		return (int) $is_filled === $this->filled_flag();
	}

	/**
	 * Makes the next read see the options as other processes left them.
	 *
	 * The problem is autoloaded, but a request with an old list may have cached it under its own key.
	 *
	 * @return void
	 */
	private function forget_cached(): void {
		wp_cache_delete_multiple( array( 'alloptions', 'notoptions', self::OPTION ), 'options' );
	}
}

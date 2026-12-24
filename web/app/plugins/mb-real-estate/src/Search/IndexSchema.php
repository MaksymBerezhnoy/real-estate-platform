<?php
/**
 * Search index schema version.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Recreates the index table when it is missing or the schema version in the code changes.
 */
final class IndexSchema implements Service {

	/**
	 * Schema version. Increase it with every change to IndexTable::create() or to the row rules.
	 */
	public const VERSION = 4;

	public const VERSION_OPTION = 'mbre_index_schema_version';

	/**
	 * Time of the last check that the table exists: a database restore may lose it.
	 */
	public const CHECKED_OPTION = 'mbre_index_checked_at';

	public const ERROR_TRANSIENT = 'mbre_index_error';

	private const CHECK_INTERVAL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param IndexTable $table Index table.
	 * @param IndexState $state Index completeness.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly IndexState $state,
	) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pre_get_table_charset', array( $this, 'set_table_charset' ), 10, 2 );
		add_action( 'init', array( $this, 'maybe_upgrade' ), 20 );
	}

	/**
	 * Names the charset of the index tables: next to the ASCII lang column WordPress would take
	 * them for ASCII and reject every query with Cyrillic text.
	 *
	 * @param mixed  $charset Charset found by another filter, null if none.
	 * @param string $table   Table name.
	 * @return mixed
	 */
	public function set_table_charset( mixed $charset, string $table ): mixed {
		global $wpdb;

		return str_starts_with( $table, $this->table->name() ) ? $wpdb->charset : $charset;
	}

	/**
	 * Keeps the table up to date on every request without a query in the usual case.
	 *
	 * @return void
	 */
	public function maybe_upgrade(): void {
		if ( wp_installing() ) {
			return;
		}

		$was_checked = time() - (int) get_option( self::CHECKED_OPTION ) < self::CHECK_INTERVAL;

		if ( $this->has_current_version() ) {
			$this->state->save_missing_flag();

			if ( $was_checked ) {
				return;
			}
		}

		if ( null !== $this->error() || ! $this->ensure() ) {
			return;
		}

		if ( $this->state->is_complete() ) {
			/**
			 * Fires on the regular check when the index is complete.
			 */
			do_action( 'mbre_index_is_complete' );
			return;
		}

		// A repair may be an hour away. A property that is not public any more must not wait for it in the search.
		$this->table->delete_all_unpublished( $this->table->name() );

		/**
		 * Fires on the regular check when the table is in place, but not filled or with outdated rows.
		 */
		do_action( 'mbre_index_needs_rebuild' );
	}

	/**
	 * Creates the table again, empty, when it is missing or has another version.
	 *
	 * @param int $timeout Seconds to wait for a process that is changing the tables.
	 * @return bool Whether the table is in place.
	 */
	public function ensure( int $timeout = 0 ): bool {
		$is_in_place = $this->is_in_place();

		if ( true === $is_in_place ) {
			update_option( self::CHECKED_OPTION, time() );
			return true;
		}

		if ( null === $is_in_place || ! $this->table->lock( $timeout ) ) {
			return false;
		}

		try {
			// Another process may have created the table before the lock was taken.
			$is_in_place = $this->is_in_place();

			return false === $is_in_place ? $this->recreate() : true === $is_in_place;
		} finally {
			$this->table->unlock();
		}
	}

	/**
	 * Returns the database error of the last attempt to create the table.
	 *
	 * @return string|null Null when there was none in the last minutes.
	 */
	public function error(): ?string {
		$error = get_transient( self::ERROR_TRANSIENT );

		return is_string( $error ) ? $error : null;
	}

	/**
	 * Replaces the tables with an empty one of the current version.
	 *
	 * @return bool Whether the table was created.
	 */
	private function recreate(): bool {
		global $wpdb;

		$this->state->mark_not_filled();

		// The search would show the empty table as the whole catalog.
		if ( $this->state->is_filled() ) {
			set_transient( self::ERROR_TRANSIENT, 'The state of the index cannot be saved.', self::CHECK_INTERVAL );
			return false;
		}

		$this->table->drop( $this->table->name() );

		// A running rebuild has another schema or has already passed a part of the properties.
		$this->table->drop( $this->table->build_name() );
		delete_option( IndexRebuilder::RUN_OPTION );

		if ( ! $this->table->create( $this->table->name() ) ) {
			// Until it expires, requests do not try again.
			set_transient( self::ERROR_TRANSIENT, 'The table cannot be created: ' . $wpdb->last_error, self::CHECK_INTERVAL );
			return false;
		}

		delete_transient( self::ERROR_TRANSIENT );
		update_option( self::VERSION_OPTION, self::VERSION );
		update_option( self::CHECKED_OPTION, time() );

		/**
		 * Fires after the index table was created again, empty.
		 */
		do_action( 'mbre_index_recreated' );

		return true;
	}

	/**
	 * Checks whether the table exists and has the version of the code.
	 *
	 * @phpstan-impure Another process may create the table between two calls.
	 *
	 * @return bool|null Null when the database does not answer: a good table must not be replaced then.
	 */
	private function is_in_place(): ?bool {
		return ! $this->has_current_version() ? false : $this->table->exists( $this->table->name() );
	}

	/**
	 * Checks whether the stored version is the version of the code.
	 *
	 * @return bool
	 */
	private function has_current_version(): bool {
		return self::VERSION === (int) get_option( self::VERSION_OPTION );
	}
}

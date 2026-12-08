<?php
/**
 * Search index schema version.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Contracts\Service;

/**
 * Recreates the index table when the schema version in the code changes.
 */
final class IndexSchema implements Service {

	/**
	 * Schema version. Increase it with every change to IndexTable::create().
	 */
	public const VERSION = 1;

	public const VERSION_OPTION = 'mbre_index_schema_version';

	/**
	 * Constructor.
	 *
	 * @param IndexTable $table Index table.
	 */
	public function __construct( private readonly IndexTable $table ) {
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
	 * Drops and creates the table when its version differs from the code.
	 *
	 * @return void
	 */
	public function maybe_upgrade(): void {
		if ( $this->is_current() || wp_installing() || ! $this->table->lock( 0 ) ) {
			return;
		}

		try {
			// Another request may have finished the upgrade before the lock was taken.
			if ( ! $this->is_current() ) {
				$this->recreate();
			}
		} finally {
			$this->table->unlock();
		}
	}

	/**
	 * Replaces the table with an empty one of the current version.
	 *
	 * @return void
	 */
	private function recreate(): void {
		$this->table->drop( $this->table->name() );
		$this->table->drop( $this->table->build_name() );

		if ( $this->table->create( $this->table->name() ) ) {
			update_option( self::VERSION_OPTION, self::VERSION );

			/**
			 * Fires after the index table has been created again, empty.
			 */
			do_action( 'mbre_index_recreated' );
		}
	}

	/**
	 * Checks whether the table has the version of the code.
	 *
	 * @phpstan-impure The option changes between two calls.
	 *
	 * @return bool
	 */
	private function is_current(): bool {
		return self::VERSION === (int) get_option( self::VERSION_OPTION );
	}
}

<?php
/**
 * Search index after a change of the locations.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Meta\TermMetaKey;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyTerms;
use RuntimeException;
use Throwable;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Finds the properties whose district is another one, or has other names, after a change of the locations.
 */
final class LocationSync implements Service {

	/**
	 * Changed locations by site ID, with the term IDs as keys.
	 *
	 * @var array<int, array<int, true>>
	 */
	private array $changed = array();

	/**
	 * Constructor.
	 *
	 * @param IndexTable     $table     Index table.
	 * @param IndexState     $state     Index completeness.
	 * @param IndexSync      $sync      Synchronization that writes the rows.
	 * @param IndexRebuilder $rebuilder Index rebuild service.
	 * @param positive-int   $limit     Properties that are written at once. More are left to the repair.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly IndexState $state,
		private readonly IndexSync $sync,
		private readonly IndexRebuilder $rebuilder,
		private readonly int $limit = 5000,
	) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Polylang changes the parent of a translation past the other hooks.
		add_action( 'clean_term_cache', array( $this, 'mark' ), 10, 3 );

		// The other names of a district may change without the term.
		foreach ( array( 'added', 'updated', 'deleted' ) as $change ) {
			add_action( "{$change}_term_meta", array( $this, 'mark_renamed' ), 10, 3 );
		}

		// Before the synchronization, which writes the rows.
		add_action( 'shutdown', array( $this, 'flush' ), PHP_INT_MAX - 1 );
	}

	/**
	 * Remembers the changed locations.
	 *
	 * @param array<int, int|string> $term_ids      Term IDs.
	 * @param string                 $taxonomy      Taxonomy name.
	 * @param bool                   $is_tree_clean False after an update of the counts, with every save of a property.
	 * @return void
	 */
	public function mark( array $term_ids, string $taxonomy, bool $is_tree_clean ): void {
		if ( Location::TAXONOMY !== $taxonomy || ! $is_tree_clean ) {
			return;
		}

		foreach ( $term_ids as $term_id ) {
			$this->changed[ get_current_blog_id() ][ (int) $term_id ] = true;
		}
	}

	/**
	 * Remembers a location whose other names have changed.
	 *
	 * @param int|array<int, string> $meta_id  Meta ID, or a list of them. Unused.
	 * @param int                    $term_id  Term ID.
	 * @param string                 $meta_key Meta key.
	 * @return void
	 */
	public function mark_renamed( int|array $meta_id, int $term_id, string $meta_key ): void {
		if ( TermMetaKey::OtherNames->value === $meta_key ) {
			$this->changed[ get_current_blog_id() ][ $term_id ] = true;
		}
	}

	/**
	 * Marks the properties whose rows have an old district or its old names.
	 *
	 * @return void
	 */
	public function flush(): void {
		$changed       = $this->changed;
		$this->changed = array();

		foreach ( $changed as $site_id => $term_ids ) {
			if ( ! is_multisite() || get_current_blog_id() === $site_id ) {
				$this->flush_site( array_keys( $term_ids ) );
				continue;
			}

			switch_to_blog( $site_id );

			try {
				$this->flush_site( array_keys( $term_ids ) );
			} finally {
				restore_current_blog();
			}
		}
	}

	/**
	 * Marks the properties of the current site. No error may stop the synchronization that runs next.
	 *
	 * @param array<int, int> $term_ids Changed locations.
	 * @return void
	 */
	private function flush_site( array $term_ids ): void {
		try {
			// Its new table may get rows with the old districts, also after this check. Asked before the search: a table that is
			// swapped in between is searched.
			if ( $this->rebuilder->is_running() ) {
				$this->state->mark_incomplete( 'The locations have changed during a rebuild.' );
			}

			$post_ids = $this->find_outdated( $term_ids );

			if ( count( $post_ids ) > $this->limit ) {
				$this->state->mark_incomplete( "A change of the locations concerns more than $this->limit properties." );
				return;
			}

			array_walk( $post_ids, fn ( int $post_id ) => $this->sync->mark( $post_id ) );
		} catch ( Throwable $error ) {
			$this->report( 'locations not checked', $error );

			try {
				$this->state->mark_incomplete( 'The properties of the changed locations could not be checked. Cause: ' . $error->getMessage() );
			} catch ( Throwable $second ) {
				$this->report( 'not marked as incomplete', $second );
			}
		}
	}

	/**
	 * Writes an error to the PHP error log.
	 *
	 * @param string    $message What has failed.
	 * @param Throwable $error   Error.
	 * @return void
	 */
	private function report( string $message, Throwable $error ): void {
		$site = is_multisite() ? 'site ' . get_current_blog_id() . ', ' : '';

		error_log( sprintf( 'MB Real Estate index, %s%s: %s: %s in %s:%d', $site, $message, $error::class, $error->getMessage(), $error->getFile(), $error->getLine() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The only trace of a mistake in code.
	}

	/**
	 * Finds the properties of the changed locations and of those below them whose rows have another district or its old names.
	 *
	 * @param array<int, int> $term_ids Changed locations.
	 * @return array<int, int> Property IDs, not all of them when there are more than the limit.
	 */
	private function find_outdated( array $term_ids ): array {
		global $wpdb;

		$post_ids = array();

		foreach ( $this->districts( $term_ids ) as $district_id => $location_ids ) {
			$placeholders = implode( ', ', array_fill( 0, count( $location_ids ), '%d' ) );
			$district     = 0 === $district_id ? null : get_term( $district_id, Location::TAXONOMY );
			$names        = $district instanceof WP_Term ? SearchText::for_district( $district->name, TermMetaKey::OtherNames->of( $district_id ) ) : '';
			$sql          = "SELECT DISTINCT i.post_id FROM %i i
				JOIN {$wpdb->term_relationships} r ON r.object_id = i.post_id
				JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id
				WHERE t.taxonomy = %s AND t.term_id IN ($placeholders) AND ( i.district_id <> %d OR i.search_text NOT LIKE %s ) LIMIT %d";

			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built above from the names of tables and placeholders.
			$found    = $this->read_ids( $wpdb->prepare( $sql, $this->table->name(), Location::TAXONOMY, ...$location_ids, ...array( $district_id, '%' . $wpdb->esc_like( $names ), $this->limit + 1 ) ) );
			$post_ids = array_unique( array( ...$post_ids, ...$found ) );

			if ( count( $post_ids ) > $this->limit ) {
				break;
			}
		}

		return $post_ids;
	}

	/**
	 * Groups the changed locations and those below them by their present district.
	 *
	 * @param array<int, int> $term_ids Changed locations.
	 * @return array<int, list<int>> Location IDs by district ID, 0 for the cities.
	 */
	private function districts( array $term_ids ): array {
		global $wpdb;

		// Not get_terms(): Polylang would leave out the other languages.
		$location_ids = $this->read_ids( $wpdb->prepare( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", Location::TAXONOMY ) );
		$districts    = array();

		// Read one by one later, a parent that cannot be read would look like none. An import may suspend the cache.
		$is_suspended = wp_suspend_cache_addition();
		wp_suspend_cache_addition( false );

		try {
			_prime_term_caches( $location_ids, false );
			$this->check_read();
			update_termmeta_cache( $location_ids );
			$this->check_read();

			foreach ( $location_ids as $location_id ) {
				$location = get_term( $location_id, Location::TAXONOMY );
				$path     = array( $location_id, ...get_ancestors( $location_id, Location::TAXONOMY, 'taxonomy' ) );

				if ( $location instanceof WP_Term && array() !== array_intersect( $path, $term_ids ) ) {
					$districts[ PropertyTerms::district_id( $location ) ][] = $location_id;
				}
			}
		} finally {
			wp_suspend_cache_addition( $is_suspended );
		}

		return $districts;
	}

	/**
	 * Reads IDs from the database.
	 *
	 * @param string $sql Prepared query with one column.
	 * @return list<int>
	 */
	private function read_ids( string $sql ): array {
		global $wpdb;

		$wpdb->flush();
		$ids = $wpdb->get_col( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery -- Prepared by the callers. The rows are fresh.
		$this->check_read();

		return array_map( 'intval', $ids );
	}

	/**
	 * Fails when the last query did. WordPress has already logged its error.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the last query has failed.
	 */
	private function check_read(): void {
		global $wpdb;

		if ( '' !== $wpdb->last_error ) {
			throw new RuntimeException( 'The locations or their properties cannot be read.' );
		}
	}
}

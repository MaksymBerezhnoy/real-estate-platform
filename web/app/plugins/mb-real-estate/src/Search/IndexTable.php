<?php
/**
 * Search index table.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A custom table has no WordPress API, and it is itself a cache.

/**
 * Creates, fills and reads the table with one row per published property without a password.
 */
final class IndexTable {

	/**
	 * Returns the name of the table that the search reads.
	 *
	 * @return string
	 */
	public function name(): string {
		global $wpdb;

		return $wpdb->prefix . 'mbre_property_index';
	}

	/**
	 * Returns the name of the table that a running rebuild fills.
	 *
	 * @return string
	 */
	public function build_name(): string {
		return $this->name() . '_build';
	}

	/**
	 * Replaces the live table with the rebuilt one in a single atomic statement.
	 *
	 * @return bool Whether the rebuilt table is the live one now.
	 */
	public function swap(): bool {
		global $wpdb;

		$old = $this->name() . '_old';

		if ( false === $this->exists( $this->name() ) ) {
			return false !== $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $this->build_name(), $this->name() ) );
		}

		$this->drop( $old );
		$swapped = $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i, %i TO %i', $this->name(), $old, $this->build_name(), $this->name() ) );
		$this->drop( $old );

		return false !== $swapped;
	}

	/**
	 * Checks whether a table exists.
	 *
	 * @phpstan-impure
	 *
	 * @param string $name Table name.
	 * @return bool|null Null when the database does not answer: the table may be in place.
	 */
	public function exists( string $name ): ?bool {
		global $wpdb;

		$found = $wpdb->query( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) );

		return false === $found ? null : $found > 0;
	}

	/**
	 * Creates a table with the index schema.
	 *
	 * @param string $name Table name.
	 * @return bool Whether the table was created.
	 */
	public function create( string $name ): bool {
		global $wpdb;

		$sql = 'CREATE TABLE %i (
			post_id       BIGINT UNSIGNED NOT NULL,
			lang          CHAR(2) CHARACTER SET ascii NOT NULL DEFAULT \'uk\',
			type_id       INT UNSIGNED NOT NULL DEFAULT 0,
			district_id   INT UNSIGNED NOT NULL DEFAULT 0,
			agency_id     INT UNSIGNED NOT NULL DEFAULT 0,
			price         INT UNSIGNED NOT NULL DEFAULT 0,
			area          DECIMAL(8,2) UNSIGNED NOT NULL DEFAULT 0,
			rooms         TINYINT UNSIGNED NOT NULL DEFAULT 0,
			floor         TINYINT UNSIGNED NOT NULL DEFAULT 0,
			floors_total  TINYINT UNSIGNED NOT NULL DEFAULT 0,
			is_sold       TINYINT(1) NOT NULL DEFAULT 0,
			published_at  DATETIME NOT NULL,
			lat           DECIMAL(9,6) NOT NULL DEFAULT 0,
			lng           DECIMAL(9,6) NOT NULL DEFAULT 0,
			location      ' . self::point_type( $wpdb->db_server_info(), (string) $wpdb->db_version() ) . ',
			search_text   VARCHAR(255) NOT NULL DEFAULT \'\',
			PRIMARY KEY (post_id),
			KEY newest (lang, is_sold, published_at, post_id),
			KEY by_price (lang, is_sold, price, post_id),
			KEY by_area (lang, is_sold, area, post_id),
			KEY district_newest (lang, is_sold, district_id, published_at),
			KEY type_rooms_price (lang, is_sold, type_id, rooms, price),
			KEY agency_newest (lang, is_sold, agency_id, published_at),
			KEY map (lang, is_sold, lat, lng, price),
			SPATIAL KEY location (location),
			FULLTEXT KEY search_text (search_text)
		) ENGINE=InnoDB ' . $wpdb->get_charset_collate();

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The variable parts are the point type and the charset clause of WordPress.
		return false !== $wpdb->query( $wpdb->prepare( $sql, $name ) );
	}

	/**
	 * Returns the type of the location column for a database server.
	 *
	 * MySQL 8 uses a spatial index only on a column with an SRID, and MariaDB does not know the attribute.
	 *
	 * @param string $server_info Server description, as wpdb::db_server_info() returns it.
	 * @param string $version     Server version, as wpdb::db_version() returns it.
	 * @return string
	 */
	public static function point_type( string $server_info, string $version ): string {
		$has_srid = ! str_contains( $server_info, 'MariaDB' ) && version_compare( $version, '8.0', '>=' );

		return 'POINT NOT NULL' . ( $has_srid ? ' SRID 0' : '' );
	}

	/**
	 * Drops a table if it exists.
	 *
	 * @param string $name Table name.
	 * @return void
	 */
	public function drop( string $name ): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $name ) );
	}

	/**
	 * Writes rows with one statement. Each gets its point from the same longitude and latitude as lng and lat.
	 *
	 * @param string                                      $name          Table name.
	 * @param array<int, array<string, int|float|string>> $rows          Rows with the same columns.
	 * @param bool                                        $keep_existing Whether a row that is already there wins.
	 * @return bool Whether the statement succeeded.
	 */
	public function write( string $name, array $rows, bool $keep_existing = false ): bool {
		global $wpdb;

		if ( array() === $rows ) {
			return true;
		}

		$columns = array( ...array_keys( reset( $rows ) ), 'location' );
		$tuples  = array();
		$values  = array();

		foreach ( $rows as $row ) {
			$formats  = array_map( static fn ( int|float|string $value ): string => is_int( $value ) ? '%d' : ( is_float( $value ) ? '%F' : '%s' ), $row );
			$tuples[] = '(' . implode( ', ', $formats ) . ', POINT(%F, %F))';
			array_push( $values, ...array_values( $row ) );
			array_push( $values, (float) ( $row['lng'] ?? 0 ), (float) ( $row['lat'] ?? 0 ) );
		}

		$sql = ( $keep_existing ? 'INSERT' : 'REPLACE' ) . ' INTO %i (' . implode( ', ', $columns ) . ') VALUES ' . implode( ', ', $tuples );

		// Unlike INSERT IGNORE, this skips existing rows without hiding other errors.
		if ( $keep_existing ) {
			$sql .= ' ON DUPLICATE KEY UPDATE post_id = post_id';
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built above from column names and placeholders.
		return false !== $wpdb->query( $wpdb->prepare( $sql, $name, ...$values ) );
	}

	/**
	 * Deletes the rows of the given properties.
	 *
	 * @phpstan-impure
	 *
	 * @param string          $name     Table name.
	 * @param array<int, int> $post_ids Property IDs.
	 * @return bool Whether the statement succeeded.
	 */
	public function delete( string $name, array $post_ids ): bool {
		global $wpdb;

		if ( array() === $post_ids ) {
			return true;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- A list of %d placeholders.
		return false !== $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE post_id IN ($placeholders)", $name, ...$post_ids ) );
	}

	/**
	 * Deletes those of the given rows whose property is not published any more or has a password.
	 *
	 * One statement, so that a property published again meanwhile cannot lose its new row.
	 *
	 * @phpstan-impure
	 *
	 * @param string          $name     Table name.
	 * @param array<int, int> $post_ids Property IDs.
	 * @return bool Whether the statement succeeded.
	 */
	public function delete_unpublished( string $name, array $post_ids ): bool {
		global $wpdb;

		if ( array() === $post_ids ) {
			return true;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) );
		$is_public    = Property::public_sql( 'p' );
		$sql          = "DELETE i FROM %i i LEFT JOIN {$wpdb->posts} p ON p.ID = i.post_id AND $is_public WHERE i.post_id IN ($placeholders) AND p.ID IS NULL";

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built above from the posts table name, a prepared condition and placeholders.
		return false !== $wpdb->query( $wpdb->prepare( $sql, $name, ...$post_ids ) );
	}

	/**
	 * Deletes every row whose property is not published any more or has a password.
	 *
	 * They are found first without a lock: a DELETE over the whole table would hold up every save.
	 *
	 * @param string $name Table name.
	 * @return bool Whether both statements succeeded.
	 */
	public function delete_all_unpublished( string $name ): bool {
		global $wpdb;

		$is_public = Property::public_sql( 'p' );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The posts table name and a prepared condition.
		$found = $wpdb->query( $wpdb->prepare( "SELECT i.post_id FROM %i i LEFT JOIN {$wpdb->posts} p ON p.ID = i.post_id AND $is_public WHERE p.ID IS NULL", $name ) );

		return false !== $found && $this->delete_unpublished( $name, array_map( 'intval', wp_list_pluck( $wpdb->last_result, 'post_id' ) ) );
	}

	/**
	 * Finds those of the given properties that belong in the live table, but have no row there.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return array<int, int> All of them when the database does not answer.
	 */
	public function missing( array $post_ids ): array {
		global $wpdb;

		if ( array() === $post_ids ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $post_ids ), '%d' ) );
		$sql          = "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN %i i ON i.post_id = p.ID WHERE p.ID IN ($placeholders) AND i.post_id IS NULL AND " . Property::public_sql( 'p' );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built above from the posts table name, a prepared condition and placeholders.
		$found = $wpdb->query( $wpdb->prepare( $sql, $this->name(), ...$post_ids ) );

		return false === $found ? $post_ids : array_map( 'intval', wp_list_pluck( $wpdb->last_result, 'ID' ) );
	}

	/**
	 * Returns the number of properties that belong in the index: published, without a password.
	 *
	 * It reads every published property: for WP-CLI, the start of a rebuild and the administrator, not for a page of the site.
	 *
	 * @return int|null Null when they cannot be counted.
	 */
	public function expected_count(): ?int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The condition is prepared.
		$count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE " . Property::public_sql( $wpdb->posts ) );

		return null === $count ? null : (int) $count;
	}

	/**
	 * Returns the number of rows that the search sees.
	 *
	 * @return int|null Null when they cannot be counted.
	 */
	public function count(): ?int {
		global $wpdb;

		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $this->name() ) );

		return null === $count ? null : (int) $count;
	}

	/**
	 * Checks that the live table exists and has no rows. A table that cannot be read is not empty.
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		global $wpdb;

		return $this->exists( $this->name() ) && '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT EXISTS( SELECT 1 FROM %i )', $this->name() ) );
	}

	/**
	 * Takes the lock that guards table replacement and forgets options cached before it.
	 *
	 * @param int $timeout Seconds to wait for another process.
	 * @return bool Whether the lock was taken.
	 */
	public function lock( int $timeout ): bool {
		global $wpdb;

		$locked = '1' === $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $this->lock_name(), $timeout ) );

		if ( $locked ) {
			wp_cache_delete_multiple( array( 'alloptions', 'notoptions' ), 'options' );
		}

		return $locked;
	}

	/**
	 * Releases the lock.
	 *
	 * @return void
	 */
	public function unlock(): void {
		global $wpdb;

		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $this->lock_name() ) );
	}

	/**
	 * Returns the lock name. Locks are shared by all databases of a server.
	 *
	 * @return string
	 */
	private function lock_name(): string {
		return 'mbre_index_' . md5( DB_NAME . '.' . $this->name() );
	}
}

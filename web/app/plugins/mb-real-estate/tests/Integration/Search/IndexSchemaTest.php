<?php
/**
 * Tests for the index schema.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexTable;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Index schema tests.
 */
final class IndexSchemaTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * Index table.
	 *
	 * @var IndexTable
	 */
	private IndexTable $table;

	/**
	 * Schema under test.
	 *
	 * @var IndexSchema
	 */
	private IndexSchema $schema;

	/**
	 * Builds the schema.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->use_real_tables();

		$this->table  = new IndexTable();
		$this->schema = new IndexSchema( $this->table );
	}

	/**
	 * Leaves an empty table of the current version for the other tests.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		delete_option( IndexSchema::VERSION_OPTION );
		$this->schema->maybe_upgrade();
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * The plugin creates the table with the approved columns and keys on load.
	 *
	 * @return void
	 */
	public function test_table_exists_after_boot(): void {
		global $wpdb;

		$this->assertSame( $wpdb->prefix . 'mbre_property_index', $this->table->name() );
		$this->assertSame( IndexSchema::VERSION, (int) get_option( IndexSchema::VERSION_OPTION ) );
		$this->assertSame(
			array( 'post_id', 'lang', 'type_id', 'district_id', 'agency_id', 'price', 'area', 'rooms', 'floor', 'floors_total', 'is_sold', 'published_at', 'lat', 'lng', 'search_text' ),
			$wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $this->table->name() ) )
		);
		$this->assertSame(
			array( 'PRIMARY', 'newest', 'by_price', 'by_area', 'district_newest', 'type_rooms_price', 'agency_newest', 'search_text' ),
			array_values( array_unique( $wpdb->get_col( $wpdb->prepare( 'SHOW INDEX FROM %i', $this->table->name() ), 2 ) ) )
		);
	}

	/**
	 * A table of another version is dropped and created again.
	 *
	 * @return void
	 */
	public function test_version_change_recreates_the_table(): void {
		$this->table->write( $this->table->name(), array( self::row( 1 ) ) );
		update_option( IndexSchema::VERSION_OPTION, IndexSchema::VERSION + 1 );

		$this->schema->maybe_upgrade();

		$this->assertSame( 0, $this->table->count() );
		$this->assertSame( IndexSchema::VERSION, (int) get_option( IndexSchema::VERSION_OPTION ) );
	}

	/**
	 * A table of the current version keeps its rows.
	 *
	 * @return void
	 */
	public function test_current_version_is_left_alone(): void {
		$this->table->write( $this->table->name(), array( self::row( 1 ) ) );

		$this->schema->maybe_upgrade();

		$this->assertSame( 1, $this->table->count() );
	}

	/**
	 * Writing replaces a row, or keeps it when asked to; deleting removes the given rows only.
	 *
	 * @return void
	 */
	public function test_rows_are_replaced_kept_and_deleted(): void {
		global $wpdb;

		$name = $this->table->name();

		$this->table->write( $name, array( self::row( 1, 'стара' ), self::row( 2 ) ) );
		$this->table->write( $name, array( self::row( 1, "сім\u{02BC}ї" ) ) );
		$this->table->write( $name, array( self::row( 1, 'пізня' ) ), true );
		$this->table->delete( $name, array( 2 ) );

		// A Cyrillic condition: WordPress rejects it for a table it takes for ASCII.
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT post_id FROM %i WHERE search_text = %s', $name, "сім\u{02BC}ї" ) ) );
		$this->assertSame( 1, $this->table->count() );
	}

	/**
	 * Builds an index row.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $text    Searchable text.
	 * @return array<string, int|float|string>
	 */
	private static function row( int $post_id, string $text = '' ): array {
		return array(
			'post_id'      => $post_id,
			'published_at' => '2026-12-01 10:00:00',
			'search_text'  => $text,
		);
	}
}

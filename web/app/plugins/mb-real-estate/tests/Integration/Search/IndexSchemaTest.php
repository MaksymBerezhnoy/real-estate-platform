<?php
/**
 * Tests for the index schema.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Search;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexState;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\SearchText;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The tests look at the table itself.

/**
 * Index schema tests.
 */
final class IndexSchemaTest extends WP_UnitTestCase {

	use BreaksQueries;
	use RealTables;

	/**
	 * Index table.
	 *
	 * @var IndexTable
	 */
	private IndexTable $table;

	/**
	 * Index completeness.
	 *
	 * @var IndexState
	 */
	private IndexState $state;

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
		$this->state  = new IndexState();
		$this->schema = new IndexSchema( $this->table, $this->state );
	}

	/**
	 * Leaves an empty table of the current version for the other tests.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		delete_option( IndexSchema::VERSION_OPTION );
		$this->schema->ensure();
		$this->state->mark_complete( microtime( true ) );
		self::commit_transaction();

		parent::tear_down();
	}

	/**
	 * The plugin creates the table on load with exactly the approved columns and keys.
	 *
	 * @return void
	 */
	public function test_table_has_the_approved_schema(): void {
		global $wpdb;

		$this->assertSame( $wpdb->prefix . 'mbre_property_index', $this->table->name() );
		$this->assertSame( IndexSchema::VERSION, (int) get_option( IndexSchema::VERSION_OPTION ) );

		$sql   = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $this->table->name() ), ARRAY_N )[1];
		$lines = array_map( static fn ( string $line ): string => self::as_mariadb_prints( trim( $line, ' ,' ) ), explode( "\n", str_replace( '`', '', $sql ) ) );

		$this->assertSame(
			array(
				'post_id bigint(20) unsigned NOT NULL',
				"lang char(2) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT 'uk'",
				'type_id int(10) unsigned NOT NULL DEFAULT 0',
				'district_id int(10) unsigned NOT NULL DEFAULT 0',
				'agency_id int(10) unsigned NOT NULL DEFAULT 0',
				'price int(10) unsigned NOT NULL DEFAULT 0',
				'area decimal(8,2) unsigned NOT NULL DEFAULT 0.00',
				'rooms tinyint(3) unsigned NOT NULL DEFAULT 0',
				'floor tinyint(3) unsigned NOT NULL DEFAULT 0',
				'floors_total tinyint(3) unsigned NOT NULL DEFAULT 0',
				'is_sold tinyint(1) NOT NULL DEFAULT 0',
				'published_at datetime NOT NULL',
				'lat decimal(9,6) NOT NULL DEFAULT 0.000000',
				'lng decimal(9,6) NOT NULL DEFAULT 0.000000',
				// MySQL 8 must get the SRID, or its optimizer ignores the spatial key; MariaDB does not know the attribute.
				str_contains( $wpdb->db_server_info(), 'MariaDB' ) ? 'location point NOT NULL' : 'location point NOT NULL /*!80003 SRID 0 */',
				"search_text varchar(255) NOT NULL DEFAULT ''",
				'PRIMARY KEY (post_id)',
				'KEY newest (lang,is_sold,published_at,post_id)',
				'KEY by_price (lang,is_sold,price,post_id)',
				'KEY by_area (lang,is_sold,area,post_id)',
				'KEY district_newest (lang,is_sold,district_id,published_at)',
				'KEY type_rooms_price (lang,is_sold,type_id,rooms,price)',
				'KEY agency_newest (lang,is_sold,agency_id,published_at)',
				'KEY map (lang,is_sold,lat,lng,price)',
				'SPATIAL KEY location (location)',
				'FULLTEXT KEY search_text (search_text)',
			),
			array_slice( $lines, 1, -1 )
		);
		$this->assertStringStartsWith( ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4', end( $lines ) );
	}

	/**
	 * Rewrites a line of SHOW CREATE TABLE from MySQL 8 the way MariaDB prints the same column.
	 *
	 * MySQL 8 leaves out the display width of integers, quotes numeric defaults and names the collation of a
	 * text column when it is not the default one of the character set.
	 *
	 * @param string $line Line without backticks.
	 * @return string
	 */
	private static function as_mariadb_prints( string $line ): string {
		$widths = array(
			'bigint'  => 'bigint(20)',
			'int'     => 'int(10)',
			'tinyint' => 'tinyint(3)',
		);
		$line   = (string) preg_replace_callback( '/ (bigint|int|tinyint) unsigned /', static fn ( array $found ): string => ' ' . $widths[ $found[1] ] . ' unsigned ', $line );
		$line   = (string) preg_replace( "/ DEFAULT '(\\d+(?:\\.\\d+)?)'$/", ' DEFAULT $1', $line );

		return (string) preg_replace( '/ COLLATE utf8mb4_\w+ /', ' ', $line );
	}

	/**
	 * Version 2 drops the rows written under the first row rules, version 3 the table with the first keys,
	 * version 4 the rows without the names of the district, version 5 the table without the point of the property.
	 *
	 * @return void
	 */
	public function test_version_follows_the_row_rules(): void {
		$this->assertSame( 5, IndexSchema::VERSION );
	}

	/**
	 * A table of another version is dropped and created again, and the index is not complete then.
	 *
	 * @return void
	 */
	public function test_version_change_recreates_the_table(): void {
		$this->table->write( $this->table->name(), array( self::row( 1 ) ) );
		update_option( IndexSchema::VERSION_OPTION, IndexSchema::VERSION + 1 );

		$this->schema->maybe_upgrade();

		$this->assertSame( 0, $this->table->count() );
		$this->assertSame( IndexSchema::VERSION, (int) get_option( IndexSchema::VERSION_OPTION ) );
		$this->assertFalse( $this->state->is_complete() );
	}

	/**
	 * A table lost in a database restore is created again once the last check is old enough.
	 *
	 * @return void
	 */
	public function test_missing_table_is_created_again(): void {
		$this->table->drop( $this->table->name() );

		update_option( IndexSchema::CHECKED_OPTION, time() );
		$this->schema->maybe_upgrade();
		$this->assertFalse( $this->table->exists( $this->table->name() ) );

		update_option( IndexSchema::CHECKED_OPTION, time() - HOUR_IN_SECONDS );
		$this->schema->maybe_upgrade();
		$this->assertTrue( $this->table->exists( $this->table->name() ) );
		$this->assertSame( IndexState::NOT_FILLED, $this->state->problem() );
		$this->assertFalse( $this->state->is_filled() );
	}

	/**
	 * When the database does not tell whether the table exists, a good index is not replaced with an empty one.
	 *
	 * @return void
	 */
	public function test_table_stays_when_it_cannot_be_looked_for(): void {
		$this->state->mark_complete( microtime( true ) );
		$this->table->write( $this->table->name(), array( self::row( 1 ) ) );
		update_option( IndexSchema::CHECKED_OPTION, time() - HOUR_IN_SECONDS );

		$this->with_broken_queries(
			'SHOW TABLES',
			function (): void {
				$this->assertNull( $this->table->exists( $this->table->name() ) );
				$this->schema->maybe_upgrade();
				$this->assertFalse( $this->schema->ensure() );
			}
		);

		$this->assertSame( 1, $this->table->count() );
		$this->assertTrue( $this->state->is_filled() );
		$this->assertTrue( $this->state->is_complete() );
	}

	/**
	 * The same when only the check before the lock has found no table.
	 *
	 * @return void
	 */
	public function test_table_stays_when_the_second_look_fails(): void {
		$this->table->drop( $this->table->name() );
		$this->with_broken_queries( 'SHOW TABLES', array( $this->schema, 'ensure' ), 2 );

		$this->assertFalse( $this->table->exists( $this->table->name() ) );
		$this->assertTrue( $this->schema->ensure() );
	}

	/**
	 * The first request after an update stores the flag, so that later ones do not look for it in the database.
	 *
	 * @return void
	 */
	public function test_update_stores_the_missing_flag(): void {
		$this->state->mark_complete( microtime( true ) );
		update_option( IndexSchema::CHECKED_OPTION, time() );
		delete_option( 'mbre_index_filled' );

		$this->schema->maybe_upgrade();
		$this->assertSame( 1, (int) get_option( 'mbre_index_filled', -1 ) );

		$this->state->mark_incomplete( IndexState::NOT_FILLED );
		delete_option( 'mbre_index_filled' );

		$this->schema->maybe_upgrade();
		$this->assertSame( 0, (int) get_option( 'mbre_index_filled', -1 ) );
	}

	/**
	 * A damaged option counts as a problem and is cleared by the next rebuild.
	 *
	 * @return void
	 */
	public function test_damaged_state_is_a_problem(): void {
		foreach ( array( 'text', array(), array( 'reason' => 5 ) ) as $value ) {
			update_option( 'mbre_index_incomplete', $value );
			$this->assertSame( 'Unknown problem.', $this->state->problem() );

			$this->state->mark_complete( microtime( true ) );
			$this->assertTrue( $this->state->is_complete() );
		}
	}

	/**
	 * After a failed CREATE TABLE requests do not repeat it, and the error is available.
	 *
	 * @return void
	 */
	public function test_failed_creation_is_not_repeated_at_once(): void {
		$attempts = 0;
		$breaker  = static function ( string $query ) use ( &$attempts ): string {
			if ( ! str_starts_with( $query, 'CREATE TABLE' ) ) {
				return $query;
			}

			++$attempts;

			return '';
		};

		delete_option( IndexSchema::VERSION_OPTION );
		add_filter( 'query', $breaker );
		$this->schema->maybe_upgrade();
		$this->schema->maybe_upgrade();
		remove_filter( 'query', $breaker );

		$this->assertSame( 1, $attempts );
		$this->assertStringStartsWith( 'The table cannot be created', (string) $this->schema->error() );

		$this->assertTrue( $this->schema->ensure(), 'An explicit call tries again.' );
		$this->assertNull( $this->schema->error() );
	}

	/**
	 * A table that would still count as filled is not replaced with an empty one.
	 *
	 * @return void
	 */
	public function test_table_stays_when_its_state_cannot_be_saved(): void {
		$this->state->mark_complete( microtime( true ) );
		$this->table->write( $this->table->name(), array( self::row( 1 ) ) );
		delete_option( IndexSchema::VERSION_OPTION );

		$breaker     = static fn ( string $query ): string => preg_match( '/^(INSERT|UPDATE).*mbre_index_(filled|incomplete)/s', $query ) ? '' : $query;
		add_filter( 'query', $breaker );
		$is_in_place = $this->schema->ensure();
		remove_filter( 'query', $breaker );

		$this->assertFalse( $is_in_place );
		$this->assertSame( 1, $this->table->count() );
		$this->assertSame( 'The state of the index cannot be saved.', $this->schema->error() );
	}

	/**
	 * Activating the plugin keeps the rows of a valid index: the search answers until they are rebuilt.
	 *
	 * @return void
	 */
	public function test_activation_keeps_the_index(): void {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$this->table->write( $this->table->name(), array( self::row( $post_id ) ) );

		\MB\RealEstate\activate();
		$this->schema->maybe_upgrade();

		$this->assertSame( 1, $this->table->count() );
	}

	/**
	 * A word with an apostrophe is one full-text word and is found by its beginning.
	 *
	 * @return void
	 */
	public function test_fulltext_keeps_words_with_an_apostrophe(): void {
		global $wpdb;

		$this->table->write( $this->table->name(), array( self::row( 1, SearchText::normalize( "Вулиця В'ячеслава Липинського, 12" ) ), self::row( 2, 'вулиця ячеславська' ) ) );

		// A full-text search sees committed rows only.
		self::commit_transaction();

		foreach ( array(
			"+В\u{2019}ячес*" => array( '1' ),
			'+ячесл*'         => array( '2' ),
		) as $phrase => $expected ) {
			$this->assertSame(
				$expected,
				$wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE MATCH (search_text) AGAINST (%s IN BOOLEAN MODE)', $this->table->name(), SearchText::normalize( $phrase ) ) )
			);
		}
	}

	/**
	 * The charset is set for the index tables only.
	 *
	 * @return void
	 */
	public function test_charset_of_other_tables_is_not_changed(): void {
		global $wpdb;

		$this->assertSame( 'utf8mb4', $this->schema->set_table_charset( null, $this->table->name() ) );
		$this->assertNull( $this->schema->set_table_charset( null, $wpdb->posts ) );
		$this->assertSame( 'latin1', $this->schema->set_table_charset( 'latin1', $wpdb->posts ) );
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

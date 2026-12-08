<?php
/**
 * Tests for the WP-CLI index command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Cli;

use MB\RealEstate\Cli\IndexCommand;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexTable;
use MB\RealEstate\Search\RowBuilder;
use MB\RealEstate\Tests\Integration\Search\RealTables;
use WP_UnitTestCase;

/**
 * WP-CLI index command tests.
 */
final class IndexCommandTest extends WP_UnitTestCase {

	use RealTables;

	/**
	 * The command rebuilds the index with a progress bar, then reports its status.
	 *
	 * @return void
	 */
	public function test_rebuild_and_status(): void {
		require_once dirname( __DIR__, 2 ) . '/fixtures/wp-cli.php';

		$this->use_real_tables();

		$table    = new IndexTable();
		$command  = new IndexCommand( new IndexRebuilder( $table, new RowBuilder(), 2 ), $table );
		$post_ids = self::factory()->post->create_many( 3, array( 'post_type' => Property::POST_TYPE ) );

		$command->rebuild();
		$command->status();

		// The rebuild has committed the transaction of the test.
		array_map( 'wp_delete_post', $post_ids, array( true, true, true ) );
		delete_option( IndexRebuilder::REBUILT_OPTION );
		delete_option( IndexSchema::VERSION_OPTION );
		( new IndexSchema( $table ) )->maybe_upgrade();
		wp_clear_scheduled_hook( IndexRebuilder::CRON_HOOK );
		self::commit_transaction();

		$this->assertSame( array( 2, 1 ), array_slice( FakeCli::$output, 0, 2 ) );
		$this->assertStringStartsWith( 'Indexed 3 properties', (string) FakeCli::$output[2] );
		$this->assertSame( array( 'Published properties: 3', 'Index rows: 3' ), array_slice( FakeCli::$output, 3, 2 ) );
		$this->assertStringContainsString( gmdate( 'Y-m-d' ), (string) FakeCli::$output[5] );
	}
}

<?php
/**
 * Tests for the WP-CLI data generator command.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Cli;

use MB\RealEstate\Cli\GenerateCommand;
use MB\RealEstate\Generator\HistorySampler;
use MB\RealEstate\Generator\Reference;
use MB\RealEstate\Media\SharedPhotos;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Tests\Integration\Generator\TemporaryUploads;
use WP_Error;
use WP_UnitTestCase;

/**
 * WP-CLI data generator command tests.
 *
 * ANALYZE TABLE would commit the test transaction, so another query takes its place here.
 * TableStatisticsTest runs the real one.
 */
final class GenerateCommandTest extends WP_UnitTestCase {

	use TemporaryUploads;

	/**
	 * Arguments of a run that needs no photo set. A test sets null to leave an argument out.
	 */
	private const DEFAULTS = array(
		'count'       => '2',
		'seed'        => '7',
		'today'       => '2026-12-01',
		'skip-photos' => true,
	);

	private const RESET = array(
		'reset' => true,
		'yes'   => true,
	);

	private const JPEG_START = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01";

	private const REFRESHED = 'Refreshed table statistics: 4 of 4 tables.';

	/**
	 * Temporary data directory, empty when the test has none.
	 *
	 * @var string
	 */
	private string $directory = '';

	/**
	 * Replaces WP-CLI and ANALYZE TABLE.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->use_temporary_uploads();

		require_once dirname( __DIR__, 2 ) . '/fixtures/wp-cli.php';

		FakeCli::take();
		add_filter( 'query', static fn ( string $query ): string => str_starts_with( $query, 'ANALYZE TABLE' ) ? 'SELECT 1' : $query );
	}

	/**
	 * Removes the files; the database is rolled back by the test case.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		if ( '' !== $this->directory ) {
			array_map( 'unlink', (array) glob( $this->directory . '/*' ) );
			rmdir( $this->directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- An empty temporary directory.
		}

		$this->delete_temporary_uploads();

		parent::tear_down();
	}

	/**
	 * A wrong argument stops the command before it deletes anything.
	 *
	 * @dataProvider provide_wrong_arguments
	 *
	 * @param array<string, int|string|bool|null> $assoc_args Arguments.
	 * @param string                              $message    Error.
	 * @return void
	 */
	public function test_wrong_argument( array $assoc_args, string $message ): void {
		$existing = $this->create_properties();
		$this->forbid_new_posts();

		$this->assertSame( $message, $this->error_of( $assoc_args ) );
		$this->assertSame( array(), FakeCli::take() );
		$this->assertSame( $existing, $this->property_ids() );
	}

	/**
	 * Provides wrong arguments.
	 *
	 * @return array<string, array{array<string, int|string|bool|null>, string}>
	 */
	public static function provide_wrong_arguments(): array {
		return array(
			'nothing to do'         => array( array( 'count' => '0' ), 'The count must be between 1 and 1000000.' ),
			'negative count'        => array( array( 'count' => '-1' ) + self::RESET, 'The count must be between 0 and 1000000.' ),
			'too large count'       => array( array( 'count' => '1000001' ) + self::RESET, 'The count must be between 0 and 1000000.' ),
			'word as count'         => array( array( 'count' => 'abc' ) + self::RESET, 'The count must be a whole number.' ),
			'number with a word'    => array( array( 'count' => '10k' ) + self::RESET, 'The count must be a whole number.' ),
			'fraction as count'     => array( array( 'count' => '1.5' ) + self::RESET, 'The count must be a whole number.' ),
			'empty count'           => array( array( 'count' => '' ) + self::RESET, 'The count must be a whole number.' ),
			// WP-CLI only warns about it and removes the argument.
			'--count without value' => array( array( 'count' => null ) + self::RESET, 'The count must be a whole number.' ),
			'--no-count'            => array( array( 'count' => false ) + self::RESET, 'The count must be a whole number.' ),
			'true as count'         => array( array( 'count' => true ) + self::RESET, 'The count must be a whole number.' ),
			'word as seed'          => array( array( 'seed' => 'abc' ) + self::RESET, 'The seed must be a whole number.' ),
			'word as date'          => array( array( 'today' => 'yesterday' ) + self::RESET, 'The date must exist and have the YYYY-MM-DD format.' ),
			'another date format'   => array( array( 'today' => '01-12-2026' ) + self::RESET, 'The date must exist and have the YYYY-MM-DD format.' ),
			'missing day'           => array( array( 'today' => '2026-02-31' ) + self::RESET, 'The date must exist and have the YYYY-MM-DD format.' ),
			'future date'           => array( array( 'today' => gmdate( 'Y-m-d', time() + 2 * DAY_IN_SECONDS ) ) + self::RESET, 'The date must not be in the future.' ),
			// WP-CLI passes the value of --reset=false as a string.
			'--reset=false'         => array( array( 'reset' => 'false' ) + self::RESET, 'The --reset flag takes no value.' ),
			'--reset=no'            => array( array( 'reset' => 'no' ) + self::RESET, 'The --reset flag takes no value.' ),
			'--reset='              => array( array( 'reset' => '' ) + self::RESET, 'The --reset flag takes no value.' ),
			'--yes=no'              => array( array( 'yes' => 'no' ) + self::RESET, 'The --yes flag takes no value.' ),
			'--skip-photos=no'      => array( array( 'skip-photos' => 'no' ) + self::RESET, 'The --skip-photos flag takes no value.' ),
			'short year'            => array( array( 'today' => '26-12-01' ) + self::RESET, 'The date must exist and have the YYYY-MM-DD format.' ),
		);
	}

	/**
	 * The seed and the date decide what is created; a reset replaces the properties, a plain run adds to them.
	 *
	 * @return void
	 */
	public function test_generates_repeatable_properties(): void {
		$output = $this->run_command( array() );
		$first  = $this->snapshot();

		$this->assertSame( array( 'Generating properties: 2', 'tick 1', 'tick 1', 'finish', self::REFRESHED ), array_slice( $output, 0, 5 ) );
		$this->assertStringStartsWith( 'Success: Created 2 properties with seed 7 in ', $output[5] );
		$this->assertCount( 2, $first );

		$this->run_command( self::RESET );
		$this->assertSame( $first, $this->snapshot() );

		$this->run_command( array( 'today' => '2025-12-01' ) + self::RESET );
		$earlier = $this->snapshot();
		$this->assertSame( array_column( $first, 'price' ), array_column( $earlier, 'price' ) );
		$this->assertNotSame( array_column( $first, 'date' ), array_column( $earlier, 'date' ) );

		$this->run_command( array( 'seed' => '8' ) );
		$this->assertCount( 4, $this->snapshot() );
		$this->assertNotSame( array_column( $first, 'price' ), array_column( array_slice( $this->snapshot(), 2 ), 'price' ) );
	}

	/**
	 * Without a date the listings end today.
	 *
	 * @return void
	 */
	public function test_current_date_is_the_default(): void {
		$this->run_command( array( 'today' => null ) );

		foreach ( array_column( $this->snapshot(), 'date' ) as $date ) {
			$this->assertLessThan( current_time( 'mysql' ), $date );
			$this->assertGreaterThan( gmdate( 'Y-m-d', time() - ( HistorySampler::MAX_AGE_DAYS + 2 ) * DAY_IN_SECONDS ), $date );
		}
	}

	/**
	 * The defaults of WP-CLI come as integers, not as strings.
	 *
	 * @return void
	 */
	public function test_integers_are_accepted(): void {
		$this->run_command(
			array(
				'count' => 1,
				'seed'  => 7,
			)
		);

		$this->assertCount( 1, $this->property_ids() );
	}

	/**
	 * A reset without the consent deletes and creates nothing.
	 *
	 * @return void
	 */
	public function test_reset_asks_first(): void {
		$existing = $this->create_properties();

		$this->assertSame( 'Declined.', $this->error_of( array( 'reset' => true ) ) );
		$this->assertSame( array( 'Delete all 2 properties with their galleries?' ), FakeCli::take() );
		$this->assertSame( $existing, $this->property_ids() );
	}

	/**
	 * A reset with the count 0 only deletes; in an empty catalog it has nothing to ask about.
	 *
	 * @return void
	 */
	public function test_reset_only_deletes(): void {
		$this->create_properties();

		// The reference data is not needed.
		$only_reset = array(
			'count'    => '0',
			'data-dir' => '/missing',
		) + self::RESET;

		$this->assertSame(
			array( 'Delete all 2 properties with their galleries?', 'Deleting properties: 2', 'tick 1', 'tick 1', 'finish', self::REFRESHED ),
			$this->run_command( $only_reset )
		);
		$this->assertSame( array(), $this->property_ids() );
		$this->assertSame( array(), $this->run_command( $only_reset ) );
	}

	/**
	 * A negated flag (--no-reset, --no-skip-photos) is false: it is off, as if it was not given.
	 *
	 * @return void
	 */
	public function test_negated_flags_are_off(): void {
		$existing = $this->create_properties();

		$this->run_command(
			array(
				'reset'       => false,
				'yes'         => true,
				'skip-photos' => false,
				'data-dir'    => $this->data_directory(),
			)
		);

		$property_ids = $this->property_ids();

		$this->assertSame( $existing, array_slice( $property_ids, 0, 2 ) );
		$this->assertCount( 2, array_filter( array_slice( $property_ids, 2 ), 'has_post_thumbnail' ) );
	}

	/**
	 * Galleries are created unless they are skipped.
	 *
	 * @return void
	 */
	public function test_skip_photos(): void {
		$directory = $this->data_directory();

		$this->run_command( array( 'data-dir' => $directory ) );
		$this->assertSame( array(), array_filter( $this->property_ids(), 'has_post_thumbnail' ) );

		$this->run_command(
			array(
				'data-dir'    => $directory,
				'skip-photos' => null,
			)
		);
		$this->assertCount( 2, array_filter( $this->property_ids(), 'has_post_thumbnail' ) );
	}

	/**
	 * Without the photo set or with a broken list of photos a reset deletes nothing.
	 *
	 * @dataProvider provide_wrong_photos
	 *
	 * @param string $missing  What is missing in the data directory.
	 * @param string $manifest Content of the list, empty to keep it.
	 * @param string $message  Part of the error.
	 * @return void
	 */
	public function test_wrong_photos( string $missing, string $manifest, string $message ): void {
		$existing  = $this->create_properties();
		$directory = $this->data_directory( $missing );
		$this->forbid_new_posts();

		if ( '' !== $manifest ) {
			file_put_contents( $directory . '/photos.json', $manifest ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.
		}

		$arguments = array(
			'data-dir'    => $directory,
			'skip-photos' => null,
		);

		$this->assertStringContainsString( $message, $this->error_of( $arguments + self::RESET ) );
		$this->assertSame( array(), FakeCli::take() );
		$this->assertSame( $existing, $this->property_ids() );
	}

	/**
	 * Provides wrong photo sets.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function provide_wrong_photos(): array {
		$photo = '"photos":[{"file":"x.jpg","category":"kitchen","sha256":"' . str_repeat( '0', 64 ) . '"}]';

		return array(
			'no files'     => array( 'photos', '', 'Photo "apartment-building.jpg" is missing: run bin/download-photos.sh' ),
			'no list'      => array( 'photos.json', '', 'photos.json" is missing' ),
			'broken list'  => array( 'photos.json', '{', 'photos.json" is not valid JSON' ),
			'outside file' => array( 'photos.json', '{"photos":[{"file":"../x.jpg","category":"kitchen","sha256":""}]}', 'Wrong photo file name "../x.jpg"' ),
			'no photos'    => array( 'photos.json', '{"files":[]}', 'photos.json" is wrong' ),
			'empty list'   => array( 'photos.json', '{"photos":[]}', 'photos.json" is wrong' ),
			'not a list'   => array( 'photos.json', '{"photos":"kitchen.jpg"}', 'photos.json" is wrong' ),
			'not a photo'  => array( 'photos.json', '{"photos":["kitchen.jpg"]}', 'photos.json" is wrong' ),
			'no file name' => array( 'photos.json', '{"photos":[{"category":"kitchen","sha256":""}]}', 'photos.json" is wrong' ),
			'control name' => array( 'photos.json', '{"photos":[{"file":"\u001b[2Jx.jpg","category":"kitchen","sha256":""}]}', 'Wrong photo file name "\u001b[2Jx.jpg"' ),
			'program'      => array( 'photos.json', '{"photos":[{"file":"x.php","category":"kitchen","sha256":""}]}', 'Wrong photo file name "x.php"' ),
			'program type' => array( 'photos.json', '{"photos":[{"file":"x.php.jpg","category":"kitchen","sha256":""}]}', 'Wrong photo file name "x.php.jpg"' ),
			'no alt texts' => array( 'photos.json', "{{$photo}}", 'Photo category "kitchen" has no "alt_uk"' ),
			'other alt'    => array( 'photos.json', '{"categories":{"bedroom":{"alt_uk":"x"}},' . $photo . '}', 'Photo category "kitchen" has no "alt_uk"' ),
			'empty alt'    => array( 'photos.json', '{"categories":{"kitchen":{"alt_uk":" "}},' . $photo . '}', 'Photo category "kitchen" has no "alt_uk"' ),
			'tags in alt'  => array( 'photos.json', '{"categories":{"kitchen":{"alt_uk":"<b></b>"}},' . $photo . '}', 'Photo category "kitchen" has no "alt_uk"' ),
			'wrong type'   => array( 'photos.json', '{"photos":[{"file":7,"category":"kitchen","sha256":""}]}', 'photos.json" is wrong' ),
		);
	}

	/**
	 * A directory with the name of a photo stops the command before a reset deletes anything.
	 *
	 * @return void
	 */
	public function test_directory_instead_of_a_photo(): void {
		$existing  = $this->create_properties();
		$directory = $this->data_directory( 'photos' );
		$this->forbid_new_posts();

		// The temporary uploads stand in for the photo set: they are deleted with their directories.
		symlink( $this->uploads, $directory . '/photos' );
		mkdir( $this->uploads . '/apartment-building.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A temporary directory.

		$arguments = array(
			'data-dir'    => $directory,
			'skip-photos' => null,
		);

		$this->assertStringContainsString( 'Photo "apartment-building.jpg" is missing', $this->error_of( $arguments + self::RESET ) );
		$this->assertSame( array(), FakeCli::take() );
		$this->assertSame( $existing, $this->property_ids() );
	}

	/**
	 * A photo that the import could not use stops the command before a reset deletes anything.
	 *
	 * @dataProvider provide_unusable_photos
	 *
	 * @param string $content Content of the first photo in the photo set. The list gets its checksum when it is "zz" or has only the beginning of a JPEG.
	 * @param string $target  What is in the way in the uploads: "directory", "read-only file", "no directory", "broken link", "broken link to the directory" or nothing.
	 * @param string $message Part of the error.
	 * @return void
	 */
	public function test_unusable_photo( string $content, string $target, string $message ): void {
		$existing  = $this->create_properties();
		$directory = $this->data_directory( 'photos' );
		$fixtures  = dirname( __DIR__, 2 ) . '/fixtures/photos';

		if ( in_array( $content, array( 'zz', self::JPEG_START ), true ) ) {
			$this->change_list( static fn ( array $photo ): array => array( 'sha256' => hash( 'sha256', $content ) ) + $photo );
		}
		$this->forbid_new_posts();

		// The photo set of this test is in the temporary uploads: they are deleted with their directories.
		$photos = $this->uploads . '/source';
		$shared = $this->uploads . '/' . SharedPhotos::DIRECTORY;
		wp_mkdir_p( $photos );
		wp_mkdir_p( $shared );
		symlink( $photos, $directory . '/photos' );

		foreach ( (array) glob( $fixtures . '/*.jpg' ) as $photo ) {
			copy( $photo, $photos . '/' . basename( $photo ) );
		}

		$name = '/apartment-building.jpg';

		if ( 'original' !== $content ) {
			file_put_contents( $photos . $name, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.
		}

		if ( 'directory' === $target ) {
			wp_mkdir_p( $shared . $name );
		} elseif ( 'read-only file' === $target ) {
			copy( $photos . $name, $shared . $name );
			chmod( $shared . $name, 0444 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- A temporary file.

			if ( wp_is_writable( $shared . $name ) ) {
				$this->markTestSkipped( 'This user may write to any file.' );
			}
		} elseif ( 'no directory' === $target ) {
			rmdir( $shared ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- An empty temporary directory.
			touch( $shared ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- A temporary file.
		} elseif ( 'broken link' === $target ) {
			symlink( '/missing/photo.jpg', $shared . $name );
		} elseif ( 'broken link to the directory' === $target ) {
			rmdir( $shared ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- An empty temporary directory.
			symlink( '/missing/storage', $shared );
		}

		$arguments = array(
			'data-dir'    => $directory,
			'skip-photos' => null,
		);

		try {
			$this->assertStringContainsString( $message, $this->error_of( $arguments + self::RESET ) );
		} finally {
			// The cleanup of the uploads does not see a broken link.
			foreach ( array_filter( array( $shared . $name, $shared ), 'is_link' ) as $link ) {
				unlink( $link ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A temporary link.
			}
		}

		$this->assertSame( array(), FakeCli::take() );
		$this->assertSame( $existing, $this->property_ids() );
	}

	/**
	 * Provides photos that cannot be imported.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function provide_unusable_photos(): array {
		return array(
			'empty file'           => array( '', '', 'Photo "apartment-building.jpg" is not the one in the photo list' ),
			'another version'      => array( 'photo', '', 'Photo "apartment-building.jpg" is not the one in the photo list' ),
			'not an image'         => array( 'zz', '', 'Photo "apartment-building.jpg" is not a JPEG image' ),
			'cut off image'        => array( self::JPEG_START, '', 'Photo "apartment-building.jpg" is not a JPEG image' ),
			'file as a directory'  => array( 'original', 'no directory', '/mbre-photos" is not a writable directory' ),
			'missing storage'      => array( 'original', 'broken link to the directory', '/mbre-photos" is not a writable directory' ),
			'missing stored photo' => array( 'original', 'broken link', 'mbre-photos/apartment-building.jpg" is not a writable file' ),
			'directory in uploads' => array( 'original', 'directory', 'mbre-photos/apartment-building.jpg" is not a writable file' ),
			'read-only copy'       => array( 'original', 'read-only file', 'mbre-photos/apartment-building.jpg" is not a writable file' ),
		);
	}

	/**
	 * Without a checksum in the list a file that is already in the uploads is not taken for an imported photo.
	 *
	 * @return void
	 */
	public function test_photo_without_a_checksum(): void {
		$existing = $this->create_properties();
		$shared   = $this->uploads . '/' . SharedPhotos::DIRECTORY;
		wp_mkdir_p( $shared );
		copy( dirname( __DIR__, 2 ) . '/fixtures/photos/kitchen.jpg', $shared . '/kitchen-150x150.jpg' );
		$this->forbid_new_posts();

		$arguments = array(
			'data-dir'    => $this->data_directory(),
			'skip-photos' => null,
		);
		$this->change_list(
			static fn (): array => array(
				'file'     => 'kitchen-150x150.jpg',
				'category' => 'kitchen',
				'sha256'   => '',
			)
		);

		$this->assertStringContainsString( 'Photo "kitchen-150x150.jpg" has a wrong checksum in the photo list', $this->error_of( $arguments + self::RESET ) );
		$this->assertSame( $existing, $this->property_ids() );
	}

	/**
	 * Two photos cannot have one file, also when only the case of the names differs, as on macOS.
	 *
	 * @return void
	 */
	public function test_repeated_file_name(): void {
		$existing  = $this->create_properties();
		$directory = $this->data_directory();
		$this->forbid_new_posts();

		$path = $directory . '/photos.json';
		$list = wp_json_file_decode( $path, array( 'associative' => true ) );

		$list['photos'][] = array( 'file' => strtoupper( 'apartment-building' ) . '.jpg' ) + $list['photos'][0];

		// A link to the fixture: writing through it would change the fixture.
		unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A temporary link.
		file_put_contents( $path, wp_json_encode( $list ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.

		$arguments = array(
			'data-dir'    => $directory,
			'skip-photos' => null,
		);

		$this->assertStringContainsString( 'Photo "APARTMENT-BUILDING.jpg" is in the photo list twice', $this->error_of( $arguments + self::RESET ) );
		$this->assertSame( $existing, $this->property_ids() );
	}

	/**
	 * An error after a reset says that the old properties are gone and how many new ones there are.
	 *
	 * @return void
	 */
	public function test_failure_after_a_reset(): void {
		$this->create_properties();
		$has_one = fn (): bool => 1 === count( $this->property_ids() );
		add_filter( 'wp_insert_post_empty_content', $has_one );

		$this->assertSame(
			'Content, title, and excerpt are empty. The reset has already deleted the old properties; complete new ones: 1 of 2.',
			$this->error_of( self::RESET )
		);

		remove_filter( 'wp_insert_post_empty_content', $has_one );
		$this->forbid_new_posts();

		$this->assertStringEndsWith( ' complete new ones: 0 of 2.', $this->error_of( self::RESET ) );
		// Nothing was left to delete.
		$this->assertSame( 'Content, title, and excerpt are empty.', $this->error_of( self::RESET ) );
	}

	/**
	 * An attachment that WordPress cannot save stops the command with the unchanged error.
	 *
	 * @return void
	 */
	public function test_failed_attachment(): void {
		global $wpdb;

		add_filter( 'query', static fn ( string $query ): string => str_starts_with( $query, "INSERT INTO `$wpdb->posts`" ) && str_contains( $query, "'attachment'" ) ? '' : $query );
		add_filter( 'gettext', static fn ( string $text ): string => 'Could not insert attachment into the database.' === $text ? 'No "attachment".' : $text );

		$message = $this->error_of(
			array(
				'data-dir'    => $this->data_directory(),
				'skip-photos' => null,
			)
		);

		$this->assertSame( 'No "attachment".', $message );
	}

	/**
	 * When the photos cannot be copied, a reset deletes nothing.
	 *
	 * @return void
	 */
	public function test_read_only_uploads(): void {
		$existing  = $this->create_properties();
		$arguments = array(
			'data-dir'    => $this->data_directory(),
			'skip-photos' => null,
		);
		$this->forbid_new_posts();
		chmod( $this->uploads, 0555 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- A temporary directory.

		if ( wp_is_writable( $this->uploads ) ) {
			$this->markTestSkipped( 'This user may write to any directory.' );
		}

		try {
			$this->assertStringContainsString( '" is not a writable directory', $this->error_of( $arguments + self::RESET ) );
		} finally {
			chmod( $this->uploads, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- A temporary directory.
		}

		$this->assertSame( $existing, $this->property_ids() );
	}

	/**
	 * Wrong reference data is named in the error before a reset deletes anything.
	 *
	 * @return void
	 */
	public function test_wrong_data_directory(): void {
		$existing = $this->create_properties();
		$broken   = $this->data_directory( 'market.json' );
		$this->forbid_new_posts();
		file_put_contents( $broken . '/market.json', '{' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.

		foreach ( array( '/missing', $broken ) as $directory ) {
			$message = $this->error_of(
				array(
					'data-dir' => $directory,
					// The largest count is allowed: the directory is what stops the command.
					'count'    => '1000000',
				) + self::RESET
			);

			$this->assertStringContainsString( $directory . '/market.json', $message );
			$this->assertSame( array(), FakeCli::take() );
			$this->assertSame( $existing, $this->property_ids() );
		}
	}

	/**
	 * A property type without the format of its titles stops the command before a reset deletes anything.
	 *
	 * @return void
	 */
	public function test_missing_title_format(): void {
		$existing  = $this->create_properties();
		$directory = $this->data_directory( 'market.json' );
		$market    = wp_json_file_decode( dirname( __DIR__, 7 ) . '/data/market.json', array( 'associative' => true ) );
		$this->forbid_new_posts();

		$market['property_types'][0]['title_format_uk'] = ' ';
		unset( $market['property_types'][1]['title_format_en'] );
		file_put_contents( $directory . '/market.json', wp_json_encode( $market ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.

		$this->assertSame( 'Property type "apartment" has no "title_format_uk" in market.json.', $this->error_of( array( 'data-dir' => $directory ) + self::RESET ) );
		$this->assertSame( $existing, $this->property_ids() );

		$this->expectExceptionMessage( 'Property type "house" has no "title_format_en" in market.json.' );
		Reference::from_directory( $directory, 'en' );
	}

	/**
	 * A failure halfway keeps what is written and still refreshes the statistics.
	 *
	 * @return void
	 */
	public function test_statistics_are_refreshed_after_a_failure(): void {
		add_filter( 'wp_insert_post_empty_content', fn (): bool => 1 === count( $this->property_ids() ) );

		$this->assertSame( 'Content, title, and excerpt are empty.', $this->error_of( array() ) );
		$this->assertSame( array( 'Generating properties: 2', 'tick 1', self::REFRESHED ), FakeCli::take() );
		$this->assertCount( 1, $this->property_ids() );
	}

	/**
	 * An error of WordPress reaches the terminal with its quotes.
	 *
	 * @return void
	 */
	public function test_error_of_wordpress_is_not_escaped(): void {
		add_filter( 'pre_insert_term', static fn (): WP_Error => new WP_Error( 'test', 'The "term" isn\'t saved.' ) );
		$this->assertSame( 'The "term" isn\'t saved.', $this->error_of( array() ) );
		remove_all_filters( 'pre_insert_term' );

		$this->forbid_new_posts();
		add_filter( 'gettext', static fn ( string $text ): string => 'Content, title, and excerpt are empty.' === $text ? 'The "post" is empty.' : $text );
		$this->assertSame( 'The "post" is empty.', $this->error_of( array() ) );
	}

	/**
	 * A table that cannot be analyzed gives a warning, not a failed command.
	 *
	 * @return void
	 */
	public function test_failed_statistics_only_warn(): void {
		global $wpdb;

		add_filter( 'query', static fn ( string $query ): string => "ANALYZE TABLE `$wpdb->postmeta`" === $query ? 'ANALYZE' : $query, 1 );

		$output = array_slice( $this->run_command( array() ), -3 );

		$this->assertStringStartsWith( "Warning: Could not analyze $wpdb->postmeta: ", $output[0] );
		$this->assertSame( 'Refreshed table statistics: 3 of 4 tables.', $output[1] );
		$this->assertStringStartsWith( 'Success: ', $output[2] );
	}

	/**
	 * Runs the command and returns its output.
	 *
	 * @param array<string, int|string|bool|null> $assoc_args Arguments that differ from the defaults.
	 * @return array<int, string>
	 */
	private function run_command( array $assoc_args ): array {
		( new GenerateCommand() )( array(), array_filter( $assoc_args + self::DEFAULTS, static fn ( mixed $value ): bool => null !== $value ) );

		return FakeCli::take();
	}

	/**
	 * Runs a command that must stop and returns the error.
	 *
	 * @param array<string, int|string|bool|null> $assoc_args Arguments that differ from the defaults.
	 * @return string
	 */
	private function error_of( array $assoc_args ): string {
		try {
			$this->run_command( $assoc_args );
		} catch ( CommandStopped $exception ) {
			return $exception->getMessage();
		}

		$this->fail( 'The command has not stopped.' );
	}

	/**
	 * Stops a command that should not generate anything: the test fails instead of creating a million properties.
	 *
	 * @return void
	 */
	private function forbid_new_posts(): void {
		add_filter( 'wp_insert_post_empty_content', '__return_true' );
	}

	/**
	 * Creates two properties.
	 *
	 * @return array<int, int>
	 */
	private function create_properties(): array {
		return self::factory()->post->create_many( 2, array( 'post_type' => Property::POST_TYPE ) );
	}

	/**
	 * Returns the IDs of all properties in creation order.
	 *
	 * @return array<int, int>
	 */
	private function property_ids(): array {
		return get_posts(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
				'fields'      => 'ids',
			)
		);
	}

	/**
	 * Returns what the seed and the date decide about every property.
	 *
	 * @return array<int, array{name: string, price: int, date: string}>
	 */
	private function snapshot(): array {
		return array_map(
			static fn ( int $post_id ): array => array(
				'name'  => get_post( $post_id )->post_name,
				'price' => (int) get_post_meta( $post_id, MetaKey::Price->value, true ),
				'date'  => get_post( $post_id )->post_date,
			),
			$this->property_ids()
		);
	}

	/**
	 * Changes the first photo in the list of the data directory.
	 *
	 * @param callable $change Gets the photo and returns the new one.
	 * @return void
	 */
	private function change_list( callable $change ): void {
		$path = $this->directory . '/photos.json';
		$list = wp_json_file_decode( $path, array( 'associative' => true ) );

		$list['photos'][0] = $change( $list['photos'][0] );

		// A link to the fixture: writing through it would change the fixture.
		unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A temporary link.
		file_put_contents( $path, wp_json_encode( $list ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.
	}

	/**
	 * Creates a data directory: the reference data of the repository with the placeholder photos.
	 *
	 * @param string $missing Name of the file or directory to leave out.
	 * @return string
	 */
	private function data_directory( string $missing = '' ): string {
		// Repository root: Cli -> Integration -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$data     = dirname( __DIR__, 7 ) . '/data';
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';

		$this->directory = get_temp_dir() . uniqid( 'mbre-data-' );
		mkdir( $this->directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A temporary directory.

		foreach ( array( "$data/market.json", "$data/features.json", "$data/osm", "$data/descriptions", "$fixtures/photos.json", "$fixtures/photos" ) as $path ) {
			if ( basename( $path ) !== $missing ) {
				symlink( $path, $this->directory . '/' . basename( $path ) );
			}
		}

		return $this->directory;
	}
}

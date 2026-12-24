<?php
/**
 * Tests for the generated galleries.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Generator;

use DateTimeImmutable;
use MB\RealEstate\Generator\Descriptions;
use MB\RealEstate\Generator\Generator;
use MB\RealEstate\Generator\PhotoLibrary;
use MB\RealEstate\Generator\Reference;
use MB\RealEstate\Generator\StreetMap;
use MB\RealEstate\Media\SharedPhotos;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Tests\Integration\Media\JpegEditor;
use RuntimeException;
use WP_Image_Editor_GD;
use WP_UnitTestCase;

/**
 * Gallery tests, run with the placeholder images in tests/fixtures.
 */
final class PhotoLibraryTest extends WP_UnitTestCase {

	use TemporaryUploads;

	private const PROPERTIES = 4;

	/**
	 * Generator that has created the properties.
	 *
	 * @var Generator
	 */
	private Generator $generator;

	/**
	 * Generates a few properties with galleries.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->use_temporary_uploads();

		// Repository root: Generator -> Integration -> tests -> mb-real-estate -> plugins -> app -> web -> root.
		$directory = dirname( __DIR__, 7 ) . '/data';
		$fixtures  = dirname( __DIR__, 2 ) . '/fixtures';

		$this->generator = new Generator(
			Reference::from_directory( $directory ),
			StreetMap::from_directory( $directory ),
			Descriptions::from_directory( $directory ),
			new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' )
		);

		$this->generator->run( self::PROPERTIES, 7, new DateTimeImmutable( '2026-12-01' ) );
	}

	/**
	 * Removes the copied files; the database is rolled back by the test case.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->delete_temporary_uploads();

		parent::tear_down();
	}

	/**
	 * Every property has an ordered gallery whose first photo is the featured image.
	 *
	 * @return void
	 */
	public function test_property_has_an_ordered_gallery(): void {
		foreach ( $this->properties() as $property ) {
			$gallery = $this->gallery( $property->ID );

			// The fixtures have one facade per type and five room photos.
			$this->assertGreaterThanOrEqual( 5, count( $gallery ) );
			$this->assertSame( $gallery[0]->ID, get_post_thumbnail_id( $property->ID ) );
			$this->assertSame( range( 0, count( $gallery ) - 1 ), array_column( $gallery, 'menu_order' ) );
			$this->assertSame( $property->post_name . '-photo-01', $gallery[0]->post_name );

			$files = array_map( 'get_attached_file', array_column( $gallery, 'ID' ) );

			$this->assertSame( $files, array_unique( $files ) );
		}
	}

	/**
	 * Every photo says what it shows, in the language of the generated titles.
	 *
	 * @return void
	 */
	public function test_photos_have_alternative_texts(): void {
		$texts = array(
			'apartment-building.jpg' => 'Багатоповерховий житловий будинок',
			'house-facade.jpg'       => 'Фасад приватного будинку',
			'living-room.jpg'        => 'Вітальня',
			'living-room-2.jpg'      => 'Вітальня',
			'kitchen.jpg'            => 'Кухня',
			'bedroom.jpg'            => 'Спальня',
			'bathroom.jpg'           => 'Ванна кімната',
		);

		foreach ( $this->properties() as $property ) {
			foreach ( $this->gallery( $property->ID ) as $photo ) {
				$file = basename( (string) get_attached_file( $photo->ID ) );
				$this->assertSame( $texts[ $file ], get_post_meta( $photo->ID, '_wp_attachment_image_alt', true ), $file );
			}
		}
	}

	/**
	 * A text is saved without markup and line breaks, and with its backslash.
	 *
	 * @return void
	 */
	public function test_alternative_text_is_sanitized(): void {
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		$manifest = $this->uploads . '/manifest.json';
		$list     = wp_json_file_decode( $fixtures . '/photos.json', array( 'associative' => true ) );

		$list['categories']['kitchen']['alt_uk'] = " <b>Кухня</b>\n\\ їдальня<script>alert(1)</script> ";
		file_put_contents( $manifest, wp_json_encode( $list ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.

		$library = new PhotoLibrary( $manifest, $fixtures . '/photos' );
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$library->import();
		$library->attach( $post_id, array( array( 'kitchen', 0 ) ) );

		$this->assertSame( 'Кухня \\ їдальня', get_post_meta( $this->gallery( $post_id )[0]->ID, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * Only the texts of the languages in use must be there.
	 *
	 * @return void
	 */
	public function test_missing_text_of_a_language(): void {
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		$manifest = $this->uploads . '/manifest.json';
		$list     = wp_json_file_decode( $fixtures . '/photos.json', array( 'associative' => true ) );
		unset( $list['categories']['kitchen']['alt_en'] );
		file_put_contents( $manifest, wp_json_encode( $list ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.

		( new PhotoLibrary( $manifest, $fixtures . '/photos' ) )->check();

		$this->expectExceptionMessage( 'Photo category "kitchen" has no "alt_en"' );
		( new PhotoLibrary( $manifest, $fixtures . '/photos', array( 'uk', 'en' ) ) )->check();
	}

	/**
	 * A photo without its text stops the command: it would report success otherwise.
	 *
	 * @return void
	 */
	public function test_text_that_is_not_saved_stops_the_import(): void {
		add_filter(
			'add_post_metadata',
			static fn ( ?bool $check, int $post_id, string $key ): ?bool => '_wp_attachment_image_alt' === $key ? false : $check,
			10,
			3
		);

		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		$library  = new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' );
		$post_id  = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		$library->import();

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'The alternative text of photo "kitchen.jpg" cannot be saved.' );
		$library->attach( $post_id, array( array( 'kitchen', 0 ) ) );
	}

	/**
	 * A later run keeps the text that an editor has written.
	 *
	 * @return void
	 */
	public function test_next_run_keeps_the_text_of_an_editor(): void {
		$photo = $this->gallery( $this->properties()[0]->ID )[0]->ID;
		update_post_meta( $photo, '_wp_attachment_image_alt', 'Written by an editor' );

		$this->generator->run( 1, 8, new DateTimeImmutable( '2026-12-01' ) );

		$this->assertCount( self::PROPERTIES + 1, $this->properties() );
		$this->assertSame( 'Written by an editor', get_post_meta( $photo, '_wp_attachment_image_alt', true ) );
	}

	/**
	 * Attachments of different properties point to the same files and have image sizes.
	 *
	 * @return void
	 */
	public function test_attachments_share_files_with_sizes(): void {
		$attachments = array();

		foreach ( $this->properties() as $property ) {
			$attachments = array_merge( $attachments, $this->gallery( $property->ID ) );
		}

		$files = array_unique( array_map( 'get_attached_file', array_column( $attachments, 'ID' ) ) );

		$this->assertLessThanOrEqual( 7, count( $files ) );
		$this->assertGreaterThan( count( $files ), count( $attachments ) );

		foreach ( $files as $file ) {
			$this->assertStringStartsWith( $this->shared_directory(), $file );
			$this->assertFileExists( $file );
		}

		$thumbnail = image_get_intermediate_size( $attachments[0]->ID, 'thumbnail' );

		$this->assertIsArray( $thumbnail );
		$this->assertSame( 150, $thumbnail['width'] );
		$this->assertFileExists( $this->shared_directory() . '/' . $thumbnail['file'] );
	}

	/**
	 * Deleting an attachment keeps the shared file and its sizes for the other attachments.
	 *
	 * @return void
	 */
	public function test_deleting_an_attachment_keeps_the_shared_file(): void {
		( new SharedPhotos() )->register();

		$attachment = $this->gallery( $this->properties()[0]->ID )[0];
		$file       = get_attached_file( $attachment->ID );
		$thumbnail  = $this->shared_directory() . '/' . image_get_intermediate_size( $attachment->ID, 'thumbnail' )['file'];

		wp_delete_attachment( $attachment->ID, true );

		$this->assertNull( get_post( $attachment->ID ) );
		$this->assertFileExists( $file );
		$this->assertFileExists( $thumbnail );
	}

	/**
	 * A second run reuses the copied files instead of creating the sizes again.
	 *
	 * @return void
	 */
	public function test_import_is_cached(): void {
		$cache = get_option( PhotoLibrary::OPTION );

		$this->assertCount( 7, $cache );

		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		$modified = filemtime( $this->shared_directory() . '/kitchen.jpg' );

		( new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' ) )->import();
		clearstatcache();

		$this->assertSame( $modified, filemtime( $this->shared_directory() . '/kitchen.jpg' ) );
		$this->assertSame( $cache, get_option( PhotoLibrary::OPTION ) );
	}

	/**
	 * The sizes are WebP, and the copied photo is the file of the set.
	 *
	 * @return void
	 */
	public function test_format_of_the_files(): void {
		$metadata = get_option( PhotoLibrary::OPTION )['kitchen.jpg']['metadata'];

		$this->assertSame( SharedPhotos::DIRECTORY . '/kitchen.jpg', $metadata['file'] );
		$this->assertFileEquals( dirname( __DIR__, 2 ) . '/fixtures/photos/kitchen.jpg', $this->shared_directory() . '/kitchen.jpg' );
		$this->assertSame( array( 'image/webp' ), $this->types( $metadata ) );
	}

	/**
	 * Photos imported before WebP get new sizes. The old files stay: the attachments that exist show them.
	 *
	 * @return void
	 */
	public function test_next_run_replaces_sizes_of_another_format(): void {
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		$library  = new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' );
		$old      = $this->shared_directory() . '/kitchen-150x150.jpg';
		$cache    = get_option( PhotoLibrary::OPTION );
		copy( $fixtures . '/photos/kitchen.jpg', $old );

		// The entry of an older version of the plugin.
		$cache['kitchen.jpg'] = array(
			'sha256'   => $cache['kitchen.jpg']['sha256'],
			'metadata' => array( 'sizes' => array( 'thumbnail' => array( 'mime-type' => 'image/jpeg' ) ) ),
		);
		update_option( PhotoLibrary::OPTION, $cache );
		$library->import();

		$this->assertSame( array( 'image/webp' ), $this->types( get_option( PhotoLibrary::OPTION )['kitchen.jpg']['metadata'] ) );
		$this->assertFileExists( $old );
	}

	/**
	 * A server without WebP makes JPEG sizes, and only once.
	 *
	 * @return void
	 */
	public function test_server_without_webp(): void {
		JpegEditor::use();
		delete_option( PhotoLibrary::OPTION );
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		( new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' ) )->import();

		$this->assertSame( array( 'image/jpeg' ), $this->types( get_option( PhotoLibrary::OPTION )['kitchen.jpg']['metadata'] ) );

		// It would ask for the missing files if it did not take the cached ones.
		( new PhotoLibrary( $fixtures . '/photos.json', '/missing' ) )->check();
	}

	/**
	 * WordPress takes the first editor that reads JPEG. The import takes the one that also writes WebP.
	 *
	 * @return void
	 */
	public function test_only_the_second_editor_has_webp(): void {
		JpegEditor::use( WP_Image_Editor_GD::class );
		delete_option( PhotoLibrary::OPTION );
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		( new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' ) )->import();

		$this->assertSame( array( 'image/webp' ), $this->types( get_option( PhotoLibrary::OPTION )['kitchen.jpg']['metadata'] ) );
	}

	/**
	 * The cache names the format of the files, not the one that was expected: the next run makes the sizes again.
	 *
	 * @return void
	 */
	public function test_cache_has_the_format_of_the_files(): void {
		delete_option( PhotoLibrary::OPTION );
		add_filter( 'image_editor_output_format', '__return_empty_array', 20 );
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		$library  = new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' );
		$library->import();
		$this->assertSame( 'image/jpeg', get_option( PhotoLibrary::OPTION )['kitchen.jpg']['type'] );

		remove_filter( 'image_editor_output_format', '__return_empty_array', 20 );
		$library->import();
		$this->assertSame( array( 'image/webp' ), $this->types( get_option( PhotoLibrary::OPTION )['kitchen.jpg']['metadata'] ) );
	}

	/**
	 * The check asks only for the files that the import would copy.
	 *
	 * @return void
	 */
	public function test_check_needs_only_files_that_are_not_imported(): void {
		$library = new PhotoLibrary( dirname( __DIR__, 2 ) . '/fixtures/photos.json', '/missing' );

		$library->check();
		$library->import();
		$this->assertSame( 2, $library->available()['living-room'] );

		unlink( $this->shared_directory() . '/kitchen.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- SharedPhotos keeps the file from wp_delete_file().

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'kitchen.jpg' );
		$library->check();
	}

	/**
	 * A file name cannot lead out of the photo directory, even to a file that exists.
	 *
	 * @dataProvider data_wrong_file_names
	 *
	 * @param string $name File name.
	 * @return void
	 */
	public function test_wrong_file_name( string $name ): void {
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		$manifest = $this->uploads . '/manifest.json';
		$photo    = array(
			'file'     => $name,
			'category' => 'kitchen',
			'sha256'   => '',
		);

		file_put_contents( $manifest, wp_json_encode( array( 'photos' => array( $photo ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.

		$library = new PhotoLibrary( $manifest, $fixtures . '/photos' );

		foreach ( array( 'check', 'import' ) as $method ) {
			try {
				$library->$method();
				$this->fail( "The name passed {$method}()." );
			} catch ( RuntimeException $exception ) {
				$this->assertSame( sprintf( 'Wrong photo file name "%s" in the photo list: letters, digits, "_" and "-" with ".jpg" at the end are expected.', $name ), $exception->getMessage() );
			}
		}

		$this->assertFileDoesNotExist( $this->uploads . '/photos.json' );
	}

	/**
	 * Data provider for wrong file names.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_wrong_file_names(): array {
		return array(
			'file outside'     => array( '../photos.json' ),
			'directory inside' => array( 'photos/kitchen.jpg' ),
			'parent directory' => array( '..' ),
			'empty name'       => array( '' ),
		);
	}

	/**
	 * A photo that cannot be copied is named with its quotes.
	 *
	 * @return void
	 */
	public function test_failed_copy(): void {
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		$target   = $this->shared_directory() . '/apartment-building.jpg';

		delete_option( PhotoLibrary::OPTION );
		unlink( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- SharedPhotos keeps the file from wp_delete_file().
		mkdir( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A temporary directory.

		// PHPUnit would turn the warning of copy() into an exception of its own.
		set_error_handler( static fn (): bool => true, E_WARNING ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Restored below.

		try {
			$this->expectException( RuntimeException::class );
			$this->expectExceptionMessage( 'Photo "apartment-building.jpg" cannot be copied to the uploads directory.' );
			( new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' ) )->import();
		} finally {
			restore_error_handler();
		}
	}

	/**
	 * A file that is too short for any image is refused without a notice of PHP about reading it.
	 *
	 * @return void
	 */
	public function test_short_file_gives_no_notice(): void {
		$source = $this->uploads . '/source';
		mkdir( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A temporary directory.
		$notices = array();

		foreach ( array( 'zz', 'short', "\xFF\xD8\xFF" ) as $content ) {
			$photo = array(
				'file'     => 'kitchen.jpg',
				'category' => 'kitchen',
				'sha256'   => hash( 'sha256', $content ),
			);
			file_put_contents( $source . '/kitchen.jpg', $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.
			$list = array(
				'categories' => array( 'kitchen' => array( 'alt_uk' => 'Кухня' ) ),
				'photos'     => array( $photo ),
			);
			file_put_contents( $source . '/photos.json', wp_json_encode( $list ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.

			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- PHPUnit would turn the notice into an exception, which WordPress catches.
			set_error_handler(
				static function ( int $code, string $message ) use ( &$notices ): bool {
					$notices[] = $message;

					return true;
				}
			);

			try {
				( new PhotoLibrary( $source . '/photos.json', $source ) )->check();
				$this->fail( 'The file passed.' );
			} catch ( RuntimeException $exception ) {
				$this->assertSame( 'Photo "kitchen.jpg" is not a JPEG image.', $exception->getMessage() );
			} finally {
				restore_error_handler();
			}
		}

		$this->assertSame( array(), $notices );
	}

	/**
	 * After an import that stopped halfway, the previous list brings its own files back.
	 *
	 * @return void
	 */
	public function test_stopped_import_does_not_leave_a_wrong_cache(): void {
		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		$source   = $this->uploads . '/source';
		$list     = wp_json_file_decode( $fixtures . '/photos.json', array( 'associative' => true ) );
		$first    = $list['photos'][0]['file'];
		$previous = $list['photos'][0]['sha256'];

		// In the new list the first photo is another picture.
		mkdir( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A temporary directory.
		copy( $fixtures . '/photos/kitchen.jpg', $source . '/' . $first );
		$list['photos']              = array( $list['photos'][0] );
		$list['photos'][0]['sha256'] = hash_file( 'sha256', $source . '/' . $first );
		file_put_contents( $source . '/photos.json', wp_json_encode( $list ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temporary file.

		add_filter( 'wp_image_editors', '__return_empty_array' );

		try {
			( new PhotoLibrary( $source . '/photos.json', $source ) )->import();
			$this->fail( 'The import must stop.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( $list['photos'][0]['sha256'], hash_file( 'sha256', $this->shared_directory() . '/' . $first ) );
		}

		remove_filter( 'wp_image_editors', '__return_empty_array' );
		( new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' ) )->import();

		$this->assertSame( $previous, hash_file( 'sha256', $this->shared_directory() . '/' . $first ) );
	}

	/**
	 * An error of the image editor keeps its quotes.
	 *
	 * @return void
	 */
	public function test_error_of_the_image_editor_is_not_escaped(): void {
		delete_option( PhotoLibrary::OPTION );
		add_filter( 'wp_image_editors', '__return_empty_array' );
		add_filter( 'gettext', static fn ( string $text ): string => 'No editor could be selected.' === $text ? 'No "editor".' : $text );

		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'No "editor".' );
		( new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' ) )->import();
	}

	/**
	 * The check leaves the copying to the import.
	 *
	 * @return void
	 */
	public function test_check_writes_nothing(): void {
		delete_option( PhotoLibrary::OPTION );
		array_map( 'unlink', (array) glob( $this->shared_directory() . '/*' ) );

		$fixtures = dirname( __DIR__, 2 ) . '/fixtures';
		( new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' ) )->check();

		$this->assertFalse( get_option( PhotoLibrary::OPTION ) );
		$this->assertSame( array(), glob( $this->shared_directory() . '/*' ) );
	}

	/**
	 * The uploads directory must be writable only when there is something to copy.
	 *
	 * @return void
	 */
	public function test_check_needs_a_writable_directory_to_copy(): void {
		$fixtures  = dirname( __DIR__, 2 ) . '/fixtures';
		$library   = new PhotoLibrary( $fixtures . '/photos.json', $fixtures . '/photos' );
		$directory = $this->shared_directory();

		chmod( $directory, 0555 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- A temporary directory.

		if ( wp_is_writable( $directory ) ) {
			$this->markTestSkipped( 'This user may write to any directory.' );
		}

		try {
			$library->check();
			delete_option( PhotoLibrary::OPTION );

			$this->expectException( RuntimeException::class );
			$this->expectExceptionMessage( 'is not a writable directory' );
			$library->check();
		} finally {
			chmod( $directory, 0755 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- A temporary directory.
		}
	}

	/**
	 * Returns the directory of the shared files, always the temporary one: the tests delete files there.
	 *
	 * @return string
	 */
	private function shared_directory(): string {
		return $this->uploads . '/' . SharedPhotos::DIRECTORY;
	}

	/**
	 * Returns the generated properties in creation order.
	 *
	 * @return array<int, \WP_Post>
	 */
	private function properties(): array {
		return get_posts(
			array(
				'post_type'   => Property::POST_TYPE,
				'post_status' => 'any',
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
	}

	/**
	 * Returns the different types of the sizes.
	 *
	 * @param array<string, mixed> $metadata Metadata of a photo.
	 * @return list<string>
	 */
	private function types( array $metadata ): array {
		return array_values( array_unique( array_column( $metadata['sizes'], 'mime-type' ) ) );
	}

	/**
	 * Returns the attachments of a property in gallery order.
	 *
	 * @param int $property_id Property ID.
	 * @return array<int, \WP_Post>
	 */
	private function gallery( int $property_id ): array {
		return get_posts(
			array(
				'post_type'   => 'attachment',
				'post_parent' => $property_id,
				'numberposts' => -1,
				'orderby'     => 'menu_order',
				'order'       => 'ASC',
			)
		);
	}
}

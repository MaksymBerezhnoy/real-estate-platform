<?php
/**
 * Tests for the format of the image sizes.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Media;

use MB\RealEstate\Tests\Integration\Generator\TemporaryUploads;
use WP_Image_Editor;
use WP_UnitTestCase;

/**
 * Uploads a photo the way the media library does. The size of the drawn photos decides what WordPress makes of them.
 */
final class WebpSizesTest extends WP_UnitTestCase {

	use TemporaryUploads;

	/**
	 * Turns on a temporary uploads directory.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$this->use_temporary_uploads();
	}

	/**
	 * Removes the files; the database is rolled back by the test case.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->delete_temporary_uploads();
		parent::tear_down();
	}

	/**
	 * The smaller sizes are WebP. The photo itself stays the same JPEG file.
	 *
	 * @return void
	 */
	public function test_sizes_of_an_upload(): void {
		$file     = $this->draw( 1920, 1280 );
		$checksum = hash_file( 'sha256', $file );
		$metadata = $this->upload( $file );

		$this->assertSame( 'photo.jpg', $metadata['file'] );
		$this->assertArrayNotHasKey( 'original_image', $metadata );
		$this->assertSame( $checksum, hash_file( 'sha256', $file ) );
		$this->assertSame( 'image/webp', $this->type_of_sizes( $metadata ) );
		$this->assertSame( 'photo-1536x1024.webp', $metadata['sizes']['1536x1536']['file'] );
	}

	/**
	 * A photo that WordPress scales down stays a JPEG image too.
	 *
	 * @return void
	 */
	public function test_large_upload(): void {
		$metadata = $this->upload( $this->draw( 2600, 100 ) );

		$this->assertSame( 'photo-scaled.jpg', $metadata['file'] );
		$this->assertSame( 'image/jpeg', wp_get_image_mime( "$this->uploads/photo-scaled.jpg" ) );
		$this->assertSame( 'image/webp', $this->type_of_sizes( $metadata ) );
	}

	/**
	 * A server without WebP makes JPEG sizes, as WordPress itself does.
	 *
	 * @return void
	 */
	public function test_server_without_webp(): void {
		JpegEditor::use();
		$file     = $this->draw( 1920, 1280 );
		$checksum = hash_file( 'sha256', $file );
		$metadata = $this->upload( $file );

		$this->assertSame( 'photo.jpg', $metadata['file'] );
		$this->assertSame( $checksum, hash_file( 'sha256', $file ) );
		$this->assertSame( 'image/jpeg', $this->type_of_sizes( $metadata ) );
	}

	/**
	 * WebP has the quality that was measured for the photos, and the one of JPEG does not change.
	 *
	 * @return void
	 */
	public function test_quality(): void {
		$editor = wp_get_image_editor( $this->draw( 1920, 1280 ) );
		$this->assertInstanceOf( WP_Image_Editor::class, $editor );
		$this->assertSame( 82, $editor->get_quality() );

		$qualities = array();
		add_filter(
			'wp_editor_set_quality',
			static function ( int $quality, string $mime_type ) use ( &$qualities ): int {
				$qualities[ $mime_type ] = $quality;

				return $quality;
			},
			PHP_INT_MAX,
			2
		);
		$editor->multi_resize(
			array(
				'medium' => array(
					'width'  => 300,
					'height' => 300,
					'crop'   => false,
				),
			)
		);

		$this->assertSame( 82, $qualities['image/webp'] ?? null );
	}

	/**
	 * The sizes of two photos may not be the same files, so the second photo gets another name.
	 *
	 * @dataProvider data_names
	 *
	 * @param string[] $files    Files that are there already.
	 * @param string   $name     Name of the new file.
	 * @param string   $expected Name that it gets.
	 * @return void
	 */
	public function test_names( array $files, string $name, string $expected ): void {
		foreach ( $files as $file ) {
			touch( "$this->uploads/$file" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- A temporary file.
		}

		$this->assertSame( $expected, wp_unique_filename( $this->uploads, $name ) );
	}

	/**
	 * Data for test_names().
	 *
	 * @return array<string, array{string[], string, string}>
	 */
	public static function data_names(): array {
		$jpg  = array( 'photo.jpg', 'photo-300x200.webp' );
		$jpeg = array( 'photo.jpeg', 'photo-300x200.webp' );
		// Uploaded before the sizes were WebP. "wp media regenerate" would make them so.
		$old = array( 'photo.jpg', 'photo-300x200.jpg' );

		return array(
			'the same name'                  => array( $jpg, 'photo.jpg', 'photo-1.jpg' ),
			'jpeg after jpg'                 => array( $jpg, 'photo.jpeg', 'photo-1.jpeg' ),
			'jpg after jpeg'                 => array( $jpeg, 'photo.jpg', 'photo-1.jpg' ),
			'upper case'                     => array( $jpg, 'photo.JPEG', 'photo-1.jpeg' ),
			'jpe'                            => array( $jpg, 'photo.jpe', 'photo-1.jpe' ),
			'jpg after jpe'                  => array( array( 'photo.jpe' ), 'photo.jpg', 'photo-1.jpg' ),
			'size of a deleted photo'        => array( array( 'photo-300x200.webp' ), 'photo.jpg', 'photo-1.jpg' ),
			'jpg after webp'                 => array( array( 'photo.webp' ), 'photo.jpg', 'photo-1.jpg' ),
			'the next number is taken'       => array( array( 'photo.webp', 'photo-1.webp' ), 'photo.JPG', 'photo-2.jpg' ),
			'the next number is a size'      => array( array( 'photo.jpg', 'photo-1-300x200.webp' ), 'photo.jpeg', 'photo-2.jpeg' ),
			'webp after jpg'                 => array( $jpg, 'photo.webp', 'photo-1.webp' ),
			'webp after jpg with old sizes'  => array( $old, 'photo.webp', 'photo-1.webp' ),
			'webp after a jpeg without any'  => array( array( 'photo.jpeg' ), 'photo.webp', 'photo-1.webp' ),
			// WordPress saves an edited HEIC photo as JPEG.
			'heic after jpeg'                => array( $jpeg, 'photo.heic', 'photo-1.heic' ),
			'jpeg after heif'                => array( array( 'photo.heif' ), 'photo.jpeg', 'photo-1.jpeg' ),
			'another photo'                  => array( $jpg, 'other.jpeg', 'other.jpeg' ),
			'longer name'                    => array( array( 'photo-garden.webp' ), 'photo.jpg', 'photo.jpg' ),
			'its sizes keep their extension' => array( $jpg, 'photo.png', 'photo.png' ),
			'no image'                       => array( $jpg, 'photo.pdf', 'photo.pdf' ),
		);
	}

	/**
	 * A caller that chooses the name itself gets it, as in WordPress.
	 *
	 * @return void
	 */
	public function test_name_chosen_by_the_caller(): void {
		touch( "$this->uploads/photo.jpg" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- A temporary file.

		$this->assertSame( 'photo.jpeg', wp_unique_filename( $this->uploads, 'photo.jpeg', static fn (): string => 'photo.jpeg' ) );
	}

	/**
	 * Two photos whose names differ only in the extension have files of their own.
	 *
	 * @return void
	 */
	public function test_uploads_share_no_files(): void {
		$first = $this->upload( $this->draw( 1920, 1280 ) );
		$file  = "$this->uploads/" . wp_unique_filename( $this->uploads, 'photo.jpeg' );
		copy( "$this->uploads/photo.jpg", $file );
		$second = $this->upload( $file );

		$this->assertNotEmpty( $second['sizes'] );
		$this->assertSame( array(), array_intersect( array_column( $first['sizes'], 'file' ), array_column( $second['sizes'], 'file' ) ) );
	}

	/**
	 * Draws a photo in the uploads directory.
	 *
	 * @param int $width  Width.
	 * @param int $height Height.
	 * @return string Path.
	 */
	private function draw( int $width, int $height ): string {
		$file = "$this->uploads/photo.jpg";
		imagejpeg( imagecreatetruecolor( $width, $height ), $file );

		return $file;
	}

	/**
	 * Adds a file to the media library.
	 *
	 * @param string $file Path.
	 * @return array<string, mixed> Metadata.
	 */
	private function upload( string $file ): array {
		$photo_id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg' ), $file );

		return wp_generate_attachment_metadata( $photo_id, $file );
	}

	/**
	 * Returns the only type of the sizes, the one of the files too.
	 *
	 * @param array<string, mixed> $metadata Metadata.
	 * @return string
	 */
	private function type_of_sizes( array $metadata ): string {
		$this->assertNotEmpty( $metadata['sizes'] );
		$types = array();

		foreach ( $metadata['sizes'] as $size ) {
			$types[] = $size['mime-type'];
			$types[] = wp_get_image_mime( "$this->uploads/{$size['file']}" );
		}

		$this->assertCount( 1, array_unique( $types ) );

		return $types[0];
	}
}

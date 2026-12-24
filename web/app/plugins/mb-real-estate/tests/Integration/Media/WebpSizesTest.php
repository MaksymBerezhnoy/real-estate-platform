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
	 * The sizes of "photo.jpg" would replace the ones of "photo.webp", so the second file gets another name.
	 *
	 * @return void
	 */
	public function test_same_name_with_another_extension(): void {
		foreach ( array( 'photo.webp', 'photo-1.webp' ) as $file ) {
			touch( "$this->uploads/$file" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_touch -- A temporary file.
		}

		$this->assertSame( 'photo-2.jpg', wp_unique_filename( $this->uploads, 'photo.jpg' ) );
		$this->assertSame( 'photo-2.jpg', wp_unique_filename( $this->uploads, 'photo.JPG' ) );
		$this->assertSame( 'other.jpg', wp_unique_filename( $this->uploads, 'other.jpg' ) );
		$this->assertSame( 'photo.pdf', wp_unique_filename( $this->uploads, 'photo.pdf' ) );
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

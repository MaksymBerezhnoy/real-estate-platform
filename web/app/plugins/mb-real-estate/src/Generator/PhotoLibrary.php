<?php
/**
 * Shared photo library.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use MB\RealEstate\Media\SharedPhotos;
use RuntimeException;

/**
 * Copies the photo set to the uploads directory once and attaches its files to properties.
 */
final class PhotoLibrary {

	/**
	 * Option that caches the image metadata of the imported files.
	 */
	public const OPTION = 'mbre_photo_metadata';

	/**
	 * Imported photos by category.
	 *
	 * @var array<string, array<int, array{file: string, metadata: array<string, mixed>}>>
	 */
	private array $photos = array();

	/**
	 * Constructor.
	 *
	 * @param string $manifest Path to the photo manifest.
	 * @param string $source   Directory with the photo files.
	 */
	public function __construct( private readonly string $manifest, private readonly string $source ) {}

	/**
	 * Checks without writing anything that the import can copy every file it needs.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the manifest or a file is missing, or the files cannot be copied.
	 */
	public function check(): void {
		$cache      = (array) get_option( self::OPTION, array() );
		$is_copying = false;

		foreach ( $this->listed_photos() as $photo ) {
			if ( ! $this->is_imported( $photo, $cache ) ) {
				$this->source_file( $photo['file'] );
				$is_copying = true;
			}
		}

		$directory = $this->directory();

		// The import creates the missing directories in the closest existing one.
		while ( ! file_exists( $directory ) ) {
			$directory = dirname( $directory );
		}

		if ( $is_copying && ! wp_is_writable( $directory ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'The photos cannot be copied: "%s" is not writable.', $directory ) );
		}
	}

	/**
	 * Copies new files to the uploads directory and creates their image sizes.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a file is missing or cannot be processed.
	 */
	public function import(): void {
		$directory = $this->directory();
		$cache     = (array) get_option( self::OPTION, array() );

		wp_mkdir_p( $directory );

		foreach ( $this->listed_photos() as $photo ) {
			$file   = $photo['file'];
			$target = $directory . '/' . $file;

			if ( ! $this->is_imported( $photo, $cache ) ) {
				if ( ! copy( $this->source_file( $file ), $target ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
					throw new RuntimeException( sprintf( 'Photo "%s" cannot be copied to the uploads directory.', $file ) );
				}

				$cache[ $file ] = array(
					'sha256'   => $photo['sha256'],
					'metadata' => $this->create_sizes( $target, $file ),
				);
			}

			$this->photos[ $photo['category'] ][] = array(
				'file'     => $target,
				'metadata' => $cache[ $file ]['metadata'],
			);
		}

		update_option( self::OPTION, $cache, false );
	}

	/**
	 * Returns the number of imported photos by category.
	 *
	 * @return array<string, int>
	 */
	public function available(): array {
		return array_map( 'count', $this->photos );
	}

	/**
	 * Creates the gallery attachments of a property; the first one becomes the featured image.
	 *
	 * @param int                                  $post_id Property ID.
	 * @param array<int, array{0: string, 1: int}> $plan    Category and photo index, in gallery order.
	 * @return void
	 *
	 * @throws RuntimeException When an attachment cannot be saved.
	 */
	public function attach( int $post_id, array $plan ): void {
		$property = get_post( $post_id );

		foreach ( $plan as $order => list( $category, $index ) ) {
			$photo         = $this->photos[ $category ][ $index ];
			$attachment_id = wp_insert_attachment(
				array(
					'post_title'     => $property->post_title,
					// An explicit unique slug: WordPress would otherwise search for a free one on every insert.
					'post_name'      => sprintf( '%s-photo-%02d', $property->post_name, $order + 1 ),
					'post_mime_type' => 'image/jpeg',
					'post_parent'    => $post_id,
					'menu_order'     => $order,
				),
				$photo['file'],
				$post_id,
				true
			);

			if ( is_wp_error( $attachment_id ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( $attachment_id->get_error_message() );
			}

			wp_update_attachment_metadata( $attachment_id, $photo['metadata'] );

			if ( 0 === $order ) {
				set_post_thumbnail( $post_id, $attachment_id );
			}
		}
	}

	/**
	 * Reads the photos of the manifest.
	 *
	 * @return array<int, array<string, string>>
	 *
	 * @throws RuntimeException When the manifest is wrong, or a file name could lead out of the photo directory.
	 */
	private function listed_photos(): array {
		$photos = JsonFile::read( $this->manifest )['photos'] ?? null;

		// A wrong list gives one wrong photo, so both get the same error.
		foreach ( is_array( $photos ) ? $photos : array( null ) as $photo ) {
			foreach ( array( 'file', 'category', 'sha256' ) as $field ) {
				if ( ! is_array( $photo ) || ! is_string( $photo[ $field ] ?? null ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
					throw new RuntimeException( sprintf( 'Photo list "%s" is wrong: every item of "photos" needs a "file", a "category" and a "sha256".', $this->manifest ) );
				}
			}

			$file = $photo['file'];

			// The names "", "." and ".." have no directory part, but are not files.
			if ( basename( $file ) !== $file || '' === trim( $file, '.' ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( sprintf( 'Wrong photo file name "%s" in the photo list: a name without a directory is expected.', $file ) );
			}
		}

		return $photos;
	}

	/**
	 * Checks whether this version of a photo is already in the uploads directory.
	 *
	 * @param array<string, string> $photo Photo from the manifest.
	 * @param array<string, mixed>  $cache Imported photos by file name.
	 * @return bool
	 */
	private function is_imported( array $photo, array $cache ): bool {
		return ( $cache[ $photo['file'] ]['sha256'] ?? '' ) === $photo['sha256'] && is_readable( $this->directory() . '/' . $photo['file'] );
	}

	/**
	 * Returns the directory of the imported files without creating it.
	 *
	 * @return string
	 */
	private function directory(): string {
		return wp_get_upload_dir()['basedir'] . '/' . SharedPhotos::DIRECTORY;
	}

	/**
	 * Returns the path of a file in the photo set.
	 *
	 * @param string $file File name.
	 * @return string
	 *
	 * @throws RuntimeException When the file is missing.
	 */
	private function source_file( string $file ): string {
		$path = $this->source . '/' . $file;

		// A directory is readable too, but cannot be copied.
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Photo "%s" is missing: run bin/download-photos.sh.', $file ) );
		}

		return $path;
	}

	/**
	 * Creates the registered image sizes of a file and returns its attachment metadata.
	 *
	 * @param string $path File path.
	 * @param string $file File name.
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the image cannot be read.
	 */
	private function create_sizes( string $path, string $file ): array {
		$editor = wp_get_image_editor( $path );

		if ( is_wp_error( $editor ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( $editor->get_error_message() );
		}

		$size = $editor->get_size();

		return array(
			'width'    => $size['width'],
			'height'   => $size['height'],
			'file'     => SharedPhotos::DIRECTORY . '/' . $file,
			'filesize' => wp_filesize( $path ),
			'sizes'    => $editor->multi_resize( wp_get_registered_image_subsizes() ),
		);
	}
}

<?php
/**
 * Shared photo library.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Generator;

use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\Media\SharedPhotos;
use MB\RealEstate\Media\WebpSizes;
use RuntimeException;

defined( 'ABSPATH' ) || exit;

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
	 * @var array<string, array<int, array{file: string, alt: array<string, string>, metadata: array<string, mixed>}>>
	 */
	private array $photos = array();

	/**
	 * Constructor.
	 *
	 * @param string   $manifest  Path to the photo manifest.
	 * @param string   $source    Directory with the photo files.
	 * @param string[] $languages Languages of the alternative texts: uk, en or both.
	 */
	public function __construct(
		private readonly string $manifest,
		private readonly string $source,
		private readonly array $languages = array( LanguageSetup::DEFAULT_LANGUAGE ),
	) {}

	/**
	 * Checks without writing anything that the import can copy every file it needs.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the manifest or a file is missing or wrong, or the files cannot be copied.
	 */
	public function check(): void {
		$cache      = (array) get_option( self::OPTION, array() );
		$is_copying = false;

		foreach ( $this->listed_photos() as $photo ) {
			if ( ! $this->is_imported( $photo, $cache ) ) {
				$this->source_file( $photo );
				$this->check_target( $photo['file'] );
				$is_copying = true;
			}
		}

		$directory = $this->directory();

		// The import creates the missing directories in the closest existing one, but not at the end of a broken link.
		while ( ! file_exists( $directory ) && ! is_link( $directory ) ) {
			$directory = dirname( $directory );
		}

		if ( $is_copying && ( ! is_dir( $directory ) || ! wp_is_writable( $directory ) ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'The photos cannot be copied: "%s" is not a writable directory.', $directory ) );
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
				$source = $this->source_file( $photo );

				// If the import stops here, the old entry must not describe the new file.
				unset( $cache[ $file ] );
				update_option( self::OPTION, $cache, false );

				if ( ! copy( $source, $target ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
					throw new RuntimeException( sprintf( 'Photo "%s" cannot be copied to the uploads directory.', $file ) );
				}

				$metadata       = $this->create_sizes( $target, $file );
				$cache[ $file ] = array(
					'sha256'   => $photo['sha256'],
					// A photo that is too small has no sizes.
					'type'     => array_column( $metadata['sizes'], 'mime-type' )[0] ?? WebpSizes::type(),
					'metadata' => $metadata,
				);
				update_option( self::OPTION, $cache, false );
			}

			$this->photos[ $photo['category'] ][] = array(
				'file'     => $target,
				'alt'      => $photo['alt'],
				'metadata' => $cache[ $file ]['metadata'],
			);
		}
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
	 * @param int                                  $post_id  Property ID.
	 * @param array<int, array{0: string, 1: int}> $plan     Category and photo index, in gallery order.
	 * @param string                               $language Language of the alternative texts, one of the constructor.
	 * @return void
	 *
	 * @throws RuntimeException When an attachment or its text cannot be saved.
	 */
	public function attach( int $post_id, array $plan, string $language = LanguageSetup::DEFAULT_LANGUAGE ): void {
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

			// The attachment is new: update_post_meta() would first look for an old value with two more queries.
			if ( false === add_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $photo['alt'][ $language ] ) ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( sprintf( 'The alternative text of photo "%s" cannot be saved.', basename( $photo['file'] ) ) );
			}

			wp_update_attachment_metadata( $attachment_id, $photo['metadata'] );

			if ( 0 === $order ) {
				set_post_thumbnail( $post_id, $attachment_id );
			}
		}
	}

	/**
	 * Reads the photos of the manifest, each with the alternative texts of its category by language.
	 *
	 * @return array<int, array{alt: array<string, string>, file: string, category: string, sha256: string}>
	 *
	 * @throws RuntimeException When the manifest is wrong, or a file name could lead out of the photo directory.
	 */
	private function listed_photos(): array {
		$manifest = JsonFile::read( $this->manifest );
		$photos   = $manifest['photos'] ?? null;
		$names    = array();
		$listed   = array();

		// A wrong or empty list gives one wrong photo, so all of them get the same error.
		foreach ( is_array( $photos ) && array() !== $photos ? $photos : array( null ) as $photo ) {
			foreach ( array( 'file', 'category', 'sha256' ) as $field ) {
				if ( ! is_array( $photo ) || ! is_string( $photo[ $field ] ?? null ) ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
					throw new RuntimeException( sprintf( 'Photo list "%s" is wrong: "photos" must have at least one item, and every item needs a "file", a "category" and a "sha256".', $this->manifest ) );
				}
			}

			$file = $photo['file'];

			// The same rule as in bin/download-photos.sh. One dot: some servers run "x.php.jpg" as a program.
			if ( 1 !== preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]*\.jpg$/D', $file ) ) {
				// JSON, because a terminal obeys control characters.
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( sprintf( 'Wrong photo file name %s in the photo list: letters, digits, "_" and "-" with ".jpg" at the end are expected.', wp_json_encode( $file, JSON_UNESCAPED_SLASHES ) ) );
			}

			// An empty one would equal the missing one of a photo that was never imported.
			if ( 1 !== preg_match( '/^[0-9a-f]{64}$/D', $photo['sha256'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( sprintf( 'Photo "%s" has a wrong checksum in the photo list: 64 hexadecimal digits are expected.', $file ) );
			}

			// On macOS and Windows names that differ only in case are one file.
			$name = strtolower( $file );

			if ( isset( $names[ $name ] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
				throw new RuntimeException( sprintf( 'Photo "%s" is in the photo list twice; upper and lower case are the same here.', $file ) );
			}

			$names[ $name ] = true;

			$texts = array();

			foreach ( $this->languages as $language ) {
				$alt = $manifest['categories'][ $photo['category'] ][ "alt_$language" ] ?? null;
				$alt = is_string( $alt ) ? sanitize_text_field( $alt ) : '';

				if ( '' === $alt ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
					throw new RuntimeException( sprintf( 'Photo category %s has no "alt_%s", the text that says what its photos show, in the "categories" of the photo list.', wp_json_encode( $photo['category'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), $language ) );
				}

				$texts[ $language ] = $alt;
			}

			$listed[] = array( 'alt' => $texts ) + $photo;
		}

		return $listed;
	}

	/**
	 * Checks whether this version of a photo is already in the uploads directory, with sizes of the current type.
	 *
	 * @param array<string, mixed> $photo Photo from the manifest.
	 * @param array<string, mixed> $cache Imported photos by file name.
	 * @return bool
	 */
	private function is_imported( array $photo, array $cache ): bool {
		$path  = $this->directory() . '/' . $photo['file'];
		$entry = $cache[ $photo['file'] ] ?? array();

		// The entries without a type are older than WebP.
		return ( $entry['sha256'] ?? '' ) === $photo['sha256'] && ( $entry['type'] ?? 'image/jpeg' ) === WebpSizes::type() && is_file( $path ) && is_readable( $path );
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
	 * Checks that a file in the uploads directory, if there is one, can be replaced by the photo with its name.
	 *
	 * @param string $file File name.
	 * @return void
	 *
	 * @throws RuntimeException When something else has the name, or the file is read-only.
	 */
	private function check_target( string $file ): void {
		$path = $this->directory() . '/' . $file;

		// A broken link does not "exist", but the copy would follow it.
		if ( ( file_exists( $path ) || is_link( $path ) ) && ( ! is_file( $path ) || ! wp_is_writable( $path ) ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Photo "%s" cannot be copied: "%s" is not a writable file.', $file, $path ) );
		}
	}

	/**
	 * Returns the path of a file in the photo set.
	 *
	 * @param array<string, mixed> $photo Photo from the manifest.
	 * @return string
	 *
	 * @throws RuntimeException When the file is missing, is not the listed version or is not a JPEG image.
	 */
	private function source_file( array $photo ): string {
		$file = $photo['file'];
		$path = $this->source . '/' . $file;

		// A directory is readable too, but cannot be copied.
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Photo "%s" is missing: run bin/download-photos.sh.', $file ) );
		}

		if ( hash_file( 'sha256', $path ) !== $photo['sha256'] ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Photo "%s" is not the one in the photo list: run bin/download-photos.sh.', $file ) );
		}

		// PHP prints a notice when it looks for the type of a file under 12 bytes, or for the size of one that is no image.
		if ( filesize( $path ) < 12 || 'image/jpeg' !== wp_get_image_mime( $path ) || false === wp_getimagesize( $path ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: the CLI command prints the message.
			throw new RuntimeException( sprintf( 'Photo "%s" is not a JPEG image.', $file ) );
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
		// WordPress has two editors, and only one of them may know the type.
		$editor = wp_get_image_editor( $path, array( 'output_mime_type' => WebpSizes::type() ) );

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

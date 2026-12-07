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
	 * Copies new files to the uploads directory and creates their image sizes.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a file is missing or cannot be processed.
	 */
	public function import(): void {
		$directory = wp_upload_dir()['basedir'] . '/' . SharedPhotos::DIRECTORY;
		$cache     = (array) get_option( self::OPTION, array() );

		wp_mkdir_p( $directory );

		foreach ( JsonFile::read( $this->manifest )['photos'] as $photo ) {
			$file   = $photo['file'];
			$target = $directory . '/' . $file;

			if ( ( $cache[ $file ]['sha256'] ?? '' ) !== $photo['sha256'] || ! is_readable( $target ) ) {
				if ( ! is_readable( $this->source . '/' . $file ) || ! copy( $this->source . '/' . $file, $target ) ) {
					throw new RuntimeException( esc_html( sprintf( 'Photo "%s" is missing: run bin/download-photos.sh.', $file ) ) );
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
				throw new RuntimeException( esc_html( $attachment_id->get_error_message() ) );
			}

			wp_update_attachment_metadata( $attachment_id, $photo['metadata'] );

			if ( 0 === $order ) {
				set_post_thumbnail( $post_id, $attachment_id );
			}
		}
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
			throw new RuntimeException( esc_html( $editor->get_error_message() ) );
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

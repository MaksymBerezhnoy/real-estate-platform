<?php
/**
 * Format of the image sizes.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Media;

use MB\RealEstate\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the smaller sizes of a JPEG photo in WebP. The photo itself stays JPEG: link previews need one.
 */
final class WebpSizes implements Service {

	/**
	 * The default of WordPress is 86. With 82 the loss is about the one of its JPEG sizes, and the files are smaller.
	 */
	private const QUALITY = 82;

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'image_editor_output_format', array( $this, 'convert_sizes' ), 10, 2 );
		add_filter( 'wp_editor_set_quality', array( $this, 'set_quality' ), 10, 2 );
		add_filter( 'wp_unique_filename', array( $this, 'keep_names_apart' ), 10, 4 );
	}

	/**
	 * Returns the type that the sizes of a JPEG photo get on this server.
	 *
	 * @return string
	 */
	public static function type(): string {
		return wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ? 'image/webp' : 'image/jpeg';
	}

	/**
	 * Converts a size, which has no file name yet. A call with a name is about the photo itself.
	 *
	 * @param array<string, string> $types Types of the saved files by the type of the photo.
	 * @param string|null           $file  Path of the file, null for a size.
	 * @return array<string, string>
	 */
	public function convert_sizes( array $types, ?string $file ): array {
		return null === $file ? array( 'image/jpeg' => self::type() ) + $types : $types;
	}

	/**
	 * Sets the quality of WebP.
	 *
	 * @param int    $quality Quality from 1 to 100.
	 * @param string $type    Type of the saved file.
	 * @return int
	 */
	public function set_quality( int $quality, string $type ): int {
		return 'image/webp' === $type ? self::QUALITY : $quality;
	}

	/**
	 * Gives a photo a name that no other one has, whatever its extension: their sizes would be the same files.
	 *
	 * WordPress checks this only when the format of the photo itself changes too. It saves an edited HEIC photo as JPEG.
	 *
	 * @param string $name      Unique file name.
	 * @param string $extension Extension with a dot.
	 * @param string $directory Directory.
	 * @param mixed  $callback  Function of the caller that has chosen the name, or null.
	 * @return string
	 */
	public function keep_names_apart( string $name, string $extension, string $directory, mixed $callback ): string {
		$is_photo = in_array( strtolower( $extension ), array( '.jpg', '.jpeg', '.jpe', '.webp', '.heic', '.heif' ), true );

		if ( ! $is_photo || is_callable( $callback ) || ! is_dir( $directory ) ) {
			return $name;
		}

		$files  = (array) scandir( $directory );
		$base   = pathinfo( $name, PATHINFO_FILENAME );
		$free   = $base;
		$number = 0;

		// The photo itself or one of its sizes, such as "photo-300x200.webp".
		while ( array() !== preg_grep( '/^' . preg_quote( $free, '/' ) . '(-\d+x\d+)?\.(jpe?g|jpe|webp|hei[cf])$/i', $files ) ) {
			++$number;
			$free = "$base-$number";
		}

		return $free === $base ? $name : wp_unique_filename( $directory, $free . $extension );
	}
}

<?php
/**
 * Image editor of a server without WebP.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Media;

use WP_Image_Editor_GD;

require_once ABSPATH . 'wp-includes/class-wp-image-editor.php';
require_once ABSPATH . 'wp-includes/class-wp-image-editor-gd.php';

/**
 * The editor of WordPress, but as if the image library of PHP had been built without WebP.
 */
final class JpegEditor extends WP_Image_Editor_GD {

	/**
	 * Checks a type of images.
	 *
	 * @param string $mime_type Type.
	 * @return bool
	 */
	public static function supports_mime_type( $mime_type ) {
		return 'image/webp' !== $mime_type && parent::supports_mime_type( $mime_type );
	}

	/**
	 * Makes it the first editor. The test case restores the filters.
	 *
	 * @param string ...$others Classes of the next editors.
	 * @return void
	 */
	public static function use( string ...$others ): void {
		add_filter( 'wp_image_editors', static fn (): array => array( self::class, ...$others ) );
	}
}

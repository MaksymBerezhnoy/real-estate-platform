<?php
/**
 * Shared photo files.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Media;

use MB\RealEstate\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the photo files that many generated attachments point to.
 */
final class SharedPhotos implements Service {

	/**
	 * Directory of the shared files inside the uploads directory.
	 */
	public const DIRECTORY = 'mbre-photos';

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_delete_file', array( $this, 'keep_shared_file' ) );
	}

	/**
	 * Cancels the deletion of a shared file when one of its attachments is deleted.
	 *
	 * @param mixed $file Path of the file to delete.
	 * @return mixed The path, or an empty string to keep the file.
	 */
	public function keep_shared_file( mixed $file ): mixed {
		$shared = wp_normalize_path( wp_upload_dir()['basedir'] . '/' . self::DIRECTORY . '/' );

		return is_string( $file ) && str_starts_with( wp_normalize_path( $file ), $shared ) ? '' : $file;
	}
}

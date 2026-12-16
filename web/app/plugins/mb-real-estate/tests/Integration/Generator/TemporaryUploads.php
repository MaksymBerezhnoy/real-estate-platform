<?php
/**
 * Temporary uploads directory in integration tests.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Generator;

/**
 * Moves the uploads out of the checkout: the tests run in the directory where the local site keeps its photos.
 */
trait TemporaryUploads {

	/**
	 * Path of the temporary directory.
	 *
	 * @var string
	 */
	private string $uploads;

	/**
	 * Creates the directory. Call it after the parent's set_up(), which restores the filters afterwards.
	 *
	 * @return void
	 */
	private function use_temporary_uploads(): void {
		$this->uploads = get_temp_dir() . uniqid( 'mbre-uploads-' );
		mkdir( $this->uploads ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- A temporary directory.

		add_filter(
			'upload_dir',
			fn ( array $directories ): array => array_merge(
				$directories,
				array(
					'basedir' => $this->uploads,
					'path'    => $this->uploads . $directories['subdir'],
				)
			)
		);
	}

	/**
	 * Deletes the directory with its files.
	 *
	 * @return void
	 */
	private function delete_temporary_uploads(): void {
		$this->rmdir( $this->uploads );
		$this->delete_folders( $this->uploads );
	}
}

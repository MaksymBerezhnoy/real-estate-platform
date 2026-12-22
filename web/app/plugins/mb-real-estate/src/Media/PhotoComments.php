<?php
/**
 * Comments on property photos.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Media;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

/**
 * Closes the comments of property photos: WordPress opens them for every attachment, also when its post takes none.
 */
final class PhotoComments implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'comments_open', array( $this, 'close' ), 10, 2 );
		add_filter( 'pings_open', array( $this, 'close' ), 10, 2 );
	}

	/**
	 * Closes the comments or the pingbacks of a photo attached to a property.
	 *
	 * @param mixed $is_open Whether they are open.
	 * @param mixed $post_id Post ID, 0 when there is no post.
	 * @return mixed False for a property photo, otherwise the given value.
	 */
	public function close( mixed $is_open, mixed $post_id ): mixed {
		$photo = $is_open && is_numeric( $post_id ) && $post_id > 0 ? get_post( (int) $post_id ) : null;

		if ( null === $photo || 'attachment' !== $photo->post_type || $photo->post_parent <= 0 ) {
			return $is_open;
		}

		return Property::POST_TYPE === get_post_type( $photo->post_parent ) ? false : $is_open;
	}
}

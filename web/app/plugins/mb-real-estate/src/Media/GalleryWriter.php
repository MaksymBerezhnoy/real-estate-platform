<?php
/**
 * Gallery writer.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Media;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Saves a new list of photos of a property: attachment parents, order and the featured image.
 */
final class GalleryWriter {

	/**
	 * Checks that every photo of a list may belong to the property.
	 *
	 * @param int        $post_id  Property ID, 0 for a property that does not exist yet.
	 * @param array<int> $ids      Attachment IDs in gallery order.
	 * @param int|null   $featured Featured image that the request ends with, null for the stored one.
	 * @return WP_Error|null The first problem, or null for a valid list.
	 */
	public function validate( int $post_id, array $ids, ?int $featured = null ): ?WP_Error {
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->error( __( 'You cannot change the photos of this property.', 'mb-real-estate' ), 403 );
		}

		$featured ??= $post_id > 0 ? (int) get_post_thumbnail_id( $post_id ) : 0;

		foreach ( array_values( $ids ) as $position => $id ) {
			$attachment = get_post( $id );
			$is_image   = $attachment instanceof WP_Post && 'attachment' === $attachment->post_type && wp_attachment_is_image( $attachment );

			// The featured image may stay in the list without being attached: it belongs to another post or user.
			$kept_featured = $id === $featured && $is_image && ! $this->can_attach( $attachment, $post_id );

			// The right to edit the property covers the photos attached to it. Any other photo needs its own,
			// checked first and also for a missing ID: nothing else is told about posts the user cannot edit.
			if ( ! $kept_featured && ! $this->is_attached( $attachment, $post_id ) && ! current_user_can( 'edit_post', $id ) ) {
				/* translators: %d: attachment ID. */
				return $this->error( sprintf( __( 'You cannot use the attachment %d.', 'mb-real-estate' ), $id ) );
			}

			if ( ! $is_image ) {
				/* translators: %d: attachment ID. */
				return $this->error( sprintf( __( 'The attachment %d is not an image.', 'mb-real-estate' ), $id ) );
			}

			if ( $kept_featured && 0 !== $position ) {
				/* translators: %d: attachment ID. */
				return $this->error( sprintf( __( 'The image %d cannot be attached to this property, so it can only stay the main photo.', 'mb-real-estate' ), $id ) );
			}

			if ( ! $kept_featured && ! $this->can_attach( $attachment, $post_id ) ) {
				/* translators: %d: attachment ID. */
				return $this->error( sprintf( __( 'The image %d belongs to another post.', 'mb-real-estate' ), $id ) );
			}
		}

		return null;
	}

	/**
	 * Attaches the listed photos in their order, detaches the other photos and sets the featured image.
	 *
	 * Nothing changes when the list is invalid. Attachments are never deleted. A featured image that cannot be
	 * attached keeps its parent.
	 *
	 * @param int        $post_id Property ID.
	 * @param array<int> $ids     Attachment IDs in gallery order.
	 * @return WP_Error|null
	 */
	public function save( int $post_id, array $ids ): ?WP_Error {
		$ids   = array_values( array_unique( $ids ) );
		$error = $this->validate( $post_id, $ids );

		if ( null !== $error ) {
			return $error;
		}

		// Parent and order by attachment ID: first the photos to detach, then the list.
		$changes = array();

		foreach ( PropertyPhotos::find( $post_id ) as $id ) {
			if ( ! in_array( $id, $ids, true ) && wp_get_post_parent_id( $id ) === $post_id ) {
				$changes[ $id ] = array( 0, 0 );
			}
		}

		foreach ( $ids as $position => $id ) {
			if ( $this->can_attach( get_post( $id ), $post_id ) ) {
				$changes[ $id ] = array( $post_id, $position );
			}
		}

		foreach ( $changes as $id => list( $parent_id, $order ) ) {
			$error = $this->update( $id, $parent_id, $order );

			if ( null !== $error ) {
				return $error;
			}
		}

		$featured = (int) get_post_thumbnail_id( $post_id );

		if ( array() === $ids ) {
			delete_post_thumbnail( $post_id );
		} elseif ( $ids[0] !== $featured ) {
			set_post_thumbnail( $post_id, $ids[0] );
		}

		return null;
	}

	/**
	 * Checks whether an attachment is attached to the property.
	 *
	 * @param WP_Post|null $attachment Attachment.
	 * @param int          $post_id    Property ID, 0 for a new property.
	 * @return bool
	 */
	private function is_attached( ?WP_Post $attachment, int $post_id ): bool {
		return $post_id > 0 && null !== $attachment && $post_id === $attachment->post_parent;
	}

	/**
	 * Checks whether an attachment is or may be attached to the property: an unattached one needs the right to edit it.
	 *
	 * @param WP_Post|null $attachment Attachment.
	 * @param int          $post_id    Property ID, 0 for a new property.
	 * @return bool
	 */
	private function can_attach( ?WP_Post $attachment, int $post_id ): bool {
		if ( null === $attachment ) {
			return false;
		}

		return $this->is_attached( $attachment, $post_id ) || ( 0 === $attachment->post_parent && current_user_can( 'edit_post', $attachment->ID ) );
	}

	/**
	 * Sets the parent and the order of an attachment, if they differ.
	 *
	 * @param int $id        Attachment ID.
	 * @param int $parent_id Parent post ID, 0 to detach.
	 * @param int $order     Place in the gallery.
	 * @return WP_Error|null
	 */
	private function update( int $id, int $parent_id, int $order ): ?WP_Error {
		$attachment = get_post( $id );

		if ( ! $attachment instanceof WP_Post || ( $parent_id === $attachment->post_parent && $order === $attachment->menu_order ) ) {
			return null;
		}

		$result = wp_update_post(
			array(
				'ID'          => $id,
				'post_parent' => $parent_id,
				'menu_order'  => $order,
			),
			true
		);

		return is_wp_error( $result ) ? $result : null;
	}

	/**
	 * Builds a validation error.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private function error( string $message, int $status = 400 ): WP_Error {
		return new WP_Error( 'mbre_invalid_photos', $message, array( 'status' => $status ) );
	}
}

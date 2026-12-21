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

/**
 * Saves a new list of photos of a property: attachment parents, order and the featured image.
 */
final class GalleryWriter {

	/**
	 * Checks that every photo of a list may belong to the property.
	 *
	 * @param int        $post_id  Property ID, 0 for a property that does not exist yet.
	 * @param array<int> $ids      Attachment IDs in gallery order.
	 * @param int|null   $featured Featured image that the list is saved with, null for the stored one.
	 * @return WP_Error|null The first problem, or null for a valid list.
	 */
	public function validate( int $post_id, array $ids, ?int $featured = null ): ?WP_Error {
		if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
			return $this->error( __( 'You cannot change the photos of this property.', 'mb-real-estate' ), 403 );
		}

		$stored     = $post_id > 0 ? (int) get_post_thumbnail_id( $post_id ) : 0;
		$featured ??= $stored;

		foreach ( array_values( $ids ) as $position => $id ) {
			$attachment = get_post( $id );
			$in_gallery = $post_id > 0 && $attachment instanceof WP_Post && ( $post_id === $attachment->post_parent || $id === $stored );

			// The right to edit the property covers the photos already in its gallery. An added photo needs its own,
			// checked first and also for a missing ID: nothing else is told about posts the user cannot edit.
			if ( ! $in_gallery && ! current_user_can( 'edit_post', $id ) ) {
				/* translators: %d: attachment ID. */
				return $this->error( sprintf( __( 'You cannot use the attachment %d.', 'mb-real-estate' ), $id ) );
			}

			if ( ! $attachment instanceof WP_Post || 'attachment' !== $attachment->post_type || ! wp_attachment_is_image( $attachment ) ) {
				/* translators: %d: attachment ID. */
				return $this->error( sprintf( __( 'The attachment %d is not an image.', 'mb-real-estate' ), $id ) );
			}

			if ( ! $this->is_attached_elsewhere( $attachment, $post_id ) ) {
				continue;
			}

			// The featured image may come from another post. It stays where it is, so it can only stay featured.
			if ( $id !== $featured ) {
				/* translators: %d: attachment ID. */
				return $this->error( sprintf( __( 'The image %d belongs to another post.', 'mb-real-estate' ), $id ) );
			}

			if ( 0 !== $position ) {
				/* translators: %d: attachment ID. */
				return $this->error( sprintf( __( 'The image %d belongs to another post, so it can only stay the main photo.', 'mb-real-estate' ), $id ) );
			}
		}

		return null;
	}

	/**
	 * Attaches the listed photos in their order, detaches the other photos and sets the featured image.
	 *
	 * Nothing changes when the list is invalid. Attachments are never deleted.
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
			$attachment = get_post( $id );

			if ( $attachment instanceof WP_Post && ! $this->is_attached_elsewhere( $attachment, $post_id ) ) {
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
	 * Checks whether an attachment belongs to a post other than the property.
	 *
	 * @param WP_Post $attachment Attachment.
	 * @param int     $post_id    Property ID.
	 * @return bool
	 */
	private function is_attached_elsewhere( WP_Post $attachment, int $post_id ): bool {
		return 0 !== $attachment->post_parent && $post_id !== $attachment->post_parent;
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

<?php
/**
 * Photos REST field.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Media;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use stdClass;
use WP_Error;
use WP_Post;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the photo list to the property REST endpoint for the editor's photos panel.
 */
final class PhotosField implements Service {

	public const NAME = 'mbre_photos';

	/**
	 * Most photos a property can have.
	 */
	public const MAX_PHOTOS = 50;

	/**
	 * Constructor.
	 *
	 * @param GalleryWriter $writer Gallery writer.
	 */
	public function __construct( private readonly GalleryWriter $writer ) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_field' ) );
		add_filter( 'rest_pre_insert_' . Property::POST_TYPE, array( $this, 'validate' ), 10, 2 );
	}

	/**
	 * Registers the field.
	 *
	 * @return void
	 */
	public function register_field(): void {
		register_rest_field(
			Property::POST_TYPE,
			self::NAME,
			array(
				'get_callback'    => array( $this, 'get' ),
				'update_callback' => array( $this, 'update' ),
				'schema'          => array(
					'description' => __( 'Photo attachment IDs in gallery order. The first one is the featured image.', 'mb-real-estate' ),
					'type'        => 'array',
					'items'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'uniqueItems' => true,
					'maxItems'    => self::MAX_PHOTOS,
					'context'     => array( 'edit' ),
				),
			)
		);
	}

	/**
	 * Returns the photos as the gallery shows them.
	 *
	 * @param array<string, mixed> $post Prepared property data.
	 * @return list<int>
	 */
	public function get( array $post ): array {
		// The controller keeps the ID in the data even when _fields leaves it out of the response.
		return PropertyPhotos::find( (int) $post['id'] );
	}

	/**
	 * Saves the photos. WordPress calls it after the property and its featured_media are saved.
	 *
	 * @param array<int> $ids  Attachment IDs in gallery order.
	 * @param WP_Post    $post Property.
	 * @return WP_Error|null
	 */
	public function update( array $ids, WP_Post $post ): ?WP_Error {
		return $this->writer->save( $post->ID, $ids );
	}

	/**
	 * Rejects an invalid photo list before the property is saved, so a failed request changes nothing.
	 *
	 * WordPress runs it after the permission check, for an update, a new property and an autosave.
	 *
	 * @param stdClass|WP_Error $prepared_post Post data to save.
	 * @param WP_REST_Request   $request       Request.
	 * @return stdClass|WP_Error
	 */
	public function validate( stdClass|WP_Error $prepared_post, WP_REST_Request $request ): stdClass|WP_Error {
		$ids = $request->get_param( self::NAME );

		if ( is_wp_error( $prepared_post ) || ! is_array( $ids ) ) {
			return $prepared_post;
		}

		// WordPress sets featured_media before the field is saved, so the list is checked against it.
		$featured = $request->has_param( 'featured_media' ) ? (int) $request->get_param( 'featured_media' ) : null;

		return $this->writer->validate( (int) $request->get_param( 'id' ), $ids, $featured ) ?? $prepared_post;
	}
}

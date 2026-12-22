<?php
/**
 * Photos of password-protected properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Media;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Rest\PasswordAccess;
use WP_Error;
use WP_Post;
use WP_REST_Attachments_Controller;
use WP_REST_Request;

/**
 * Hides the photos of a protected property where WordPress checks only the status of the property.
 */
final class ProtectedPhotos implements Service {

	/**
	 * Constructor.
	 *
	 * @param PasswordAccess $access Access to protected properties.
	 */
	public function __construct( private readonly PasswordAccess $access ) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'rest_attachment_query', array( $this, 'filter_collection' ), 10, 2 );
		add_filter( 'rest_request_before_callbacks', array( $this, 'check_single' ), 10, 3 );
		add_filter( 'has_post_thumbnail', array( $this, 'hide_thumbnail' ), 10, 2 );
	}

	/**
	 * Leaves the photos of hidden properties out of the media collection.
	 *
	 * @param array<string, mixed> $args    Query arguments.
	 * @param WP_REST_Request      $request Request.
	 * @return array<string, mixed>
	 */
	public function filter_collection( array $args, WP_REST_Request $request ): array {
		return $this->access->exclude_hidden( $args, 'post_parent', $request );
	}

	/**
	 * Refuses to read one photo of a hidden property.
	 *
	 * The filter of the prepared response is too late: the controller does not expect an error there.
	 *
	 * @param mixed                $response Response so far.
	 * @param array<string, mixed> $handler  Matched route handler.
	 * @param WP_REST_Request      $request  Request.
	 * @return mixed
	 */
	public function check_single( mixed $response, array $handler, WP_REST_Request $request ): mixed {
		$callback = $handler['callback'] ?? null;

		if ( is_wp_error( $response ) || ! is_array( $callback ) || ! $callback[0] instanceof WP_REST_Attachments_Controller || 'get_item' !== $callback[1] ) {
			return $response;
		}

		$photo    = get_post( (int) $request['id'] );
		$property = $photo instanceof WP_Post && $photo->post_parent > 0 ? get_post( $photo->post_parent ) : null;

		if ( ! $property instanceof WP_Post ) {
			return $response;
		}

		if ( $this->access->is_hidden( $property, $request ) ) {
			return new WP_Error(
				'rest_forbidden',
				__( 'This photo belongs to a password-protected property.', 'mb-real-estate' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		// The controller compares the password with that of the photo itself, which has none, and answers 403.
		if ( $this->access->has_password( $property, $request ) ) {
			unset( $request['password'] );
		}

		return $response;
	}

	/**
	 * Hides the featured photo from the oEmbed response and the embed page, which do not check the password.
	 *
	 * @param bool             $has_thumbnail Whether the post has a featured image.
	 * @param int|WP_Post|null $post          Post, null for the global one.
	 * @return bool
	 */
	public function hide_thumbnail( bool $has_thumbnail, int|WP_Post|null $post ): bool {
		return $has_thumbnail && ( Property::POST_TYPE !== get_post_type( $post ) || ! post_password_required( $post ) );
	}
}

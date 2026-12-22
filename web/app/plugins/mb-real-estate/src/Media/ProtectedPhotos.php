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

defined( 'ABSPATH' ) || exit;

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
		add_filter( 'rest_request_before_callbacks', array( $this, 'accept_password' ), 10, 3 );
		add_filter( 'rest_dispatch_request', array( $this, 'refuse_photo' ), 10, 4 );
		add_filter( 'has_post_thumbnail', array( $this, 'hide_thumbnail' ), 10, 2 );
		add_filter( 'is_post_embeddable', array( $this, 'refuse_embed' ), 10, 2 );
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
	 * Lets the password of a property open its photo.
	 *
	 * The controller compares the password with that of the photo itself, which has none, and answers 403.
	 *
	 * @param mixed                $response Response so far. Returned as is.
	 * @param array<string, mixed> $handler  Matched route handler.
	 * @param WP_REST_Request      $request  Request.
	 * @return mixed
	 */
	public function accept_password( mixed $response, array $handler, WP_REST_Request $request ): mixed {
		$property = $this->is_photo_route( $handler ) ? $this->property_of( get_post( (int) $request['id'] ) ) : null;

		if ( null !== $property && $this->access->has_password( $property, $request ) ) {
			$this->access->remember_password( null, $property, $request );
			unset( $request['password'] );
		}

		return $response;
	}

	/**
	 * Refuses to read one photo of a hidden property.
	 *
	 * It runs after the checks of the controller and answers with the same status and body as for a photo of a draft.
	 * The "Allow" header still differs, because WordPress takes it from those checks.
	 *
	 * @param mixed                $result  Result so far, null to run the callback.
	 * @param WP_REST_Request      $request Request.
	 * @param string               $route   Matched route. Unused.
	 * @param array<string, mixed> $handler Matched route handler.
	 * @return mixed
	 */
	public function refuse_photo( mixed $result, WP_REST_Request $request, string $route, array $handler ): mixed {
		$property = $this->is_photo_route( $handler ) ? $this->property_of( get_post( (int) $request['id'] ) ) : null;

		if ( null === $property || ! $this->access->is_hidden( $property, $request ) ) {
			return $result;
		}

		return new WP_Error(
			'rest_forbidden',
			// phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- The text of WordPress on purpose, with its translation.
			__( 'Sorry, you are not allowed to do that.' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Refuses the oEmbed data of a photo while its property asks for a password.
	 *
	 * @param bool    $is_embeddable Whether the post can be embedded.
	 * @param WP_Post $post          Post.
	 * @return bool
	 */
	public function refuse_embed( bool $is_embeddable, WP_Post $post ): bool {
		$property = $this->property_of( $post );

		return $is_embeddable && ( null === $property || ! post_password_required( $property ) );
	}

	/**
	 * Hides the featured photo from the oEmbed data and the embed page of a property, which do not check the password.
	 *
	 * @param bool             $has_thumbnail Whether the post has a featured image.
	 * @param int|WP_Post|null $post          Post, null for the global one.
	 * @return bool
	 */
	public function hide_thumbnail( bool $has_thumbnail, int|WP_Post|null $post ): bool {
		return $has_thumbnail && ( Property::POST_TYPE !== get_post_type( $post ) || ! post_password_required( $post ) );
	}

	/**
	 * Checks whether a route reads one attachment.
	 *
	 * @param array<string, mixed> $handler Matched route handler.
	 * @return bool
	 */
	private function is_photo_route( array $handler ): bool {
		$callback = $handler['callback'] ?? null;

		return is_array( $callback ) && $callback[0] instanceof WP_REST_Attachments_Controller && 'get_item' === $callback[1];
	}

	/**
	 * Returns the property that a photo is attached to.
	 *
	 * @param WP_Post|null $photo Attachment.
	 * @return WP_Post|null Null when it is not a photo of a property.
	 */
	private function property_of( ?WP_Post $photo ): ?WP_Post {
		// get_post( 0 ) would return the global post.
		$parent = null !== $photo && 'attachment' === $photo->post_type && $photo->post_parent > 0 ? get_post( $photo->post_parent ) : null;

		return $parent instanceof WP_Post && Property::POST_TYPE === $parent->post_type ? $parent : null;
	}
}

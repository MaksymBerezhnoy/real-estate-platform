<?php
/**
 * Property meta registration.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Meta;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Registers typed property meta and exposes it in the REST API.
 */
final class PropertyMeta implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_filter( 'rest_prepare_' . Property::POST_TYPE, array( $this, 'hide_protected_fields' ), 10, 3 );
	}

	/**
	 * Registers every meta key of the property post type.
	 *
	 * @return void
	 */
	public function register_meta(): void {
		foreach ( MetaKey::cases() as $key ) {
			register_post_meta(
				Property::POST_TYPE,
				$key->value,
				array(
					'type'              => $key->type(),
					'description'       => $key->description(),
					'single'            => true,
					'default'           => $key->default(),
					'sanitize_callback' => array( $key, 'sanitize' ),
					'auth_callback'     => array( $this, 'can_edit' ),
					'show_in_rest'      => array(
						'schema' => $key->schema(),
					),
				)
			);
		}
	}

	/**
	 * Checks whether the current user may edit the meta of a property.
	 *
	 * @param bool   $allowed  Whether the user can edit the meta. Unused.
	 * @param string $meta_key Meta key. Unused.
	 * @param int    $post_id  Property ID.
	 * @return bool
	 */
	public function can_edit( bool $allowed, string $meta_key, int $post_id ): bool {
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Removes the meta, the terms and the featured photo from a REST response that hides the content behind a password.
	 *
	 * @param mixed           $response Response of the posts controller.
	 * @param WP_Post         $post     Property.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function hide_protected_fields( mixed $response, WP_Post $post, WP_REST_Request $request ): mixed {
		if ( ! $response instanceof WP_REST_Response || ! $this->is_content_hidden( $post, $request ) ) {
			return $response;
		}

		$data = $response->get_data();

		if ( ! is_array( $data ) ) {
			return $response;
		}

		if ( isset( $data['meta'] ) ) {
			$meta = array_diff_key( (array) $data['meta'], array_flip( array_column( MetaKey::cases(), 'value' ) ) );

			// An empty array would be encoded as a JSON list, while the schema describes an object.
			$data['meta'] = array() === $meta ? (object) array() : $meta;
		}

		$empty = array(
			'class_list'     => array(),
			'featured_media' => 0,
		);

		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			$empty[ $taxonomy->rest_base ? $taxonomy->rest_base : $taxonomy->name ] = array();
		}

		// Only the fields that the request asked for.
		$response->set_data( array_replace( $data, array_intersect_key( $empty, $data ) ) );
		$response->remove_link( 'https://api.w.org/featuredmedia' );

		return $response;
	}

	/**
	 * Checks whether the posts controller hides the content of a property for this request.
	 *
	 * @param WP_Post         $post    Property.
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private function is_content_hidden( WP_Post $post, WP_REST_Request $request ): bool {
		if ( '' === $post->post_password ) {
			return false;
		}

		$controller = get_post_type_object( $post->post_type )?->get_rest_controller();

		// Without the posts controller there is no rule to follow: hiding is the safe side.
		if ( ! $controller instanceof \WP_REST_Posts_Controller ) {
			return true;
		}

		// A visitor who entered the password on the site has the cookie that post_password_required() checks.
		return ! $controller->can_access_password_content( $post, $request ) && post_password_required( $post );
	}
}

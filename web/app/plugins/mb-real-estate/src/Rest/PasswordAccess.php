<?php
/**
 * Access to password-protected properties in the REST API.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Rest;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_Post;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Tells which protected properties a request may not look into.
 */
final class PasswordAccess implements Service {

	/**
	 * Properties whose password this HTTP request has supplied, by ID.
	 *
	 * Requests for embedded terms and photos do not repeat the password of the outer request.
	 *
	 * @var array<int, true>
	 */
	private array $opened = array();

	/**
	 * Passwords that the cookie of the visitor does not match, by cookie and password.
	 *
	 * A check costs thousands of hash rounds, and only refusals are kept, so sharing them cannot open anything.
	 *
	 * @var array<string, true>
	 */
	private array $refused = array();

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'rest_prepare_' . Property::POST_TYPE, array( $this, 'remember_password' ), 10, 3 );
	}

	/**
	 * Remembers a property that was requested with its password.
	 *
	 * @param mixed           $response Response. Returned as is.
	 * @param WP_Post         $post     Property.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function remember_password( mixed $response, WP_Post $post, WP_REST_Request $request ): mixed {
		if ( $this->has_password( $post, $request ) ) {
			$this->opened[ $post->ID ] = true;
		}

		return $response;
	}

	/**
	 * Checks whether a post is a protected property that the requester can neither edit nor open.
	 *
	 * @param WP_Post         $post    Post.
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function is_hidden( WP_Post $post, WP_REST_Request $request ): bool {
		return Property::POST_TYPE === $post->post_type
			&& '' !== $post->post_password
			&& ! isset( $this->opened[ $post->ID ] )
			&& ! $this->has_password( $post, $request )
			&& ! current_user_can( 'edit_post', $post->ID )
			&& ! $this->has_cookie( $post );
	}

	/**
	 * Checks whether the request has the password of a protected property.
	 *
	 * @param WP_Post         $post    Property.
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	public function has_password( WP_Post $post, WP_REST_Request $request ): bool {
		$password = $request['password'];

		return '' !== $post->post_password && is_string( $password ) && hash_equals( $post->post_password, $password );
	}

	/**
	 * Checks whether the visitor has entered the password of a protected property on the site.
	 *
	 * @param WP_Post $post Property.
	 * @return bool
	 */
	private function has_cookie( WP_Post $post ): bool {
		// Defined at run time by wp_cookie_constants(), so static analysis cannot see the constant.
		$cookie = sanitize_text_field( wp_unslash( $_COOKIE[ 'wp-postpass_' . constant( 'COOKIEHASH' ) ] ?? '' ) );
		$key    = $cookie . ' ' . $post->post_password;

		if ( isset( $this->refused[ $key ] ) ) {
			return false;
		}

		if ( post_password_required( $post ) ) {
			$this->refused[ $key ] = true;

			return false;
		}

		return true;
	}

	/**
	 * Leaves the hidden properties, or their children, out of a collection query, so that the totals are right too.
	 *
	 * @param array<string, mixed> $args    Query arguments.
	 * @param string               $field   Argument with the property ID: "post" or "post_parent".
	 * @param WP_REST_Request      $request Request.
	 * @return array<string, mixed>
	 */
	public function exclude_hidden( array $args, string $field, WP_REST_Request $request ): array {
		$hidden = $this->hidden_ids( $request );

		if ( array() === $hidden ) {
			return $args;
		}

		// WP_Query ignores "not in" next to "in".
		if ( empty( $args[ $field . '__in' ] ) ) {
			$args[ $field . '__not_in' ] = array( ...( $args[ $field . '__not_in' ] ?? array() ), ...$hidden );

			return $args;
		}

		// WP_Query makes the IDs absolute after this filter: "-5" would pass here and find 5 there.
		$args[ $field . '__in' ] = array_diff( wp_parse_id_list( $args[ $field . '__in' ] ), $hidden );

		// An empty list would mean "any".
		if ( array() === $args[ $field . '__in' ] ) {
			$args['post__in'] = array( 0 );
		}

		return $args;
	}

	/**
	 * Returns the IDs of the published properties that the request may not look into.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return list<int>
	 */
	private function hidden_ids( WP_REST_Request $request ): array {
		$ids = $this->protected_ids();

		_prime_post_caches( $ids, false, false );

		$is_hidden = function ( int $id ) use ( $request ): bool {
			$post = get_post( $id );

			// The cached list may have a property that was deleted past WordPress.
			return null !== $post && $this->is_hidden( $post, $request );
		};

		return array_values( array_filter( $ids, $is_hidden ) );
	}

	/**
	 * Returns the IDs of the published properties with a password, kept in the object cache until a post changes.
	 *
	 * @return list<int>
	 */
	private function protected_ids(): array {
		global $wpdb;

		$key = 'mbre_protected_ids:' . wp_cache_get_last_changed( 'posts' );
		$ids = wp_cache_get( $key, 'post-queries' );

		if ( ! is_array( $ids ) ) {
			// LENGTH(), as in Property::public_sql(): the "has_password" of WP_Query takes a password of spaces for none.
			$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND LENGTH(post_password) > 0", Property::POST_TYPE ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WP_Query cannot compare the length.

			wp_cache_set( $key, $ids, 'post-queries', DAY_IN_SECONDS );
		}

		return $ids;
	}
}

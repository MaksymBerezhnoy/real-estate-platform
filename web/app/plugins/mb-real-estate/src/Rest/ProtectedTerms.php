<?php
/**
 * Terms of password-protected properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Rest;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the terms of a protected property out of the term routes, the filters by a term and the post classes.
 */
final class ProtectedTerms implements Service {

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
		// After the taxonomies.
		add_action( 'init', array( $this, 'watch_term_routes' ), 20 );
		add_filter( 'rest_' . Property::POST_TYPE . '_query', array( $this, 'filter_properties' ), 10, 2 );
		add_filter( 'post_class_taxonomies', array( $this, 'filter_post_classes' ), 10, 4 );
	}

	/**
	 * Hooks into the collection route of every taxonomy of the property.
	 *
	 * @return void
	 */
	public function watch_term_routes(): void {
		foreach ( get_object_taxonomies( Property::POST_TYPE ) as $taxonomy ) {
			add_filter( "rest_{$taxonomy}_query", array( $this, 'filter_terms' ), 10, 2 );
		}
	}

	/**
	 * Finds no terms for a hidden property.
	 *
	 * @param array<string, mixed> $args    Term query arguments.
	 * @param WP_REST_Request      $request Request.
	 * @return array<string, mixed>
	 */
	public function filter_terms( array $args, WP_REST_Request $request ): array {
		$post = empty( $args['post'] ) ? null : get_post( $args['post'] );

		if ( null !== $post && $this->access->is_hidden( $post, $request ) ) {
			$args['include'] = array( 0 );
		}

		return $args;
	}

	/**
	 * Leaves hidden properties out of a collection filtered by terms: finding one there would name its term.
	 *
	 * @param array<string, mixed> $args    Query arguments.
	 * @param WP_REST_Request      $request Request.
	 * @return array<string, mixed>
	 */
	public function filter_properties( array $args, WP_REST_Request $request ): array {
		return empty( $args['tax_query'] ) ? $args : $this->access->exclude_hidden( $args, 'post', $request );
	}

	/**
	 * Leaves the terms out of the post classes in the markup while the property asks for a password.
	 *
	 * @param string[] $taxonomies  Taxonomies to print.
	 * @param int      $post_id     Post ID.
	 * @param string[] $classes     Classes so far. Unused.
	 * @param string[] $extra_class Classes added by the caller.
	 * @return string[]
	 */
	public function filter_post_classes( array $taxonomies, int $post_id, array $classes, array $extra_class ): array {
		// The field class_list, the only caller without a class, is emptied by PropertyMeta, which knows the request.
		if ( Property::POST_TYPE !== get_post_type( $post_id ) || ( array() === $extra_class && wp_is_rest_endpoint() ) ) {
			return $taxonomies;
		}

		return post_password_required( $post_id ) ? array() : $taxonomies;
	}
}

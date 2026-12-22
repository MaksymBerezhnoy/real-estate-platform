<?php
/**
 * Property post type.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\PostTypes;

use MB\RealEstate\Contracts\Service;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the property post type.
 */
final class Property implements Service {

	public const POST_TYPE = 'mbre_property';

	/**
	 * Checks that a post is a property that everybody sees: published, without a password.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function is_public( WP_Post $post ): bool {
		return self::is_published( $post ) && '' === $post->post_password;
	}

	/**
	 * Checks that a post is a published property and its password, if any, does not stop this visitor.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	public static function is_viewable( WP_Post $post ): bool {
		return self::is_published( $post ) && ! post_password_required( $post );
	}

	/**
	 * Returns is_public() as an SQL condition with its values already bound.
	 *
	 * @param string $table Name or alias of the posts table in the query.
	 * @return string
	 */
	public static function public_sql( string $table ): string {
		global $wpdb;

		// LENGTH(), because a password of spaces equals an empty string in most collations.
		return $wpdb->prepare( "%i.post_type = %s AND %i.post_status = 'publish' AND LENGTH(%i.post_password) = 0", $table, self::POST_TYPE, $table, $table );
	}

	/**
	 * Checks the part of the rule that does not depend on the password.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	private static function is_published( WP_Post $post ): bool {
		return self::POST_TYPE === $post->post_type && 'publish' === $post->post_status;
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_post_type' ) );
	}

	/**
	 * Registers the post type.
	 *
	 * @return void
	 */
	public function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'               => __( 'Properties', 'mb-real-estate' ),
					'singular_name'      => __( 'Property', 'mb-real-estate' ),
					'add_new_item'       => __( 'Add New Property', 'mb-real-estate' ),
					'edit_item'          => __( 'Edit Property', 'mb-real-estate' ),
					'new_item'           => __( 'New Property', 'mb-real-estate' ),
					'view_item'          => __( 'View Property', 'mb-real-estate' ),
					'search_items'       => __( 'Search Properties', 'mb-real-estate' ),
					'not_found'          => __( 'No properties found.', 'mb-real-estate' ),
					'not_found_in_trash' => __( 'No properties found in Trash.', 'mb-real-estate' ),
					'all_items'          => __( 'All Properties', 'mb-real-estate' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'rest_base'    => 'properties',
				'has_archive'  => 'properties',
				'rewrite'      => array(
					'slug'       => 'property',
					'with_front' => false,
				),
				'menu_icon'    => 'dashicons-admin-home',
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail', 'revisions', 'custom-fields' ),
			)
		);
	}
}

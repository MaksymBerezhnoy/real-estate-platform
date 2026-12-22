<?php
/**
 * Feature taxonomy.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Taxonomies;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the feature taxonomy: balcony, parking, shelter and other amenities.
 */
final class Feature implements Service {

	public const TAXONOMY = 'mbre_feature';

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_taxonomy' ) );
	}

	/**
	 * Registers the taxonomy.
	 *
	 * @return void
	 */
	public function register_taxonomy(): void {
		register_taxonomy(
			self::TAXONOMY,
			Property::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Features', 'mb-real-estate' ),
					'singular_name' => __( 'Feature', 'mb-real-estate' ),
					'search_items'  => __( 'Search Features', 'mb-real-estate' ),
					'all_items'     => __( 'All Features', 'mb-real-estate' ),
					'edit_item'     => __( 'Edit Feature', 'mb-real-estate' ),
					'add_new_item'  => __( 'Add New Feature', 'mb-real-estate' ),
					'not_found'     => __( 'No features found.', 'mb-real-estate' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_in_rest'      => true,
				'rest_base'         => 'features',
				'show_admin_column' => false,
				'rewrite'           => array(
					'slug'       => 'feature',
					'with_front' => false,
				),
			)
		);
	}
}

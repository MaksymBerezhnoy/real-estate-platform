<?php
/**
 * Agency taxonomy.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Taxonomies;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_Term;

/**
 * Registers the agency taxonomy: the agency that lists a property.
 */
final class Agency implements Service {

	public const TAXONOMY = 'mbre_agency';

	/**
	 * Returns the agency of a property. Of several agencies the oldest one, with the lowest ID, wins,
	 * as in the search index.
	 *
	 * @param int $post_id Property ID.
	 * @return WP_Term|null
	 */
	public static function of_property( int $post_id ): ?WP_Term {
		$terms = get_the_terms( $post_id, self::TAXONOMY );

		if ( ! is_array( $terms ) || array() === $terms ) {
			return null;
		}

		usort( $terms, static fn ( WP_Term $a, WP_Term $b ): int => $a->term_id <=> $b->term_id );

		return $terms[0];
	}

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
					'name'          => __( 'Agencies', 'mb-real-estate' ),
					'singular_name' => __( 'Agency', 'mb-real-estate' ),
					'search_items'  => __( 'Search Agencies', 'mb-real-estate' ),
					'all_items'     => __( 'All Agencies', 'mb-real-estate' ),
					'edit_item'     => __( 'Edit Agency', 'mb-real-estate' ),
					'add_new_item'  => __( 'Add New Agency', 'mb-real-estate' ),
					'not_found'     => __( 'No agencies found.', 'mb-real-estate' ),
				),
				'public'            => true,
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'rest_base'         => 'agencies',
				'show_admin_column' => true,
				'rewrite'           => array(
					'slug'       => 'agency',
					'with_front' => false,
				),
			)
		);
	}
}

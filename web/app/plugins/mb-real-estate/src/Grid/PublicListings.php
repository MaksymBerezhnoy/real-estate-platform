<?php
/**
 * Archives and feeds that list properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_Query;

/**
 * Leaves only public properties in the main query of the site, as in the catalog.
 */
final class PublicListings implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'posts_where', array( $this, 'exclude_hidden' ), 10, 2 );
	}

	/**
	 * Adds the condition to every list, because a term, a date or a post type in the address can ask for properties.
	 *
	 * @param string   $where Conditions of the query.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public function exclude_hidden( string $where, WP_Query $query ): string {
		global $wpdb;

		// The page of a single property asks for the password itself.
		if ( is_admin() || ! $query->is_main_query() || $query->is_singular() ) {
			return $where;
		}

		$other_type = $wpdb->prepare( '%i.post_type <> %s', $wpdb->posts, Property::POST_TYPE );

		return "{$where} AND ( {$other_type} OR ( " . Property::public_sql( $wpdb->posts ) . ' ) )';
	}
}

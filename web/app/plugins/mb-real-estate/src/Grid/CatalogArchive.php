<?php
/**
 * Catalog page: the archive of the post type.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use WP_Post;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Leaves the main query of the catalog empty: the property grid reads the search index instead.
 */
final class CatalogArchive implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'posts_pre_query', array( $this, 'skip_main_query' ), 10, 2 );
	}

	/**
	 * Answers the main query of the archive with no posts and no SQL.
	 *
	 * WordPress still sends 200 for an archive without posts and 404 for its /page/2/.
	 *
	 * @param array<int, WP_Post|int>|null $posts Posts found by another filter, null to run the query.
	 * @param WP_Query                     $query Query.
	 * @return array<int, WP_Post|int>|null
	 */
	public function skip_main_query( ?array $posts, WP_Query $query ): ?array {
		if ( is_admin() || $query->is_feed() || ! $query->is_main_query() || ! $query->is_post_type_archive( Property::POST_TYPE ) ) {
			return $posts;
		}

		return array();
	}
}

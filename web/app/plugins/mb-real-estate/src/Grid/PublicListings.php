<?php
/**
 * Archives, feeds and the sitemap that list properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Leaves only public properties in the main query of the site and in the sitemap, as in the catalog.
 */
final class PublicListings implements Service {

	/**
	 * Query argument that asks for the condition in a secondary query.
	 */
	private const ARGUMENT = 'mbre_only_public';

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'pre_get_posts', array( $this, 'skip_total_of_feed' ) );
		add_filter( 'posts_where', array( $this, 'exclude_hidden' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( $this, 'mark_sitemap' ), 10, 2 );
	}

	/**
	 * Lets a feed of properties read only its page: the condition is in no key, so a total would read every property.
	 *
	 * @param WP_Query $query Query.
	 * @return void
	 */
	public function skip_total_of_feed( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_feed() ) {
			return;
		}

		// Neither the templates of WordPress nor its answer 404 use the total of a feed.
		if ( $query->is_post_type_archive( Property::POST_TYPE ) || $query->is_tax( array( PropertyType::TAXONOMY, Location::TAXONOMY, Agency::TAXONOMY, Feature::TAXONOMY ) ) ) {
			$query->set( 'no_found_rows', true );
		}
	}

	/**
	 * Asks for the condition in the sitemap of properties, both in its list and in its number of pages.
	 *
	 * @param array<string, mixed> $args      Query arguments.
	 * @param string               $post_type Post type of the sitemap.
	 * @return array<string, mixed>
	 */
	public function mark_sitemap( array $args, string $post_type ): array {
		return Property::POST_TYPE === $post_type ? array( self::ARGUMENT => true ) + $args : $args;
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

		// The page of a single property asks for the password itself, its feed does not.
		$is_page = $query->is_singular() && ! $query->is_feed();
		$is_list = ! is_admin() && $query->is_main_query() && ! $is_page;

		if ( ! $is_list && true !== $query->get( self::ARGUMENT ) ) {
			return $where;
		}

		$other_type = $wpdb->prepare( '%i.post_type <> %s', $wpdb->posts, Property::POST_TYPE );

		return "{$where} AND ( {$other_type} OR ( " . Property::public_sql( $wpdb->posts ) . ' ) )';
	}
}

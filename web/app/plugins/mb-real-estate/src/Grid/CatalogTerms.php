<?php
/**
 * Terms in the catalog.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Grid;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Taxonomy;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Shows a property type, a location and an agency as a filter of the catalog instead of an archive of their own.
 */
final class CatalogTerms implements Service {

	/**
	 * Filters by taxonomy, see GridFilters.
	 */
	private const FIELDS = array(
		PropertyType::TAXONOMY => 'type',
		Location::TAXONOMY     => 'district',
		Agency::TAXONOMY       => 'agency',
	);

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Ahead of redirect_canonical(), which would add a hop for the trailing slash.
		add_action( 'template_redirect', array( $this, 'redirect' ), 9 );
		add_filter( 'wp_sitemaps_taxonomies', array( $this, 'remove_from_sitemap' ) );
	}

	/**
	 * Returns the address of the catalog with the filter by a term.
	 *
	 * A city is the whole catalog, and a part of a district is the district, as in the search index.
	 *
	 * @param WP_Term $term Term.
	 * @return string|null Null when the catalog has no such filter.
	 */
	public static function url( WP_Term $term ): ?string {
		$catalog = get_post_type_archive_link( Property::POST_TYPE );
		$field   = self::FIELDS[ $term->taxonomy ] ?? null;
		$term_id = $term->term_id;

		if ( false === $catalog || null === $field ) {
			return null;
		}

		if ( Location::TAXONOMY === $term->taxonomy ) {
			$path = array( $term_id, ...get_ancestors( $term_id, Location::TAXONOMY, 'taxonomy' ) );

			if ( 1 === count( $path ) ) {
				return $catalog;
			}

			$term_id = $path[ count( $path ) - 2 ];
		}

		return add_query_arg( GridFilters::name( $field ), $term_id, $catalog );
	}

	/**
	 * Sends the archive of a term to the catalog.
	 *
	 * The redirect is temporary: the address has a term ID, which changes when the data is generated again.
	 *
	 * @return void
	 */
	public function redirect(): void {
		if ( ! is_tax( array_keys( self::FIELDS ) ) || is_feed() || is_search() ) {
			return;
		}

		$term = get_queried_object();
		$url  = $term instanceof WP_Term ? self::url( $term ) : null;

		if ( null !== $url && wp_safe_redirect( $url ) ) {
			exit;
		}
	}

	/**
	 * Leaves the archives that redirect out of the sitemap.
	 *
	 * @param array<string, WP_Taxonomy> $taxonomies Taxonomies by name.
	 * @return array<string, WP_Taxonomy>
	 */
	public function remove_from_sitemap( array $taxonomies ): array {
		return array_diff_key( $taxonomies, self::FIELDS );
	}
}

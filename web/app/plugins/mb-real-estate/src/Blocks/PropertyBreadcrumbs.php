<?php
/**
 * Property breadcrumbs.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Blocks;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Grid\CatalogTerms;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyTerms;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Leads the core breadcrumbs of a property through its city and district.
 */
final class PropertyBreadcrumbs implements Service {

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'block_core_breadcrumbs_post_type_settings', array( $this, 'choose_district' ), 10, 3 );
		add_filter( 'block_core_breadcrumbs_items', array( $this, 'hide_district' ) );
		// After the links that a password hides are gone: the address of a city is the one of the catalog.
		add_filter( 'block_core_breadcrumbs_items', array( $this, 'link_to_catalog' ), 11 );
	}

	/**
	 * Chooses the location out of the taxonomies, and a district out of the locations.
	 *
	 * @param array<string, string> $settings  Breadcrumb settings.
	 * @param string                $post_type Post type.
	 * @param int                   $post_id   Post ID.
	 * @return array<string, string>
	 */
	public function choose_district( array $settings, string $post_type, int $post_id ): array {
		if ( Property::POST_TYPE !== $post_type ) {
			return $settings;
		}

		$settings['taxonomy'] = Location::TAXONOMY;
		$district             = PropertyTerms::district( $post_id );

		// WordPress takes only a term of the property, and otherwise the first by name, which may be the city.
		if ( null !== $district ) {
			$locations = array_filter( PropertyTerms::find( $post_id, Location::TAXONOMY ), static fn ( WP_Term $term ): bool => PropertyTerms::district_id( $term ) === $district->term_id );
			$locations = array_column( $locations, 'slug', 'term_id' );
			ksort( $locations );

			// Without the district itself the way goes through it to its part.
			$settings['term'] = $locations[ $district->term_id ] ?? reset( $locations );
		}

		return $settings;
	}

	/**
	 * Leaves out the links to the city and the district while the property asks for a password.
	 *
	 * @param array<int, array<string, mixed>> $items Breadcrumbs.
	 * @return array<int, array<string, mixed>>
	 */
	public function hide_district( array $items ): array {
		$post_id = get_queried_object_id();

		if ( ! is_singular( Property::POST_TYPE ) || ! post_password_required( $post_id ) ) {
			return $items;
		}

		// The items do not say what they are, so only the known addresses stay. The title has none.
		$known = array( null, home_url( '/' ), get_post_type_archive_link( Property::POST_TYPE ), get_permalink( $post_id ) );

		return array_values( array_filter( $items, static fn ( array $item ): bool => in_array( $item['url'] ?? null, $known, true ) ) );
	}

	/**
	 * Leads the city and the district straight to the catalog, where the archives of the terms redirect.
	 *
	 * @param array<int, array<string, mixed>> $items Breadcrumbs.
	 * @return array<int, array<string, mixed>>
	 */
	public function link_to_catalog( array $items ): array {
		if ( ! is_singular( Property::POST_TYPE ) ) {
			return $items;
		}

		$addresses = array();

		foreach ( PropertyTerms::find( get_queried_object_id(), Location::TAXONOMY ) as $location ) {
			foreach ( array( $location->term_id, ...get_ancestors( $location->term_id, Location::TAXONOMY, 'taxonomy' ) ) as $term_id ) {
				$term = get_term( $term_id, Location::TAXONOMY );

				if ( $term instanceof WP_Term ) {
					$addresses[ (string) get_term_link( $term ) ] = CatalogTerms::url( $term );
				}
			}
		}

		foreach ( $items as $key => $item ) {
			$address = $addresses[ $item['url'] ?? '' ] ?? null;

			if ( null !== $address ) {
				$items[ $key ]['url'] = $address;
			}
		}

		return $items;
	}
}

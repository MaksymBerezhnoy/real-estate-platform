<?php
/**
 * Property breadcrumbs.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Blocks;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Location;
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
		$locations            = get_the_terms( $post_id, Location::TAXONOMY );
		$districts            = array_filter( is_array( $locations ) ? $locations : array(), static fn ( WP_Term $term ): bool => $term->parent > 0 );

		// Otherwise a property with both gets the first by name, which may be the city.
		if ( array() !== $districts ) {
			$settings['term'] = reset( $districts )->slug;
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
}

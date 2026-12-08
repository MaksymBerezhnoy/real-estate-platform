<?php
/**
 * Search index row builder.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Post;

/**
 * Turns a published property into an index row.
 */
final class RowBuilder {

	/**
	 * Builds the rows of several properties with their posts, meta and terms loaded at once.
	 *
	 * @param array<int, int> $post_ids Post IDs.
	 * @return array<int, array<string, int|float|string>> Rows of the published properties among them.
	 */
	public function build_many( array $post_ids ): array {
		_prime_post_caches( $post_ids );

		$posts = array_filter( array_map( 'get_post', $post_ids ) );

		return array_values( array_filter( array_map( array( $this, 'build' ), $posts ) ) );
	}

	/**
	 * Frees what a batch has left in the object cache and, with SAVEQUERIES, in the query log.
	 *
	 * @return void
	 */
	public static function release_memory(): void {
		global $wpdb;

		wp_cache_flush_runtime();
		$wpdb->queries = array();
	}

	/**
	 * Builds the row of a property.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, int|float|string>|null Null when the post does not belong in the index.
	 */
	public function build( WP_Post $post ): ?array {
		if ( Property::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		return array(
			'post_id'      => $post->ID,
			'lang'         => $this->language( $post->ID ),
			'type_id'      => $this->term_id( $post, PropertyType::TAXONOMY ),
			'district_id'  => $this->term_id( $post, Location::TAXONOMY, true ),
			'agency_id'    => $this->term_id( $post, Agency::TAXONOMY ),
			'price'        => $this->meta( $post, MetaKey::Price ),
			'area'         => $this->meta( $post, MetaKey::Area ),
			'rooms'        => $this->meta( $post, MetaKey::Rooms ),
			'floor'        => $this->meta( $post, MetaKey::Floor ),
			'floors_total' => $this->meta( $post, MetaKey::FloorsTotal ),
			'is_sold'      => (int) $this->meta( $post, MetaKey::Sold ),
			'published_at' => $post->post_date_gmt,
			'lat'          => $this->meta( $post, MetaKey::Latitude ),
			'lng'          => $this->meta( $post, MetaKey::Longitude ),
			'search_text'  => SearchText::for_property( $post->post_title, (string) $this->meta( $post, MetaKey::Address ) ),
		);
	}

	/**
	 * Returns a meta value with its type and range enforced: a direct import may bypass them.
	 *
	 * @param WP_Post $post Property.
	 * @param MetaKey $key  Meta key.
	 * @return int|float|string|bool
	 */
	private function meta( WP_Post $post, MetaKey $key ): int|float|string|bool {
		return $key->sanitize( get_post_meta( $post->ID, $key->value, true ) );
	}

	/**
	 * Returns the ID of the property's first term.
	 *
	 * @param WP_Post $post       Property.
	 * @param string  $taxonomy   Taxonomy name.
	 * @param bool    $child_only Whether to skip top-level terms: cities in the location taxonomy.
	 * @return int 0 when there is no such term.
	 */
	private function term_id( WP_Post $post, string $taxonomy, bool $child_only = false ): int {
		$terms = get_the_terms( $post, $taxonomy );

		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( ! $child_only || 0 !== $term->parent ) {
				return $term->term_id;
			}
		}

		return 0;
	}

	/**
	 * Returns the two-letter language of a property: from Polylang, otherwise from the site.
	 *
	 * @param int $post_id Property ID.
	 * @return string
	 */
	private function language( int $post_id ): string {
		$language = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $post_id ) : '';

		return substr( is_string( $language ) && '' !== $language ? $language : get_locale(), 0, 2 );
	}
}

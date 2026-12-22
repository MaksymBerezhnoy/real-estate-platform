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
use RuntimeException;
use WP_Post;
use WP_Term;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a published property without a password into an index row.
 */
final class RowBuilder {

	/**
	 * Constructor.
	 *
	 * @param IndexLanguage $language Language of the rows.
	 */
	public function __construct(
		private readonly IndexLanguage $language = new IndexLanguage(),
	) {
	}

	/**
	 * Builds the rows of several properties with their posts, meta and terms loaded at once.
	 *
	 * @param array<int, int> $post_ids Post IDs.
	 * @return array<int, array<string, int|float|string>> Rows of those that belong in the index.
	 *
	 * @throws RuntimeException When the posts, the meta or the terms cannot be read.
	 */
	public function build_many( array $post_ids ): array {
		global $wpdb;

		// An import may suspend it: every value would then be read again, past the check below.
		$is_suspended = wp_suspend_cache_addition();
		wp_suspend_cache_addition( false );

		try {
			// Cached data needs no query, and the error of somebody else's earlier query would still be here.
			$wpdb->flush();
			_prime_post_caches( $post_ids, false, false );
			$this->check_read( $post_ids );

			$posts      = array_filter( array_filter( array_map( 'get_post', $post_ids ) ), array( Property::class, 'is_public' ) );
			$public_ids = array_column( $posts, 'ID' );

			update_postmeta_cache( $public_ids );
			$this->check_read( $public_ids );
			update_object_term_cache( $public_ids, Property::POST_TYPE );
			$this->check_read( $public_ids );

			return array_values( array_filter( array_map( array( $this, 'build' ), $posts ) ) );
		} finally {
			wp_suspend_cache_addition( $is_suspended );
		}
	}

	/**
	 * Fails when the last query did. WordPress hides that: the data would only look missing.
	 *
	 * @param array<int, int> $post_ids Properties that were read.
	 * @return void
	 *
	 * @throws RuntimeException When they could not be read.
	 */
	private function check_read( array $post_ids ): void {
		global $wpdb;

		if ( '' === $wpdb->last_error ) {
			return;
		}

		// The empty result is cached, also the one of the term query. clean_object_term_cache() does nothing during an import.
		$this->forget_cached( $post_ids );
		wp_cache_set_terms_last_changed();

		throw new RuntimeException( 'The posts, the meta or the terms of the properties cannot be read.' );
	}

	/**
	 * Removes properties from the object cache: a persistent one keeps old copies after direct SQL.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return void
	 */
	public function forget_cached( array $post_ids ): void {
		$groups = array( 'posts', 'post_meta' );

		foreach ( get_object_taxonomies( Property::POST_TYPE ) as $taxonomy ) {
			$groups[] = $taxonomy . '_relationships';
		}

		foreach ( $groups as $group ) {
			wp_cache_delete_multiple( $post_ids, $group );
		}
	}

	/**
	 * Builds the row of a property.
	 *
	 * @param WP_Post $post Post.
	 * @return array<string, int|float|string>|null Null when the post does not belong in the index.
	 */
	public function build( WP_Post $post ): ?array {
		// A password hides the price and the address, so a search must not find the property by them.
		if ( ! Property::is_public( $post ) ) {
			return null;
		}

		return array(
			'post_id'      => $post->ID,
			'lang'         => $this->language->of_property( $post->ID ),
			'type_id'      => $this->term_id( $post, PropertyType::TAXONOMY ),
			'district_id'  => $this->district_id( $post ),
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
	 * Returns the ID of the property's term. Of several terms the oldest one, with the lowest ID, wins.
	 *
	 * @param WP_Post $post     Property.
	 * @param string  $taxonomy Taxonomy name.
	 * @return int 0 when there is no term.
	 */
	private function term_id( WP_Post $post, string $taxonomy ): int {
		$term_ids = array_column( $this->terms( $post, $taxonomy ), 'term_id' );

		return array() === $term_ids ? 0 : min( $term_ids );
	}

	/**
	 * Returns the district ID: the second level of the location taxonomy, also for a deeper term.
	 * Of several districts the one with the lowest ID wins.
	 *
	 * @param WP_Post $post Property.
	 * @return int 0 when the property has no location or only a city.
	 */
	private function district_id( WP_Post $post ): int {
		$district_ids = array();

		foreach ( $this->terms( $post, Location::TAXONOMY ) as $term ) {
			$path = array( $term->term_id, ...( 0 === $term->parent ? array() : get_ancestors( $term->term_id, Location::TAXONOMY, 'taxonomy' ) ) );

			if ( count( $path ) > 1 ) {
				$district_ids[] = (int) $path[ count( $path ) - 2 ];
			}
		}

		return array() === $district_ids ? 0 : min( $district_ids );
	}

	/**
	 * Returns the property's terms.
	 *
	 * @param WP_Post $post     Property.
	 * @param string  $taxonomy Taxonomy name.
	 * @return array<int, WP_Term>
	 */
	private function terms( WP_Post $post, string $taxonomy ): array {
		$terms = get_the_terms( $post, $taxonomy );

		return is_array( $terms ) ? $terms : array();
	}
}

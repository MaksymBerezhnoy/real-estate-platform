<?php
/**
 * Search index row builder.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\Meta\TermMetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\PropertyTerms;
use MB\RealEstate\Taxonomies\PropertyType;
use RuntimeException;
use WP_Post;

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
			$this->prime_terms( $public_ids );
			$this->check_read( $public_ids );

			// Without its parent a location below a district would be taken for one.
			if ( ! PropertyTerms::prime_parents( $public_ids ) ) {
				$this->fail_read( $public_ids );
			}

			// The other names of the districts.
			update_termmeta_cache( array_values( array_unique( array_filter( array_map( array( PropertyTerms::class, 'main_district_id' ), $public_ids ) ) ) ) );
			$this->check_read( $public_ids );

			return array_values( array_filter( array_map( array( $this, 'build' ), $posts ) ) );
		} finally {
			wp_suspend_cache_addition( $is_suspended );
		}
	}

	/**
	 * Loads the terms of the properties with one query at most.
	 *
	 * @param array<int, int> $post_ids Property IDs, with their term IDs in the cache.
	 * @return void
	 */
	private function prime_terms( array $post_ids ): void {
		// A persistent cache may hold only the IDs. Read one by one later, a term that cannot be read would look like none.
		$term_ids = array();

		foreach ( get_object_taxonomies( Property::POST_TYPE ) as $taxonomy ) {
			array_push( $term_ids, ...array_merge( ...array_values( array_filter( wp_cache_get_multiple( $post_ids, $taxonomy . '_relationships' ) ) ) ) );
		}

		_prime_term_caches( array_unique( $term_ids ), false );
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

		if ( '' !== $wpdb->last_error ) {
			$this->fail_read( $post_ids );
		}
	}

	/**
	 * Forgets what a failed query has left in the cache and reports the failure.
	 *
	 * @param array<int, int> $post_ids Properties that were read.
	 * @return never
	 *
	 * @throws RuntimeException Always.
	 */
	private function fail_read( array $post_ids ): never {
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

		$district = PropertyTerms::district( $post->ID );

		return array(
			'post_id'      => $post->ID,
			'lang'         => $this->language->of_property( $post->ID ),
			'type_id'      => PropertyTerms::main( $post->ID, PropertyType::TAXONOMY )->term_id ?? 0,
			'district_id'  => $district->term_id ?? 0,
			'agency_id'    => PropertyTerms::main( $post->ID, Agency::TAXONOMY )->term_id ?? 0,
			'price'        => $this->meta( $post, MetaKey::Price ),
			'area'         => $this->meta( $post, MetaKey::Area ),
			'rooms'        => $this->meta( $post, MetaKey::Rooms ),
			'floor'        => $this->meta( $post, MetaKey::Floor ),
			'floors_total' => $this->meta( $post, MetaKey::FloorsTotal ),
			'is_sold'      => (int) $this->meta( $post, MetaKey::Sold ),
			'published_at' => $post->post_date_gmt,
			'lat'          => $this->meta( $post, MetaKey::Latitude ),
			'lng'          => $this->meta( $post, MetaKey::Longitude ),
			'search_text'  => SearchText::for_property(
				$post->post_title,
				(string) $this->meta( $post, MetaKey::Address ),
				null === $district ? '' : SearchText::for_district( $district->name, TermMetaKey::OtherNames->of( $district->term_id ) )
			),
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
}

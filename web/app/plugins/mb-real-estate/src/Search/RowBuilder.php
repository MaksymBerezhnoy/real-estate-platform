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
use WP_Term;

/**
 * Turns a published property into an index row.
 */
final class RowBuilder {

	/**
	 * Whether a long language code was reported: once is enough for a whole rebuild.
	 *
	 * @var bool
	 */
	private bool $is_long_code_reported = false;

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

	/**
	 * Returns the language of a property: from Polylang, otherwise from the site.
	 *
	 * The column holds two letters and a longer code is cut. For a Polylang slug that is reported,
	 * because two languages (pt-br and pt-pt) would become one.
	 *
	 * @param int $post_id Property ID.
	 * @return string
	 */
	private function language( int $post_id ): string {
		$language = '';

		// Polylang changes get_locale() with the language of the request, so it is not used there.
		if ( function_exists( 'pll_get_post_language' ) && function_exists( 'pll_default_language' ) ) {
			$language = (string) ( pll_get_post_language( $post_id ) ?: pll_default_language() ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- Both return false or an empty string without a language.

			if ( strlen( $language ) > 2 && ! $this->is_long_code_reported ) {
				$this->is_long_code_reported = true;
				_doing_it_wrong( __METHOD__, 'The property index needs two-letter Polylang language codes.', '0.1.0' );
			}
		}

		return substr( '' === $language ? get_locale() : $language, 0, 2 );
	}
}

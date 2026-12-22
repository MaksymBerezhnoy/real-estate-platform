<?php
/**
 * Translated content.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\I18n;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;

/**
 * Tells Polylang what to translate and which values the translations of a property share.
 */
final class TranslatedContent implements Service {

	private const TAXONOMIES = array( PropertyType::TAXONOMY, Location::TAXONOMY, Feature::TAXONOMY );

	/**
	 * Registers the service's hooks. Without Polylang nothing calls them.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'pll_get_post_types', array( $this, 'choose_post_types' ), 10, 2 );
		add_filter( 'pll_get_taxonomies', array( $this, 'choose_taxonomies' ), 10, 2 );
		add_filter( 'pll_copy_post_metas', array( $this, 'share_meta' ), 10, 3 );
	}

	/**
	 * Makes properties translated.
	 *
	 * @param array<string, string> $post_types  Post types.
	 * @param bool                  $is_settings Whether the list is for the settings page.
	 * @return array<string, string>
	 */
	public function choose_post_types( array $post_types, bool $is_settings ): array {
		// The settings page shows only what can be changed there.
		unset( $post_types[ Property::POST_TYPE ] );

		return $is_settings ? $post_types : $post_types + array( Property::POST_TYPE => Property::POST_TYPE );
	}

	/**
	 * Makes the taxonomies translated, except the agencies: their names are proper names.
	 *
	 * @param array<string, string> $taxonomies  Taxonomies.
	 * @param bool                  $is_settings Whether the list is for the settings page.
	 * @return array<string, string>
	 */
	public function choose_taxonomies( array $taxonomies, bool $is_settings ): array {
		$translated = array_combine( self::TAXONOMIES, self::TAXONOMIES );
		$taxonomies = array_diff_key( $taxonomies, $translated, array( Agency::TAXONOMY => true ) );

		return $is_settings ? $taxonomies : $taxonomies + $translated;
	}

	/**
	 * Adds the numbers and flags of a property to the meta that Polylang keeps equal. Texts stay per language.
	 *
	 * @param string[] $keys    Meta keys.
	 * @param bool     $is_sync Whether an existing translation is updated, not a new one filled.
	 * @param int      $from    Source post ID.
	 * @return string[]
	 */
	public function share_meta( array $keys, bool $is_sync, int $from ): array {
		if ( Property::POST_TYPE !== get_post_type( $from ) ) {
			return $keys;
		}

		$shared = array_filter( MetaKey::cases(), static fn ( MetaKey $key ): bool => 'string' !== $key->type() );

		return array_merge( $keys, array_column( $shared, 'value' ) );
	}
}

<?php
/**
 * Tests for the structured data of a translated property.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Polylang;

use MB\RealEstate\I18n\LanguageSetup;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Seo\PropertySchema;
use MB\RealEstate\Taxonomies\PropertyType;
use PLL_Admin;
use PLL_Model;
use Polylang;
use WP_Syntex\Polylang\Options\Options;
use WP_UnitTestCase;

/**
 * Structured data tests with the real Polylang.
 */
final class PropertySchemaTest extends WP_UnitTestCase {

	/**
	 * Creates the languages and starts Polylang as the next request would.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! class_exists( Polylang::class ) ) {
			$this->markTestSkipped( 'The suite needs a process of its own: use "composer test:polylang".' );
		}

		$this->start_polylang();
		( new LanguageSetup() )->run();
		$this->start_polylang();
	}

	/**
	 * A translated type has a slug of its own, and it is still the same type. One without a translation counts too.
	 *
	 * @return void
	 */
	public function test_type_of_a_translation(): void {
		$house = array(
			'uk' => $this->create_type( 'house', 'uk' ),
			'en' => $this->create_type( 'house-en', 'en' ),
		);
		pll_save_term_translations( $house );

		$this->assertSame( 'House', $this->type_of_property( $house['uk'], 'uk' ) );
		$this->assertSame( 'House', $this->type_of_property( $house['en'], 'en' ) );
		$this->assertSame( 'Apartment', $this->type_of_property( $this->create_type( 'apartment', 'en' ), 'en' ) );
	}

	/**
	 * Starts Polylang with the stored languages.
	 *
	 * @return void
	 */
	private function start_polylang(): void {
		$options = new Options();
		( new Polylang() )->init_context( PLL_Admin::class, new PLL_Model( $options ) );
	}

	/**
	 * Creates a property type.
	 *
	 * @param string $slug     Slug.
	 * @param string $language Language.
	 * @return int
	 */
	private function create_type( string $slug, string $language ): int {
		$term_id = self::factory()->term->create(
			array(
				'taxonomy' => PropertyType::TAXONOMY,
				'slug'     => $slug,
			)
		);
		pll_set_term_language( $term_id, $language );

		return $term_id;
	}

	/**
	 * Returns the type of a new property in its structured data.
	 *
	 * @param int    $term_id  Property type ID.
	 * @param string $language Language.
	 * @return string
	 */
	private function type_of_property( int $term_id, string $language ): string {
		$post_id = self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) );
		pll_set_post_language( $post_id, $language );
		wp_set_object_terms( $post_id, $term_id, PropertyType::TAXONOMY );

		$this->go_to( home_url( "/?post_type=mbre_property&p=$post_id" ) );
		$this->assertSame( 1, preg_match( '/>(.*)<\/script>/s', get_echo( array( new PropertySchema(), 'print_schema' ) ), $matches ) );

		return json_decode( $matches[1], true, 512, JSON_THROW_ON_ERROR )['@graph'][0]['mainEntity']['@type'];
	}
}

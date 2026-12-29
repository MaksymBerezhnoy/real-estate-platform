<?php
/**
 * Tests for the random content addresses of WordPress.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Seo;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Location;
use WP_UnitTestCase;

/**
 * Tests that no address redirects a visitor to a random property.
 */
final class RandomContentTest extends WP_UnitTestCase {

	/**
	 * District of the property.
	 *
	 * @var string
	 */
	private string $district;

	/**
	 * Creates a property in a district, with the addresses of the catalog.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();

		$this->set_permalink_structure( '/%postname%/' );
		( new Location() )->register_taxonomy();
		( new Property() )->register_post_type();

		$term_id        = self::factory()->term->create( array( 'taxonomy' => Location::TAXONOMY ) );
		$this->district = get_term( $term_id )->slug;
		wp_set_object_terms( self::factory()->post->create( array( 'post_type' => Property::POST_TYPE ) ), $term_id, Location::TAXONOMY );
		flush_rewrite_rules( false );

		$_SERVER['REQUEST_METHOD'] = 'GET';
	}

	/**
	 * Puts plain permalinks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_action( 'template_redirect', 'wp_random_content_redirect', 100 );
		$this->set_permalink_structure( '' );

		parent::tear_down();
	}

	/**
	 * Addresses that WordPress would redirect to a random property.
	 *
	 * @return array<string, array{string}>
	 */
	public function data_addresses(): array {
		return array(
			'district'     => array( '/random/location/%s/' ),
			'query string' => array( '/?random=1&post_type=any' ),
		);
	}

	/**
	 * WordPress has no rule for the addresses and does not redirect them.
	 *
	 * @dataProvider data_addresses
	 *
	 * @param string $address Address, with a place for the district.
	 * @return void
	 */
	public function test_no_redirect( string $address ): void {
		$this->assertFalse( wp_is_random_content_redirect_enabled() );
		$this->assertSame( array(), preg_grep( '/random/', array_keys( (array) get_option( 'rewrite_rules' ) ) ) );

		$this->go_to( home_url( sprintf( $address, $this->district ) ) );

		$this->assertFalse( has_action( 'template_redirect', 'wp_random_content_redirect' ) );
	}

	/**
	 * The rules that the activation stores have no random content: the plugin was not loaded in that request.
	 *
	 * @return void
	 */
	public function test_activation(): void {
		remove_all_filters( 'wp_enable_random_content_redirect' );
		flush_rewrite_rules( false );
		$this->assertNotSame( array(), preg_grep( '/random/', array_keys( (array) get_option( 'rewrite_rules' ) ) ) );

		\MB\RealEstate\activate();

		$this->assertSame( array(), preg_grep( '/random/', array_keys( (array) get_option( 'rewrite_rules' ) ) ) );
	}

	/**
	 * Without the plugin's filter the same addresses redirect to the property.
	 *
	 * @dataProvider data_addresses
	 *
	 * @param string $address Address, with a place for the district.
	 * @return void
	 */
	public function test_redirect_of_wordpress( string $address ): void {
		remove_all_filters( 'wp_enable_random_content_redirect' );
		flush_rewrite_rules( false );

		$this->go_to( home_url( sprintf( $address, $this->district ) ) );

		$this->assertSame( 100, has_action( 'template_redirect', 'wp_random_content_redirect' ) );
		$this->assertSame( Property::POST_TYPE, $GLOBALS['wp_the_query']->post->post_type );
	}
}

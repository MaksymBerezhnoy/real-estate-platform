<?php
/**
 * Tests for the archives and feeds that list properties.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Grid;

use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Taxonomies\Agency;
use MB\RealEstate\Taxonomies\Feature;
use MB\RealEstate\Taxonomies\Location;
use MB\RealEstate\Taxonomies\PropertyType;
use WP_Post;
use WP_Query;
use WP_UnitTestCase;

/**
 * A list names the terms of its properties, so one with a password must not be in it.
 */
final class PublicListingsTest extends WP_UnitTestCase {

	private const TERMS = array(
		PropertyType::TAXONOMY => 'apartment',
		Location::TAXONOMY     => 'podilskyi',
		Agency::TAXONOMY       => 'agency',
		Feature::TAXONOMY      => 'balcony',
	);

	/**
	 * Property without a password.
	 *
	 * @var int
	 */
	private int $public_id;

	/**
	 * Property with a password.
	 *
	 * @var int
	 */
	private int $protected_id;

	/**
	 * Creates properties with and without a password that share a term of every taxonomy.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );

		foreach ( array( new PropertyType(), new Location(), new Agency(), new Feature() ) as $taxonomy ) {
			$taxonomy->register_taxonomy();
		}

		( new Property() )->register_post_type();
		flush_rewrite_rules( false );

		$this->public_id    = $this->create_property( '' );
		$this->protected_id = $this->create_property( 'secret' );

		// A password of spaces equals an empty string in SQL.
		$this->create_property( '  ' );
	}

	/**
	 * Puts plain permalinks back.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->set_permalink_structure( '' );
		parent::tear_down();
	}

	/**
	 * A list has only the property without a password, for a visitor and for an administrator.
	 *
	 * @dataProvider data_lists
	 *
	 * @param string $url Address from the site root.
	 * @return void
	 */
	public function test_list( string $url ): void {
		foreach ( array( 0, self::factory()->user->create( array( 'role' => 'administrator' ) ) ) as $user_id ) {
			wp_set_current_user( $user_id );
			$this->go_to( home_url( $url ) );

			$this->assertSame( array( $this->public_id ), $this->listed_ids(), "User $user_id" );
			$this->assertSame( 1, $GLOBALS['wp_query']->found_posts );
		}
	}

	/**
	 * Addresses that list properties without a redirect to the catalog.
	 *
	 * @return array<string, array{string}>
	 */
	public static function data_lists(): array {
		$type = Property::POST_TYPE;

		return array(
			'feature'                => array( '/feature/balcony/' ),
			'feature, feed'          => array( '/feature/balcony/feed/' ),
			'feature, Atom feed'     => array( '/feature/balcony/feed/atom/' ),
			'type, feed'             => array( '/property-type/apartment/feed/' ),
			'location, feed'         => array( '/location/podilskyi/feed/' ),
			'agency, feed'           => array( '/agency/agency/feed/' ),
			'agency, query var'      => array( '/properties/?mbre_agency=agency&feed=rss2' ),
			'agency and feature'     => array( '/?mbre_agency=agency&mbre_feature=balcony&feed=rss2' ),
			'agency and search'      => array( '/agency/agency/?s=title' ),
			'catalog, feed'          => array( '/properties/feed/' ),
			'post type, feed'        => array( "/?post_type=$type&feed=rss2" ),
			'two post types'         => array( "/?post_type[]=$type&post_type[]=page" ),
			'any post type, search'  => array( '/?s=title&post_type=any' ),
			'catalog of a year'      => array( "/?post_type[]=$type&year=2024" ),
			'any post type, a month' => array( '/?post_type=any&m=202405' ),
		);
	}

	/**
	 * A feed that lists nothing else is empty, and a page that had only such a property is missing.
	 *
	 * @return void
	 */
	public function test_only_protected_properties(): void {
		wp_trash_post( $this->public_id );

		$this->go_to( home_url( '/feature/balcony/feed/' ) );
		$this->assertSame( array(), $this->listed_ids() );

		update_option( 'posts_per_page', 1 );
		$this->go_to( home_url( '/feature/balcony/page/2/' ) );
		$this->assertTrue( is_404() );
	}

	/**
	 * The page of the property stays, because it asks for the password.
	 *
	 * @return void
	 */
	public function test_property_page(): void {
		$this->go_to( (string) get_permalink( $this->protected_id ) );

		$this->assertTrue( is_singular( Property::POST_TYPE ) );
		$this->assertSame( array( $this->protected_id ), $this->listed_ids() );
	}

	/**
	 * Posts of other types keep the behavior of WordPress.
	 *
	 * @return void
	 */
	public function test_other_post_types(): void {
		$post_id = self::factory()->post->create( array( 'post_password' => 'secret' ) );

		foreach ( array( '/', '/feed/' ) as $url ) {
			$this->go_to( home_url( $url ) );
			$this->assertSame( array( $post_id ), $this->listed_ids(), $url );
		}
	}

	/**
	 * A second query of the page and the list table in the admin keep all properties.
	 *
	 * @return void
	 */
	public function test_other_queries(): void {
		$arguments = array( 'post_type' => Property::POST_TYPE );

		$this->go_to( home_url( '/feature/balcony/' ) );
		$this->assertSame( 3, ( new WP_Query( $arguments ) )->found_posts );

		set_current_screen( 'edit-' . Property::POST_TYPE );
		$GLOBALS['wp_the_query'] = new WP_Query(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The main query of an admin page.
		$GLOBALS['wp_the_query']->query( $arguments );
		$this->assertSame( 3, $GLOBALS['wp_the_query']->found_posts );
	}

	/**
	 * Returns the IDs that the main query found.
	 *
	 * @return int[]
	 */
	private function listed_ids(): array {
		return array_map( static fn ( WP_Post $post ): int => $post->ID, $GLOBALS['wp_query']->posts );
	}

	/**
	 * Creates a property with a term of every taxonomy.
	 *
	 * @param string $password Password, empty for none.
	 * @return int
	 */
	private function create_property( string $password ): int {
		$post_id = self::factory()->post->create(
			array(
				'post_type'     => Property::POST_TYPE,
				'post_title'    => 'Title',
				'post_date'     => '2024-05-01 10:00:00',
				'post_password' => $password,
			)
		);

		foreach ( self::TERMS as $taxonomy => $slug ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			$id   = false === $term ? self::factory()->term->create( compact( 'taxonomy', 'slug' ) ) : $term->term_id;

			wp_set_object_terms( $post_id, $id, $taxonomy );
		}

		return $post_id;
	}
}

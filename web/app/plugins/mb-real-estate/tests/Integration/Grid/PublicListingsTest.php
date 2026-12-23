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
	 * A list has only the property without a password, whoever asks.
	 *
	 * @dataProvider data_lists
	 *
	 * @param string $url Address from the site root.
	 * @return void
	 */
	public function test_list( string $url ): void {
		foreach ( array( '', 'subscriber', 'administrator' ) as $role ) {
			wp_set_current_user( '' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) ) );
			$this->go_to( home_url( $url ) );

			$this->assertSame( array( $this->public_id ), $this->listed_ids(), "Role: $role" );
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
			'taxonomy and term'      => array( '/?taxonomy=' . Feature::TAXONOMY . '&term=balcony' ),
			'year, feed'             => array( "/2024/?post_type=$type&feed=rss2" ),
		);
	}

	/**
	 * A feed of properties shows no total, so it does not count: that would read every property. Other lists do.
	 *
	 * @dataProvider data_counted_lists
	 *
	 * @param string $url        Address from the site root.
	 * @param bool   $is_counted Whether the total is counted.
	 * @return void
	 */
	public function test_total( string $url, bool $is_counted ): void {
		$lists = array();
		$total = array();
		add_filter(
			'query',
			static function ( string $sql ) use ( &$lists, &$total ): string {
				if ( str_contains( $sql, 'LENGTH(' ) ) {
					$lists[] = str_contains( $sql, 'SQL_CALC_FOUND_ROWS' );
				} elseif ( str_contains( $sql, 'FOUND_ROWS()' ) ) {
					$total[] = $sql;
				}

				return $sql;
			}
		);
		$this->go_to( home_url( $url ) );

		$this->assertSame( array( $this->public_id ), $this->listed_ids() );
		$this->assertSame( array( $is_counted ), $lists );
		$this->assertCount( $is_counted ? 1 : 0, $total );
		$this->assertSame( $is_counted ? 1 : 0, $GLOBALS['wp_query']->found_posts );
	}

	/**
	 * Data for test_total().
	 *
	 * @return array<string, array{string, bool}>
	 */
	public static function data_counted_lists(): array {
		return array(
			'catalog, feed'      => array( '/properties/feed/', false ),
			'catalog, Atom feed' => array( '/properties/feed/atom/', false ),
			'type, feed'         => array( '/property-type/apartment/feed/', false ),
			'location, feed'     => array( '/location/podilskyi/feed/', false ),
			'agency, feed'       => array( '/agency/agency/feed/', false ),
			'feature, feed'      => array( '/feature/balcony/feed/', false ),
			'feature'            => array( '/feature/balcony/', true ),
			'search, feed'       => array( '/?s=title&feed=rss2', true ),
		);
	}

	/**
	 * The next pages of a feed work without the total, and the page after the last one is missing.
	 *
	 * @return void
	 */
	public function test_pages_of_a_feed(): void {
		$ids = array( $this->create_property( '' ), $this->create_property( '' ), $this->public_id );
		update_option( 'posts_per_rss', 1 );

		foreach ( $ids as $index => $post_id ) {
			wp_update_post(
				array(
					'ID'        => $post_id,
					'post_date' => sprintf( '2024-04-%d 10:00:00', 20 - $index ),
				)
			);
		}

		foreach ( array( '/properties/feed/', '/feature/balcony/feed/' ) as $feed ) {
			foreach ( $ids as $index => $post_id ) {
				$url = home_url( 0 === $index ? $feed : add_query_arg( 'paged', $index + 1, $feed ) );
				$this->go_to( $url );

				$this->assertFalse( is_404(), $url );
				$this->assertSame( array( $post_id ), $this->listed_ids(), $url );
				$this->assertSame( $url, redirect_canonical( $url, false ) ?? $url );
			}

			$this->go_to( home_url( add_query_arg( 'paged', 4, $feed ) ) );
			$this->assertTrue( is_404() );
		}
	}

	/**
	 * The markup of a feed has the public property and neither the title nor the address of the other one.
	 *
	 * @return void
	 */
	public function test_feed_markup(): void {
		wp_update_post(
			array(
				'ID'         => $this->protected_id,
				'post_title' => 'Hidden',
			)
		);
		$this->go_to( home_url( '/agency/agency/feed/' ) );

		ob_start();
		// The template sends a header, and PHPUnit has already printed something.
		@require ABSPATH . 'wp-includes/feed-rss2.php'; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Only the header.
		$xml = (string) ob_get_clean();

		$this->assertSame( 1, substr_count( $xml, '<item>' ) );
		$this->assertStringContainsString( (string) get_permalink( $this->public_id ), $xml );
		$this->assertStringNotContainsString( (string) get_permalink( $this->protected_id ), $xml );
		$this->assertStringNotContainsString( 'Hidden', $xml );
	}

	/**
	 * The feed of one property is a list too: it would give the title, the author and the exact date.
	 *
	 * @return void
	 */
	public function test_feed_of_a_property(): void {
		$type   = Property::POST_TYPE;
		$status = 0;
		add_filter(
			'status_header',
			static function ( string $header, int $code ) use ( &$status ): string {
				$status = $code;

				return $header;
			},
			10,
			2
		);

		foreach ( array( $this->protected_id, $this->public_id ) as $post_id ) {
			$feed = (string) get_post_comments_feed_link( $post_id );

			// Address => where WordPress sends it.
			$urls = array(
				$feed                     => $feed,
				"$feed?withoutcomments=1" => "$feed?withoutcomments=1",
				home_url( "/?post_type=$type&p=$post_id&feed=rss2&withoutcomments=1" ) => "$feed?withoutcomments=1",
			);

			foreach ( $urls as $url => $final_url ) {
				$status = 0;
				$this->go_to( $url );

				$this->assertTrue( is_feed(), $url );
				$this->assertSame( 200, $status, $url );
				$this->assertSame( $post_id === $this->public_id ? array( $post_id ) : array(), $this->listed_ids(), $url );
				$this->assertSame( $final_url, redirect_canonical( $url, false ) ?? $url );
			}
		}
	}

	/**
	 * The sitemap neither lists nor counts the properties with a password, and other types keep theirs.
	 *
	 * @return void
	 */
	public function test_sitemap(): void {
		$sitemap = wp_get_sitemap_providers()['posts'];
		add_filter( 'wp_sitemaps_max_urls', static fn (): int => 1 );

		$this->assertSame( array( get_permalink( $this->public_id ) ), array_column( $sitemap->get_url_list( 1, Property::POST_TYPE ), 'loc' ) );
		$this->assertSame( array(), $sitemap->get_url_list( 2, Property::POST_TYPE ) );
		$this->assertSame( 1, $sitemap->get_max_num_pages( Property::POST_TYPE ) );

		self::factory()->post->create_many( 2, array( 'post_password' => 'secret' ) );
		$this->assertSame( 2, $sitemap->get_max_num_pages( 'post' ) );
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

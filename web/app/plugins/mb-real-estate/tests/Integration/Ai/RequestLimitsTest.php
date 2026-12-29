<?php
/**
 * Tests for the request limits of the phrase parser.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Ai;

use MB\RealEstate\Ai\RequestLimits;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The options table shows what is really stored.

/**
 * Request limit tests with a clock of their own.
 */
final class RequestLimitsTest extends WP_UnitTestCase {

	/**
	 * Midnight (UTC) plus ten seconds.
	 */
	private const START = 20000 * DAY_IN_SECONDS + 10;

	/**
	 * Time of the limits.
	 *
	 * @var int
	 */
	private int $now = self::START;

	/**
	 * Returns limits that read the time of the test.
	 *
	 * @return RequestLimits
	 */
	private function limits(): RequestLimits {
		return new RequestLimits( fn (): int => $this->now );
	}

	/**
	 * Counts the options that hold a text in their name or value.
	 *
	 * @param string $text Text to look for.
	 * @return int
	 */
	private static function options_with( string $text ): int {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( $text ) . '%';

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s OR option_value LIKE %s", $like, $like ) );
	}

	/**
	 * Restores the kind of the object cache.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		wp_using_ext_object_cache( false );

		parent::tear_down();
	}

	/**
	 * The eleventh request of an address in a minute is refused until the minute ends; other addresses are not.
	 *
	 * @return void
	 */
	public function test_limit_of_an_address(): void {
		$limits = $this->limits();

		for ( $request = 1; $request <= RequestLimits::PER_ADDRESS; $request++ ) {
			$this->assertSame( 0, $limits->admit( '203.0.113.7' ), "Request $request." );
		}

		$this->assertSame( 50, $limits->admit( '203.0.113.7' ) );
		$this->assertSame( 0, $limits->admit( '203.0.113.8' ) );

		$this->now += 49;
		$this->assertSame( 1, $limits->admit( '203.0.113.7' ) );

		++$this->now;
		$this->assertSame( 0, $limits->admit( '203.0.113.7' ) );
	}

	/**
	 * The counter of an address is a keyed hash that expires within a minute; the next minute reuses its row.
	 *
	 * @return void
	 */
	public function test_counters_hide_the_address_and_expire(): void {
		global $wpdb;

		$limits = $this->limits();
		$limits->admit( '203.0.113.7' );
		$this->now += MINUTE_IN_SECONDS;
		$limits->admit( '203.0.113.7' );

		$names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_timeout\\_mbre\\_ai\\_limit\\_%' ORDER BY option_name" );

		$this->assertCount( 3, $names );
		$this->assertMatchesRegularExpression( '/_address_[0-9a-f]{32}$/', $names[0] );
		$this->assertSame( 0, self::options_with( '203.0.113' ) );

		foreach ( $names as $name ) {
			$lifetime = 'day' === substr( $name, -3 ) ? DAY_IN_SECONDS : MINUTE_IN_SECONDS;

			$this->assertLessThanOrEqual( time() + $lifetime, (int) get_option( $name ) );
		}
	}

	/**
	 * One subscriber's /64 of IPv6 is one client; IPv4 addresses written as IPv6 are not.
	 *
	 * @return void
	 */
	public function test_ipv6_network(): void {
		$limits = $this->limits();

		for ( $request = 0; $request < RequestLimits::PER_ADDRESS; $request++ ) {
			$this->assertSame( 0, $limits->admit( "2001:db8:1:2::$request" ) );
			$this->assertSame( 0, $limits->admit( '::ffff:203.0.113.7' ) );
		}

		$this->assertGreaterThan( 0, $limits->admit( '2001:db8:1:2:ffff::1' ) );
		$this->assertGreaterThan( 0, $limits->admit( '::ffff:203.0.113.7' ) );
		$this->assertSame( 0, $limits->admit( '2001:db8:1:3::1' ) );
		$this->assertSame( 0, $limits->admit( '::ffff:203.0.113.8' ) );
	}

	/**
	 * Many addresses together stop at the limit of the minute; a refused address does not use it up.
	 *
	 * @return void
	 */
	public function test_limit_of_the_minute(): void {
		$limits = $this->limits();

		for ( $request = 0; $request < 100; $request++ ) {
			$limits->admit( '203.0.113.7' );
		}

		$others = RequestLimits::PER_MINUTE - RequestLimits::PER_ADDRESS;

		for ( $client = 1; $client <= $others; $client++ ) {
			$this->assertSame( 0, $limits->admit( "198.51.100.$client" ), "Client $client." );
		}

		$this->assertSame( 50, $limits->admit( '192.0.2.1' ) );
		// A full site writes nothing for a new address.
		$this->assertSame( $others + 1, self::options_with( '_transient_mbre_ai_limit_address_' ) );

		$this->now += 50;
		$this->assertSame( 0, $limits->admit( '192.0.2.1' ) );
	}

	/**
	 * The limit of the day stops a slow distributed client until midnight.
	 *
	 * @return void
	 */
	public function test_limit_of_the_day(): void {
		$limits = $this->limits();

		for ( $request = 0; $request < RequestLimits::PER_DAY; $request++ ) {
			$this->now += 2;
			$this->assertSame( 0, $limits->admit( '198.51.100.' . ( $request % 200 ) ), "Request $request." );
		}

		$this->assertSame( DAY_IN_SECONDS - 10 - 2 * RequestLimits::PER_DAY, $limits->admit( '192.0.2.1' ) );

		$this->now += DAY_IN_SECONDS;
		$this->assertSame( 0, $limits->admit( '192.0.2.1' ) );
	}

	/**
	 * A persistent object cache counts by itself and nothing is written to the options.
	 *
	 * @return void
	 */
	public function test_persistent_object_cache(): void {
		wp_using_ext_object_cache( true );
		$limits = $this->limits();

		for ( $request = 1; $request <= RequestLimits::PER_ADDRESS; $request++ ) {
			$this->assertSame( 0, $limits->admit( '203.0.113.7' ), "Request $request." );
		}

		$this->assertSame( 50, $limits->admit( '203.0.113.7' ) );
		$this->assertSame( 0, $limits->admit( '203.0.113.8' ) );
		$this->assertSame( 0, self::options_with( 'mbre_ai_limit' ) );

		$this->now += MINUTE_IN_SECONDS;
		$this->assertSame( 0, $limits->admit( '203.0.113.7' ) );
	}
}

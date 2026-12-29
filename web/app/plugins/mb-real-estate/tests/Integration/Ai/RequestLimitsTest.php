<?php
/**
 * Tests for the request limits of the phrase parser.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Ai;

use MB\RealEstate\Ai\RequestLimits;
use MB\RealEstate\Tests\Integration\Search\BreaksQueries;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The options table shows what is really stored.

/**
 * Request limit tests with a clock of their own.
 */
final class RequestLimitsTest extends WP_UnitTestCase {

	use BreaksQueries;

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
	 * The counter of an address is named by a keyed hash, and the first request of a minute removes those of earlier minutes.
	 *
	 * @return void
	 */
	public function test_counters_hide_the_address_and_are_removed(): void {
		global $wpdb;

		$limits = $this->limits();
		$names  = static fn (): array => $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'mbre\\_ai\\_limit\\_%' ORDER BY option_name" );

		$limits->admit( '203.0.113.7' );
		$limits->admit( '203.0.113.8' );
		$this->assertCount( 4, $names() );
		$this->assertMatchesRegularExpression( '/^mbre_ai_limit_address_[0-9a-f]{32}$/', $names()[0] );
		$this->assertSame( 0, self::options_with( '203.0.113' ) );
		$this->assertSame( '0', $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'mbre\\_ai\\_limit\\_%' AND autoload NOT IN ( 'off', 'no' )" ) );

		$this->now += MINUTE_IN_SECONDS;
		$limits->admit( '203.0.113.9' );
		$this->assertCount( 3, $names() );
	}

	/**
	 * Two requests that take turns between the read of one and its write are still counted as two.
	 *
	 * @return void
	 */
	public function test_interleaved_requests(): void {
		$limits   = $this->limits();
		$admitted = 0;

		for ( $request = 1; $request < RequestLimits::PER_ADDRESS; $request++ ) {
			$admitted += (int) ( 0 === $limits->admit( '203.0.113.7' ) );
		}

		// The last free place of the address: a second request of it runs right before the first write of the first one.
		$admitted += $this->admit_two_at_once( '203.0.113.7', '203.0.113.7' );
		$this->assertSame( RequestLimits::PER_ADDRESS, $admitted );

		for ( $client = 1; $client < RequestLimits::PER_MINUTE - RequestLimits::PER_ADDRESS; $client++ ) {
			$admitted += (int) ( 0 === $limits->admit( "198.51.100.$client" ) );
		}

		// The last free place of the minute, and two new addresses.
		$admitted += $this->admit_two_at_once( '192.0.2.1', '192.0.2.2' );
		$this->assertSame( RequestLimits::PER_MINUTE, $admitted );
		// The request that the minute refused did not use up the day.
		$this->assertSame( RequestLimits::PER_MINUTE, self::counted( 'day' ) );
	}

	/**
	 * Admits a request and, between its read of the counters and its first write, another one.
	 *
	 * @param string $first  Address of the request that reads first.
	 * @param string $second Address of the request that writes first.
	 * @return int Number of admitted requests.
	 */
	private function admit_two_at_once( string $first, string $second ): int {
		$admitted = 0;
		$other    = function ( string $query ) use ( &$other, &$admitted, $second ): string {
			if ( 1 === preg_match( '/^\s*(INSERT|UPDATE)\b.*mbre_ai_limit_/is', $query ) ) {
				remove_filter( 'query', $other );
				$admitted += (int) ( 0 === $this->limits()->admit( $second ) );
			}

			return $query;
		};

		add_filter( 'query', $other );
		$admitted += (int) ( 0 === $this->limits()->admit( $first ) );
		remove_filter( 'query', $other );

		return $admitted;
	}

	/**
	 * A counter that cannot be written refuses the request.
	 *
	 * @return void
	 */
	public function test_failed_statement_refuses(): void {
		$limits = $this->limits();
		$wait   = 0;

		$broken = $this->with_broken_queries(
			'INSERT INTO',
			static function () use ( $limits, &$wait ): void {
				$wait = $limits->admit( '203.0.113.7' );
			}
		);

		$this->assertSame( 1, $broken );
		$this->assertSame( RequestLimits::RETRY_AFTER_FAILURE, $wait );
		$this->assertSame( 0, $limits->admit( '203.0.113.7' ) );

		// The counter of the day is the third one: a passing failure must not send the client away until midnight.
		$this->with_broken_queries(
			'INSERT INTO',
			static function () use ( $limits, &$wait ): void {
				$wait = $limits->admit( '203.0.113.7' );
			},
			3
		);
		$this->assertSame( RequestLimits::RETRY_AFTER_FAILURE, $wait );
	}

	/**
	 * A request whose clock is still in the minute before counts in the current one and does not start it again.
	 *
	 * @return void
	 */
	public function test_late_request(): void {
		$limits = $this->limits();
		$late   = new RequestLimits( fn (): int => $this->now - 15 );

		for ( $request = 1; $request <= RequestLimits::PER_ADDRESS; $request++ ) {
			$this->assertSame( 0, $limits->admit( '203.0.113.7' ) );
		}

		$this->assertGreaterThan( 0, $late->admit( '203.0.113.7' ) );
		$this->assertGreaterThan( 0, $limits->admit( '203.0.113.7' ) );

		for ( $client = 1; $client <= RequestLimits::PER_MINUTE - RequestLimits::PER_ADDRESS; $client++ ) {
			$this->assertSame( 0, ( 0 === $client % 2 ? $late : $limits )->admit( "198.51.100.$client" ), "Client $client." );
		}

		$this->assertGreaterThan( 0, $late->admit( '192.0.2.1' ) );
		$this->assertGreaterThan( 0, $limits->admit( '192.0.2.2' ) );
		$this->assertSame( RequestLimits::PER_MINUTE, self::counted( 'minute' ) );
	}

	/**
	 * Returns the count stored in a counter of the site.
	 *
	 * @param string $name Counter.
	 * @return int
	 */
	private static function counted( string $name ): int {
		global $wpdb;

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", RequestLimits::PREFIX . $name ) ) % 1000000000;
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
		$this->assertSame( $others + 1, self::options_with( 'mbre_ai_limit_address_' ) );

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
}

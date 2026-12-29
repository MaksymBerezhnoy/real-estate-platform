<?php
/**
 * Request limits of the phrase parser.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Ai;

use Closure;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- The options API cannot increment a value in one statement, and its cache must not be read.

/**
 * Counts the requests of one address and of the whole site in fixed windows of the clock.
 *
 * A counter is a row of the options table that one statement increments: parallel requests cannot share a count.
 */
final class RequestLimits {

	/**
	 * Most requests of one address in a minute.
	 */
	public const PER_ADDRESS = 10;

	/**
	 * Most requests of all addresses in a minute.
	 */
	public const PER_MINUTE = 60;

	/**
	 * Most requests of all addresses in a day (UTC).
	 */
	public const PER_DAY = 1000;

	/**
	 * Prefix of the options that hold the counters.
	 */
	public const PREFIX = 'mbre_ai_limit_';

	/**
	 * A stored value is the number of the window times this, plus the count.
	 */
	private const WINDOW = 1000000000;

	/**
	 * Seconds to wait after a counter could not be written, such as after a deadlock.
	 */
	public const RETRY_AFTER_FAILURE = 5;

	/**
	 * Constructor.
	 *
	 * @param Closure|null $clock Returns the Unix time; the clock of the server when null.
	 */
	public function __construct( private readonly ?Closure $clock = null ) {
	}

	/**
	 * Counts a request unless a limit is reached.
	 *
	 * @param string $address Address of the client as the web server saw it.
	 * @return int Seconds to wait before the next request, 0 for a counted request.
	 */
	public function admit( string $address ): int {
		global $wpdb;

		$now  = null === $this->clock ? time() : (int) ( $this->clock )();
		$site = array(
			// The minute first: a request that it refuses must not use up the day.
			'minute' => array( MINUTE_IN_SECONDS, self::PER_MINUTE ),
			'day'    => array( DAY_IN_SECONDS, self::PER_DAY ),
		);

		// Not from the options cache: another request may have counted since it was filled.
		$stored = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name IN ( %s, %s )', $wpdb->options, self::PREFIX . 'day', self::PREFIX . 'minute' ), OBJECT_K );

		// A full site writes nothing, so a flood cannot add a counter per address. The limit itself is kept below.
		foreach ( $site as $name => list( $seconds, $most ) ) {
			$value = (int) ( $stored[ self::PREFIX . $name ]->option_value ?? 0 );

			// A newer window than that of this clock belongs to a request that was faster or to another server.
			if ( intdiv( $value, self::WINDOW ) >= intdiv( $now, $seconds ) && $value % self::WINDOW >= $most ) {
				return $seconds - $now % $seconds;
			}
		}

		// The address first: its refused requests must not use up the limits of the site.
		$windows = array( self::bucket( $address ) => array( MINUTE_IN_SECONDS, self::PER_ADDRESS ) ) + $site;

		foreach ( $windows as $name => list( $seconds, $most ) ) {
			$count = self::count( $name, intdiv( $now, $seconds ) );

			// The first request of a minute removes the counters of the addresses of earlier minutes.
			if ( 'minute' === $name && 1 === $count ) {
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s AND CAST( option_value AS UNSIGNED ) < %d', $wpdb->options, $wpdb->esc_like( self::PREFIX . 'address_' ) . '%', intdiv( $now, $seconds ) * self::WINDOW ) );
			}

			// A failed statement refuses the request: the limits must not open when the database is in trouble.
			if ( 0 === $count ) {
				return self::RETRY_AFTER_FAILURE;
			}

			if ( $count > $most ) {
				return $seconds - $now % $seconds;
			}
		}

		return 0;
	}

	/**
	 * Returns the name of the counter of an address, without the address itself.
	 *
	 * @param string $address Address of the client.
	 * @return string
	 */
	private static function bucket( string $address ): string {
		$packed = false === filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? '' : (string) inet_pton( $address );

		// One subscriber holds a whole /64 of IPv6; an IPv4 address written as IPv6 stays whole.
		if ( '' !== $packed && ! str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			$address = bin2hex( substr( $packed, 0, 8 ) );
		}

		return 'address_' . substr( hash_hmac( 'sha256', $address, wp_salt() ), 0, 32 );
	}

	/**
	 * Adds one request to a counter with a single statement and returns the new count of the window.
	 *
	 * Only a newer window starts the count again: a request with an older clock counts in the stored one.
	 *
	 * @param string $name   Counter.
	 * @param int    $window Number of the current window.
	 * @return int 0 when the statement failed.
	 */
	private static function count( string $name, int $window ): int {
		global $wpdb;

		$first = $window * self::WINDOW + 1;
		// LAST_INSERT_ID( value ) hands the value that this very statement stored back to its connection.
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i ( option_name, option_value, autoload ) VALUES ( %s, %d, 'off' )
				ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID( IF( CAST( option_value AS UNSIGNED ) DIV %d >= %d, CAST( option_value AS UNSIGNED ) + 1, %d ) )",
				$wpdb->options,
				self::PREFIX . $name,
				$first,
				self::WINDOW,
				$window,
				$first
			)
		);

		if ( false === $result ) {
			return 0;
		}

		// One affected row is a new counter; an updated one reports two and its value as the insert ID.
		return 1 === $result ? 1 : (int) $wpdb->insert_id % self::WINDOW;
	}
}

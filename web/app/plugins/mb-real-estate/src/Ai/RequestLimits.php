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

/**
 * Counts the requests of one address and of the whole site in fixed windows of the clock.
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
	 * Cache group of the counters, also the prefix of their transients.
	 */
	private const GROUP = 'mbre_ai_limit';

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
		$now  = null === $this->clock ? time() : (int) ( $this->clock )();
		$site = array(
			'day'    => array( DAY_IN_SECONDS, self::PER_DAY ),
			'minute' => array( MINUTE_IN_SECONDS, self::PER_MINUTE ),
		);

		// Read first: a full site writes nothing, so a flood cannot add a counter per address.
		foreach ( $site as $name => list( $seconds, $most ) ) {
			if ( self::used( $name, $seconds, $now ) >= $most ) {
				return $seconds - $now % $seconds;
			}
		}

		// The address first: its refused requests must not use up the limits of the site.
		$windows = array( self::bucket( $address ) => array( MINUTE_IN_SECONDS, self::PER_ADDRESS ) ) + $site;

		foreach ( $windows as $name => list( $seconds, $most ) ) {
			if ( ! self::take( $name, $seconds, $now, $most ) ) {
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
	 * Returns the number of requests counted in the current window.
	 *
	 * @param string $name    Counter.
	 * @param int    $seconds Length of the window.
	 * @param int    $now     Unix time.
	 * @return int
	 */
	private static function used( string $name, int $seconds, int $now ): int {
		$window = intdiv( $now, $seconds );

		if ( wp_using_ext_object_cache() ) {
			return (int) wp_cache_get( "$name:$window", self::GROUP );
		}

		$stored = get_transient( self::GROUP . '_' . $name );

		return is_array( $stored ) && ( $stored['window'] ?? null ) === $window ? (int) ( $stored['count'] ?? 0 ) : 0;
	}

	/**
	 * Counts one request in the current window.
	 *
	 * @param string $name    Counter.
	 * @param int    $seconds Length of the window.
	 * @param int    $now     Unix time.
	 * @param int    $most    Limit of the window.
	 * @return bool False when the window is full.
	 */
	private static function take( string $name, int $seconds, int $now, int $most ): bool {
		$window = intdiv( $now, $seconds );

		// Atomic in a persistent cache; the key of a past window expires there on its own.
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( "$name:$window", 0, self::GROUP, $seconds );

			return (int) wp_cache_incr( "$name:$window", 1, self::GROUP ) <= $most;
		}

		$used = self::used( $name, $seconds, $now );

		// A refused request writes nothing. One name per counter: the next window reuses the row.
		if ( $used >= $most ) {
			return false;
		}

		set_transient(
			self::GROUP . '_' . $name,
			array(
				'window' => $window,
				'count'  => $used + 1,
			),
			$seconds
		);

		return true;
	}
}

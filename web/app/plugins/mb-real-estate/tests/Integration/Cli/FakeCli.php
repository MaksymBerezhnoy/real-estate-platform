<?php
/**
 * Minimal WP-CLI replacement.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Tests\Integration\Cli;

/**
 * Records the output of a command. Stands in for the WP_CLI class and its progress bar.
 */
final class FakeCli {

	/**
	 * Printed lines and progress bar ticks.
	 *
	 * @var array<int, string|int>
	 */
	public static array $output = array();

	/**
	 * Records a line.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function log( string $message ): void {
		self::$output[] = $message;
	}

	/**
	 * Records a success message.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function success( string $message ): void {
		self::$output[] = $message;
	}

	/**
	 * Records a progress bar tick.
	 *
	 * @param int $increment Processed items.
	 * @return void
	 */
	public function tick( int $increment ): void {
		self::$output[] = $increment;
	}

	/**
	 * Finishes the progress bar.
	 *
	 * @return void
	 */
	public function finish(): void {
	}
}

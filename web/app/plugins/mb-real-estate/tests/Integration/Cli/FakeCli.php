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
	 * Printed lines, progress bar totals, ticks and registered commands.
	 *
	 * @var array<int, string>
	 */
	public static array $output = array();

	/**
	 * Returns the recorded output and forgets it.
	 *
	 * @return array<int, string>
	 */
	public static function take(): array {
		$output       = self::$output;
		self::$output = array();

		return $output;
	}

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
		self::$output[] = 'Success: ' . $message;
	}

	/**
	 * Records a warning.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function warning( string $message ): void {
		self::$output[] = 'Warning: ' . $message;
	}

	/**
	 * Stops the command, as the real method does by exiting.
	 *
	 * @param string $message Message.
	 * @return never
	 *
	 * @throws CommandStopped Always.
	 */
	public static function error( string $message ): never {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Not output: a terminal gets the message as it is.
		throw new CommandStopped( $message );
	}

	/**
	 * Records a question. Only the --yes argument answers it, as if the person has declined.
	 *
	 * @param string                         $question   Question.
	 * @param array<string, int|string|bool> $assoc_args Arguments of the command.
	 * @return void
	 *
	 * @throws CommandStopped Without --yes: the real method exits.
	 */
	public static function confirm( string $question, array $assoc_args = array() ): void {
		self::$output[] = $question;

		if ( empty( $assoc_args['yes'] ) ) {
			throw new CommandStopped( 'Declined.' );
		}
	}

	/**
	 * Records a registered command.
	 *
	 * @param string $name Command name.
	 * @return void
	 */
	public static function add_command( string $name ): void {
		self::$output[] = 'command ' . $name;
	}

	/**
	 * Records a progress bar tick.
	 *
	 * @param int $increment Processed items.
	 * @return void
	 */
	public function tick( int $increment = 1 ): void {
		self::$output[] = 'tick ' . $increment;
	}

	/**
	 * Records the end of the progress bar.
	 *
	 * @return void
	 */
	public function finish(): void {
		self::$output[] = 'finish';
	}
}

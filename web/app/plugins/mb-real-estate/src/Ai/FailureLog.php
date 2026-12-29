<?php
/**
 * Last failure of the language model.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Ai;

use MB\RealEstate\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers the last failure of the language model and shows it in Site Health.
 */
final class FailureLog implements Service {

	public const OPTION = 'mbre_ai_last_failure';

	public const TEST = 'mbre_ai_model';

	/**
	 * Constructor.
	 *
	 * @param bool $is_configured Whether the site has an API key: without one an old failure means nothing.
	 */
	public function __construct( private readonly bool $is_configured ) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'site_status_tests', array( $this, 'add_test' ) );
	}

	/**
	 * Remembers a failure.
	 *
	 * @param string $message Cause without the key and without the visitor's phrase.
	 * @return void
	 */
	public function record( string $message ): void {
		$failure = array(
			'time'    => time(),
			'message' => mb_substr( $message, 0, 200, 'UTF-8' ),
			'count'   => ( $this->last()['count'] ?? 0 ) + 1,
		);

		update_option( self::OPTION, $failure, false );
	}

	/**
	 * Forgets the failure: the model has answered.
	 *
	 * @return void
	 */
	public function clear(): void {
		if ( null !== $this->last() ) {
			delete_option( self::OPTION );
		}
	}

	/**
	 * Returns the last failure with the number of failures in a row.
	 *
	 * @return array{time: int, message: string, count: int}|null
	 *
	 * @phpstan-impure
	 */
	public function last(): ?array {
		$failure = get_option( self::OPTION );

		if ( ! is_array( $failure ) ) {
			return null;
		}

		return array(
			'time'    => (int) ( $failure['time'] ?? 0 ),
			'message' => is_string( $failure['message'] ?? null ) ? $failure['message'] : '',
			'count'   => max( 1, (int) ( $failure['count'] ?? 1 ) ),
		);
	}

	/**
	 * Adds the test of the language model.
	 *
	 * @param array<string, array<string, mixed>> $tests Tests by type.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_test( array $tests ): array {
		$tests['direct'][ self::TEST ] = array(
			'label' => __( 'Language model of the AI search', 'mb-real-estate' ),
			'test'  => array( $this, 'check' ),
		);

		return $tests;
	}

	/**
	 * Tells Site Health whether the language model can be used.
	 *
	 * @return array<string, mixed>
	 */
	public function check(): array {
		$failure    = $this->is_configured ? $this->last() : null;
		$status     = 'good';
		$label      = __( 'The language model of the AI search has no recorded failure', 'mb-real-estate' );
		$paragraphs = array( __( 'The last call of the language model succeeded, or none was made yet.', 'mb-real-estate' ) );

		if ( ! $this->is_configured ) {
			$label      = __( 'The AI search is off: no API key is set', 'mb-real-estate' );
			$paragraphs = array( __( 'Visitors get the plain text search. Set ANTHROPIC_API_KEY in .env to turn the AI search on.', 'mb-real-estate' ) );
		}

		if ( null !== $failure ) {
			// The provider refuses the request itself: waiting does not help.
			$is_permanent = 1 === preg_match( '/status (400|401|403|404)\b/', $failure['message'] );
			$status       = $is_permanent ? 'critical' : 'recommended';
			$label        = $is_permanent ? __( 'The AI search cannot use its language model', 'mb-real-estate' ) : __( 'The language model of the AI search failed lately', 'mb-real-estate' );
			$paragraphs   = array(
				sprintf(
					/* translators: 1: number of failures, 2: date and time, 3: technical message in English. */
					__( 'Calls of the language model failed in a row: %1$d. The last one, on %2$s: %3$s', 'mb-real-estate' ),
					$failure['count'],
					wp_date( 'Y-m-d H:i:s T', $failure['time'] ),
					$failure['message']
				),
				$is_permanent
					? __( 'The provider refuses the request, and that does not pass by itself. Check the API key (ANTHROPIC_API_KEY in .env), the model ID and the account of the provider.', 'mb-real-estate' )
					: __( 'A timeout, a rate limit or an overload of the provider usually passes by itself. If the number keeps growing, check the status of the provider and the limits of the account.', 'mb-real-estate' ),
				__( 'Visitors get the plain text search meanwhile. The record is removed by the next answer of the language model.', 'mb-real-estate' ),
			);
		}

		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Property search', 'mb-real-estate' ),
				'color' => 'blue',
			),
			'description' => '<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST,
		);
	}
}

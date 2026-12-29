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
	 * Tells Site Health whether the last call of the language model failed.
	 *
	 * @return array<string, mixed>
	 */
	public function check(): array {
		$failure    = $this->last();
		$label      = __( 'The AI search has no recorded failure of its language model', 'mb-real-estate' );
		$paragraphs = array( __( 'The last call of the language model succeeded, or none was made yet. Without an API key visitors get the plain text search.', 'mb-real-estate' ) );

		if ( null !== $failure ) {
			$label      = __( 'The AI search falls back to the plain text search', 'mb-real-estate' );
			$paragraphs = array(
				sprintf(
					/* translators: 1: number of failures, 2: date and time, 3: technical message in English. */
					__( 'Calls of the language model failed in a row: %1$d. The last one, on %2$s: %3$s', 'mb-real-estate' ),
					$failure['count'],
					wp_date( 'Y-m-d H:i:s T', $failure['time'] ),
					$failure['message']
				),
				__( 'Check the API key (ANTHROPIC_API_KEY in .env), the model ID and the account of the provider. Visitors get the plain text search meanwhile.', 'mb-real-estate' ),
			);
		}

		return array(
			'label'       => $label,
			'status'      => null === $failure ? 'good' : 'recommended',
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

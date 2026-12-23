<?php
/**
 * Search index in Site Health.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

use MB\RealEstate\Contracts\Service;

defined( 'ABSPATH' ) || exit;

/**
 * Tells the administrator whether the search answers and whether its rows are up to date.
 *
 * The rows are not counted: that reads every property.
 *
 * @phpstan-type Result array{label: string, status: string, badge: array{label: string, color: string}, description: string, actions: string, test: string}
 * @phpstan-type Summary array{status: 'good'|'recommended'|'critical', label: string, paragraphs: list<string>}
 */
final class IndexHealth implements Service {

	private const TEST = 'mbre_property_index';

	/**
	 * Constructor.
	 *
	 * @param IndexTable  $table  Index table.
	 * @param IndexState  $state  Index completeness.
	 * @param IndexSchema $schema Index schema.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly IndexState $state,
		private readonly IndexSchema $schema,
	) {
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
	 * Adds the test of the index.
	 *
	 * @param array<string, array<string, mixed>> $tests Tests by type.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_test( array $tests ): array {
		$tests['direct'][ self::TEST ] = array(
			'label' => __( 'Property search index', 'mb-real-estate' ),
			'test'  => array( $this, 'check' ),
		);

		return $tests;
	}

	/**
	 * Checks the index for Site Health.
	 *
	 * @return array<string, mixed>
	 * @phpstan-return Result
	 */
	public function check(): array {
		return $this->result( $this->describe( true ) );
	}

	/**
	 * Tells the same in plain texts, not escaped and without the WP-CLI command.
	 *
	 * @return array{status: string, label: string, paragraphs: list<string>}
	 * @phpstan-return Summary
	 */
	public function summary(): array {
		return $this->describe( false );
	}

	/**
	 * Describes the state of the index.
	 *
	 * @param bool $has_command Whether to name the WP-CLI command that repairs the index.
	 * @return array{status: string, label: string, paragraphs: list<string>}
	 * @phpstan-return Summary
	 */
	private function describe( bool $has_command ): array {
		$has_table = $this->table->exists( $this->table->name() );

		if ( null === $has_table ) {
			return array(
				'status'     => 'recommended',
				'label'      => __( 'The property search index cannot be checked', 'mb-real-estate' ),
				'paragraphs' => array( __( 'The database did not answer. Open this page again later.', 'mb-real-estate' ) ),
			);
		}

		if ( ! $has_table || ! $this->state->is_filled() ) {
			$error = $this->schema->error();

			return array(
				'status'     => 'critical',
				'label'      => __( 'The property search is not available', 'mb-real-estate' ),
				'paragraphs' => array(
					__( 'The search index is missing or not filled yet, so visitors cannot search for properties.', 'mb-real-estate' ),
					match ( true ) {
						null !== $error => __( 'The index cannot be created and is tried again every few minutes. Check the database and the PHP error log.', 'mb-real-estate' ),
						$this->state->has_given_up() => $this->failing_text(),
						default => __( 'It is filled automatically within a few minutes if WP-Cron works.', 'mb-real-estate' ),
					},
					...$this->details( $has_command, $error ),
				),
			);
		}

		if ( ! $this->state->is_complete() ) {
			return array(
				'status'     => 'recommended',
				'label'      => __( 'Some properties in the search may be outdated', 'mb-real-estate' ),
				'paragraphs' => array(
					__( 'The search works, but some changes of properties could not be written to its index.', 'mb-real-estate' ),
					$this->state->has_given_up() ? $this->failing_text() : __( 'The index is repaired automatically, usually within an hour, if WP-Cron works.', 'mb-real-estate' ),
					...$this->details( $has_command ),
				),
			);
		}

		$skipped = $this->table->missing( $this->state->skipped() );

		if ( array() !== $skipped ) {
			return array(
				'status'     => 'recommended',
				'label'      => __( 'Some properties are missing from the search', 'mb-real-estate' ),
				'paragraphs' => array(
					/* translators: %s: comma-separated property IDs. */
					sprintf( __( 'The search works, but the properties with these IDs could not be added to its index: %s.', 'mb-real-estate' ), implode( ', ', $skipped ) ),
					__( 'The reasons are in the PHP error log. When the cause is removed, save these properties again.', 'mb-real-estate' ),
				),
			);
		}

		return array(
			'status'     => 'good',
			'label'      => __( 'The property search index is up to date', 'mb-real-estate' ),
			'paragraphs' => array( __( 'The search answers from an index of all published properties.', 'mb-real-estate' ) ),
		);
	}

	/**
	 * Returns the text for a rebuild that has failed several times.
	 *
	 * @return string
	 */
	private function failing_text(): string {
		return __( 'The automatic rebuild keeps failing and is tried again every hour. Check the database and the PHP error log.', 'mb-real-estate' );
	}

	/**
	 * Returns the last problem, its age and the command that repairs the index at once.
	 *
	 * @param bool        $has_command Whether to name the command.
	 * @param string|null $error       Error of the table, which comes before the stored problem.
	 * @return list<string>
	 */
	private function details( bool $has_command, ?string $error = null ): array {
		$details   = array();
		$problem   = $error ?? $this->state->problem();
		$timestamp = null === $error ? $this->state->problem_timestamp() : null;

		if ( null !== $problem && null !== $timestamp ) {
			/* translators: 1: time difference, for example "2 hours". 2: technical message in English. */
			$details[] = sprintf( __( 'Last problem, %1$s ago: %2$s', 'mb-real-estate' ), human_time_diff( $timestamp ), $problem );
		} elseif ( null !== $problem ) {
			/* translators: %s: technical message in English. */
			$details[] = sprintf( __( 'Last problem: %s', 'mb-real-estate' ), $problem );
		}

		if ( $has_command ) {
			/* translators: %s: WP-CLI command. */
			$details[] = sprintf( __( 'To rebuild the index at once, run %s in WP-CLI.', 'mb-real-estate' ), '"wp mbre index rebuild"' );
		}

		return $details;
	}

	/**
	 * Builds the result in the format of Site Health.
	 *
	 * @param array{status: string, label: string, paragraphs: list<string>} $summary State of the index.
	 * @phpstan-param Summary $summary
	 * @return array<string, mixed>
	 * @phpstan-return Result
	 */
	private function result( array $summary ): array {
		return array(
			'label'       => $summary['label'],
			'status'      => $summary['status'],
			'badge'       => array(
				'label' => __( 'Property search', 'mb-real-estate' ),
				'color' => 'blue',
			),
			'description' => '<p>' . implode( '</p><p>', array_map( 'esc_html', $summary['paragraphs'] ) ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST,
		);
	}
}

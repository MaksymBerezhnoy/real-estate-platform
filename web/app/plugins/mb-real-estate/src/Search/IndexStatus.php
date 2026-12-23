<?php
/**
 * Search index status.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Search;

defined( 'ABSPATH' ) || exit;

/**
 * Collects the numbers and problems of the index for the status command and the administrator.
 *
 * @phpstan-type Status array{schema_version: int, expected_schema_version: int, published: int|null, has_table: bool|null, rows: int|null, is_matching: bool|null, is_filled: bool, is_complete: bool, running: array{processed: int, total: int, is_background: bool, is_abandoned: bool}|null, rebuilt_timestamp: int|null, last_rebuild: string|null, problem_timestamp: int|null, last_problem: string|null, problems: list<string>}
 */
final class IndexStatus {

	/**
	 * Problem of an index with another number of rows, when no rebuild is running.
	 */
	public const NOT_MATCHING = 'The index does not match the published properties without a password.';

	/**
	 * Constructor.
	 *
	 * @param IndexTable     $table     Index table.
	 * @param IndexState     $state     Index completeness.
	 * @param IndexSchema    $schema    Index schema.
	 * @param IndexRebuilder $rebuilder Rebuild service.
	 */
	public function __construct(
		private readonly IndexTable $table,
		private readonly IndexState $state,
		private readonly IndexSchema $schema,
		private readonly IndexRebuilder $rebuilder,
	) {
	}

	/**
	 * Collects the status. It counts the properties and the rows, which reads all of them.
	 *
	 * Null stands for what does not exist or cannot be read. So `running` is null without a rebuild and also when its
	 * state cannot be read, and `rebuilt_timestamp` when there was no rebuild or its time cannot be read. The versions,
	 * `is_filled` and `is_complete` are never null: they come from options, where a failed read looks like a missing
	 * value. The problems are technical messages in English.
	 *
	 * @return array<string, mixed>
	 * @phpstan-return Status
	 */
	public function collect(): array {
		$rebuilt           = $this->rebuilder->rebuilt_timestamp();
		$rebuilt_timestamp = $rebuilt > 0 ? $rebuilt : null; // A client would show 0 as a date in 1970.
		$problem_timestamp = $this->state->problem_timestamp();
		$progress          = $this->rebuilder->progress();
		$published         = $this->table->expected_count();
		$has_table         = $this->table->exists( $this->table->name() );
		$rows              = false === $has_table ? null : $this->table->count();
		$is_filled         = false !== $has_table && $this->state->is_filled();
		$is_matching       = null;
		$skipped           = false === $has_table ? array() : $this->table->missing( $this->state->skipped() );
		$problems          = array( $this->schema->error(), $this->state->problem() );

		if ( array() !== $skipped ) {
			$problems[] = self::skipped_text( $skipped );
		}

		if ( false !== $has_table && null === $rows ) {
			$problems[] = 'The rows of the index cannot be counted.';
		} elseif ( null === $published ) {
			$problems[] = 'The published properties cannot be counted.';
		} else {
			$is_matching = $rows === $published;
		}

		// The missing rows of these properties are a problem of their own: a rebuild does not add them.
		$is_explained = array() !== $skipped && null !== $rows && $rows + count( $skipped ) === $published;

		if ( false === $is_matching && ! $is_explained ) {
			$is_running = null !== $progress && ! $progress->is_abandoned;
			$problems[] = self::NOT_MATCHING . ( $is_running ? ' A rebuild is running.' : '' );
		}

		return array(
			'schema_version'          => (int) get_option( IndexSchema::VERSION_OPTION ),
			'expected_schema_version' => IndexSchema::VERSION,
			'published'               => $published,
			'has_table'               => $has_table,
			'rows'                    => $rows,
			'is_matching'             => $is_matching,
			'is_filled'               => $is_filled,
			'is_complete'             => $is_filled && $this->state->is_complete(),
			'running'                 => null === $progress ? null : array(
				'processed'     => $progress->processed,
				'total'         => $progress->total,
				'is_background' => $progress->is_background,
				'is_abandoned'  => $progress->is_abandoned,
			),
			'rebuilt_timestamp'       => $rebuilt_timestamp,
			'last_rebuild'            => null === $rebuilt_timestamp ? null : $this->utc( $rebuilt_timestamp ),
			'problem_timestamp'       => $problem_timestamp,
			'last_problem'            => null === $problem_timestamp ? null : $this->utc( $problem_timestamp ),
			'problems'                => array_values( array_filter( $problems ) ),
		);
	}

	/**
	 * Names the properties that a rebuild could not index.
	 *
	 * @param array<int, int> $post_ids Property IDs.
	 * @return string
	 */
	public static function skipped_text( array $post_ids ): string {
		return sprintf( 'Properties that could not be indexed: %s. The reasons are in the PHP error log.', implode( ', ', $post_ids ) );
	}

	/**
	 * Formats a time for the status command.
	 *
	 * @param int $timestamp Time.
	 * @return string
	 */
	private function utc( int $timestamp ): string {
		return gmdate( 'Y-m-d H:i:s', $timestamp ) . ' UTC';
	}
}

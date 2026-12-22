<?php
/**
 * REST endpoint of the search index.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Rest;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Search\IndexHealth;
use MB\RealEstate\Search\IndexRebuilder;
use MB\RealEstate\Search\IndexSchema;
use MB\RealEstate\Search\IndexStatus;
use MB\RealEstate\Search\RebuildProgress;
use RuntimeException;
use Throwable;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the search index to an administrator and rebuilds it: one request starts it, the next ones continue it.
 */
final class IndexController extends WP_REST_Controller implements Service {

	/**
	 * Seconds of batches in one request. A batch takes less than 0.1 s: many of them share one load of WordPress,
	 * the progress moves often enough, and the usual limit of 30 s for a script is far away.
	 */
	private const STEP_SECONDS = 2.0;

	/**
	 * Seconds to wait for another process that is changing the tables.
	 */
	private const LOCK_TIMEOUT = 5;

	/**
	 * Constructor.
	 *
	 * @param IndexRebuilder $rebuilder    Rebuild service.
	 * @param IndexSchema    $index_schema Index schema.
	 * @param IndexStatus    $index_status Numbers of the index.
	 * @param IndexHealth    $index_health Texts about the index.
	 * @param float          $limit        Seconds of batches in one request, 0 for one batch.
	 */
	public function __construct(
		private readonly IndexRebuilder $rebuilder,
		private readonly IndexSchema $index_schema,
		private readonly IndexStatus $index_status,
		private readonly IndexHealth $index_health,
		private readonly float $limit = self::STEP_SECONDS,
	) {
		$this->namespace = 'mbre/v1';
		$this->rest_base = 'index';
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			"/{$this->rest_base}",
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
				'schema' => array( $this, 'get_index_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			"/{$this->rest_base}/rebuild",
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'start' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'force' => array(
							'description' => __( 'Whether to take over from a rebuild that is still running.', 'mb-real-estate' ),
							'type'        => 'boolean',
							'default'     => false,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			"/{$this->rest_base}/rebuild/step",
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'step' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'token' => array(
							'description' => __( 'Token of the rebuild from its start.', 'mb-real-estate' ),
							'type'        => 'string',
							'format'      => 'uuid',
							'required'    => true,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Checks whether the user may see and rebuild the index. WordPress has already checked the nonce of a cookie.
	 *
	 * @return bool
	 */
	public function check_permission(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Returns the state of the index. It counts all properties, so a page asks for it once, not after every step.
	 *
	 * @return WP_REST_Response
	 */
	public function show(): WP_REST_Response {
		$status = $this->index_status->collect();

		return new WP_REST_Response(
			array(
				'summary'      => $this->index_health->summary(),
				'published'    => $status['published'],
				'rows'         => $status['rows'],
				'is_matching'  => $status['is_matching'],
				'last_rebuild' => null === $status['rebuilt_timestamp'] ? null : gmdate( DATE_RFC3339, $status['rebuilt_timestamp'] ),
				'running'      => $status['running'],
				'problems'     => $status['problems'],
			)
		);
	}

	/**
	 * Starts a rebuild.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function start( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		if ( ! $this->index_schema->ensure( self::LOCK_TIMEOUT ) ) {
			return $this->failure( $this->index_schema->error() ?? 'The table of the index cannot be checked, or another process is changing it.' );
		}

		$is_forced = (bool) $request->get_param( 'force' );

		try {
			return $this->respond( $this->rebuilder->start( $is_forced ) );
		} catch ( RuntimeException $exception ) {
			$running = $this->rebuilder->progress();

			if ( ! $is_forced && null !== $running && ! $running->is_background && ! $running->is_abandoned ) {
				return $this->error( 409, 'mbre_index_rebuild_running', __( 'Another rebuild of the index is running.', 'mb-real-estate' ), $exception->getMessage() );
			}

			return $this->failure( $exception->getMessage(), $exception );
		}
	}

	/**
	 * Continues a rebuild; the last step puts the new index in place.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function step( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		global $wpdb;

		$token    = (string) $request->get_param( 'token' );
		$deadline = microtime( true ) + $this->limit;

		try {
			do {
				$progress = $this->rebuilder->step( $token );
			} while ( ! $progress->is_done && microtime( true ) < $deadline );
		} catch ( Throwable $exception ) { // WordPress throws an Error when it cannot read a term.
			$running = $this->rebuilder->progress();
			// When the options cannot be read, it looks as if no rebuild were running.
			$error = null === $running ? $wpdb->last_error : '';

			if ( '' === $error && $token !== $running?->token ) {
				return $this->error( 409, 'mbre_index_rebuild_replaced', __( 'This rebuild was finished or replaced by another one.', 'mb-real-estate' ), $exception->getMessage() );
			}

			// Otherwise the next rebuild would have to wait until this one counts as abandoned.
			$this->rebuilder->discard( $token );

			return $this->failure( '' === $error ? $exception->getMessage() : $error, $exception );
		}

		return $this->respond( $progress );
	}

	/**
	 * Returns the schema of the state of the index.
	 *
	 * @return array<string, mixed>
	 */
	public function get_index_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'mbre-index',
			'type'       => 'object',
			'properties' => array(
				'summary'      => array(
					'description' => __( 'State of the index in the words of Site Health, as plain text.', 'mb-real-estate' ),
					'type'        => 'object',
					'properties'  => array(
						'status'     => array(
							'type' => 'string',
							'enum' => array( 'good', 'recommended', 'critical' ),
						),
						'label'      => array( 'type' => 'string' ),
						'paragraphs' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
				'published'    => array(
					'description' => __( 'Number of published properties without a password, null when they cannot be counted.', 'mb-real-estate' ),
					'type'        => array( 'integer', 'null' ),
				),
				'rows'         => array(
					'description' => __( 'Number of properties in the index, null when they cannot be counted.', 'mb-real-estate' ),
					'type'        => array( 'integer', 'null' ),
				),
				'is_matching'  => array(
					'description' => __( 'Whether both numbers are the same, null when one of them is unknown.', 'mb-real-estate' ),
					'type'        => array( 'boolean', 'null' ),
				),
				'last_rebuild' => array(
					'description' => __( 'Time of the last rebuild in UTC, null when there was none or it is unknown.', 'mb-real-estate' ),
					'type'        => array( 'string', 'null' ),
					'format'      => 'date-time',
				),
				'running'      => array(
					'description' => __( 'Rebuild that has not finished, null when there is none.', 'mb-real-estate' ),
					'type'        => array( 'object', 'null' ),
					'properties'  => array(
						'processed'     => array( 'type' => 'integer' ),
						'total'         => array( 'type' => 'integer' ),
						'is_background' => array( 'type' => 'boolean' ),
						'is_abandoned'  => array( 'type' => 'boolean' ),
					),
				),
				'problems'     => array(
					'description' => __( 'Technical messages in English.', 'mb-real-estate' ),
					'type'        => 'array',
					'items'       => array( 'type' => 'string' ),
				),
			),
		);
	}

	/**
	 * Returns the schema of a rebuild.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema(): array {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'mbre-index-rebuild',
			'type'       => 'object',
			'properties' => array(
				'token'     => array(
					'description' => __( 'Token for the next step.', 'mb-real-estate' ),
					'type'        => 'string',
					'format'      => 'uuid',
				),
				'processed' => array(
					'description' => __( 'Number of properties processed so far.', 'mb-real-estate' ),
					'type'        => 'integer',
				),
				'total'     => array(
					'description' => __( 'Number of properties to process.', 'mb-real-estate' ),
					'type'        => 'integer',
				),
				'is_done'   => array(
					'description' => __( 'Whether the new index is in place.', 'mb-real-estate' ),
					'type'        => 'boolean',
				),
			),
		);
	}

	/**
	 * Describes a rebuild.
	 *
	 * @param RebuildProgress $progress Progress.
	 * @return WP_REST_Response
	 */
	private function respond( RebuildProgress $progress ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'token'     => $progress->token,
				'processed' => $progress->processed,
				'total'     => $progress->total,
				'is_done'   => $progress->is_done,
			)
		);
	}

	/**
	 * Logs a failure, which may be a mistake in code, and builds its error.
	 *
	 * @param string         $details   Technical message in English.
	 * @param Throwable|null $exception What has failed.
	 * @return WP_Error
	 */
	private function failure( string $details, ?Throwable $exception = null ): WP_Error {
		$place = null === $exception ? '' : sprintf( ' (%s in %s:%d)', get_class( $exception ), $exception->getFile(), $exception->getLine() );
		error_log( "MB Real Estate index, not rebuilt: {$details}{$place}" ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The answer is seen only once.

		return $this->error( 500, 'mbre_index_rebuild_failed', __( 'The index could not be rebuilt.', 'mb-real-estate' ), $details );
	}

	/**
	 * Builds an error. Only an administrator gets here, so the technical message may name a problem of the database.
	 *
	 * @param int    $status  HTTP status.
	 * @param string $code    Error code.
	 * @param string $message Message for the page.
	 * @param string $details Technical message in English.
	 * @return WP_Error
	 */
	private function error( int $status, string $code, string $message, string $details ): WP_Error {
		return new WP_Error(
			$code,
			$message,
			array(
				'status'  => $status,
				'details' => $details,
			)
		);
	}
}

<?php
/**
 * Search phrase parser endpoint.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Rest;

use MB\RealEstate\Ai\QueryParser;
use MB\RealEstate\Ai\RequestLimits;
use MB\RealEstate\Contracts\FilterModel;
use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Search\SearchCriteria;
use Throwable;
use WP_Error;
use WP_HTTP_Response;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Answers POST /mbre/v1/search/parse.
 */
final class ParseController implements Service {

	public const ROUTE = '/search/parse';

	/**
	 * Constructor.
	 *
	 * @param QueryParser          $parser     Phrase parser.
	 * @param RequestLimits        $limits     Request limits.
	 * @param PropertiesController $properties Search endpoint, for the schema of the language.
	 * @param FilterModel          $model      Language model of the parser: without a key nothing is counted.
	 */
	public function __construct(
		private readonly QueryParser $parser,
		private readonly RequestLimits $limits,
		private readonly PropertiesController $properties,
		private readonly FilterModel $model,
	) {
	}

	/**
	 * Registers the service's hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'forbid_caching' ), 10, 3 );
	}

	/**
	 * Keeps every answer of the route, also a refused request, out of browsers and proxies.
	 *
	 * @param WP_HTTP_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_HTTP_Response
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function forbid_caching( WP_HTTP_Response $response, WP_REST_Server $server, WP_REST_Request $request ): WP_HTTP_Response {
		// WordPress matches a route in any case of its letters.
		if ( 0 === strcasecmp( '/mbre/v1' . self::ROUTE, $request->get_route() ) ) {
			$response->header( 'Cache-Control', 'no-store' );
		}

		return $response;
	}

	/**
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			'mbre/v1',
			self::ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'parse' ),
				// Public: any visitor searches, nothing is changed. The cost is held by RequestLimits, not by a nonce,
				// which is the same for every logged-out visitor and printed on every page.
				'permission_callback' => '__return_true',
				// The search has the argument "lang" only on a site with languages.
				'args'                => array(
					'text' => array(
						'description' => __( 'Search phrase in the words of the visitor.', 'mb-real-estate' ),
						'type'        => 'string',
						'required'    => true,
						'minLength'   => 1,
						'maxLength'   => SearchCriteria::MAX_TEXT_LENGTH,
					),
				) + array_intersect_key( $this->properties->get_collection_params(), array( 'lang' => true ) ),
			)
		);
	}

	/**
	 * Returns the filters read from a phrase, or the phrase for the plain search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function parse( WP_REST_Request $request ): WP_REST_Response {
		try {
			$is_billed = $this->model->is_configured();
		} catch ( Throwable ) {
			// The parser answers with a fallback and does not call the model.
			$is_billed = false;
		}

		// Only the address of the connection: a forwarding header is whatever the client wrote.
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		// Without a key there is no bill to limit, and the request writes nothing.
		$wait = $is_billed ? $this->limits->admit( $address ) : 0;

		if ( 0 === $wait ) {
			return new WP_REST_Response( $this->parser->parse( (string) $request['text'], $request['lang'] )->to_array() );
		}

		$error = new WP_Error( 'mbre_too_many_requests', __( 'Too many search phrases. Try again later or use the filters.', 'mb-real-estate' ), array( 'status' => 429 ) );

		// A WP_Error cannot carry headers.
		$response = rest_convert_error_to_response( $error );
		$response->header( 'Retry-After', (string) $wait );

		return $response;
	}
}

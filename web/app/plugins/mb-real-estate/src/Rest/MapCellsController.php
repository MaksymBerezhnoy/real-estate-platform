<?php
/**
 * Map cells endpoint.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Rest;

use MB\RealEstate\Contracts\Service;
use MB\RealEstate\Search\MapTile;
use MB\RealEstate\Search\PropertySearch;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Answers GET /mbre/v1/map/cells: the properties of one map tile, merged by the cells of its grid.
 */
final class MapCellsController implements Service {

	/**
	 * Arguments of the property search that a map does not take.
	 */
	private const UNUSED_PARAMS = array(
		'sort'     => true,
		'page'     => true,
		'per_page' => true,
	);

	/**
	 * Constructor.
	 *
	 * @param PropertySearch       $search     Property search.
	 * @param PropertiesController $properties Search endpoint: the filters, the language and the cache rules are its own.
	 */
	public function __construct(
		private readonly PropertySearch $search,
		private readonly PropertiesController $properties,
	) {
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
	 * Registers the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$number = array(
			'type'     => 'integer',
			'minimum'  => 0,
			'required' => true,
		);

		register_rest_route(
			'mbre/v1',
			'/map/cells',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_cells' ),
					// Public: reads only what the catalog shows to every visitor.
					'permission_callback' => '__return_true',
					'args'                => array(
						'z' => array(
							'description' => __( 'Zoom level of the map tile.', 'mb-real-estate' ),
							'minimum'     => MapTile::MIN_ZOOM,
							'maximum'     => MapTile::MAX_ZOOM,
						) + $number,
						'x' => array( 'description' => __( 'Column of the map tile, from the west.', 'mb-real-estate' ) ) + $number,
						'y' => array( 'description' => __( 'Row of the map tile, from the north.', 'mb-real-estate' ) ) + $number,
					) + array_diff_key( $this->properties->get_collection_params(), self::UNUSED_PARAMS ),
				),
				'schema' => array( $this, 'get_schema' ),
			)
		);
	}

	/**
	 * Returns the cells of a tile that have properties.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function get_cells( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$tile = MapTile::from_input( $request['z'], $request['x'], $request['y'] );

		if ( null === $tile ) {
			return new WP_Error( 'mbre_invalid_tile', __( 'The map has no such tile at this zoom level.', 'mb-real-estate' ), array( 'status' => 400 ) );
		}

		$search = $this->properties->read_search( $request );

		if ( ! is_array( $search ) ) {
			return $search;
		}

		// A property outside the box of the map is in the catalog but not on the map, as an area of the search cannot reach it.
		$box   = PropertiesController::POLYGON_BOUNDS;
		$cells = $tile->touches( $box ) ? $this->search->cells( $search[0], $search[1], $tile, $box ) : array();

		if ( null === $cells ) {
			return $this->properties->unavailable();
		}

		$response = new WP_REST_Response( $cells );

		if ( ! $this->search->is_complete() ) {
			$response->header( PropertiesController::INCOMPLETE_HEADER, '1' );
		}

		$this->properties->add_cache_header( $request, $response );

		return $response;
	}

	/**
	 * Returns the schema of a cell.
	 *
	 * @return array<string, mixed>
	 */
	public function get_schema(): array {
		$properties = array(
			'lat'   => array(
				'description' => __( 'Latitude of the dot: the mean of the properties in the cell.', 'mb-real-estate' ),
				'type'        => 'number',
			),
			'lng'   => array(
				'description' => __( 'Longitude of the dot: the mean of the properties in the cell.', 'mb-real-estate' ),
				'type'        => 'number',
			),
			'count' => array(
				'description' => __( 'Number of properties in the cell.', 'mb-real-estate' ),
				'type'        => 'integer',
			),
			'price' => array(
				'description' => __( 'Lowest known price in the cell in US dollars; 0 when no price is known.', 'mb-real-estate' ),
				'type'        => 'integer',
			),
			'id'    => array(
				'description' => __( 'Property ID. Only in a cell with one property.', 'mb-real-estate' ),
				'type'        => 'integer',
			),
		);

		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'mbre-map-cell',
			'type'       => 'object',
			'properties' => array_map( static fn ( array $property ): array => $property + array( 'readonly' => true ), $properties ),
		);
	}
}

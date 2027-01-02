<?php
/**
 * Property search endpoint.
 *
 * @package MB\RealEstate
 */

declare( strict_types=1 );

namespace MB\RealEstate\Rest;

use MB\RealEstate\Card\CardCache;
use MB\RealEstate\Card\CardMarkup;
use MB\RealEstate\Contracts\Service;
use MB\RealEstate\I18n\TranslatedTerms;
use MB\RealEstate\Meta\MetaKey;
use MB\RealEstate\PostTypes\Property;
use MB\RealEstate\Search\IndexLanguage;
use MB\RealEstate\Search\PropertySearch;
use MB\RealEstate\Search\SearchCriteria;
use MB\RealEstate\Search\SearchPolygon;
use MB\RealEstate\Search\SearchSort;
use WP_Error;
use WP_Post;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Answers GET /mbre/v1/properties.
 */
final class PropertiesController extends WP_REST_Controller implements Service {

	/**
	 * Header of a response from an index that may lack some properties.
	 */
	public const INCOMPLETE_HEADER = 'X-MBRE-Index-Incomplete';

	/**
	 * Most vertices of a map area. Its edges are checked pair by pair: 100 vertices take about 2 ms.
	 */
	public const MAX_POLYGON_VERTICES = 100;

	/**
	 * Most bytes of a map area sent as one string.
	 */
	public const MAX_POLYGON_LENGTH = 4000;

	/**
	 * Box that holds every vertex of a map area, Kyiv with a margin: west, south, east, north.
	 */
	public const POLYGON_BOUNDS = array( 29.8, 49.9, 31.3, 50.9 );

	/**
	 * Field with the card of a property as HTML. Returned only when "_fields" names it.
	 */
	public const CARD_FIELD = 'card_html';

	/**
	 * Seconds after which a client may repeat a request that the index could not answer.
	 */
	private const RETRY_AFTER = 60;

	/**
	 * Seconds for which a browser or a shared cache may reuse a found page.
	 */
	private const CACHE_MAX_AGE = 60;

	/**
	 * Public meta by response field. A new meta key stays private until it is added here.
	 */
	private const META_FIELDS = array(
		'price'          => MetaKey::Price,
		'previous_price' => MetaKey::PreviousPrice,
		'area'           => MetaKey::Area,
		'rooms'          => MetaKey::Rooms,
		'floor'          => MetaKey::Floor,
		'floors_total'   => MetaKey::FloorsTotal,
		'latitude'       => MetaKey::Latitude,
		'longitude'      => MetaKey::Longitude,
		'address'        => MetaKey::Address,
	);

	/**
	 * Constructor.
	 *
	 * @param PropertySearch $search   Property search.
	 * @param IndexLanguage  $language Languages of the index.
	 */
	public function __construct(
		private readonly PropertySearch $search,
		private readonly IndexLanguage $language = new IndexLanguage(),
	) {
		$this->namespace = 'mbre/v1';
		$this->rest_base = 'properties';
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
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_items' ),
					// Public: reads only what the catalog shows to every visitor.
					'permission_callback' => '__return_true',
					'args'                => $this->get_collection_params(),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Returns a page of properties.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$search = $this->read_search( $request );

		if ( ! is_array( $search ) ) {
			return $search;
		}

		list( $criteria, $language ) = $search;
		$result                      = $this->search->search( $criteria, $language );

		if ( null === $result ) {
			return $this->unavailable();
		}

		if ( $result->total > 0 && $criteria->page > $result->total_pages ) {
			return new WP_Error( 'mbre_invalid_page_number', __( 'The page number is larger than the number of pages.', 'mb-real-estate' ), array( 'status' => 400 ) );
		}

		$has_cards = self::has_cards( $request );

		if ( $has_cards ) {
			// Everything the cards read, in a fixed number of queries.
			CardCache::prime( $result->ids );
		} else {
			// The terms are for the permalink filter of Polylang.
			_prime_post_caches( $result->ids );
		}

		// A request to the REST API has the locale of the site, whatever language it asks for.
		$locale      = $has_cards ? $this->language->locale( $language ) : '';
		$is_switched = '' !== $locale && switch_to_locale( $locale );

		$posts   = array_filter( array_map( 'get_post', $result->ids ), static fn ( ?WP_Post $post ): bool => null !== $post && Property::is_public( $post ) );
		$prepare = fn ( WP_Post $post ): mixed => $this->prepare_response_for_collection( $this->prepare_item_for_response( $post, $request ) );

		try {
			$items = array_values( array_map( $prepare, $posts ) );
		} finally {
			// Also when a card throws: the caller of an internal request keeps its locale.
			if ( $is_switched ) {
				restore_previous_locale();
			}
		}

		$response = new WP_REST_Response( $items );

		$response->header( 'X-WP-Total', (string) $result->total );
		$response->header( 'X-WP-TotalPages', (string) $result->total_pages );

		if ( ! $result->is_complete ) {
			$response->header( self::INCOMPLETE_HEADER, '1' );
		}

		$url = add_query_arg( urlencode_deep( $request->get_query_params() ), rest_url( $this->namespace . '/' . $this->rest_base ) );

		if ( $criteria->page > 1 ) {
			$response->link_header( 'prev', add_query_arg( 'page', $criteria->page - 1, $url ) );
		}

		if ( $criteria->page < $result->total_pages ) {
			$response->link_header( 'next', add_query_arg( 'page', $criteria->page + 1, $url ) );
		}

		$this->add_cache_header( $request, $response );

		return $response;
	}

	/**
	 * Reads what a request searches for.
	 *
	 * @param WP_REST_Request $request Request that has passed the schema of the arguments.
	 * @return array{0: SearchCriteria, 1: string}|WP_REST_Response|WP_Error Criteria and the language of the properties, or the answer of a request that cannot be searched.
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function read_search( WP_REST_Request $request ): array|WP_REST_Response|WP_Error {
		// WordPress reads a JSON body before the query string even for GET, and a cache keys by the URL.
		if ( ! empty( $request->get_json_params() ) ) {
			return new WP_Error( 'mbre_body_not_allowed', __( 'The search takes its arguments from the URL only.', 'mb-real-estate' ), array( 'status' => 400 ) );
		}

		// The route does not know its languages then, and a cache would keep the default one for every address.
		if ( $this->language->is_list_lost() ) {
			return $this->unavailable();
		}

		$input = $request->get_params();
		// Not the language of Polylang: it takes an encoded address of the REST API for a page and ignores the argument.
		$language = $this->language->requested( $input['lang'] ?? null );

		// As in the catalog: the ID may come from a page in another language.
		foreach ( array( 'type', 'district' ) as $field ) {
			$input[ $field ] = TranslatedTerms::read( (int) ( $input[ $field ] ?? 0 ), $language );

			// With the given ID the page would be empty, and a cache would keep it.
			if ( null === $input[ $field ] ) {
				return $this->unavailable();
			}
		}

		// Checked by validate_polygon(); empty for any place.
		$vertices = self::polygon_vertices( $request['polygon'] );
		$polygon  = array() === $vertices ? null : SearchPolygon::from_vertices( $vertices );

		return array( SearchCriteria::from_input( $input, $polygon ), $language );
	}

	/**
	 * Lets a browser or a shared cache reuse an answer to a visitor.
	 *
	 * @param WP_REST_Request  $request  Request.
	 * @param WP_REST_Response $response Found answer.
	 * @return void
	 *
	 * @phpstan-param WP_REST_Request<array<string, mixed>> $request
	 */
	public function add_cache_header( WP_REST_Request $request, WP_REST_Response $response ): void {
		/**
		 * Filters the seconds for which a found page may be cached; 0 or less sends no header.
		 *
		 * @param int $max_age Seconds.
		 */
		$max_age = (int) apply_filters( 'mbre_search_cache_max_age', self::CACHE_MAX_AGE );

		// A GET sent as HEAD has no body: a cache must not keep it for the URL.
		if ( null !== $request->get_header( 'X-HTTP-Method-Override' ) || null !== $request->get_param( '_method' ) ) {
			$response->header( 'Cache-Control', 'no-store' );
		} elseif ( $max_age > 0 && ! is_user_logged_in() ) {
			// A logged-in user gets the no-cache headers of WordPress.
			$response->header( 'Cache-Control', 'public, max-age=' . $max_age );
		}
	}

	/**
	 * Returns the answer of a search that does not work now.
	 *
	 * @return WP_REST_Response
	 */
	public function unavailable(): WP_REST_Response {
		$error = new WP_Error( 'mbre_search_unavailable', __( 'The property search is temporarily unavailable.', 'mb-real-estate' ), array( 'status' => 503 ) );

		// A WP_Error cannot carry headers.
		$response = rest_convert_error_to_response( $error );
		$response->header( 'Retry-After', (string) self::RETRY_AFTER );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Checks whether the request names the card field.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function has_cards( WP_REST_Request $request ): bool {
		$fields = $request['_fields'];

		return ( is_string( $fields ) || is_array( $fields ) ) && in_array( self::CARD_FIELD, wp_parse_list( $fields ), true );
	}

	/**
	 * Checks a map area: the cheap limits first, the edges last.
	 *
	 * @param mixed           $value   Raw value.
	 * @param WP_REST_Request $request Request.
	 * @param string          $param   Argument name.
	 * @return true|WP_Error
	 */
	public function validate_polygon( $value, $request, $param ) {
		if ( is_string( $value ) && strlen( $value ) > self::MAX_POLYGON_LENGTH ) {
			/* translators: 1: argument name, 2: number of bytes. */
			return new WP_Error( 'mbre_polygon_too_long', sprintf( __( '%1$s must be at most %2$d bytes long.', 'mb-real-estate' ), $param, self::MAX_POLYGON_LENGTH ) );
		}

		$items = self::polygon_items( $value );

		if ( null === $items ) {
			/* translators: %s: argument name. */
			return new WP_Error( 'mbre_polygon_empty_item', sprintf( __( '%s must be numbers separated by commas, with no empty item.', 'mb-real-estate' ), $param ) );
		}

		// The type, the numbers and their count, from the schema.
		$valid = rest_validate_request_arg( $items, $request, $param );

		if ( true !== $valid ) {
			return $valid;
		}

		$vertices = self::polygon_vertices( $value );

		if ( array() === $vertices ) {
			return true;
		}

		if ( count( $vertices ) < 3 || 2 !== count( end( $vertices ) ) ) {
			/* translators: %s: argument name. */
			return new WP_Error( 'mbre_polygon_not_pairs', sprintf( __( '%s must be the latitude and the longitude of at least 3 vertices.', 'mb-real-estate' ), $param ) );
		}

		list( $west, $south, $east, $north ) = self::POLYGON_BOUNDS;

		foreach ( $vertices as list( $longitude, $latitude ) ) {
			// Also false for an infinite number.
			if ( ! ( $south <= $latitude && $latitude <= $north && $west <= $longitude && $longitude <= $east ) ) {
				/* translators: 1: argument name, 2: south, 3: north, 4: west, 5: east, in degrees. */
				return new WP_Error( 'mbre_polygon_out_of_bounds', sprintf( __( 'Every vertex of %1$s must have a latitude from %2$s to %3$s and a longitude from %4$s to %5$s.', 'mb-real-estate' ), $param, $south, $north, $west, $east ) );
			}
		}

		// Last: the only check that is not linear, and get_items() repeats it to get the polygon.
		if ( null === SearchPolygon::from_vertices( $vertices ) ) {
			/* translators: %s: argument name. */
			return new WP_Error( 'mbre_polygon_not_simple', sprintf( __( '%s must have at least 3 different vertices and edges that neither touch nor cross.', 'mb-real-estate' ), $param ) );
		}

		return true;
	}

	/**
	 * Returns a map area as one string, so that the page links keep the form of the address.
	 *
	 * @param mixed $value Raw value that has passed validate_polygon().
	 * @return string
	 */
	public function sanitize_polygon( $value ): string {
		return implode( ',', array_merge( ...array_map( 'array_reverse', self::polygon_vertices( $value ) ) ) );
	}

	/**
	 * Reads the vertices of a map area.
	 *
	 * @param mixed $value Raw value: latitude and longitude in turn, as a list or a string with commas.
	 * @return array<int, array<int, float>> Longitude and latitude of each vertex, as a polygon takes them.
	 */
	private static function polygon_vertices( mixed $value ): array {
		$numbers = array_map( 'floatval', array_filter( self::polygon_items( $value ) ?? array(), 'is_scalar' ) );

		return array_map( 'array_reverse', array_chunk( $numbers, 2 ) );
	}

	/**
	 * Splits a map area into its items. WordPress would drop the empty ones and close up the rest.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, mixed>|null Empty only for an empty string or list. Null for an empty item of a string or for another type.
	 */
	private static function polygon_items( mixed $value ): ?array {
		// The schema checks the items of a list.
		if ( ! is_string( $value ) ) {
			return is_array( $value ) ? $value : null;
		}

		$items = '' === $value ? array() : array_map( 'trim', explode( ',', $value ) );

		return in_array( '', $items, true ) ? null : $items;
	}

	/**
	 * Returns the fields of a property.
	 *
	 * @param WP_Post         $item    Property.
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function prepare_item_for_response( $item, $request ) {
		$fields = $this->get_fields_for_response( $request );
		$values = array(
			'id'             => static fn (): int => $item->ID,
			'link'           => static fn (): string => (string) get_permalink( $item ),
			'title'          => static fn (): string => html_entity_decode( wp_strip_all_tags( get_the_title( $item ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			'date_gmt'       => static fn (): string => (string) mysql_to_rfc3339( $item->post_date_gmt ),
			self::CARD_FIELD => static fn (): string => CardMarkup::render( $item->ID ),
		);
		$data   = array();

		// Without "_fields" WordPress takes every field of the schema: the card is not one of them.
		if ( ! self::has_cards( $request ) ) {
			$fields = array_diff( $fields, array( self::CARD_FIELD ) );
		}

		// A field is computed only when it is asked for.
		foreach ( $values as $name => $value ) {
			if ( rest_is_field_included( $name, $fields ) ) {
				$data[ $name ] = $value();
			}
		}

		foreach ( self::META_FIELDS as $name => $key ) {
			if ( rest_is_field_included( $name, $fields ) ) {
				$data[ $name ] = $key->sanitize( get_post_meta( $item->ID, $key->value, true ) );
			}
		}

		return new WP_REST_Response( $this->add_additional_fields_to_object( $data, $request ) );
	}

	/**
	 * Returns the schema of a property.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}

		$properties = array(
			'id'       => array(
				'description' => __( 'Property ID.', 'mb-real-estate' ),
				'type'        => 'integer',
			),
			'link'     => array(
				'description' => __( 'Property page URL.', 'mb-real-estate' ),
				'type'        => 'string',
				'format'      => 'uri',
			),
			'title'    => array(
				'description' => __( 'Title as plain text.', 'mb-real-estate' ),
				'type'        => 'string',
			),
			'date_gmt' => array(
				'description' => __( 'Publication date in GMT.', 'mb-real-estate' ),
				'type'        => 'string',
				'format'      => 'date-time',
			),
		);

		foreach ( self::META_FIELDS as $name => $key ) {
			$properties[ $name ] = array( 'description' => $key->description() ) + $key->schema();
		}

		$properties[ self::CARD_FIELD ] = array(
			'description' => __( 'Compact property card as HTML, in the language of the request. Returned only when _fields names it.', 'mb-real-estate' ),
			'type'        => 'string',
		);

		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'mbre-property-search',
			'type'       => 'object',
			'properties' => array_map( static fn ( array $property ): array => $property + array( 'readonly' => true ), $properties ),
		);

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * Returns the schema of the arguments. A value outside it is answered with the status 400.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function get_collection_params() {
		$price  = MetaKey::Price->schema();
		$area   = MetaKey::Area->schema();
		$floor  = MetaKey::Floor->schema();
		$params = array(
			'type'      => array( 'description' => __( 'Property type term ID.', 'mb-real-estate' ) ),
			'district'  => array( 'description' => __( 'District term ID.', 'mb-real-estate' ) ),
			'agency'    => array( 'description' => __( 'Agency term ID.', 'mb-real-estate' ) ),
			'rooms'     => array(
				'description' => __( 'Number of rooms; 4 means four or more.', 'mb-real-estate' ),
				'maximum'     => SearchCriteria::MAX_ROOMS,
			),
			'price_min' => array( 'description' => __( 'Lowest price in US dollars.', 'mb-real-estate' ) ) + $price,
			'price_max' => array( 'description' => __( 'Highest price in US dollars.', 'mb-real-estate' ) ) + $price,
			'area_min'  => array( 'description' => __( 'Smallest area in square meters.', 'mb-real-estate' ) ) + $area,
			'area_max'  => array( 'description' => __( 'Largest area in square meters.', 'mb-real-estate' ) ) + $area,
			'floor_min' => array( 'description' => __( 'Lowest floor; houses have none.', 'mb-real-estate' ) ) + $floor,
			'floor_max' => array( 'description' => __( 'Highest floor; houses have none.', 'mb-real-estate' ) ) + $floor,
		);

		$languages = function_exists( 'pll_languages_list' ) ? pll_languages_list() : array();
		// Polylang reads the argument itself and would answer an unknown language with the default one.
		$language = array() === $languages ? array() : array(
			'lang' => array(
				'description' => __( 'Language of the properties; the default language of the site when it is missing.', 'mb-real-estate' ),
				'type'        => 'string',
				'enum'        => $languages,
			),
		);

		// 0 means "any" in every filter.
		$filter = array(
			'type'    => 'integer',
			'minimum' => 0,
			'default' => 0,
		);

		return array_map( static fn ( array $param ): array => $param + $filter, $params ) + array(
			'text'     => array(
				'description' => __( 'Words from the title or the address.', 'mb-real-estate' ),
				'type'        => 'string',
				'maxLength'   => SearchCriteria::MAX_TEXT_LENGTH,
				'default'     => '',
			),
			'polygon'  => array(
				'description'       => __( 'Map area to search in, empty for any place: the latitude and the longitude of each vertex in turn, in degrees (lat1,lng1,lat2,lng2,...). At least 3 vertices in or around Kyiv; the edges may not touch or cross. A property on the border is found.', 'mb-real-estate' ),
				'type'              => 'array',
				'items'             => array( 'type' => 'number' ),
				'maxItems'          => 2 * self::MAX_POLYGON_VERTICES,
				'validate_callback' => array( $this, 'validate_polygon' ),
				'sanitize_callback' => array( $this, 'sanitize_polygon' ),
			),
			'sort'     => array(
				'description' => __( 'Sort order.', 'mb-real-estate' ),
				'type'        => 'string',
				'enum'        => array_column( SearchSort::cases(), 'value' ),
				'default'     => SearchSort::Newest->value,
			),
			'page'     => array(
				'description' => __( 'Page number.', 'mb-real-estate' ),
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => SearchCriteria::MAX_PAGE,
				'default'     => 1,
			),
			'per_page' => array(
				'description' => __( 'Properties per page.', 'mb-real-estate' ),
				'type'        => 'integer',
				'minimum'     => 1,
				'maximum'     => SearchCriteria::MAX_PER_PAGE,
				'default'     => SearchCriteria::PER_PAGE,
			),
		) + $language;
	}
}

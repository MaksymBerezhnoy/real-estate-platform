import http from 'k6/http';
import { check, sleep } from 'k6';
import { scenario } from 'k6/execution';

// See "Load test" in the README for the parameters.
const BASE_URL = __ENV.BASE_URL || 'https://real-estate-platform.ddev.site';
const SEED = Number( __ENV.SEED || 42 );
const RATE = Number( __ENV.RATE || 4 ); // New visitors per second.
const DURATION = Number( __ENV.DURATION || 60 ); // Seconds in which visitors arrive.
const CONCURRENCY = Number( __ENV.CONCURRENCY || 0 ); // Visitors at a time without pauses, 0 for visitors with pauses.
const START_DELAY = Number( __ENV.START_DELAY || 0 ); // Seconds between setup() and the first visitor.
const LIMIT_FACTOR = Number( __ENV.LIMIT_FACTOR || 1 ); // Multiplies the limits, for another machine.

const ACTIONS = 5;

// Share of each kind of request in percent.
const SHARES = { catalog: 60, api: 15, property: 20, home: 5 };

// Limits of the 95th percentile in ms, for a development machine. docs/benchmarks/object-cache.md has the numbers.
const LIMITS = { catalog: 150, api: 100, property: 150, home: 150 };

const load = CONCURRENCY
	? {
			executor: 'shared-iterations',
			vus: CONCURRENCY,
			iterations: RATE * DURATION,
			maxDuration: '15m',
		}
	: {
			executor: 'constant-arrival-rate',
			rate: RATE,
			duration: `${ DURATION }s`,
			// A visit takes about 12 seconds, so there are some visitors to spare.
			preAllocatedVUs: RATE * 20,
			maxVUs: RATE * 60,
			gracefulStop: '60s',
		};

export const options = {
	scenarios: {
		visitors: { ...load, startTime: `${ START_DELAY }s` },
	},
	summaryTrendStats: [ 'med', 'p(95)', 'max' ],
	thresholds: Object.assign(
		// A visitor that did not come would hide a slow server.
		{ dropped_iterations: [ 'count==0' ] },
		...Object.entries( LIMITS ).map( ( [ kind, limit ] ) => ( {
			[ `http_req_duration{kind:${ kind }}` ]: [
				`p(95)<${ limit * LIMIT_FACTOR }`,
			],
			[ `http_req_failed{kind:${ kind }}` ]: [ 'rate<0.01' ],
			[ `checks{kind:${ kind }}` ]: [ 'rate>0.99' ],
			[ `http_reqs{kind:${ kind }}` ]: [ 'count>0' ],
		} ) )
	),
};

/**
 * Returns a generator of numbers from 0 to 1 (mulberry32). The numbers of k6 depend on which virtual user
 * takes a visit, these only on the seed and the number of the visit.
 *
 * @param {number} seed Start of the sequence.
 */
function createRandom( seed ) {
	let state = seed;

	return () => {
		state = ( state + 0x6d2b79f5 ) | 0;
		let hash = Math.imul( state ^ ( state >>> 15 ), state | 1 );
		hash ^= hash + Math.imul( hash ^ ( hash >>> 7 ), hash | 61 );
		return ( ( hash ^ ( hash >>> 14 ) ) >>> 0 ) / 2 ** 32;
	};
}

// Picks a key of an object by its value, the weight.
function pick( random, weights ) {
	// The data of setup() reaches every virtual user with the keys in another order.
	const keys = Object.keys( weights ).sort();
	const total = keys.reduce( ( sum, key ) => sum + weights[ key ], 0 );
	let rest = random() * total;

	return keys.find( ( key ) => ( rest -= weights[ key ] ) < 0 );
}

function readJson( path ) {
	const response = http.get( `${ BASE_URL }/wp-json/${ path }` );

	if ( response.status !== 200 ) {
		throw new Error( `${ path }: status ${ response.status }` );
	}

	return response;
}

// Reads what the visitors choose from. A SharedArray cannot hold it: it is filled before requests are allowed.
export function setup() {
	const terms = ( base ) =>
		readJson(
			`wp/v2/${ base }?lang=uk&per_page=100&_fields=id,parent,count`
		)
			.json()
			.filter( ( { count } ) => count > 0 );
	const weigh = ( items ) =>
		Object.fromEntries( items.map( ( { id, count } ) => [ id, count ] ) );

	const path =
		'mbre/v1/properties?per_page=100&_fields=id,link,address&page=';
	const first = readJson( path + 1 );
	const pages = Number( first.headers[ 'X-Wp-Totalpages' ] );
	// The newest properties come first, then some from the whole catalog.
	const properties = [ 0.1, 0.3, 0.5, 0.7, 0.9 ].reduce(
		( list, part ) =>
			list.concat( readJson( path + Math.ceil( pages * part ) ).json() ),
		first.json()
	);
	// "вулиця Юрія Литвинського, 7": the name without the kind of street and the number.
	const streets = properties.map( ( { address } ) =>
		address.split( ',' )[ 0 ].split( ' ' ).slice( 1 ).join( ' ' )
	);

	return {
		types: weigh( terms( 'property-types' ) ),
		// A location without a parent is the city.
		districts: weigh(
			terms( 'locations' ).filter( ( { parent } ) => parent > 0 )
		),
		agencies: weigh( terms( 'agencies' ) ),
		streets: streets.filter( ( street ) => street.length > 3 ),
		properties: properties.map( ( { id, link } ) => ( { id, link } ) ),
	};
}

/**
 * Returns the filters of a new search. Each is chosen on its own, so two or three popular ones together are
 * common, and many or rare ones are not.
 *
 * @param {() => number} random Generator of numbers from 0 to 1.
 * @param {Object}       data   Terms and streets from setup().
 */
function createSearch( random, data ) {
	const filters = {};
	const maybe = ( percent, name, getValue ) => {
		if ( random() * 100 < percent ) {
			filters[ name ] = getValue();
		}
	};

	maybe( 45, 'type', () => pick( random, data.types ) );
	maybe( 45, 'rooms', () => pick( random, { 1: 30, 2: 40, 3: 22, 4: 8 } ) );
	maybe( 40, 'district', () => pick( random, data.districts ) );
	maybe( 45, 'price_max', () =>
		pick( random, {
			60000: 20,
			100000: 35,
			150000: 25,
			200000: 13,
			300000: 7,
		} )
	);
	maybe( 8, 'floor_min', () => 2 + Math.floor( random() * 4 ) );
	maybe( 5, 'floor_max', () => 6 + Math.floor( random() * 10 ) );
	maybe( 5, 'agency', () => pick( random, data.agencies ) );
	maybe(
		8,
		'text',
		() => data.streets[ Math.floor( random() * data.streets.length ) ]
	);
	maybe( 30, 'sort', () =>
		pick( random, { 'price-asc': 18, 'area-desc': 7, 'price-desc': 5 } )
	);

	return filters;
}

function get( kind, url, checks ) {
	if ( __ENV.LOG_REQUESTS ) {
		console.log( `${ scenario.iterationInTest } ${ url }` );
	}

	const tags = { kind, name: kind };
	const response = http.get( url, { tags } );
	check(
		response,
		{ 'status is 200': ( { status } ) => status === 200, ...checks },
		tags
	);

	return response;
}

function buildUrl( path, filters, getName ) {
	const query = Object.entries( filters ).map(
		( [ name, value ] ) =>
			`${ getName( name ) }=${ encodeURIComponent( value ) }`
	);

	return BASE_URL + path + ( query.length ? `?${ query.join( '&' ) }` : '' );
}

const count = ( { body }, text ) => String( body ).split( text ).length - 1;

const CARD = 'class="mbre-property-grid__item"';

const actions = {
	home: () =>
		get( 'home', `${ BASE_URL }/`, {
			'4 new properties': ( response ) => count( response, CARD ) === 4,
			'search and agencies': ( response ) =>
				count( response, 'class="mbre-property-search ' ) === 1 &&
				count( response, 'class="mbre-agencies__card"' ) > 0,
		} ),

	property( random, { properties } ) {
		// The square makes the first ones, the newest, more popular.
		const { id, link } =
			properties[ Math.floor( random() ** 2 * properties.length ) ];

		get( 'property', link, {
			'the right property': ( response ) =>
				count( response, ` postid-${ id } ` ) === 1,
			// With the attribute: the styles of the blocks contain the names too.
			'price, gallery and calculator': ( response ) =>
				[
					'class="mbre-property-summary mbre-property-summary--price ',
					'class="mbre-property-gallery ',
					'class="mbre-mortgage-calculator ',
				].every( ( text ) => count( response, text ) === 1 ),
		} );
	},

	// Every fourth time the visitor opens the next page of the last search, if there is one.
	catalog( random, data, visit ) {
		const isNext = random() < 0.25 && visit.hasNext;
		visit.page = isNext ? visit.page + 1 : 1;
		visit.filters = isNext ? visit.filters : createSearch( random, data );

		const { page, filters } = visit;
		const url = buildUrl(
			'/properties/',
			page > 1 ? { ...filters, page } : filters,
			( name ) =>
				name === 'agency' ? 'mbre_agency_id' : `mbre_${ name }`
		);
		const response = get( 'catalog', url, {
			'cards or "nothing found"': ( result ) =>
				count( result, CARD ) > 0 !==
				count( result, 'class="mbre-property-grid__message"' ) > 0,
			'the filters are applied': ( { body } ) =>
				[ 'type', 'district', 'price_max', 'rooms' ].every(
					( name ) =>
						! filters[ name ] ||
						new RegExp(
							`value="${ filters[ name ] }"\\s+(selected|checked)=`
						).test( body )
				),
		} );
		visit.hasNext = new RegExp( `mbre_page=${ page + 1 }\\b` ).test(
			response.body
		);
	},

	api( random, data ) {
		const filters = createSearch( random, data );

		get(
			'api',
			buildUrl(
				'/wp-json/mbre/v1/properties',
				filters,
				( name ) => name
			),
			{
				'every property matches the filters': ( response ) => {
					// An error page is not JSON.
					if ( response.status !== 200 ) {
						return false;
					}

					const items = response.json();

					return (
						items.length ===
							Math.min(
								12,
								Number( response.headers[ 'X-Wp-Total' ] )
							) &&
						items.every(
							( { price, rooms, floor } ) =>
								price <= ( filters.price_max || Infinity ) &&
								// 4 means four or more.
								( ! filters.rooms ||
									Math.min( rooms, 4 ) ===
										Number( filters.rooms ) ) &&
								floor >= ( filters.floor_min || 0 ) &&
								floor <= ( filters.floor_max || Infinity )
						)
					);
				},
			}
		);
	},
};

// One visit: a few pages with pauses of 1 to 4 seconds between them.
export default function ( data ) {
	// The last moment of the duration sometimes brings one visitor more.
	if ( scenario.iterationInTest >= RATE * DURATION ) {
		return;
	}

	// Neighboring visits must not get similar numbers.
	const random = createRandom(
		Math.imul( SEED, 0x9e3779b1 ) ^
			Math.imul( scenario.iterationInTest + 1, 0x85ebca6b )
	);
	const visit = {};

	for ( let step = 0; step < ACTIONS; step++ ) {
		const pause = 1 + random() * 3;

		if ( step > 0 && ! CONCURRENCY ) {
			sleep( pause );
		}

		actions[ pick( random, SHARES ) ]( random, data, visit );
	}
}

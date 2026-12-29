import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { getCatalogUrl, readAnswer, readFilters } from './catalog-url.mjs';

const LIMITS = {
	rooms: 4,
	price: 1000000000,
	area: 100000,
	floor: 200,
	text: 10,
};

test( 'the filters of an answer become catalog values', () => {
	assert.deepEqual(
		readFilters(
			{
				type: 7,
				district: 34,
				rooms: 2,
				price_min: 50000,
				price_max: 90000,
				floor_min: 2,
				floor_max: 9,
				text: ' Sahaidachnoho ',
			},
			LIMITS
		),
		{
			type: '7',
			district: '34',
			rooms: '2',
			price_min: '50000',
			price_max: '90000',
			floor_min: '2',
			floor_max: '9',
			text: 'Sahaidachn',
		}
	);
} );

test( 'an area is widened to whole meters', () => {
	assert.deepEqual(
		readFilters( { area_min: 45.5, area_max: 60.2 }, LIMITS ),
		{ area_min: '45', area_max: '61' }
	);
} );

test( 'unknown names and values that the catalog refuses are left out', () => {
	const refused = {
		type: '7',
		district: 3.5,
		rooms: 5,
		price_min: 0,
		price_max: -1,
		area_min: Infinity,
		area_max: NaN,
		floor_min: 201,
		floor_max: null,
		text: [ 'a' ],
		sort: 'price-asc',
		page: 3,
		agency: 4,
		'<script>': 1,
	};

	assert.deepEqual( readFilters( refused, LIMITS ), {} );

	for ( const answer of [ null, undefined, 'text', 5, [] ] ) {
		assert.deepEqual( readFilters( answer, LIMITS ), {} );
	}
} );

test( 'the text is cut by characters, not by halves of one', () => {
	assert.equal(
		readFilters( { text: '😀'.repeat( 11 ) }, LIMITS ).text,
		'😀'.repeat( 10 )
	);
	assert.deepEqual( readFilters( { text: '   ' }, LIMITS ), {} );
} );

test( 'the address keeps the query string of plain permalinks and encodes the text', () => {
	assert.equal(
		getCatalogUrl( 'https://example.test/properties/', {
			rooms: '2',
			text: 'a&b <i>',
		} ),
		'https://example.test/properties/?mbre_rooms=2&mbre_text=a%26b+%3Ci%3E'
	);
	assert.equal(
		getCatalogUrl( 'https://example.test/?post_type=mbre_property', {
			district: '34',
		} ),
		'https://example.test/?post_type=mbre_property&mbre_district=34'
	);
	assert.equal(
		getCatalogUrl( 'https://example.test/properties/', {} ),
		'https://example.test/properties/'
	);
} );

test( 'an answer of the parser decides what the catalog shows and says', () => {
	const typed = { text: 'two rooms' };
	const parsed = ( filters ) => ( { status: 'parsed', filters } );
	const fallback = ( reason, filters = {} ) => ( {
		status: 'fallback',
		reason,
		filters,
	} );
	const cases = [
		[ 200, parsed( { rooms: 2 } ), { rooms: '2' }, 'parsed' ],
		// Nothing of the answer can be used: the phrase is searched, and nothing is said about the AI.
		[ 200, parsed( { rooms: 9 } ), typed, 'plain' ],
		// Words only are a text search, not filters.
		[ 200, parsed( { text: 'metro' } ), { text: 'metro' }, 'plain' ],
		[
			200,
			parsed( { text: 'metro', rooms: 2 } ),
			{ rooms: '2', text: 'metro' },
			'parsed',
		],
		[ 200, parsed( null ), typed, 'plain' ],
		[
			200,
			fallback( 'nothing_recognised', { text: 'rooms' } ),
			{ text: 'rooms' },
			'unrecognised',
		],
		[ 200, fallback( 'nothing_recognised' ), {}, 'empty' ],
		[
			200,
			fallback( 'timeout', { text: 'rooms' } ),
			{ text: 'rooms' },
			'unavailable',
		],
		// A fallback that has lost the phrase still searches by it.
		[ 200, fallback( 'provider_error' ), typed, 'unavailable' ],
		[ 200, fallback( undefined, { text: 7 } ), typed, 'unavailable' ],
		// A fallback never brings filters.
		[ 200, fallback( 'timeout', { rooms: 2 } ), typed, 'unavailable' ],
		[ 400, { code: 'rest_invalid_param' }, typed, 'plain' ],
		[ 500, { code: 'internal' }, typed, 'unavailable' ],
		[ 500, parsed( { rooms: 2 } ), typed, 'unavailable' ],
		[ 200, null, typed, 'unavailable' ],
		[ 200, [ 'parsed' ], typed, 'unavailable' ],
		[ 0, null, typed, 'unavailable' ],
	];

	for ( const [ status, answer, values, notice ] of cases ) {
		assert.deepEqual(
			readAnswer( status, answer, ' two rooms ', LIMITS ),
			{ values, notice },
			JSON.stringify( [ status, answer ] )
		);
	}
} );

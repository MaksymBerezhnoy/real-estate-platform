import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { getCatalogUrl, readFilters } from './catalog-url.mjs';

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

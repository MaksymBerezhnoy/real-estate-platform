import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { fill, getPolygon, getPriceLabel } from './markers.mjs';

const BOX = [
	[ 49.9, 29.8 ],
	[ 50.9, 31.3 ],
];
const TEXTS = { thousands: '$%sK', millions: '$%sM' };

test( 'fill() puts values into numbered and plain placeholders', () => {
	assert.equal( fill( 'Found: %s.', '12' ), 'Found: 12.' );
	assert.equal( fill( '%2$s of %1$s', '8,343', '50' ), '50 of 8,343' );
} );

test( 'getPolygon() lists the four corners, latitude first', () => {
	assert.equal(
		getPolygon(
			[
				[ 50.4, 30.5 ],
				[ 50.5, 30.6 ],
			],
			BOX
		),
		'50.400000,30.500000,50.400000,30.600000,50.500000,30.600000,50.500000,30.500000'
	);
} );

test( 'getPolygon() cuts the area to the box of the search', () => {
	assert.equal(
		getPolygon(
			[
				[ 49.5, 29.0 ],
				[ 51.2, 30.6 ],
			],
			BOX
		),
		'49.900000,29.800000,49.900000,30.600000,50.900000,30.600000,50.900000,29.800000'
	);
} );

test( 'getPolygon() has no area outside the box', () => {
	assert.equal(
		getPolygon(
			[
				[ 51.0, 30.5 ],
				[ 51.5, 30.6 ],
			],
			BOX
		),
		''
	);
} );

test( 'getPriceLabel() shortens a price to thousands or millions', () => {
	assert.equal( getPriceLabel( 85400, TEXTS, 'en-US' ), '$85K' );
	assert.equal( getPriceLabel( 300, TEXTS, 'en-US' ), '$1K' );
	assert.equal( getPriceLabel( 999400, TEXTS, 'en-US' ), '$999K' );
	assert.equal( getPriceLabel( 999500, TEXTS, 'en-US' ), '$1M' );
	assert.equal( getPriceLabel( 1240000, TEXTS, 'en-US' ), '$1.2M' );
	assert.equal(
		getPriceLabel(
			1240000,
			{ thousands: '$%s тис.', millions: '$%s млн' },
			'uk'
		),
		'$1,2 млн'
	);
} );

test( 'getPriceLabel() is empty without a price', () => {
	assert.equal( getPriceLabel( 0, TEXTS, 'en-US' ), '' );
	assert.equal( getPriceLabel( undefined, TEXTS, 'en-US' ), '' );
} );

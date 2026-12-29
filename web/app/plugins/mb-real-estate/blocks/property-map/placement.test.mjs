import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { getShift, placeLabels, spreadPoints } from './placement.mjs';

// A map of 400 by 300 px with the zoom buttons in the top left corner and the credit in the bottom right one.
const FRAME = {
	width: 400,
	height: 300,
	padding: 8,
	gap: 4,
	point: 14,
	blocked: [
		{ left: 10, top: 10, right: 54, bottom: 98 },
		{ left: 250, top: 280, right: 400, bottom: 300 },
	],
};
const label = ( id, x, y, width = 60 ) => ( { id, x, y, width, height: 32 } );

test( 'placeLabels() draws labels that are apart in full, where they are', () => {
	const full = placeLabels(
		[ label( 1, 150, 100 ), label( 2, 250, 100 ), label( 3, 150, 150 ) ],
		FRAME
	);

	assert.deepEqual(
		[ ...full ],
		[
			[ 1, [ 0, 0 ] ],
			[ 2, [ 0, 0 ] ],
			[ 3, [ 0, 0 ] ],
		]
	);
} );

test( 'placeLabels() gives the place to the label that comes first', () => {
	const near = [ label( 1, 200, 150 ), label( 2, 240, 160 ) ];

	assert.deepEqual( [ ...placeLabels( near, FRAME ).keys() ], [ 1 ] );
	assert.deepEqual(
		[ ...placeLabels( near.toReversed(), FRAME ).keys() ],
		[ 2 ]
	);
} );

test( 'placeLabels() keeps a gap between two full labels', () => {
	// 60 px wide: the boxes are 3 px apart, then 4 px.
	assert.equal(
		placeLabels( [ label( 1, 100, 150 ), label( 2, 163, 150 ) ], FRAME )
			.size,
		1
	);
	assert.equal(
		placeLabels( [ label( 1, 100, 150 ), label( 2, 164, 150 ) ], FRAME )
			.size,
		2
	);
} );

test( 'placeLabels() leaves no two full labels over each other in a crowd', () => {
	// 50 points on a spiral that is dense in the middle.
	const crowd = Array.from( { length: 50 }, ( _, index ) =>
		label(
			index,
			200 + index * 3.5 * Math.cos( index ),
			150 + index * 2.5 * Math.sin( index ),
			56 + ( index % 3 ) * 10
		)
	);
	const full = placeLabels( crowd, FRAME );
	const boxes = crowd
		.filter( ( { id } ) => full.has( id ) )
		.map( ( { id, x, y, width, height } ) => {
			const [ shiftX, shiftY ] = full.get( id );

			return [
				x - width / 2 + shiftX,
				y - height / 2 + shiftY,
				x + width / 2 + shiftX,
				y + height / 2 + shiftY,
			];
		} );

	assert.ok( boxes.length > 5 && boxes.length < crowd.length );

	for ( const [ index, one ] of boxes.entries() ) {
		assert.ok( one[ 0 ] >= 8 && one[ 1 ] >= 8 );
		assert.ok( one[ 2 ] <= 392 && one[ 3 ] <= 292 );

		for ( const other of boxes.slice( index + 1 ) ) {
			assert.ok(
				one[ 2 ] <= other[ 0 ] ||
					other[ 2 ] <= one[ 0 ] ||
					one[ 3 ] <= other[ 1 ] ||
					other[ 3 ] <= one[ 1 ],
				`${ one } and ${ other } overlap.`
			);
		}
	}
} );

test( 'placeLabels() hides no point under a label, unless the two points lie on each other', () => {
	// 20 px apart: either label would cover the other point, so both stay points.
	assert.equal(
		placeLabels( [ label( 1, 200, 150 ), label( 2, 220, 150 ) ], FRAME )
			.size,
		0
	);
	// The third point is clear of the label of the first one, and its own label of the second point.
	assert.deepEqual(
		[
			...placeLabels(
				[
					label( 1, 200, 150 ),
					label( 2, 205, 150 ),
					label( 3, 205, 190 ),
				],
				FRAME
			).keys(),
		],
		[ 1, 3 ]
	);
} );

test( 'placeLabels() moves a label at the edge inside the padding while its point stays under it', () => {
	const full = placeLabels(
		[ label( 1, 380, 150 ), label( 2, 200, 290 ), label( 3, 398, 60 ) ],
		FRAME
	);

	// The right side would be at 410, the padding ends at 392.
	assert.deepEqual( full.get( 1 ), [ -18, 0 ] );
	assert.deepEqual( full.get( 2 ), [ 0, -14 ] );
	// The point would be outside the label.
	assert.equal( full.has( 3 ), false );
} );

test( 'placeLabels() keeps the labels clear of the controls', () => {
	const full = placeLabels(
		[ label( 1, 30, 50 ), label( 2, 80, 50 ), label( 3, 330, 285 ) ],
		FRAME
	);

	// Under the zoom buttons: a point.
	assert.equal( full.has( 1 ), false );
	// Beside them: 50 - 54 - 4 = 8 px to the right.
	assert.deepEqual( full.get( 2 ), [ 8, 0 ] );
	// Over the credit: the way out is longer than half of the label.
	assert.equal( full.has( 3 ), false );
} );

test( 'getShift() brings a label of any point on the map into the frame and off the controls', () => {
	assert.deepEqual( getShift( label( 1, 200, 150 ), FRAME ), [ 0, 0 ] );
	assert.deepEqual( getShift( label( 1, 2, 150 ), FRAME ), [ 36, 0 ] );
	assert.deepEqual( getShift( label( 1, 399, 2 ), FRAME ), [ -37, 22 ] );
	// Under the zoom buttons: to the right of them is nearer than below.
	assert.deepEqual( getShift( label( 1, 30, 50 ), FRAME ), [ 58, 0 ] );
	// Over the credit: above it.
	assert.deepEqual( getShift( label( 1, 330, 285 ), FRAME ), [ 0, -25 ] );
} );

test( 'getShift() leaves a label whose point is off the map', () => {
	assert.deepEqual( getShift( label( 1, -40, 150 ), FRAME ), [ 0, 0 ] );
	assert.deepEqual( getShift( label( 1, 200, 340 ), FRAME ), [ 0, 0 ] );
} );

test( 'spreadPoints() leaves different points where they are', () => {
	const spread = spreadPoints(
		[ label( 1, 200, 150 ), label( 2, 201, 150 ) ],
		14
	);

	assert.deepEqual(
		spread.map( ( { x, y, moved } ) => [ x, y, moved ] ),
		[
			[ 200, 150, [ 0, 0 ] ],
			[ 201, 150, [ 0, 0 ] ],
		]
	);
} );

test( 'spreadPoints() moves the points of one address apart, the first one stays', () => {
	const spread = spreadPoints(
		Array.from( { length: 6 }, ( _, index ) =>
			label( index, 200.2, 149.8 )
		),
		14
	);

	assert.deepEqual( spread[ 0 ].moved, [ 0, 0 ] );

	for ( const [ index, one ] of spread.entries() ) {
		assert.equal( one.x, 200.2 + one.moved[ 0 ] );
		assert.equal( one.y, 149.8 + one.moved[ 1 ] );

		for ( const other of spread.slice( index + 1 ) ) {
			assert.ok(
				Math.hypot( one.x - other.x, one.y - other.y ) >= 14,
				`${ one.id } and ${ other.id } are apart.`
			);
		}
	}

	// A label goes only where it hides none of the others.
	const full = placeLabels( spread, FRAME );

	for ( const one of spread.filter( ( { id } ) => full.has( id ) ) ) {
		for ( const other of spread ) {
			assert.ok(
				other === one ||
					Math.abs( other.x - one.x ) >= one.width / 2 ||
					Math.abs( other.y - one.y ) >= one.height / 2,
				`The label of ${ one.id } is not over ${ other.id }.`
			);
		}
	}

	assert.equal( full.has( 0 ), false );
} );

import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import {
	getTail,
	placeLabels,
	placeSelected,
	spreadPoints,
} from './placement.mjs';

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
// 60 by 32 px: beside its point a label is 41 px to the left or right, or 27 px above or below.
const label = ( id, x, y, width = 60 ) => ( { id, x, y, width, height: 32 } );
const OVER = [ 0, 0 ];
const ABOVE = [ 0, -27 ];
const BELOW = [ 0, 27 ];
const LEFT = [ -41, 0 ];
const RIGHT = [ 41, 0 ];

test( 'placeLabels() draws labels that are apart over their points', () => {
	const full = placeLabels(
		[ label( 1, 150, 100 ), label( 2, 250, 100 ), label( 3, 150, 150 ) ],
		FRAME
	);

	assert.deepEqual(
		[ ...full ],
		[
			[ 1, OVER ],
			[ 2, OVER ],
			[ 3, OVER ],
		]
	);
} );

test( 'placeLabels() gives the first place to the label that comes first', () => {
	// The labels would overlap over their points; the points are clear of both.
	const near = [ label( 1, 200, 150 ), label( 2, 245, 160 ) ];

	assert.deepEqual(
		[ ...placeLabels( near, FRAME ) ],
		[
			[ 1, OVER ],
			[ 2, BELOW ],
		]
	);
	assert.deepEqual(
		[ ...placeLabels( near.toReversed(), FRAME ) ],
		[
			[ 2, OVER ],
			[ 1, ABOVE ],
		]
	);
} );

test( 'placeLabels() keeps a gap between two labels', () => {
	// 60 px wide: the boxes are 3 px apart, then 4 px.
	assert.deepEqual(
		placeLabels(
			[ label( 1, 100, 150 ), label( 2, 163, 150 ) ],
			FRAME
		).get( 2 ),
		RIGHT
	);
	assert.deepEqual(
		placeLabels(
			[ label( 1, 100, 150 ), label( 2, 164, 150 ) ],
			FRAME
		).get( 2 ),
		OVER
	);
} );

test( 'placeLabels() never covers the point of another property', () => {
	// 6 px apart: a label over either point would hide the other one, and so would a tail from above
	// or below, so the labels go to the sides.
	assert.deepEqual(
		[
			...placeLabels(
				[ label( 1, 200, 150 ), label( 2, 206, 150 ) ],
				FRAME
			),
		],
		[
			[ 1, LEFT ],
			[ 2, RIGHT ],
		]
	);
	// 3 px of a point may be under a label: the point is 14 px wide.
	assert.deepEqual(
		placeLabels(
			[ label( 1, 200, 150 ), label( 2, 234, 150 ) ],
			FRAME
		).get( 1 ),
		OVER
	);
	assert.deepEqual(
		placeLabels(
			[ label( 1, 200, 150 ), label( 2, 233, 150 ) ],
			FRAME
		).get( 1 ),
		ABOVE
	);
} );

test( 'placeLabels() leaves a crowd readable', () => {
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
				id,
				x - width / 2 + shiftX,
				y - height / 2 + shiftY,
				x + width / 2 + shiftX,
				y + height / 2 + shiftY,
			];
		} );
	const areApart = ( one, other, gap ) =>
		one[ 3 ] + gap <= other[ 1 ] ||
		other[ 3 ] + gap <= one[ 1 ] ||
		one[ 4 ] + gap <= other[ 2 ] ||
		other[ 4 ] + gap <= one[ 2 ];

	assert.ok( boxes.length > 5 && boxes.length < crowd.length );

	for ( const [ index, one ] of boxes.entries() ) {
		assert.ok( one[ 1 ] >= 8 && one[ 2 ] >= 8 );
		assert.ok( one[ 3 ] <= 392 && one[ 4 ] <= 292 );

		for ( const other of boxes.slice( index + 1 ) ) {
			assert.ok( areApart( one, other, 4 ), `${ one } and ${ other }.` );
		}

		for ( const { id, x, y } of crowd ) {
			assert.ok(
				id === one[ 0 ] ||
					areApart( one, [ id, x - 7, y - 7, x + 7, y + 7 ], -3 ),
				`${ one } covers the point of ${ id }.`
			);
		}
	}
} );

test( 'placeLabels() puts a label at an edge on the free side of its point', () => {
	const full = placeLabels(
		[
			label( 1, 380, 150 ),
			label( 2, 200, 290 ),
			label( 3, 200, 5 ),
			label( 4, 3, 200 ),
		],
		FRAME
	);

	// Over the point the right side would be at 410, and the padding ends at 392.
	assert.deepEqual( full.get( 1 ), LEFT );
	assert.deepEqual( full.get( 2 ), ABOVE );
	assert.deepEqual( full.get( 3 ), BELOW );
	assert.deepEqual( full.get( 4 ), RIGHT );
} );

test( 'placeLabels() keeps the labels clear of the controls', () => {
	const full = placeLabels(
		[ label( 1, 80, 50 ), label( 2, 30, 95 ), label( 3, 330, 270 ) ],
		FRAME
	);

	// Beside the zoom buttons, which end at 54: over the point the label would start at 50.
	assert.deepEqual( full.get( 1 ), RIGHT );
	// Between them and the left edge no place is free.
	assert.equal( full.has( 2 ), false );
	// Over the credit.
	assert.deepEqual( full.get( 3 ), ABOVE );
} );

test( 'placeLabels() keeps the tail of a label out from under a control', () => {
	// The point is under the zoom buttons. The label fits to the right of them, its tail would not.
	const full = placeLabels( [ label( 1, 50, 60 ) ], FRAME );

	assert.equal( full.has( 1 ), false );
} );

test( 'placeLabels() leaves a property without a free place as a point', () => {
	// The middle one has a point on each side, where its label would go.
	const full = placeLabels(
		[
			label( 1, 200, 150 ),
			label( 2, 200, 125 ),
			label( 3, 200, 175 ),
			label( 4, 165, 150 ),
			label( 5, 235, 150 ),
			label( 6, 220, 150 ),
		],
		FRAME
	);

	assert.equal( full.has( 1 ), false );
	assert.equal( full.has( 6 ), false );
} );

test( 'placeSelected() takes the first place that fits the map, whatever it covers', () => {
	assert.deepEqual( placeSelected( label( 1, 200, 150 ), FRAME ), OVER );
	assert.deepEqual( placeSelected( label( 1, 2, 150 ), FRAME ), RIGHT );
	assert.deepEqual( placeSelected( label( 1, 330, 285 ), FRAME ), ABOVE );
} );

test( 'placeSelected() moves the label inside the map and off the controls when no place fits', () => {
	// Under the zoom buttons: to the right of them is the shortest way.
	assert.deepEqual( placeSelected( label( 1, 30, 50 ), FRAME ), [ 58, 0 ] );
	// A corner of the map.
	assert.deepEqual( placeSelected( label( 1, 399, 2 ), FRAME ), [ -37, 22 ] );
	// The corner of the credit: no place beside the point fits, the way up is the shortest.
	assert.deepEqual(
		placeSelected( label( 1, 385, 295 ), FRAME ),
		[ -23, -35 ]
	);
} );

test( 'placeSelected() keeps the label over its point when the map is too small or the point is off it', () => {
	const narrow = { ...FRAME, width: 70, blocked: [] };

	// Moved inside the padding of a map that is too narrow for a label beside the point.
	assert.deepEqual( placeSelected( label( 1, 20, 4 ), narrow ), [ 18, 20 ] );
	// A point that is off the map.
	assert.deepEqual( placeSelected( label( 1, -40, 150 ), FRAME ), OVER );
	assert.deepEqual( placeSelected( label( 1, 200, 340 ), FRAME ), OVER );
} );

test( 'getTail() is halfway between the point and a label beside it', () => {
	const one = label( 1, 200, 150 );

	assert.equal( getTail( one, OVER ), null );
	assert.deepEqual( getTail( one, ABOVE ), [ 0, 21.5 ] );
	assert.deepEqual( getTail( one, BELOW ), [ 0, -21.5 ] );
	assert.deepEqual( getTail( one, LEFT ), [ 35.5, 0 ] );
	assert.deepEqual( getTail( one, RIGHT ), [ -35.5, 0 ] );
	// A selected label that was moved into the map has none.
	assert.equal( getTail( one, [ -37, 22 ] ), null );
} );

test( 'spreadPoints() leaves the points that are apart where they are', () => {
	const spread = spreadPoints(
		[ label( 1, 200, 150 ), label( 2, 205, 150 ) ],
		14,
		5
	);

	assert.deepEqual(
		spread.map( ( { x, y, moved } ) => [ x, y, moved ] ),
		[
			[ 200, 150, OVER ],
			[ 205, 150, OVER ],
		]
	);
} );

test( 'spreadPoints() moves the points that lie on each other apart, the first one stays', () => {
	// One address, and the house next to it in the same pixels.
	const spread = spreadPoints(
		[
			label( 0, 200.2, 149.8 ),
			label( 1, 200.2, 149.8 ),
			label( 2, 203, 151 ),
			label( 3, 200.2, 149.8 ),
			label( 4, 198, 148 ),
			label( 5, 200.2, 149.8 ),
		],
		14,
		5
	);

	assert.deepEqual( spread[ 0 ].moved, OVER );

	for ( const [ index, one ] of spread.entries() ) {
		for ( const other of spread.slice( index + 1 ) ) {
			assert.ok(
				Math.hypot( one.x - other.x, one.y - other.y ) >= 12,
				`${ one.id } and ${ other.id } are apart.`
			);
		}
	}
} );

test( 'spreadPoints() keeps the points of one place apart, however many there are', () => {
	const spread = spreadPoints(
		Array.from( { length: 20 }, ( _, index ) => label( index, 200, 150 ) ),
		14,
		5
	);

	for ( const [ index, one ] of spread.entries() ) {
		for ( const other of spread.slice( index + 1 ) ) {
			assert.ok(
				Math.hypot( one.x - other.x, one.y - other.y ) >= 12,
				`${ one.id } and ${ other.id } are apart.`
			);
		}
	}
} );

test( 'spreadPoints() moves a point that is only near another one no further than 16 px', () => {
	const spread = spreadPoints(
		Array.from( { length: 20 }, ( _, index ) =>
			label( index, 200 + ( index % 3 ), 150 + ( index % 2 ) * 2 )
		),
		14,
		5
	);

	for ( const { id, moved } of spread ) {
		// 16 px, and each coordinate is rounded to a whole pixel.
		assert.ok( id % 6 === 0 || Math.hypot( ...moved ) <= 17 );
	}
} );

test( 'placeLabels() keeps the tail of a label off the labels placed before it', () => {
	// Above its point the second label is clear of the first one, but its tail is not.
	const full = placeLabels(
		[ label( 1, 150, 150 ), label( 2, 186, 140 ) ],
		FRAME
	);

	assert.deepEqual(
		[ ...full ],
		[
			[ 1, OVER ],
			[ 2, RIGHT ],
		]
	);
} );

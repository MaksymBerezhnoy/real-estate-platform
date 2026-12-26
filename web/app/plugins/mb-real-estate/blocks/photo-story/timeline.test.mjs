import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { getProgress, getState, getStop, getView } from './timeline.mjs';

const PHOTO = 1.5;

test( 'the story starts with the photo as the page shows it without a script', () => {
	const { dim, names, links, ...stages } = getState( 0 );

	assert.equal( dim, 0.6 );
	assert.deepEqual( [ names, links ], [ false, false ] );
	assert.deepEqual( stages, { plan: 0, homes: 0, build: 0, night: 0 } );

	for ( const ratio of [ 0.5, 1.5, 2 ] ) {
		const { x, y, width, height, relief } = getView( 0, ratio, PHOTO );

		// The same part as with object-fit: cover.
		assert.deepEqual( [ x, y, relief ], [ 0.5, 0.5, 0 ] );
		assert.equal( width, Math.min( 1, ratio / PHOTO ) );
		assert.equal( height, Math.min( 1, PHOTO / ratio ) );
	}
} );

test( 'the story ends with the evening city and the links', () => {
	const { dim, names, links, ...stages } = getState( 1 );

	assert.deepEqual( [ dim, names, links ], [ 0, false, true ] );
	assert.deepEqual( stages, { plan: 1, homes: 1, build: 1, night: 1 } );
} );

test( 'the visible part never leaves the photo', () => {
	for ( const ratio of [ 0.4, 0.7, 1, 1.6, 2.4 ] ) {
		for ( let step = 0; step <= 50; step++ ) {
			const { x, y, width, height } = getView( step / 50, ratio, PHOTO );

			assert.ok( x - width / 2 > -1e-9 && x + width / 2 < 1 + 1e-9 );
			assert.ok( y - height / 2 > -1e-9 && y + height / 2 < 1 + 1e-9 );
		}
	}
} );

test( 'the moment of a text is halfway through its wait on the screen', () => {
	// A desktop: the holder of the text is as tall as the screen and stops at its top.
	assert.equal( getStop( 760, 1330, 760, 0 ), 1045 );
	// A phone: the holder is shorter and stops lower.
	assert.equal( getStop( 780, 1092, 624, 156 ), 858 );
	// A step with no room to wait in.
	assert.equal( getStop( 760, 760, 760, 0 ), 760 );
} );

test( 'a text halfway through its wait meets its moment', () => {
	const stops = [ 800, 1600, 2400, 3000 ];

	assert.equal( getProgress( -50, stops ), 0 );
	assert.equal( getProgress( 0, stops ), 0 );
	assert.equal( getProgress( 800, stops ), 0.27 );
	assert.equal( getProgress( 1600, stops ), 0.55 );
	assert.equal( getProgress( 2400, stops ), 0.83 );
	assert.equal( getProgress( 3000, stops ), 1 );
	assert.equal( getProgress( 9000, stops ), 1 );
} );

test( 'the texts the scene has no moment for meet the last picture', () => {
	const stops = [ 800, 1600, 2400, 3200, 3800 ];

	assert.equal( getProgress( 2400, stops ), 0.83 );
	assert.equal( getProgress( 3200, stops ), 1 );
	assert.equal( getProgress( 3500, stops ), 1 );
	assert.equal( getProgress( 3800, stops ), 1 );

	// The scene never goes back while the page goes forward.
	let last = 0;
	for ( let scrolled = 0; scrolled <= 4000; scrolled += 50 ) {
		const progress = getProgress( scrolled, stops );

		assert.ok( progress >= last, `${ progress } at ${ scrolled }` );
		last = progress;
	}
} );

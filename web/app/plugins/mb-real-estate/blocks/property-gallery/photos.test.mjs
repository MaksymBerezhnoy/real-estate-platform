import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { getNearby, step } from './photos.mjs';

test( 'steps through the photos in a circle', () => {
	assert.equal( step( 0, 1, 3 ), 1 );
	assert.equal( step( 2, 1, 3 ), 0 );
	assert.equal( step( 0, -1, 3 ), 2 );
	assert.equal( step( 0, -1, 1 ), 0 );
} );

test( 'keeps only the current photo and its neighbours', () => {
	assert.deepEqual( getNearby( 4, 12 ), [ 3, 4, 5 ] );
	assert.deepEqual( getNearby( 0, 12 ), [ 0, 1, 11 ] );
	assert.deepEqual( getNearby( 1, 2 ), [ 0, 1 ] );
	assert.deepEqual( getNearby( 0, 1 ), [ 0 ] );
} );

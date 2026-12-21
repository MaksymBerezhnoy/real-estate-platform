import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import {
	addPhotos,
	movePhoto,
	removePhoto,
	splitSelection,
} from './photo-list.js';

const photos = Object.freeze( [ 11, 12, 13, 14 ] );

[
	[ 'up', 2, 1, [ 11, 13, 12, 14 ] ],
	[ 'down', 1, 2, [ 11, 13, 12, 14 ] ],
	[ 'to the start', 3, 0, [ 14, 11, 12, 13 ] ],
	[ 'to the end', 0, 3, [ 12, 13, 14, 11 ] ],
	[ 'to the same place', 2, 2, photos ],
	[ 'above the first', 0, -1, photos ],
	[ 'below the last', 3, 4, photos ],
	[ 'from just past the end', 4, 0, photos ],
	[ 'from a missing place', 7, 0, photos ],
].forEach( ( [ name, from, to, expected ] ) => {
	test( `moves a photo ${ name }`, () => {
		const result = movePhoto( photos, from, to );

		assert.deepEqual( result, expected );
		// The panel takes the same array for "nothing moved" and then saves and announces nothing.
		if ( expected === photos ) {
			assert.equal( result, photos );
		} else {
			assert.notEqual( result, photos );
		}
	} );
} );

test( 'removes a photo by position', () => {
	assert.deepEqual( removePhoto( photos, 0 ), [ 12, 13, 14 ] );
	assert.deepEqual( removePhoto( photos, 3 ), [ 11, 12, 13 ] );
	assert.deepEqual( removePhoto( photos, 9 ), photos );
	assert.deepEqual( removePhoto( [ 11 ], 0 ), [] );
} );

test( 'adds new photos at the end, once each', () => {
	assert.deepEqual( addPhotos( photos, [ 15, 12, 16, 15 ], 50 ), {
		ids: [ 11, 12, 13, 14, 15, 16 ],
		skipped: 0,
	} );
	assert.deepEqual( addPhotos( [], [ 21 ], 50 ), {
		ids: [ 21 ],
		skipped: 0,
	} );
	assert.deepEqual( addPhotos( photos, [ 11 ], 50 ), {
		ids: photos,
		skipped: 0,
	} );
} );

test( 'adds no more photos than the limit', () => {
	assert.deepEqual( addPhotos( photos, [ 15, 16, 17 ], 5 ), {
		ids: [ 11, 12, 13, 14, 15 ],
		skipped: 2,
	} );
	assert.deepEqual( addPhotos( photos, [ 15 ], 4 ), {
		ids: photos,
		skipped: 1,
	} );
	assert.deepEqual( addPhotos( photos, [ 12 ], 2 ), {
		ids: photos,
		skipped: 0,
	} );
} );

test( 'leaves out chosen images that belong to another post', () => {
	const media = [
		{ id: 21, uploadedTo: 0 },
		{ id: 22, uploadedTo: 7 },
		{ id: 23, uploadedTo: 9 },
		{ id: 24, uploadedTo: 7 },
		{ id: 11, uploadedTo: 9 },
		{ id: 25 },
	];

	assert.deepEqual( splitSelection( media, photos, 7 ), {
		ids: [ 21, 22, 24, 25 ],
		attachedElsewhere: 1,
	} );
	assert.deepEqual( splitSelection( [], photos, 7 ), {
		ids: [],
		attachedElsewhere: 0,
	} );
} );

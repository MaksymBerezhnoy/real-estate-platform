import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { getPreviewQueryArgs } from './query-args.js';

const property = { postId: 7, postType: 'mbre_property' };

test( 'the arguments change when the property is saved and only then', () => {
	const records = {
		7: { modified: '2026-12-22T10:00:00' },
		8: { modified: '2026-12-22T10:00:00' },
	};
	const getArgs = () =>
		getPreviewQueryArgs(
			property,
			( kind, name, id ) =>
				kind === 'postType' && name === 'mbre_property' && records[ id ]
		);
	const before = getArgs();

	assert.deepEqual( before, {
		post_id: 7,
		mbre_modified: '2026-12-22T10:00:00',
	} );

	records[ 8 ] = { modified: '2026-12-22T10:05:00' };
	assert.deepEqual( getArgs(), before );

	records[ 7 ] = { modified: '2026-12-22T10:05:00' };
	assert.deepEqual( getArgs(), {
		post_id: 7,
		mbre_modified: '2026-12-22T10:05:00',
	} );
} );

test( 'a property that is not loaded yet is requested without a date', () => {
	assert.deepEqual(
		getPreviewQueryArgs( property, () => undefined ),
		{ post_id: 7 }
	);
} );

[
	{ postId: 7, postType: 'page' },
	{ postId: undefined, postType: 'mbre_property' },
	{ postId: undefined, postType: undefined },
].forEach( ( context ) => {
	test( `no property is loaded for ${ JSON.stringify( context ) }`, () => {
		assert.deepEqual(
			getPreviewQueryArgs( context, () =>
				assert.fail( 'A record was requested.' )
			),
			{}
		);
	} );
} );

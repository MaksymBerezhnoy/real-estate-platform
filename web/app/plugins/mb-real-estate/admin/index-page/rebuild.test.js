import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { rebuild } from './rebuild.js';

const answer = ( processed, isDone = false ) => ( {
	token: 'a',
	processed,
	total: 5,
	is_done: isDone,
} );

// Answers the requests in turn, the last answer again and again. An error is thrown.
const createServer = ( ...answers ) => {
	const requests = [];
	const send = async ( path, data ) => {
		requests.push( [ path, data ] );
		const next = answers.length > 1 ? answers.shift() : answers[ 0 ];

		if ( next instanceof Error ) {
			throw next;
		}

		return next;
	};

	return { requests, send };
};

test( 'the steps follow the start until the index is in place', async () => {
	const { requests, send } = createServer(
		answer( 0 ),
		answer( 3 ),
		answer( 5, true )
	);
	const progress = [];

	await rebuild( send, false, ( { processed } ) =>
		progress.push( processed )
	);

	assert.deepEqual( requests, [
		[ '/mbre/v1/index/rebuild', { force: false } ],
		[ '/mbre/v1/index/rebuild/step', { token: 'a' } ],
		[ '/mbre/v1/index/rebuild/step', { token: 'a' } ],
	] );
	assert.deepEqual( progress, [ 0, 3, 5 ] );
} );

test( 'a rebuild of somebody else is replaced only on request', async () => {
	const { requests, send } = createServer( answer( 0 ), answer( 5, true ) );

	await rebuild( send, true, () => {} );

	assert.deepEqual( requests[ 0 ][ 1 ], { force: true } );
} );

test( 'an error ends the rebuild', async () => {
	const error = new Error( 'The index could not be rebuilt.' );
	const { requests, send } = createServer( answer( 0 ), error );

	await assert.rejects(
		rebuild( send, false, () => {} ),
		error
	);
	assert.equal( requests.length, 2 );
} );

test( 'a rebuild that does not move ends with an error', async () => {
	const { requests, send } = createServer( answer( 0 ), answer( 3 ) );

	await assert.rejects(
		rebuild( send, false, () => {} ),
		{ code: 'mbre_index_rebuild_stalled' }
	);
	// The start, the step that moved and three that did not.
	assert.equal( requests.length, 5 );
} );

test( 'a step that moves starts the count again', async () => {
	const { send } = createServer(
		answer( 0 ),
		answer( 0 ),
		answer( 0 ),
		answer( 5 ),
		answer( 5 ),
		answer( 5 ),
		answer( 5, true )
	);

	await assert.doesNotReject( rebuild( send, false, () => {} ) );
} );

test( 'an empty catalog is done at the first step', async () => {
	const { requests, send } = createServer( answer( 0 ), answer( 0, true ) );

	await rebuild( send, false, () => {} );

	assert.equal( requests.length, 2 );
} );

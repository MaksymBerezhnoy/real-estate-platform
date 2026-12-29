import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { afterEach, beforeEach, test } from 'node:test';

import { ask } from './request.js';

const STATE = {
	route: 'https://example.com/wp-json/mbre/v1/search/parse',
	language: 'en',
	limits: {
		rooms: 4,
		price: 1000000000,
		area: 100000,
		floor: 200,
		text: 200,
	},
};
const CATALOG = 'https://example.com/properties/';

// The requests the parser would have got.
let requests = [];

beforeEach( () => {
	requests = [];
	globalThis.window = {
		fetch: async ( url, options ) => {
			requests.push( { url, options } );

			return {
				status: 200,
				json: async () => ( {
					status: 'parsed',
					filters: { rooms: 2 },
				} ),
			};
		},
	};
} );

afterEach( () => {
	delete globalThis.window;
} );

test( 'a phrase is sent once and its answer becomes an address of the catalog', async () => {
	const answer = await ask(
		STATE,
		'two rooms',
		CATALOG,
		new AbortController().signal
	);

	assert.equal( requests.length, 1 );
	assert.equal( requests[ 0 ].url, STATE.route );
	assert.deepEqual( JSON.parse( requests[ 0 ].options.body ), {
		text: 'two rooms',
		lang: 'en',
	} );
	assert.deepEqual( answer, {
		url: `${ CATALOG }?mbre_rooms=2`,
		notice: 'parsed',
	} );
} );

// Every request that reaches the model is paid for.
test( 'a signal aborted before the call sends nothing', async () => {
	const controller = new AbortController();
	controller.abort();

	const answer = await ask( STATE, 'two rooms', CATALOG, controller.signal );

	assert.equal( requests.length, 0 );
	assert.deepEqual( answer, {} );
} );

test( 'a signal aborted during the request stops it', async () => {
	const controller = new AbortController();
	let requestSignal;
	globalThis.window.fetch = ( url, { signal } ) => {
		requestSignal = signal;

		return new Promise( ( resolve, reject ) =>
			signal.addEventListener( 'abort', () => reject( signal.reason ) )
		);
	};

	const waiting = ask( STATE, 'two rooms', CATALOG, controller.signal );
	controller.abort();
	const answer = await waiting;

	assert.equal( requestSignal.aborted, true );
	// The form drops this answer: it has checked its own signal.
	assert.equal( answer.notice, 'unavailable' );
} );

import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { toAllowedNumber } from './number.js';

const rooms = { type: 'integer', minimum: 0, maximum: 100 };
const longitude = { type: 'number', minimum: -180, maximum: 180 };

[
	[ '', longitude, 0 ],
	[ '-', longitude, 0 ],
	[ 'abc', longitude, 0 ],
	[ '50.', longitude, 50 ],
	[ '30.5234', longitude, 30.5234 ],
	[ '-200', longitude, -180 ],
	[ '1e999', longitude, 180 ],
	[ '2.5', rooms, 3 ],
	[ '-0', rooms, 0 ],
	[ '101', rooms, 100 ],
].forEach( ( [ text, schema, expected ] ) => {
	test( `"${ text }" as ${ schema.type } becomes ${ expected }`, () => {
		assert.equal( toAllowedNumber( text, schema ), expected );
	} );
} );

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { isFloor } from './floor.mjs';

// The server reads the same examples, see GridFiltersTest.
const examples = JSON.parse(
	readFileSync(
		new URL( '../../tests/fixtures/floors.json', import.meta.url ),
		'utf8'
	)
);

const field = ( value, badInput = false ) => ( {
	value,
	max: String( examples.max ),
	validity: { badInput },
} );

test( 'a floor is empty or a whole number that the server takes', () => {
	for ( const value of examples.right ) {
		assert.equal( isFloor( field( value ) ), true, `"${ value }"` );
	}

	for ( const value of examples.wrong ) {
		assert.equal( isFloor( field( value ) ), false, `"${ value }"` );
	}
} );

test( 'an unfinished number, which the field reads as empty, is wrong', () => {
	assert.equal( isFloor( field( '', true ) ), false );
} );

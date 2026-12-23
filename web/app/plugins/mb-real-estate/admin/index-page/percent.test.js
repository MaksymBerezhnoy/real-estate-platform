import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { getPercent } from './percent.js';

test( 'the percentage follows the processed properties', () => {
	assert.equal( getPercent( 0, 400 ), 0 );
	assert.equal( getPercent( 100, 400 ), 25 );
} );

test( 'properties published during the rebuild do not lead above 100', () => {
	assert.equal( getPercent( 402, 400 ), 100 );
} );

test( 'without a total there is no percentage', () => {
	assert.equal( getPercent( 0, 0 ), undefined );
} );

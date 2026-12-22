import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { hasCards } from './has-cards.mjs';

test( 'finds the list by its attribute, whatever its classes are', () => {
	assert.equal(
		hasCards( '<div><ul class="any" data-mbre-cards><li></li></ul></div>' ),
		true
	);
} );

test( 'an empty grid is only a wrapper', () => {
	assert.equal( hasCards( '<div class="mbre-property-grid"></div>' ), false );
	assert.equal( hasCards( '' ), false );
} );

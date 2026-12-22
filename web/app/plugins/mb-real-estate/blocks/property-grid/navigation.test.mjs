import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { getFormUrl, isPlainClick } from './navigation.mjs';

test( 'the form address has only the filled fields', () => {
	const href = 'https://example.com/catalog/?mbre_page=3&utm_source=x#top';

	assert.equal(
		getFormUrl( href, [
			[ 'mbre_text', 'a & b ' ],
			[ 'mbre_type', '' ],
			[ 'mbre_rooms', '2' ],
		] ),
		'https://example.com/catalog/?mbre_text=a+%26+b+&mbre_rooms=2'
	);
	assert.equal(
		getFormUrl( href, [ [ 'mbre_text', ' ' ] ] ),
		'https://example.com/catalog/'
	);
} );

test( 'the form address has the route of plain permalinks once', () => {
	assert.equal(
		getFormUrl(
			'https://example.com/?post_type=mbre_property&mbre_rooms=1&mbre_page=3',
			[
				[ 'post_type', 'mbre_property' ],
				[ 'mbre_rooms', '2' ],
			]
		),
		'https://example.com/?post_type=mbre_property&mbre_rooms=2'
	);
} );

test( 'only a plain left click is handled', () => {
	assert.equal( isPlainClick( { button: 0 } ), true );
	assert.equal( isPlainClick( { button: 1 } ), false );

	for ( const key of [
		'metaKey',
		'ctrlKey',
		'altKey',
		'shiftKey',
		'defaultPrevented',
	] ) {
		assert.equal( isPlainClick( { button: 0, [ key ]: true } ), false );
	}
} );

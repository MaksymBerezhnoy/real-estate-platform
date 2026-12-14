import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { afterTyping, getFormUrl, isPlainClick } from './navigation.mjs';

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

test( 'a pause in typing sends only a valid form', () => {
	const send = { isFormValid: true, isFieldValid: true, isFocused: true };

	assert.equal( afterTyping( send ), 'send' );
	assert.equal( afterTyping( { ...send, isFocused: false } ), 'send' );
	assert.equal(
		afterTyping( {
			isFormValid: false,
			isFieldValid: false,
			isFocused: true,
		} ),
		'report'
	);
	// The visitor has moved on: reporting would take the focus back.
	assert.equal(
		afterTyping( {
			isFormValid: false,
			isFieldValid: false,
			isFocused: false,
		} ),
		'wait'
	);
	// Another field is wrong: it is reported when the form is sent another way.
	assert.equal(
		afterTyping( {
			isFormValid: false,
			isFieldValid: true,
			isFocused: true,
		} ),
		'wait'
	);
} );

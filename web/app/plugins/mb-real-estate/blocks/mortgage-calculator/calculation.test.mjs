import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { formatMoney, getLabels, getMortgage } from './calculation.mjs';

// MortgageTest.php reads the same file, so the server and the browser cannot give different figures.
const examples = JSON.parse(
	readFileSync(
		new URL(
			'../../tests/fixtures/mortgage-examples.json',
			import.meta.url
		)
	)
);

test( 'mortgages match the examples shared with PHP', () => {
	for ( const {
		downPayment,
		loan,
		monthlyPayment,
		...terms
	} of examples.mortgages ) {
		assert.deepEqual(
			getMortgage( terms ),
			{ downPayment, loan, monthlyPayment },
			JSON.stringify( terms )
		);
	}
} );

test( 'money matches the examples shared with PHP', () => {
	for ( const { amount, text } of examples.money ) {
		assert.equal( formatMoney( amount ), text );
	}
} );

test( 'labels use the translated parts sent by the server', () => {
	assert.deepEqual(
		getLabels( {
			price: 118000,
			down: 30,
			years: 2,
			rate: 15.5,
			yearLabels: { 1: '1 рік', 2: '2 роки' },
			decimalPoint: ',',
		} ),
		{
			down: '30% · $35\u00a0400',
			years: '2 роки',
			rate: '15,5%',
			monthlyPayment: '$4\u00a0025',
			loan: '$82\u00a0600',
		}
	);
} );

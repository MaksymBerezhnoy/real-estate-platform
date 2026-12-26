import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

const source = readFileSync(
	new URL( './shaders.js', import.meta.url ),
	'utf8'
);

// GLSL ES 3.00 leaves the result undefined when the first edge is not below the second.
test( 'every smoothstep between two numbers has the lower one first', () => {
	const calls = [
		...source.matchAll( /smoothstep\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,/g ),
	];

	assert.ok( calls.length > 0 );
	for ( const [ call, from, to ] of calls ) {
		assert.ok( Number( from ) < Number( to ), call );
	}
} );

import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import {
	MAX_VERTICES,
	getArea,
	getVertices,
	isSimple,
	simplify,
} from './area.mjs';

const BOX = [
	[ 49.9, 29.8 ],
	[ 50.9, 31.3 ],
];

// Points on a circle around the centre of Kyiv, with a radius in degrees.
const getCircle = ( count, radius = 0.08 ) =>
	Array.from( { length: count }, ( unused, index ) => {
		const angle = ( 2 * Math.PI * index ) / count;

		return [
			50.45 + radius * Math.sin( angle ),
			30.55 + radius * Math.cos( angle ),
		];
	} );

// What the search checks before it reads the area.
const assertAccepted = ( polygon ) => {
	const numbers = polygon.split( ',' );

	assert.ok( new TextEncoder().encode( polygon ).length <= 4000 );
	assert.ok( numbers.length % 2 === 0 && numbers.length / 2 <= 100 );
	numbers.forEach( ( number, index ) => {
		assert.match( number, /^\d{2}\.\d{6}$/ );
		assert.ok( BOX[ 0 ][ index % 2 ] <= Number( number ) );
		assert.ok( Number( number ) <= BOX[ 1 ][ index % 2 ] );
	} );
	assert.deepEqual( numbers.slice( 0, 2 ), numbers.slice( -2 ) );
};

test( 'getArea() closes the ring and writes six decimal places', () => {
	const area = getArea(
		[
			[ 50.4, 30.5 ],
			[ 50.4, 30.6 ],
			[ 50.5, 30.55 ],
		],
		BOX
	);

	assert.equal(
		area.polygon,
		'50.400000,30.500000,50.400000,30.600000,50.500000,30.550000,50.400000,30.500000'
	);
	assert.deepEqual( area.vertices, [
		[ 50.4, 30.5 ],
		[ 50.4, 30.6 ],
		[ 50.5, 30.55 ],
	] );
	assertAccepted( area.polygon );
} );

test( 'getArea() rounds long and tiny numbers without an exponent', () => {
	const { polygon } = getArea(
		[
			[ 50.123456789, 30.000000049 ],
			[ 50.2, 30.9999996 ],
			[ 50.3 + 1e-9, 30.5 ],
		],
		BOX
	);

	assert.equal(
		polygon,
		'50.123457,30.000000,50.200000,31.000000,50.300000,30.500000,50.123457,30.000000'
	);
} );

test( 'getArea() moves a point outside the box to its edge', () => {
	const { polygon } = getArea(
		[
			[ 49, 29 ],
			[ 49.5, 32 ],
			[ 51, 30.5 ],
		],
		BOX
	);

	assert.equal(
		polygon,
		'49.900000,29.800000,49.900000,31.300000,50.900000,30.500000,49.900000,29.800000'
	);
	assertAccepted( polygon );
} );

test( 'getArea() counts a repeated point once', () => {
	const points = [
		[ 50.4, 30.5 ],
		[ 50.4, 30.5 ],
		[ 50.4, 30.6 ],
		[ 50.5, 30.55 ],
		// As close to the first point as the sixth decimal place.
		[ 50.4000001, 30.5 ],
	];

	assert.equal( getArea( points, BOX ).vertices.length, 3 );
	assert.deepEqual( getArea( points.slice( 0, 3 ), BOX ), {
		error: 'tooFew',
	} );
	assert.deepEqual( getArea( [], BOX ), { error: 'tooFew' } );
	assert.deepEqual(
		getArea(
			[
				[ NaN, 30.5 ],
				[ 50.4, 30.6 ],
				[ 50.5, 30.55 ],
			],
			BOX
		),
		{ error: 'tooFew' }
	);
} );

test( 'getArea() refuses an outline that crosses or touches itself', () => {
	const refused = {
		'a bow tie': [
			[ 50.4, 30.5 ],
			[ 50.5, 30.6 ],
			[ 50.5, 30.5 ],
			[ 50.4, 30.6 ],
		],
		'three points on a line': [
			[ 50.4, 30.5 ],
			[ 50.45, 30.55 ],
			[ 50.5, 30.6 ],
		],
		'a vertex on another edge': [
			[ 50.4, 30.5 ],
			[ 50.4, 30.6 ],
			[ 50.5, 30.6 ],
			[ 50.4, 30.55 ],
			[ 50.5, 30.5 ],
		],
		'a way back along an edge': [
			[ 50.4, 30.5 ],
			[ 50.4, 30.6 ],
			[ 50.4, 30.55 ],
			[ 50.5, 30.55 ],
		],
		// Both points are moved to the same edge of the box.
		'a line after the points are moved into the box': [
			[ 51, 30.5 ],
			[ 52, 30.6 ],
			[ 53, 30.7 ],
		],
	};

	Object.entries( refused ).forEach( ( [ name, points ] ) => {
		assert.deepEqual( getArea( points, BOX ), { error: 'crossing' }, name );
	} );
} );

test( 'getArea() keeps an outline that bends inwards', () => {
	const area = getArea(
		[
			[ 50.4, 30.5 ],
			[ 50.4, 30.6 ],
			[ 50.5, 30.6 ],
			[ 50.45, 30.55 ],
			[ 50.5, 30.5 ],
		],
		BOX
	);

	assert.equal( area.vertices.length, 5 );
	assertAccepted( area.polygon );
} );

test( 'getArea() leaves at most 99 vertices and the repeated first one', () => {
	[ 99, 100, 101, 250 ].forEach( ( count ) => {
		const area = getArea( getCircle( count ), BOX );

		assert.equal( area.vertices.length, Math.min( count, MAX_VERTICES ) );
		assert.equal(
			area.polygon.split( ',' ).length,
			2 * ( area.vertices.length + 1 )
		);
		assert.ok( isSimple( area.vertices ) );
		assertAccepted( area.polygon );
	} );
} );

test( 'simplify() drops the vertices that change the shape least', () => {
	// A square with a point in the middle of each side and one slightly off its side.
	const ring = [
		[ 0, 0 ],
		[ 0, 5 ],
		[ 0, 10 ],
		[ 5, 10 ],
		[ 10, 10 ],
		[ 10, 5 ],
		[ 10, 0 ],
		[ 4, -1 ],
	];

	assert.deepEqual( simplify( ring, 5 ), [
		[ 0, 0 ],
		[ 0, 10 ],
		[ 10, 10 ],
		[ 10, 0 ],
		[ 4, -1 ],
	] );
	assert.deepEqual( simplify( ring, 8 ), ring );
	assert.notEqual( simplify( ring, 8 ), ring );
} );

test( 'getVertices() reads an area back without the repeated vertex', () => {
	const points = [
		[ 50.4, 30.5 ],
		[ 50.4, 30.6 ],
		[ 50.5, 30.55 ],
	];

	assert.deepEqual( getVertices( getArea( points, BOX ).polygon ), points );
	assert.deepEqual( getVertices( '' ), [] );
} );

test( 'getArea() makes the area that the PHP tests send to the search', () => {
	// An outline with five bulges and more corners than the search takes.
	const points = Array.from( { length: 240 }, ( unused, index ) => {
		const angle = ( 2 * Math.PI * index ) / 240;
		const radius = 0.034 + 0.004 * Math.sin( 5 * angle );

		return [
			50.44 + radius * Math.sin( angle ),
			30.54 + radius * Math.cos( angle ),
		];
	} );
	const { polygon } = getArea( points, BOX );

	assert.equal( polygon.split( ',' ).length, 200 );
	assertAccepted( polygon );
	// PropertiesPolygonTest::test_drawn_area() reads the same file.
	assert.equal(
		polygon,
		readFileSync(
			new URL( '../../tests/fixtures/drawn-area.txt', import.meta.url ),
			'utf8'
		).trim()
	);
} );

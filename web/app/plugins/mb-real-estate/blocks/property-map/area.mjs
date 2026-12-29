// The search takes 100 vertices, the repeated first one included.
export const MAX_VERTICES = 99;

// The search compares coordinates as whole millionths of a degree. So does this file.
const SCALE = 1000000;

const isSame = ( a, b ) => a[ 0 ] === b[ 0 ] && a[ 1 ] === b[ 1 ];

// On which side of the line from "start" to "end" the point is: -1, 0 or 1.
const getSide = ( start, end, point ) =>
	Math.sign(
		( end[ 0 ] - start[ 0 ] ) * ( point[ 1 ] - start[ 1 ] ) -
			( end[ 1 ] - start[ 1 ] ) * ( point[ 0 ] - start[ 0 ] )
	);

const isBetween = ( start, end, point ) =>
	[ 0, 1 ].every(
		( axis ) =>
			Math.min( start[ axis ], end[ axis ] ) <= point[ axis ] &&
			point[ axis ] <= Math.max( start[ axis ], end[ axis ] )
	);

// Two edges that share "vertex" lie on each other.
const isFolded = ( vertex, first, second ) =>
	getSide( vertex, first, second ) === 0 &&
	( first[ 0 ] - vertex[ 0 ] ) * ( second[ 0 ] - vertex[ 0 ] ) +
		( first[ 1 ] - vertex[ 1 ] ) * ( second[ 1 ] - vertex[ 1 ] ) >
		0;

// The edges a-b and c-d cross or touch.
const isMet = ( a, b, c, d ) => {
	const sides = [
		getSide( c, d, a ),
		getSide( c, d, b ),
		getSide( a, b, c ),
		getSide( a, b, d ),
	];

	if ( sides[ 0 ] * sides[ 1 ] < 0 && sides[ 2 ] * sides[ 3 ] < 0 ) {
		return true;
	}

	return (
		( sides[ 0 ] === 0 && isBetween( c, d, a ) ) ||
		( sides[ 1 ] === 0 && isBetween( c, d, b ) ) ||
		( sides[ 2 ] === 0 && isBetween( a, b, c ) ) ||
		( sides[ 3 ] === 0 && isBetween( a, b, d ) )
	);
};

/*
 * Whether no two edges of the ring cross or touch. The same rule, on the same whole numbers,
 * as SearchPolygon::is_simple() of the plugin: what passes here is not refused by the search.
 */
export const isSimple = ( ring ) => {
	const count = ring.length;

	for ( let i = 0; i < count; i++ ) {
		for ( let j = i + 1; j < count; j++ ) {
			const a = ring[ i ];
			const b = ring[ ( i + 1 ) % count ];
			const c = ring[ j ];
			const d = ring[ ( j + 1 ) % count ];
			let isWrong;

			// Neighbours share a vertex and may share nothing else.
			if ( isSame( b, c ) ) {
				isWrong = isFolded( b, a, d );
			} else if ( isSame( d, a ) ) {
				isWrong = isFolded( a, b, c );
			} else {
				isWrong = isMet( a, b, c, d );
			}

			if ( isWrong ) {
				return false;
			}
		}
	}

	return true;
};

/*
 * Leaves at most "limit" vertices in the ring (the Visvalingam-Whyatt algorithm): the vertex
 * whose triangle with its two neighbours is the smallest changes the shape least and goes first.
 */
export const simplify = ( ring, limit ) => {
	const kept = [ ...ring ];
	const getWeight = ( index ) => {
		const before = kept[ ( index + kept.length - 1 ) % kept.length ];
		const vertex = kept[ index ];
		const after = kept[ ( index + 1 ) % kept.length ];

		return Math.abs(
			( vertex[ 0 ] - before[ 0 ] ) * ( after[ 1 ] - before[ 1 ] ) -
				( vertex[ 1 ] - before[ 1 ] ) * ( after[ 0 ] - before[ 0 ] )
		);
	};

	while ( kept.length > limit ) {
		let lightest = 0;

		for ( let index = 1; index < kept.length; index++ ) {
			if ( getWeight( index ) < getWeight( lightest ) ) {
				lightest = index;
			}
		}

		kept.splice( lightest, 1 );
	}

	return kept;
};

/*
 * Turns the points a visitor marked, [ latitude, longitude ] each, into an area the search accepts.
 * The box is [ [ south, west ], [ north, east ] ]: a point outside is moved to its edge.
 * Returns { polygon, vertices }: the "polygon" argument (a closed ring, six decimal places) and
 * the same vertices in degrees, to draw. Or { error }: 'tooFew' or 'crossing'.
 */
export const getArea = ( points, box ) => {
	const ring = [];

	points.forEach( ( point ) => {
		const vertex = [ 0, 1 ].map( ( axis ) =>
			Math.round(
				Math.min(
					Math.max( point[ axis ], box[ 0 ][ axis ] ),
					box[ 1 ][ axis ]
				) * SCALE
			)
		);

		// A point repeated in a row is one vertex.
		if (
			vertex.every( Number.isFinite ) &&
			! ( ring.length && isSame( ring[ ring.length - 1 ], vertex ) )
		) {
			ring.push( vertex );
		}
	} );

	if ( ring.length > 1 && isSame( ring[ ring.length - 1 ], ring[ 0 ] ) ) {
		ring.pop();
	}

	const kept = simplify( ring, MAX_VERTICES );

	if ( kept.length < 3 ) {
		return { error: 'tooFew' };
	}

	if ( ! isSimple( kept ) ) {
		return { error: 'crossing' };
	}

	const vertices = kept.map( ( vertex ) =>
		vertex.map( ( units ) => units / SCALE )
	);

	return {
		vertices,
		// toFixed() never writes an exponent for numbers of this size.
		polygon: [ ...vertices, vertices[ 0 ] ]
			.flat()
			.map( ( degrees ) => degrees.toFixed( 6 ) )
			.join( ',' ),
	};
};

// The vertices of a "polygon" argument, [ latitude, longitude ] each, without the repeated first one.
export const getVertices = ( polygon ) => {
	const numbers = polygon.split( ',' ).map( Number );
	const vertices = [];

	for ( let index = 0; index + 3 < numbers.length; index += 2 ) {
		vertices.push( [ numbers[ index ], numbers[ index + 1 ] ] );
	}

	return vertices;
};

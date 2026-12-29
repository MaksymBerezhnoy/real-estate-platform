/*
 * Where the price labels of the map fit. Everything is in pixels of the map element:
 * a label is { id, x, y, width, height } with the point of the property at x and y, and a frame is
 * { width, height, padding, gap, point, blocked }, where "point" is the width of a property drawn
 * as a point and "blocked" lists the { left, top, right, bottom } of the controls over the map.
 */

// Pixels a label may lie over the point of another property: the rest of it can still be pressed.
const POINT_COVER = 3;

// Pixels from a point to its label beside it: the length of the tail that joins them, and its width.
const TAIL = 11;

const getBox = ( { x, y, width, height }, [ shiftX, shiftY ] = [ 0, 0 ] ) => ( {
	left: x - width / 2 + shiftX,
	top: y - height / 2 + shiftY,
	right: x + width / 2 + shiftX,
	bottom: y + height / 2 + shiftY,
} );

const overlaps = ( one, other, gap ) =>
	one.left < other.right + gap &&
	other.left < one.right + gap &&
	one.top < other.bottom + gap &&
	other.top < one.bottom + gap;

// Inside the padding of the map and clear of its controls.
const fits = ( box, { width, height, padding, gap, blocked } ) =>
	box.left >= padding &&
	box.top >= padding &&
	box.right <= width - padding &&
	box.bottom <= height - padding &&
	! blocked.some( ( area ) => overlaps( box, area, gap ) );

// The places of a label, the best first: over its point, above it, below it, left and right of it.
const getPlaces = ( { width, height } ) => [
	[ 0, 0 ],
	[ 0, -height / 2 - TAIL ],
	[ 0, height / 2 + TAIL ],
	[ -width / 2 - TAIL, 0 ],
	[ width / 2 + TAIL, 0 ],
];

/*
 * The middle of the tail of a label that is beside its point, [ x, y ] from the middle of the label;
 * null for a label in any other place. The tail ends at the point.
 */
export const getTail = ( label, [ shiftX, shiftY ] ) => {
	const isBeside = getPlaces( label )
		.slice( 1 )
		.some( ( place ) => place[ 0 ] === shiftX && place[ 1 ] === shiftY );
	const reach = 1 - TAIL / 2 / Math.hypot( shiftX, shiftY );

	// From zero: no negative zero.
	return isBeside ? [ ( 0 - shiftX ) * reach, ( 0 - shiftY ) * reach ] : null;
};

// What a label covers in a place: its box, and the box of its tail if it has one.
const getBoxes = ( label, shift ) => {
	const tail = getTail( label, shift );

	return [
		getBox( label, shift ),
		...( tail
			? [
					getBox( { ...label, width: TAIL, height: TAIL }, [
						shift[ 0 ] + tail[ 0 ],
						shift[ 1 ] + tail[ 1 ],
					] ),
				]
			: [] ),
	];
};

// How far a point that only stands near another one may be moved from its place, in pixels.
const SPREAD_LIMIT = 16;

/*
 * Moves apart the points that lie on each other, nearer than "near": the first one stays, each next
 * one goes "distance" or more from its place, in another direction than the ones before it. Only
 * the points in the very same place go further than SPREAD_LIMIT, as many of them need the room.
 * Returns the labels with the new x and y and with "moved", the [ x, y ] added to them.
 */
export const spreadPoints = ( labels, distance, near ) => {
	const groups = [];

	return labels.map( ( label ) => {
		const getDistance = ( first ) =>
			Math.hypot( first.x - label.x, first.y - label.y );
		let group = groups.find( ( first ) => getDistance( first ) < near );

		if ( ! group ) {
			group = { x: label.x, y: label.y, count: 0 };
			groups.push( group );
		}

		const count = group.count++;
		const wanted = count && distance * ( Math.sqrt( count ) + 0.2 );
		const radius =
			getDistance( group ) < 1
				? wanted
				: Math.min( wanted, SPREAD_LIMIT );
		// The golden angle: no two of them end up in one direction.
		const moved = [
			Math.round( radius * Math.cos( count * 2.4 ) ),
			Math.round( radius * Math.sin( count * 2.4 ) ),
		];

		return {
			...label,
			x: label.x + moved[ 0 ],
			y: label.y + moved[ 1 ],
			moved,
		};
	} );
};

/*
 * Chooses the labels that are drawn in full; the other properties are only points. The labels come
 * in the order of their priority: one gets the first of its places where it fits the map, touches no
 * label chosen before it, nor its tail, and covers the point of no other property.
 * Returns a Map: ID of a full label => its place, [ x, y ] from the point to the middle of the label.
 */
export const placeLabels = ( labels, frame ) => {
	const points = labels.map( ( label ) =>
		getBox( { ...label, width: frame.point, height: frame.point } )
	);
	const placed = [];
	const full = new Map();

	labels.forEach( ( label, index ) => {
		const place = getPlaces( label ).find( ( shift ) => {
			const parts = getBoxes( label, shift );

			// Neither the label nor its tail, and no tail of another label.
			return (
				fits( parts[ 0 ], frame ) &&
				// A tail may come close to a control, not under it.
				! frame.blocked.some(
					( area ) => parts[ 1 ] && overlaps( parts[ 1 ], area, 0 )
				) &&
				! parts.some(
					( part ) =>
						placed.some( ( other ) =>
							overlaps( part, other, frame.gap )
						) ||
						points.some(
							( point, at ) =>
								at !== index &&
								overlaps( part, point, -POINT_COVER )
						)
				)
			);
		} );

		if ( place ) {
			placed.push( ...getBoxes( label, place ) );
			full.set( label.id, place );
		}
	} );

	return full;
};

/*
 * The place of the label of the selected property, which is drawn whatever it covers: the first place
 * that fits the map. When none does, the label moves from its point as far as it takes to lie inside
 * the padding and beside the controls. A label whose point is not on the map stays over it.
 */
export const placeSelected = ( label, frame ) => {
	const { width, height, padding, gap } = frame;

	if ( label.x < 0 || label.y < 0 || label.x > width || label.y > height ) {
		return [ 0, 0 ];
	}

	const place = getPlaces( label ).find( ( shift ) =>
		fits( getBox( label, shift ), frame )
	);

	if ( place ) {
		return place;
	}

	const box = getBox( label );
	let shift = [
		Math.max( padding - box.left, 0 ) +
			Math.min( width - padding - box.right, 0 ),
		Math.max( padding - box.top, 0 ) +
			Math.min( height - padding - box.bottom, 0 ),
	];

	for ( const area of frame.blocked ) {
		const moved = getBox( label, shift );

		if ( ! overlaps( moved, area, gap ) ) {
			continue;
		}

		// Out through each side of the control; the shortest way that stays on the map wins.
		const [ nearest ] = [
			[ area.right + gap - moved.left, 0 ],
			[ area.left - gap - moved.right, 0 ],
			[ 0, area.bottom + gap - moved.top ],
			[ 0, area.top - gap - moved.bottom ],
		]
			.map( ( [ moveX, moveY ] ) => [
				shift[ 0 ] + moveX,
				shift[ 1 ] + moveY,
			] )
			.filter( ( candidate ) =>
				fits( getBox( label, candidate ), { ...frame, blocked: [] } )
			)
			.sort(
				( one, other ) => Math.hypot( ...one ) - Math.hypot( ...other )
			);

		shift = nearest ?? shift;
	}

	return shift;
};

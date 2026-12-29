/*
 * Where the price labels of the map fit. Everything is in pixels of the map element:
 * a label is { id, spot, x, y, width, height } with the point of the property at x and y, and a frame
 * is { width, height, padding, gap, point, blocked }, where "point" is the width of the point of
 * a property and "blocked" lists the { left, top, right, bottom } of the controls over the map.
 */

// Pixels a label may lie over the point of another property: the rest of it can still be pressed.
const POINT_COVER = 3;

// Pixels between a label and its own point when the label is beside it.
const POINT_GAP = 2;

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
const getPlaces = ( { width, height }, point ) => {
	const sideways = ( width + point ) / 2 + POINT_GAP;
	const upright = ( height + point ) / 2 + POINT_GAP;

	return [
		[ 0, 0 ],
		[ 0, -upright ],
		[ 0, upright ],
		[ -sideways, 0 ],
		[ sideways, 0 ],
	];
};

/*
 * Moves apart the points of properties at one spot, which would lie exactly on each other: the
 * first one stays, the next ones go around it, each "distance" or more from the others. Returns the
 * labels with the new x and y and with "moved", the [ x, y ] added to them.
 */
export const spreadPoints = ( labels, distance ) => {
	const counts = new Map();

	return labels.map( ( label ) => {
		const count = counts.get( label.spot ) ?? 0;
		// The golden angle: no two of them end up in one direction.
		const radius = count && distance * ( Math.sqrt( count ) + 0.2 );
		const moved = [
			Math.round( radius * Math.cos( count * 2.4 ) ),
			Math.round( radius * Math.sin( count * 2.4 ) ),
		];

		counts.set( label.spot, count + 1 );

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
 * label chosen before it and covers the point of no other property.
 * Returns a Map: ID of a full label => its place, [ x, y ] from the point to the middle of the label.
 */
export const placeLabels = ( labels, frame ) => {
	const points = labels.map( ( label ) =>
		getBox( { ...label, width: frame.point, height: frame.point } )
	);
	const placed = [];
	const full = new Map();

	labels.forEach( ( label, index ) => {
		const place = getPlaces( label, frame.point ).find( ( shift ) => {
			const box = getBox( label, shift );

			return (
				fits( box, frame ) &&
				! placed.some( ( other ) =>
					overlaps( box, other, frame.gap )
				) &&
				! points.some(
					( point, at ) =>
						at !== index && overlaps( box, point, -POINT_COVER )
				)
			);
		} );

		if ( place ) {
			placed.push( getBox( label, place ) );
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

	const place = getPlaces( label, frame.point ).find( ( shift ) =>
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

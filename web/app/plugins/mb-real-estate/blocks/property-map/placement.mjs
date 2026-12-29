/*
 * Where the price labels of the map fit. Everything is in pixels of the map element:
 * a label is { id, x, y, width, height } with its point in the middle, and a frame is
 * { width, height, padding, gap, point, blocked }, where "point" is the width of a marker drawn as
 * a point and "blocked" lists the { left, top, right, bottom } of the controls that lie over the map.
 */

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

const isInside = ( box, { width, height, padding } ) =>
	box.left >= padding &&
	box.top >= padding &&
	box.right <= width - padding &&
	box.bottom <= height - padding;

// A label over the middle of another point hides it, unless the two points lie on each other anyway.
const hides = ( label, box, other, point ) =>
	other !== label &&
	other.x > box.left &&
	other.x < box.right &&
	other.y > box.top &&
	other.y < box.bottom &&
	Math.hypot( other.x - label.x, other.y - label.y ) >= point;

/*
 * Moves apart the points of properties at one address, which would lie exactly on each other: the
 * first one stays, the next ones go around it, each "distance" or more from the others. Returns the
 * labels with the new x and y and with "moved", the [ x, y ] added to them.
 */
export const spreadPoints = ( labels, distance ) => {
	const counts = new Map();

	return labels.map( ( label ) => {
		const spot = `${ Math.round( label.x ) },${ Math.round( label.y ) }`;
		const count = counts.get( spot ) ?? 0;
		// The golden angle: no two of them end up in one direction.
		const radius = count && distance * ( Math.sqrt( count ) + 0.2 );
		const moved = [
			Math.round( radius * Math.cos( count * 2.4 ) ),
			Math.round( radius * Math.sin( count * 2.4 ) ),
		];

		counts.set( spot, count + 1 );

		return {
			...label,
			x: label.x + moved[ 0 ],
			y: label.y + moved[ 1 ],
			moved,
		};
	} );
};

/*
 * How far a label has to move to lie inside the padding of the map and beside its controls: [ x, y ].
 * A label whose point is not on the map stays where it is.
 */
export const getShift = ( label, frame ) => {
	const { width, height, padding, gap } = frame;

	if ( label.x < 0 || label.y < 0 || label.x > width || label.y > height ) {
		return [ 0, 0 ];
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
				isInside( getBox( label, candidate ), frame )
			)
			.sort(
				( one, other ) => Math.hypot( ...one ) - Math.hypot( ...other )
			);

		shift = nearest ?? shift;
	}

	return shift;
};

/*
 * Chooses the labels that are drawn in full; the others become points. The labels come in the order
 * of their priority: one is drawn in full when it lies inside the frame, moved by no more than keeps
 * its point under it, touches no control and no label chosen before it, and hides no other point.
 * Returns a Map: ID of a full label => its shift, [ x, y ].
 */
export const placeLabels = ( labels, frame ) => {
	const placed = [];
	const full = new Map();

	for ( const label of labels ) {
		const shift = getShift( label, frame );
		const box = getBox( label, shift );

		if (
			Math.abs( shift[ 0 ] ) <= label.width / 2 &&
			Math.abs( shift[ 1 ] ) <= label.height / 2 &&
			isInside( box, frame ) &&
			! frame.blocked.some( ( area ) =>
				overlaps( box, area, frame.gap )
			) &&
			! placed.some( ( other ) => overlaps( box, other, frame.gap ) ) &&
			! labels.some( ( other ) =>
				hides( label, box, other, frame.point )
			)
		) {
			placed.push( box );
			full.set( label.id, shift );
		}
	}

	return full;
};

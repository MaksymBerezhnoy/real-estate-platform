// Every moment is a share of the way through the block, from 0 to 1.

export const clamp = ( value, least = 0, most = 1 ) =>
	Math.min( most, Math.max( least, value ) );

// The moments when the texts are halfway through their wait on the screen.
const STEPS = [ 0.27, 0.55, 0.83 ];

/**
 * Returns how far the block is scrolled when a text is halfway through its wait.
 *
 * The holder of a text sticks to the screen while its step passes.
 *
 * @param {number} top    From the top of the block to the step of the text.
 * @param {number} height Height of the step.
 * @param {number} holder Height of the holder.
 * @param {number} offset From the top of the screen to the holder that waits.
 * @return {number} Pixels.
 */
export const getStop = ( top, height, holder, offset ) =>
	top - offset + ( height - holder ) / 2;

/**
 * Turns the scroll position into a moment of the scene, so a text of any height meets its picture.
 *
 * @param {number}   scrolled How far the block is scrolled, in pixels.
 * @param {number[]} stops    The same for every text halfway through its wait, then for the end of the block.
 * @return {number} Moment.
 */
export const getProgress = ( scrolled, stops ) => {
	// A text the scene has no moment for meets the last picture.
	const moments = [
		0,
		...stops.slice( 0, -1 ).map( ( _, index ) => STEPS[ index ] ?? 1 ),
		1,
	];
	const points = [ 0, ...stops ];
	const index = points.findIndex( ( point ) => point > scrolled );
	if ( index === -1 ) {
		return 1;
	}
	if ( index === 0 ) {
		return 0;
	}
	const share =
		( scrolled - points[ index - 1 ] ) /
		( points[ index ] - points[ index - 1 ] );
	return (
		moments[ index - 1 ] +
		( moments[ index ] - moments[ index - 1 ] ) * share
	);
};

const smooth = ( value ) => value * value * ( 3 - 2 * value );

export const between = ( progress, from, to ) =>
	smooth( clamp( ( progress - from ) / ( to - from ) ) );

/**
 * Returns what the scene shows at a moment.
 *
 * @param {number} progress Share of the way.
 * @return {Object} Values from 0 to 1.
 */
export const getState = ( progress ) => ( {
	// The dark layer over the photo.
	dim: 0.6 * ( 1 - between( progress, 0, 0.17 ) ),
	// The photo becomes a drawing, the homes for sale appear, the city is built, the evening comes.
	plan: between( progress, 0.07, 0.25 ),
	homes: between( progress, 0.18, 0.29 ),
	build: between( progress, 0.37, 0.63 ),
	night: between( progress, 0.66, 0.87 ),
	// The names of the places, then the links to the districts.
	names: progress > 0.57 && progress < 0.75,
	links: progress > 0.84,
} );

// Moment, the point of the photo in the middle of the screen, zoom.
const WIDE = [
	[ 0, 0.5, 0.5, 1 ],
	[ 0.27, 0.44, 0.6, 1.1 ],
	[ 0.58, 0.4, 0.64, 1.22 ],
	[ 1, 0.46, 0.56, 1.05 ],
];
const NARROW = [
	[ 0, 0.5, 0.5, 1 ],
	[ 0.27, 0.36, 0.55, 1.02 ],
	[ 0.58, 0.3, 0.6, 1.1 ],
	[ 1, 0.42, 0.54, 1 ],
];

/**
 * Returns the part of the photo on the screen.
 *
 * At the start it is the same part that object-fit: cover shows, so the scene replaces the photo unnoticed.
 *
 * @param {number} progress Share of the way.
 * @param {number} ratio    Width of the screen divided by its height.
 * @param {number} photo    The same for the photo.
 * @return {{x: number, y: number, width: number, height: number}} Center and size, as shares of the photo.
 */
export const getView = ( progress, ratio, photo ) => {
	const keys = ratio < 1 ? NARROW : WIDE;
	const index = Math.max(
		1,
		keys.findIndex( ( [ moment ] ) => moment >= progress )
	);
	const [ start, ...from ] = keys[ index - 1 ];
	const [ end, ...to ] = keys[ index ];
	const share = between( progress, start, end );
	const [ x, y, zoom ] = from.map(
		( value, key ) => value + ( to[ key ] - value ) * share
	);
	const width = Math.min( 1, ratio / photo ) / zoom;
	const height = Math.min( 1, photo / ratio ) / zoom;

	return {
		x: clamp( x, width / 2, 1 - width / 2 ),
		y: clamp( y, height / 2, 1 - height / 2 ),
		width,
		height,
		// Near things move more than far ones.
		relief: ( zoom - 1 ) * 0.28,
	};
};

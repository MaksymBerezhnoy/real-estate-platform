/**
 * Returns the number of another photo. After the last one comes the first one.
 *
 * @param {number} current Number of the current photo, from 0.
 * @param {number} offset  How many photos to move: 1 for the next one, -1 for the previous one.
 * @param {number} total   Number of photos.
 * @return {number} Number of the photo.
 */
export const step = ( current, offset, total ) =>
	( current + offset + total ) % total;

/**
 * Returns the photos worth loading: the current one and its neighbours.
 *
 * @param {number} current Number of the current photo, from 0.
 * @param {number} total   Number of photos.
 * @return {number[]} Numbers of the photos without repeats, in the gallery order.
 */
export const getNearby = ( current, total ) =>
	[
		...new Set(
			[ -1, 0, 1 ].map( ( offset ) => step( current, offset, total ) )
		),
	].sort( ( a, b ) => a - b );

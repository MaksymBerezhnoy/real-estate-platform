/**
 * Returns the progress as a percentage.
 *
 * @param {number} processed Processed properties.
 * @param {number} total     All properties.
 * @return {number|undefined} Undefined when the total is unknown.
 */
export function getPercent( processed, total ) {
	return total > 0 ? Math.min( 100, ( processed / total ) * 100 ) : undefined;
}

/**
 * Turns typed text into a number that the REST schema accepts: one value outside the schema
 * would make the whole post fail to save. Empty text becomes 0, as in MetaKey::sanitize().
 *
 * @param {string} text   Text of the number input.
 * @param {Object} schema REST schema of the meta key.
 * @return {number} Allowed number.
 */
export const toAllowedNumber = ( text, schema ) => {
	const number = Math.min(
		schema.maximum,
		Math.max( schema.minimum, Number( text ) )
	);

	return schema.type === 'integer' ? Math.round( number ) : number;
};

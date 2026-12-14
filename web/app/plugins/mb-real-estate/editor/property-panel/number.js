// Turns typed text into a number that the REST schema accepts, by the rules of MetaKey::sanitize().
// One value outside the schema would make the whole post fail to save.
export const toAllowedNumber = ( text, { type, minimum, maximum } ) => {
	const number = Math.min(
		maximum,
		Math.max( minimum, Number( text ) || 0 )
	);

	return type === 'integer' ? Math.round( number ) : number;
};

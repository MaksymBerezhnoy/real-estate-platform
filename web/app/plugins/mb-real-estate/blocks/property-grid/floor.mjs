/**
 * Checks a floor field. The server has the same rule, see GridFilters::floor(): one to three digits, from 1 up.
 * The browser alone would let "1e2" through, and the server would drop it.
 *
 * @param {HTMLInputElement} field Number field with the highest floor in "max".
 * @return {boolean} Whether the field is empty or has a floor.
 */
export const isFloor = ( { value, max, validity } ) => {
	// The field reads as empty while it holds something like "12e".
	if ( validity.badInput ) {
		return false;
	}

	return (
		value === '' ||
		( /^[0-9]{1,3}$/.test( value ) &&
			Number( value ) >= 1 &&
			Number( value ) <= Number( max ) )
	);
};

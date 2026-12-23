/**
 * Groups the digits of a number as in the language of the admin.
 *
 * @param {number} number Number.
 * @return {string} Such as "97,000" or "97 000".
 */
export const formatNumber = ( number ) =>
	number.toLocaleString( document.documentElement.lang );

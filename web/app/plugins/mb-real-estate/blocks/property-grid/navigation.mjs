/**
 * Returns the address that the browser would open for a form, without the empty fields.
 *
 * @param {string}                     href   Current address.
 * @param {Iterable<[string, string]>} fields Names and values, such as FormData.
 * @return {string} Address.
 */
export const getFormUrl = ( href, fields ) => {
	const url = new URL( href );
	url.hash = '';
	url.search = new URLSearchParams(
		[ ...fields ].filter( ( [ , value ] ) => value.trim() !== '' )
	);

	return url.href;
};

/**
 * Checks a click on a link. One that opens a new tab or downloads the link is left to the browser.
 *
 * @param {MouseEvent} event Event.
 * @return {boolean} Whether the click only follows the link.
 */
export const isPlainClick = ( event ) =>
	event.button === 0 &&
	! event.metaKey &&
	! event.ctrlKey &&
	! event.altKey &&
	! event.shiftKey &&
	! event.defaultPrevented;

// Elements that run, load or send something by themselves. A card has none of them.
const ACTIVE =
	'script, style, link, meta, base, iframe, frame, object, embed, template, form';

/**
 * Turns the HTML of a card into nodes in which nothing can run: no script, no handler written as
 * an attribute, no address that is a script. The server escapes the card; this does not rely on it.
 *
 * @param {string}   html     HTML of the card, from the answer of the search.
 * @param {Document} document Document of the page.
 * @return {Node[]} Nodes to put on the page.
 */
export function getCardNodes( html, document ) {
	// A document of its own: nothing in it runs or loads while it is cleaned.
	const parsed = new document.defaultView.DOMParser().parseFromString(
		String( html ?? '' ),
		'text/html'
	);

	parsed
		.querySelectorAll( ACTIVE )
		.forEach( ( element ) => element.remove() );
	parsed.querySelectorAll( '*' ).forEach( ( element ) => {
		[ ...element.attributes ].forEach( ( { name, value } ) => {
			// A browser ignores spaces and control characters inside the scheme of an address.
			const address = [ ...value ]
				.filter( ( character ) => character > ' ' )
				.join( '' );

			if ( /^on/i.test( name ) || /^javascript:/i.test( address ) ) {
				element.removeAttribute( name );
			}
		} );
	} );

	return [ ...parsed.body.childNodes ];
}

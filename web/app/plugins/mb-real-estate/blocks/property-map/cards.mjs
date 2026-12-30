const HTML = 'http://www.w3.org/1999/xhtml';
const SVG = 'http://www.w3.org/2000/svg';

// What every element of a card may carry.
const COMMON = [ 'class', 'role', 'aria-hidden', 'aria-label' ];

/*
 * The elements of the card block, render.php of mbre/property-card, with the attributes of each
 * besides the common ones. Anything else does not reach the page: an element goes with all it
 * holds, an attribute alone. There is no "style" and nothing of SVG that moves or refers.
 */
const ALLOWED = {
	[ HTML ]: {
		article: [],
		h2: [],
		h3: [],
		h4: [],
		h5: [],
		h6: [],
		a: [ 'href' ],
		div: [],
		p: [],
		span: [],
		ul: [],
		li: [],
		img: [
			'src',
			'srcset',
			'sizes',
			'alt',
			'width',
			'height',
			'loading',
			'decoding',
			'fetchpriority',
		],
	},
	[ SVG ]: {
		svg: [ 'width', 'height', 'viewBox' ],
		rect: [ 'x', 'y', 'width', 'height', 'rx' ],
		circle: [ 'cx', 'cy', 'r' ],
		path: [ 'd' ],
	},
};

const ELEMENT = 1;
const TEXT = 3;

/**
 * Checks an address: only a page or a file over HTTP, which a relative address also is.
 *
 * @param {string} value Address as written.
 * @param {string} base  Address of the page.
 * @return {boolean} Whether the address may be used.
 */
export function isAddressAllowed( value, base ) {
	try {
		// The parser of the browser: it drops the spaces and line breaks a scheme may hide behind.
		return [ 'http:', 'https:' ].includes(
			new URL( value, base ).protocol
		);
	} catch {
		return false;
	}
}

/**
 * Checks the candidates of "srcset": an allowed address each, alone or with a width or a density.
 *
 * @param {string} value Attribute as written.
 * @param {string} base  Address of the page.
 * @return {boolean} Whether every candidate may be used.
 */
export function isSrcsetAllowed( value, base ) {
	return value.split( ',' ).every( ( candidate ) => {
		const parts = candidate.trim().split( /\s+/ );

		return (
			parts.length <= 2 &&
			parts[ 0 ] !== '' &&
			isAddressAllowed( parts[ 0 ], base ) &&
			/^(\d+w|\d+(\.\d+)?x)?$/.test( parts[ 1 ] ?? '' )
		);
	} );
}

// Checks one attribute of an allowed element.
function isAttributeAllowed( names, name, value, base ) {
	if ( ! COMMON.includes( name ) && ! names.includes( name ) ) {
		return false;
	}

	if ( name === 'href' || name === 'src' ) {
		return isAddressAllowed( value, base );
	}

	return name !== 'srcset' || isSrcsetAllowed( value, base );
}

/**
 * Copies what a card may consist of out of parsed nodes. Nothing is taken as it is: the result
 * is plain data, built anew from the lists above.
 *
 * @param {Iterable} nodes Parsed nodes: nodeType, namespaceURI, localName, attributes, childNodes, nodeValue.
 * @param {string}   base  Address of the page.
 * @return {Array} A string for a text, { namespace, tag, attributes: [ name, value ][], children } for an element.
 */
export function cleanCard( nodes, base ) {
	const kept = [];

	for ( const node of nodes ) {
		if ( node.nodeType === TEXT ) {
			kept.push( node.nodeValue );
			continue;
		}

		const names =
			node.nodeType === ELEMENT &&
			Object.hasOwn( ALLOWED, node.namespaceURI ) &&
			Object.hasOwn( ALLOWED[ node.namespaceURI ], node.localName )
				? ALLOWED[ node.namespaceURI ][ node.localName ]
				: null;

		// A comment, or an element that a card does not have.
		if ( ! names ) {
			continue;
		}

		kept.push( {
			namespace: node.namespaceURI,
			tag: node.localName,
			attributes: [ ...node.attributes ]
				.filter( ( { name, value } ) =>
					isAttributeAllowed( names, name, value, base )
				)
				.map( ( { name, value } ) => [ name, value ] ),
			children: cleanCard( node.childNodes, base ),
		} );
	}

	return kept;
}

// Creates the nodes of the page from the plain data of cleanCard().
function build( items, document ) {
	return items.map( ( item ) => {
		if ( typeof item === 'string' ) {
			return document.createTextNode( item );
		}

		const element = document.createElementNS( item.namespace, item.tag );

		item.attributes.forEach( ( [ name, value ] ) =>
			element.setAttribute( name, value )
		);
		element.append( ...build( item.children, document ) );

		return element;
	} );
}

/**
 * Turns the HTML of a card into nodes of the page. The server escapes the card; the page does not
 * rely on it.
 *
 * @param {string}   html     HTML of the card, from the answer of the search.
 * @param {Document} document Document of the page.
 * @return {Node[]} Nodes to put on the page.
 */
export function getCardNodes( html, document ) {
	// A document of its own: nothing in it runs or loads, and none of its nodes reaches the page.
	const parsed = new document.defaultView.DOMParser().parseFromString(
		String( html ?? '' ),
		'text/html'
	);

	return build(
		cleanCard( parsed.body.childNodes, document.baseURI ),
		document
	);
}

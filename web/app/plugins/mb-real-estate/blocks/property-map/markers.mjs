// Puts values into a text with the placeholders of PHP: %s, %1$s, %2$s.
export const fill = ( template, ...values ) =>
	template.replace(
		/%(?:(\d+)\$)?s/g,
		( placeholder, position ) => values[ position ? position - 1 : 0 ]
	);

/*
 * The visible part of the map as the "polygon" argument of the search: latitude and longitude of each corner.
 * Both arguments are [ [ south, west ], [ north, east ] ]. The search refuses a vertex outside the box,
 * so the area is cut to it. Returns an empty string when nothing of the box is visible.
 */
export const getPolygon = ( visible, box ) => {
	const south = Math.max( visible[ 0 ][ 0 ], box[ 0 ][ 0 ] );
	const west = Math.max( visible[ 0 ][ 1 ], box[ 0 ][ 1 ] );
	const north = Math.min( visible[ 1 ][ 0 ], box[ 1 ][ 0 ] );
	const east = Math.min( visible[ 1 ][ 1 ], box[ 1 ][ 1 ] );

	if ( ! ( south < north && west < east ) ) {
		return '';
	}

	return [ south, west, south, east, north, east, north, west ]
		.map( ( degrees ) => degrees.toFixed( 6 ) )
		.join( ',' );
};

/*
 * A price short enough for a marker: "$85K", "$1.2M". The texts are the translated patterns
 * "thousands" and "millions". Returns an empty string for a property without a price.
 */
export const getPriceLabel = ( price, texts, locale ) => {
	if ( ! ( price > 0 ) ) {
		return '';
	}

	const thousands = Math.round( price / 1000 );

	if ( thousands < 1000 ) {
		// Less than 500 dollars would be "$0K".
		return fill( texts.thousands, String( Math.max( thousands, 1 ) ) );
	}

	return fill(
		texts.millions,
		new Intl.NumberFormat( locale, { maximumFractionDigits: 1 } ).format(
			price / 1000000
		)
	);
};

// Filters that are whole numbers, with the name of their upper limit. A term ID has none.
const NUMBERS = {
	type: '',
	district: '',
	rooms: 'rooms',
	price_min: 'price',
	price_max: 'price',
	area_min: 'area',
	area_max: 'area',
	floor_min: 'floor',
	floor_max: 'floor',
};

/**
 * Reads the filters of an answer of the phrase parser. The answer is not trusted: only the known names are
 * read, and a value the catalog would refuse is left out.
 *
 * @param {unknown} filters Filters of the answer.
 * @param {Object}  limits  Highest values of the catalog: rooms, price, area, floor, and the length of the text.
 * @return {Object<string, string>} Values of the catalog filters by field.
 */
export const readFilters = ( filters, limits ) => {
	const values = {};

	for ( const [ field, limit ] of Object.entries( NUMBERS ) ) {
		const value = filters?.[ field ];
		// The catalog offers areas in whole meters: the range gets wider, never narrower.
		const whole =
			field === 'area_max' ? Math.ceil( value ) : Math.floor( value );
		const isWhole = limit === 'area' || whole === value;

		if (
			typeof value === 'number' &&
			isWhole &&
			whole >= 1 &&
			whole <= ( limits[ limit ] ?? Number.MAX_SAFE_INTEGER )
		) {
			values[ field ] = String( whole );
		}
	}

	if ( typeof filters?.text === 'string' && filters.text.trim() !== '' ) {
		// By characters, as the catalog counts them: a cut in the middle of one would leave a broken letter.
		values.text = [ ...filters.text.trim() ]
			.slice( 0, limits.text )
			.join( '' );
	}

	return values;
};

/**
 * Returns the address of the catalog with the filters.
 *
 * @param {string}                 catalog Address of the catalog, with plain permalinks it has a query string.
 * @param {Object<string, string>} values  Values by field, see readFilters().
 * @return {string} Address.
 */
export const getCatalogUrl = ( catalog, values ) => {
	const url = new URL( catalog );

	for ( const [ field, value ] of Object.entries( values ) ) {
		url.searchParams.set( `mbre_${ field }`, value );
	}

	return url.href;
};

/**
 * Decides what the catalog shows for an answer of the phrase parser, and what it says about it.
 *
 * @param {number}  status HTTP status of the answer, 0 when there was none.
 * @param {unknown} answer Body of the answer, null when it could not be read.
 * @param {string}  phrase The phrase as typed.
 * @param {Object}  limits See readFilters().
 * @return {{values: Object<string, string>, notice: string}} Catalog values and the name of the notice.
 */
export const readAnswer = ( status, answer, phrase, limits ) => {
	const filters = readFilters( answer?.filters, limits );
	const typed = readFilters( { text: phrase }, limits );
	const isAnswered = status >= 200 && status < 300;

	if ( isAnswered && answer?.status === 'parsed' ) {
		const { text, ...chosen } = filters;

		// Only words were kept: that is a text search, and the panel has no filter to show for it.
		if ( ! Object.keys( chosen ).length ) {
			return { values: text ? { text } : typed, notice: 'plain' };
		}

		return { values: filters, notice: 'parsed' };
	}

	if ( isAnswered && answer?.status === 'fallback' ) {
		// The parser sends the phrase back cleaned.
		const values = filters.text ? { text: filters.text } : typed;

		if ( answer.reason !== 'nothing_recognised' ) {
			return { values, notice: 'unavailable' };
		}

		// A phrase without words has nothing to search by.
		return filters.text
			? { values, notice: 'unrecognised' }
			: { values: {}, notice: 'empty' };
	}

	// The parser has refused the phrase itself: the search may still find something by it.
	return { values: typed, notice: status === 400 ? 'plain' : 'unavailable' };
};

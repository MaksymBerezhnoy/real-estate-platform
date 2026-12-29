import { getCatalogUrl, readAnswer, readFilters } from './catalog-url.mjs';

/*
 * What the AI mode needs only after "Find": view.js imports this file then. It is an entry of its own in
 * webpack.config.js.
 */

// A little more than the eight seconds the server gives the model.
const TIMEOUT = 10000;

// Wait when a refusal does not say how long, in seconds.
const DEFAULT_WAIT = 60;

// The catalog reads this entry of the session storage once, see the view script of the property grid.
const NOTICE = 'mbre_search_notice';

// Says when the parser takes requests again. A time of day needs no plural forms.
const getRetryTime = ( response ) => {
	const seconds = Number( response.headers.get( 'Retry-After' ) );
	const wait = seconds > 0 ? seconds : DEFAULT_WAIT;
	// To the end of the minute: the text has no seconds.
	const time = Math.ceil( ( Date.now() + wait * 1000 ) / 60000 ) * 60000;

	return new Date( time ).toLocaleTimeString(
		document.documentElement.lang || undefined,
		{ hour: '2-digit', minute: '2-digit' }
	);
};

/**
 * Opens the catalog, which then says how the phrase was understood.
 *
 * @param {HTMLFormElement}        form   The search form: its action is the catalog.
 * @param {Object<string, string>} values Catalog values by field.
 * @param {string}                 notice Name of the notice, empty for none.
 */
export const openCatalog = ( form, values, notice = '' ) => {
	const url = getCatalogUrl( form.action, values );

	try {
		if ( notice ) {
			window.sessionStorage.setItem(
				NOTICE,
				JSON.stringify( { url, notice } )
			);
		}
	} catch {
		// Without the storage the catalog opens without the notice.
	}

	window.location.assign( url );
};

/**
 * Opens the plain search by a phrase.
 *
 * @param {HTMLFormElement} form   The search form.
 * @param {string}          phrase The phrase as typed.
 * @param {Object}          limits Limits of the catalog.
 */
export const searchAsText = ( form, phrase, limits ) =>
	openCatalog( form, readFilters( { text: phrase }, limits ) );

/**
 * Asks the phrase parser once.
 *
 * @param {Object} state  Server state of the block: route, language, limits.
 * @param {string} phrase The phrase as typed.
 * @return {Promise<Object>} The time to try again at after a refusal for too many requests, otherwise what
 *                           readAnswer() has decided.
 */
export const ask = async ( state, phrase ) => {
	const controller = new AbortController();
	const timer = setTimeout( () => controller.abort(), TIMEOUT );
	let status = 0;
	let answer = null;
	let retryTime = '';

	try {
		const response = await window.fetch( state.route, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( { text: phrase, lang: state.language } ),
			signal: controller.signal,
		} );
		status = response.status;

		if ( status === 429 ) {
			retryTime = getRetryTime( response );
		} else {
			answer = await response.json();
		}
	} catch {
		// No network, no answer in time or not JSON: readAnswer() sends the phrase to the plain search.
	} finally {
		clearTimeout( timer );
	}

	return retryTime
		? { retryTime }
		: readAnswer( status, answer, phrase, state.limits );
};

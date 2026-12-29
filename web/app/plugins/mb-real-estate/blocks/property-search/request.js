import { getCatalogUrl, readAnswer } from './catalog-url.mjs';

/*
 * What the AI mode needs only after "Find": view.js imports this file then. It is an entry of its own in
 * webpack.config.js.
 */

// A little more than the eight seconds the server gives the model.
const TIMEOUT = 10000;

// Wait when a refusal does not say how long, in seconds.
const DEFAULT_WAIT = 60;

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
 * Asks the phrase parser once.
 *
 * @param {Object}      state   Server state of the block: route, language, limits.
 * @param {string}      phrase  The phrase as typed.
 * @param {string}      catalog Address of the catalog.
 * @param {AbortSignal} signal  Aborted when the form no longer waits for the answer.
 * @return {Promise<Object>} The time to try again at after a refusal for too many requests, otherwise the
 *                           address to open and the name of the notice for it. Nothing for a signal that
 *                           was aborted before the request.
 */
export const ask = async ( state, phrase, catalog, signal ) => {
	// The form stopped waiting while this file was loading: the event below will not come again.
	if ( signal.aborted ) {
		return {};
	}

	const controller = new AbortController();
	const timer = setTimeout( () => controller.abort(), TIMEOUT );
	signal.addEventListener( 'abort', () => controller.abort() );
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

	if ( retryTime ) {
		return { retryTime };
	}

	const { values, notice } = readAnswer(
		status,
		answer,
		phrase,
		state.limits
	);

	return { url: getCatalogUrl( catalog, values ), notice };
};

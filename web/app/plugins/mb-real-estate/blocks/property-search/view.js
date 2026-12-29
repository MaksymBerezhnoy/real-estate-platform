import {
	getContext,
	getElement,
	store,
	withSyncEvent,
} from '@wordpress/interactivity';

import { getCatalogUrl, readFilters } from './catalog-url.mjs';

// A little more than the eight seconds the server gives the model.
const TIMEOUT = 10000;

// Wait when a refusal does not say how long, in seconds.
const DEFAULT_WAIT = 60;

// The catalog reads this entry of the session storage once, see the view script of the property grid.
const NOTICE = 'mbre_search_notice';

// Opens the catalog, which then says how the phrase was understood.
const openCatalog = ( form, values, notice = '' ) => {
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

const { state } = store( 'mbre/property-search', {
	actions: {
		setMode() {
			Object.assign( getContext(), {
				isAi: getElement().ref.value === 'ai',
				isLimited: false,
				status: '',
			} );
		},
		type( event ) {
			getContext().phrase = event.target.value;
		},
		useExample() {
			const { ref } = getElement();
			getContext().phrase = ref.textContent.trim();
			// The visitor may change the example before sending it.
			ref.form.querySelector( '.mbre_search_phrase__js' ).focus();
		},
		/*
		 * In the AI mode asks the parser once and opens the catalog with the filters it has read. Anything but
		 * a parsed phrase and a refusal for too many requests opens the plain search by the phrase.
		 */
		submit: withSyncEvent( function* ( event ) {
			const context = getContext();

			// The classic mode is a plain form.
			if ( ! context.isAi ) {
				return;
			}

			event.preventDefault();
			const phrase = context.phrase.trim();

			if ( context.isBusy || ! phrase ) {
				return;
			}

			// At most as long as the catalog takes: the field has the same limit.
			let values = { text: phrase };
			let notice = 'unavailable';

			Object.assign( context, {
				isBusy: true,
				isLimited: false,
				status: state.texts.pending,
			} );

			try {
				const response = yield window.fetch( state.route, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify( {
						text: phrase,
						lang: state.language,
					} ),
					signal: AbortSignal.timeout( TIMEOUT ),
				} );

				if ( response.status === 429 ) {
					Object.assign( context, {
						isBusy: false,
						isLimited: true,
						status: state.texts.limited.replace(
							'%s',
							getRetryTime( response )
						),
					} );

					return;
				}

				if ( response.ok ) {
					const answer = yield response.json();
					const filters = readFilters(
						answer?.filters,
						state.limits
					);

					if ( answer?.status === 'fallback' ) {
						// The parser has cleaned the phrase; without words there is nothing to search by.
						values = filters.text ? { text: filters.text } : {};
						notice =
							answer.reason === 'nothing_recognised'
								? 'unrecognised'
								: notice;
					} else if (
						answer?.status === 'parsed' &&
						Object.keys( filters ).length
					) {
						values = filters;
						notice = 'parsed';
					}
				}
			} catch {
				// No network, no answer in time or not JSON: the plain search.
			}

			// The form stays busy until the catalog is there.
			openCatalog( getElement().ref, values, notice );
		} ),
		// After a refusal the visitor does not have to wait: the phrase is searched as it is.
		searchAsText() {
			openCatalog(
				getElement().ref.form,
				readFilters( { text: getContext().phrase }, state.limits )
			);
		},
		restore() {
			Object.assign( getContext(), { isBusy: false, status: '' } );
		},
	},
	callbacks: {
		// Shows the switch of the modes: it needs this script.
		start() {
			getContext().isLive = true;
		},
	},
} );

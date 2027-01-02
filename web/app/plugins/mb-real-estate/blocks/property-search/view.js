import {
	getContext,
	getElement,
	store,
	withSyncEvent,
} from '@wordpress/interactivity';

/*
 * The part of the script that asks the parser, by its address: loaded with the first phrase, so the page of a
 * visitor who never uses the AI mode does not pay for it. Not for webpack: it would add its own loader, which is
 * larger than the part itself.
 */
const loadRequest = () => import( /* webpackIgnore: true */ state.request );

// The catalog reads this entry of the session storage once, see the view script of the property grid.
const NOTICE = 'mbre_search_notice';

// Keeps the chosen mode for the visitor who comes back from the catalog. The phrase is not kept.
const MODE = 'mbre_search_mode';

// A screen reader hears about the wait when the button shows it: --mbre-waiting-delay of waiting.scss.
const DELAY = 200;

// Stops the request under way when the form no longer waits for its answer.
let pending = new AbortController();

// Opens an address of the catalog, which then says how the phrase was understood.
const openCatalog = ( url, notice = '' ) => {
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

// The address of the plain search by a phrase. The catalog cuts and checks the text itself.
const getTextUrl = ( form, phrase ) => {
	const url = new URL( form.action );
	url.searchParams.set( 'mbre_text', phrase.trim() );

	return url.href;
};

const { state } = store( 'mbre/property-search', {
	actions: {
		setMode() {
			const context = getContext();

			// The answer under way would open the catalog from the other mode.
			if ( context.isBusy ) {
				return;
			}

			Object.assign( context, {
				isAi: getElement().ref.value === 'ai',
				isLimited: false,
				status: '',
			} );

			try {
				window.sessionStorage.setItem( MODE, context.isAi ? 'ai' : '' );
			} catch {
				// Without the storage the form starts in the classic mode.
			}
		},
		type( event ) {
			const context = getContext();
			context.phrase = event.target.value;

			// The hint about an empty phrase has done its work.
			if ( ! context.isLimited ) {
				context.status = '';
			}
		},
		useExample() {
			const context = getContext();
			const { ref } = getElement();

			// The phrase under way is the one in the field.
			if ( ! context.isBusy ) {
				context.phrase = ref.textContent.trim();
				// The visitor may change the example before sending it.
				ref.form.querySelector( '.mbre_search_phrase__js' ).focus();
			}
		},
		/*
		 * In the AI mode asks the parser once and opens the catalog with what it has read. Only a refusal for
		 * too many requests leaves the visitor on the form.
		 */
		submit: withSyncEvent( function* ( event ) {
			const context = getContext();

			// The classic mode is a plain form: the button waits for the catalog with the browser.
			if ( ! context.isAi ) {
				context.isLeaving = true;
				return;
			}

			event.preventDefault();

			if ( context.isBusy ) {
				return;
			}

			const phrase = context.phrase.trim();

			// The browser stops an empty field itself, but not one of spaces.
			if ( ! phrase ) {
				context.status = state.texts.empty;
				return;
			}

			Object.assign( context, {
				isBusy: true,
				isLimited: false,
				status: '',
			} );

			const form = getElement().ref;
			const { signal } = ( pending = new AbortController() );
			// An answer that comes sooner is not announced either.
			const timer = setTimeout( () => {
				if ( ! signal.aborted ) {
					context.status = state.texts.pending;
				}
			}, DELAY );
			let answer = {};

			try {
				const { ask } = yield loadRequest();
				answer = yield ask( state, phrase, form.action, signal );
			} catch {
				// The rest of the script did not load: the plain search, as without an answer.
				answer = {
					url: getTextUrl( form, phrase ),
					notice: 'unavailable',
				};
			}

			clearTimeout( timer );

			// The form has stopped waiting, see restore().
			if ( signal.aborted ) {
				return;
			}

			if ( answer.retryTime ) {
				const { activeElement } = form.ownerDocument;

				// The examples are about to go. The focus on one of them goes where a chosen example sends
				// it, to the phrase: it is always there, and the visitor sends it again or as plain text.
				if (
					form.contains( activeElement ) &&
					activeElement.closest( '.mbre_search_examples__js' )
				) {
					form.querySelector( '.mbre_search_phrase__js' ).focus();
				}

				Object.assign( context, {
					isBusy: false,
					isLimited: true,
					status: state.texts.limited.replace(
						'%s',
						answer.retryTime
					),
				} );
			} else {
				// The form stays busy until the catalog is there.
				openCatalog( answer.url, answer.notice );
			}
		} ),
		// After a refusal the visitor does not have to wait: the phrase is searched as it is.
		searchAsText() {
			openCatalog(
				getTextUrl( getElement().ref.form, getContext().phrase )
			);
		},
		// A page restored from the back-forward cache was left while waiting. The event of a usual load must
		// change nothing: a phrase may be under way already.
		restore( event ) {
			if ( event.persisted ) {
				// Its answer would open the catalog over the page the visitor has come back to.
				pending.abort();
				// A refusal is over too: its text is gone, so the offer of the plain search goes with it.
				Object.assign( getContext(), {
					isBusy: false,
					isLimited: false,
					isLeaving: false,
					status: '',
				} );
			}
		},
	},
	callbacks: {
		// Shows the switch of the modes: it needs this script.
		start() {
			const context = getContext();
			context.isLive = true;

			try {
				context.isAi = window.sessionStorage.getItem( MODE ) === 'ai';
			} catch {
				// The classic mode.
			}
		},
	},
} );

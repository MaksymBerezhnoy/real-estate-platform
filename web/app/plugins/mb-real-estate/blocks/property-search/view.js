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

const { state } = store( 'mbre/property-search', {
	actions: {
		setMode() {
			const context = getContext();

			// The answer under way would open the catalog from the other mode.
			if ( ! context.isBusy ) {
				Object.assign( context, {
					isAi: getElement().ref.value === 'ai',
					isLimited: false,
					status: '',
				} );
			}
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
		 * In the AI mode asks the parser once and opens the catalog with what it has read. Only a refusal for
		 * too many requests leaves the visitor on the form.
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

			Object.assign( context, {
				isBusy: true,
				isLimited: false,
				status: state.texts.pending,
			} );

			try {
				const { ask, openCatalog } = yield loadRequest();
				const { retryTime, values, notice } = yield ask(
					state,
					phrase
				);

				if ( ! retryTime ) {
					// The form stays busy until the catalog is there.
					openCatalog( getElement().ref, values, notice );
					return;
				}

				context.isLimited = true;
				context.status = state.texts.limited.replace( '%s', retryTime );
			} catch {
				// The rest of the script did not load: the form is a plain one again.
				context.isAi = false;
				context.status = '';
			}

			context.isBusy = false;
		} ),
		// After a refusal the visitor does not have to wait: the phrase is searched as it is.
		*searchAsText() {
			const { form } = getElement().ref;
			const { searchAsText } = yield loadRequest();
			searchAsText( form, getContext().phrase, state.limits );
		},
		// A page restored from the back-forward cache was left while waiting. The event of a usual load must
		// change nothing: a phrase may be under way already.
		restore( event ) {
			if ( event.persisted ) {
				Object.assign( getContext(), { isBusy: false, status: '' } );
			}
		},
	},
	callbacks: {
		// Shows the switch of the modes: it needs this script.
		start() {
			getContext().isLive = true;
		},
	},
} );

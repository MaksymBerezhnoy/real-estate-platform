import { speak } from '@wordpress/a11y';
import {
	getContext,
	getElement,
	getServerContext,
	store,
	withSyncEvent,
} from '@wordpress/interactivity';

const TYPING_DELAY = 400;

// Not in the store: nothing on the page is drawn from these values.
let lastNavigation = 0;
let lastKeystroke = 0;
let isTyping = false;
let isHydrated = false;

// The address that the browser would open for this form, without the empty fields.
const getFormUrl = ( form ) => {
	const url = new URL( window.location.href );
	const fields = [ ...new FormData( form ) ];
	url.hash = '';
	url.search = new URLSearchParams(
		fields.filter( ( [ , value ] ) => value.trim() !== '' )
	);

	return url.href;
};

// A click that opens a new tab or downloads the link is left to the browser.
const isPlainClick = ( event ) =>
	event.button === 0 &&
	! event.metaKey &&
	! event.ctrlKey &&
	! event.altKey &&
	! event.shiftKey &&
	! event.defaultPrevented;

const { actions } = store( 'mbre/property-grid', {
	actions: {
		// Shows another address without a page load. Returns whether no newer call has replaced this one.
		*navigate( href ) {
			const context = getContext();
			const navigation = ++lastNavigation;
			isTyping = false;
			context.isBusy = true;

			const { actions: router } =
				yield import( '@wordpress/interactivity-router' );

			if ( navigation !== lastNavigation ) {
				return false;
			}

			yield router.navigate( href, {
				replace: href === window.location.href,
				// followServer() says how many properties were found instead.
				screenReaderAnnouncement: false,
			} );

			if ( navigation !== lastNavigation ) {
				return false;
			}

			context.isBusy = false;
			return true;
		},
		submit: withSyncEvent( function* ( event ) {
			event.preventDefault();
			yield actions.navigate( getFormUrl( getElement().ref ) );
		} ),
		*change( event ) {
			// The text field has its own handler.
			if ( event.target.type !== 'search' ) {
				yield actions.navigate( getFormUrl( getElement().ref ) );
			}
		},
		*type() {
			const { ref } = getElement();
			const keystroke = ++lastKeystroke;
			getContext().text = ref.value;
			isTyping = true;

			yield new Promise( ( resolve ) => {
				setTimeout( resolve, TYPING_DELAY );
			} );

			// Another filter may have sent the text already.
			if ( isTyping && keystroke === lastKeystroke ) {
				yield actions.navigate( getFormUrl( ref.form ) );
			}
		},
		changePage: withSyncEvent( function* ( event ) {
			if ( isPlainClick( event ) ) {
				event.preventDefault();
				const context = getContext();

				if ( yield actions.navigate( getElement().ref.href ) ) {
					context.focusOn = 'results';
				}
			}
		} ),
		reset: withSyncEvent( function* ( event ) {
			if ( isPlainClick( event ) ) {
				event.preventDefault();
				const context = getContext();

				if ( yield actions.navigate( getElement().ref.href ) ) {
					context.focusOn = 'panel';
				}
			}
		} ),
	},
	callbacks: {
		// Runs after every navigation, the back button included: the router keeps the old client context.
		followServer() {
			const { text, found } = getServerContext();

			// Text typed while the page was loading is newer than the answer.
			if ( ! isTyping ) {
				getContext().text = text;
			}

			if ( isHydrated ) {
				speak( found );
			}

			isHydrated = true;
		},
		// The clicked link may be gone after the navigation, so the focus moves to a place that stays.
		focusResults() {
			const context = getContext();

			if ( context.focusOn === 'results' ) {
				const { ref } = getElement();
				context.focusOn = '';
				ref.focus( { preventScroll: true } );
				ref.scrollIntoView();
			}
		},
		focusPanel() {
			const context = getContext();

			if ( context.focusOn === 'panel' ) {
				context.focusOn = '';
				getElement().ref.focus();
			}
		},
	},
} );

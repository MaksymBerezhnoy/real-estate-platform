import {
	getContext,
	getElement,
	getServerContext,
	store,
	withSyncEvent,
} from '@wordpress/interactivity';

import { getFormUrl, isPlainClick } from './navigation';

const TYPING_DELAY = 400;

// The router is one for the page, so a navigation of any grid replaces the previous one.
let lastNavigation = 0;

// What nothing is drawn from, by grid ID. In the context it would run the watch callbacks again.
const grids = new Map();

const getGrid = () => {
	const { id } = getContext();

	if ( ! grids.has( id ) ) {
		grids.set( id, {
			isFollowing: false,
			isTyping: false,
			lastKeystroke: 0,
		} );
	}

	return grids.get( id );
};

const getUrl = ( form ) =>
	getFormUrl( window.location.href, new FormData( form ) );

// Follows a link of the grid, then moves the focus: the link may be gone.
const followLink = ( focusOn ) =>
	withSyncEvent( function* ( event ) {
		if ( ! isPlainClick( event ) ) {
			return;
		}

		event.preventDefault();

		if ( yield actions.navigate( getElement().ref.href ) ) {
			getContext().focusOn = focusOn;
		}
	} );

const { actions } = store( 'mbre/property-grid', {
	actions: {
		// Shows another address without a page load. Returns whether no newer call has replaced this one.
		*navigate( href, replace = false ) {
			const context = getContext();
			const navigation = ++lastNavigation;
			getGrid().isTyping = false;
			// followServer() turns it off when the new content is there.
			context.isBusy = true;

			try {
				const { actions: router } =
					yield import( '@wordpress/interactivity-router' );

				if ( navigation === lastNavigation ) {
					yield router.navigate( href, {
						replace: replace || href === window.location.href,
						// followServer() says how many properties were found instead.
						screenReaderAnnouncement: false,
					} );
				}
			} catch {
				if ( navigation === lastNavigation ) {
					context.isBusy = false;
					window.location.assign( href );
				}

				return false;
			}

			return navigation === lastNavigation;
		},
		submit: withSyncEvent( function* ( event ) {
			event.preventDefault();
			yield actions.navigate( getUrl( getElement().ref ) );
		} ),
		*change( event ) {
			// The text field has its own handler.
			if ( event.target.type !== 'search' ) {
				yield actions.navigate( getUrl( getElement().ref ) );
			}
		},
		*type() {
			const { ref } = getElement();
			const grid = getGrid();
			const keystroke = ++grid.lastKeystroke;
			getContext().text = ref.value;
			grid.isTyping = true;

			yield new Promise( ( resolve ) => {
				setTimeout( resolve, TYPING_DELAY );
			} );

			// Another filter may have sent the text already.
			if ( grid.isTyping && keystroke === grid.lastKeystroke ) {
				// Replaces the history entry: the back button does not walk through parts of a word.
				yield actions.navigate( getUrl( ref.form ), true );
			}
		},
		changePage: followLink( 'results' ),
		reset: followLink( 'panel' ),
	},
	callbacks: {
		// Runs after every navigation, the back button included: the router keeps the old client context.
		followServer() {
			const { text, found } = getServerContext();
			const context = getContext();
			const grid = getGrid();
			context.isBusy = false;

			// Text typed while the page was loading is newer than the answer.
			if ( ! grid.isTyping ) {
				context.text = text;
			}

			if ( grid.isFollowing ) {
				// Not a static import: it would delay the store until after the hydration.
				import( '@wordpress/a11y' ).then(
					( { speak } ) => speak( found ),
					() => {}
				);
			}

			grid.isFollowing = true;
			// The controls work by themselves now: hides the submit button.
			context.isLive = true;
		},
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

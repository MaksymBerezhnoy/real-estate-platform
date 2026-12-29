import {
	getContext,
	getElement,
	getServerContext,
	store,
	withSyncEvent,
} from '@wordpress/interactivity';

import { isFloor } from './floor.mjs';
import { getFormUrl, isPlainClick } from './navigation.mjs';

const TYPING_DELAY = 400;

// A change of the same control within this time replaces the history entry: arrow keys step through options.
const STEP_DELAY = 1000;

// Milliseconds a mouse button may be held for a click.
const LONGEST_CLICK = 1000;

// The search form leaves a note here when its AI mode opens the catalog: the address and what to say about it.
const NOTICE = 'mbre_search_notice';

// Set when the router cannot be loaded. The form then works as a plain one.
let isRouterMissing = false;

// The last control changed and when, to tell stepping through options from a new choice.
let lastChange = { name: '', timestamp: 0 };

// The router is one for the page, so a navigation of any grid replaces the previous one.
let lastNavigation = 0;

/*
 * Settles when no mouse button is held. An error moves what is below it, and a button released over another
 * place makes no click. A longer press is not a click, and some of them, such as on a list, never end.
 */
let mouseRelease = Promise.resolve();

window.addEventListener(
	'mousedown',
	() => {
		mouseRelease = new Promise( ( resolve ) => {
			// The click comes right after the release.
			window.addEventListener( 'mouseup', () => setTimeout( resolve ), {
				once: true,
				capture: true,
			} );
			setTimeout( resolve, LONGEST_CLICK );
		} );
	},
	{ capture: true }
);

// What nothing is drawn from, by grid ID. In the context it would run the watch callbacks again.
const grids = new Map();

const getGrid = () => {
	const { id } = getContext();

	if ( ! grids.has( id ) ) {
		grids.set( id, {
			isFollowing: false,
			// The form has something that no search has got: a text that is being typed, or what a wrong floor stops.
			isUnsent: false,
			// The radio buttons that were checked at that moment.
			unsentRadios: [],
			lastKeystroke: 0,
		} );
	}

	return grids.get( id );
};

// The form is newer than the next answer, which would check the radio buttons of its own results.
const markUnsent = ( form ) =>
	Object.assign( getGrid(), {
		isUnsent: true,
		unsentRadios: [
			...form.querySelectorAll( 'input[type="radio"]:checked' ),
		],
	} );

// The form has nothing that is newer than the next answer.
const markSent = () =>
	Object.assign( getGrid(), { isUnsent: false, unsentRadios: [] } );

const getUrl = ( form ) =>
	getFormUrl( window.location.href, new FormData( form ) );

const announce = ( text ) => {
	// Not a static import: it would delay the store until after the hydration.
	import( '@wordpress/a11y' ).then(
		( { speak } ) => speak( text ),
		() => {}
	);
};

// Only the floors can be wrong. Such a field has the text of its error in an attribute.
const isFloorField = ( field ) => 'mbreError' in field.dataset;

// Shows the error of a floor field or removes it. A screen reader hears it once, not after every pause.
const checkFloor = ( field ) => {
	const context = getContext();
	const { errors, invalid } = context;
	const { mbreContext: key, mbreError: text } = field.dataset;
	const isWrong = ! isFloor( field );

	if ( isWrong && ! invalid[ key ] ) {
		announce( text );
	}

	errors[ key ] = isWrong ? text : '';
	// Without a value there is no attribute.
	invalid[ key ] = isWrong || null;

	// A phone hides the filters behind a button.
	if ( isWrong ) {
		context.isOpen = true;
	}
};

// Checks the two fields of a range of floors.
const isReversed = ( [ from, to ] ) =>
	to.value !== '' && Number( from.value ) > Number( to.value );

// While a floor is wrong, no filter is applied: the results would not match what the panel shows.
const getWrongFloors = ( form ) =>
	[ ...form.elements ].filter(
		( field ) => isFloorField( field ) && ! isFloor( field )
	);

// Leads the visitor to the first wrong floor. Returns whether there is one.
const stopAtWrongFloor = ( form ) => {
	const fields = getWrongFloors( form );

	if ( ! fields.length ) {
		return false;
	}

	markUnsent( form );
	fields.forEach( checkFloor );
	fields[ 0 ].focus();

	return true;
};

// Follows a link of the grid, then moves the focus: the link may be gone.
const followLink = ( focusOn ) =>
	withSyncEvent( function* ( event ) {
		if ( isRouterMissing || ! isPlainClick( event ) ) {
			return;
		}

		event.preventDefault();

		const isShown = yield actions.navigate( getElement().ref.href );

		// The visitor may have gone back to the form while the page was loading.
		if ( isShown && ! getGrid().isUnsent ) {
			getContext().focusOn = focusOn;
		}
	} );

const { actions, state } = store( 'mbre/property-grid', {
	actions: {
		/*
		 * Shows another address without a page load. Returns whether no newer call has replaced this one.
		 * Without the router a navigation with reload opens the address the usual way; one without it
		 * leaves the form to the visitor and the "Show" button.
		 */
		*navigate( href, { replace = false, reload = true } = {} ) {
			const context = getContext();
			const navigation = ++lastNavigation;
			markSent();
			// It was about the filters that the visitor is changing now.
			context.notice = '';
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
					isRouterMissing = true;
					context.isBusy = false;
					context.isLive = false;

					if ( reload ) {
						window.location[ replace ? 'replace' : 'assign' ](
							href
						);
					}
				}

				return false;
			}

			return navigation === lastNavigation;
		},
		// The router never settles when it falls back to a page load, so Back may restore a busy grid.
		restore() {
			getContext().isBusy = false;
		},
		// Back and Forward show other results: what was typed and not applied goes, as with a link.
		leave() {
			markSent();
		},
		submit: withSyncEvent( function* ( event ) {
			if ( isRouterMissing ) {
				return;
			}

			event.preventDefault();
			const { ref } = getElement();

			if ( ! stopAtWrongFloor( ref ) ) {
				yield actions.navigate( getUrl( ref ) );
			}
		} ),
		*change( event ) {
			const { target } = event;
			const { name, dataset } = target;
			const timestamp = event.timeStamp;
			const isStep =
				name === lastChange.name &&
				timestamp - lastChange.timestamp < STEP_DELAY;
			lastChange = { name, timestamp };

			// The visitor leaves the field: the error does not wait for the end of the pause in type().
			if ( isFloorField( target ) ) {
				yield mouseRelease;

				// Unless the click has sent the visitor to other results.
				if ( getGrid().isUnsent ) {
					checkFloor( target );
				}
			}

			// Typed fields, marked with their context key, have their own handler.
			if ( isRouterMissing || dataset.mbreContext ) {
				return;
			}

			const { ref } = getElement();

			if ( ! stopAtWrongFloor( ref ) ) {
				yield actions.navigate( getUrl( ref ), { replace: isStep } );
			}
		},
		*type() {
			const { ref } = getElement();
			const grid = getGrid();
			const keystroke = ++grid.lastKeystroke;
			markUnsent( ref.form );

			// A number field reads as empty while it holds something like "12e". The context must say the same:
			// a value that differs from the field would be written into it when its error appears.
			getContext()[ ref.dataset.mbreContext ] = ref.value;

			// An error goes away at once, but comes only after a pause: "0" may be the beginning of "05".
			if ( isFloorField( ref ) && isFloor( ref ) ) {
				checkFloor( ref );
			}

			yield new Promise( ( resolve ) => {
				setTimeout( resolve, TYPING_DELAY );
			} );
			yield mouseRelease;

			// Another filter may have sent the text already.
			if ( ! grid.isUnsent || keystroke !== grid.lastKeystroke ) {
				return;
			}

			if ( isFloorField( ref ) ) {
				checkFloor( ref );
			}

			// The focus stays: the visitor may be still typing.
			if ( ! isRouterMissing && ! getWrongFloors( ref.form ).length ) {
				// Replaces the history entry: the back button does not walk through parts of a word or a number.
				yield actions.navigate( getUrl( ref.form ), {
					replace: true,
					reload: false,
				} );
			}
		},
		/*
		 * Puts a reversed range in order when the visitor leaves both fields. Not earlier: the results come after
		 * a pause in typing, and "1" may be the beginning of "12". The search is the same in both orders.
		 */
		leaveFloors( { relatedTarget } ) {
			const { ref } = getElement();
			const fields = [ ...ref.querySelectorAll( 'input' ) ];

			if (
				! ref.contains( relatedTarget ) &&
				// Another window took the focus: the field is still active and gets it back.
				! ref.contains( ref.ownerDocument.activeElement ) &&
				fields.every( isFloor ) &&
				isReversed( fields )
			) {
				const context = getContext();
				const { floorMin, floorMax } = context;
				Object.assign( context, {
					floorMin: floorMax,
					floorMax: floorMin,
				} );
			}
		},
		// Opens or closes the filters on a phone. A wrong floor stops the search, so they do not close over it.
		toggleFilters() {
			const context = getContext();

			if (
				! context.isOpen ||
				! stopAtWrongFloor( getElement().ref.form )
			) {
				context.isOpen = ! context.isOpen;
			}
		},
		// Shows the whole card that the keyboard has come to: Chrome does not scroll to one that is partly in
		// sight. A press of the mouse gives the focus too, and a card that moves away would miss the click.
		showCard( { target } ) {
			if ( target.matches( ':focus-visible' ) ) {
				// Firefox stops at the row itself too, and that is not in a card.
				target
					.closest( 'li' )
					?.scrollIntoView( { block: 'nearest', inline: 'start' } );
			}
		},
		changePage: followLink( 'results' ),
		reset: followLink( 'panel' ),
	},
	callbacks: {
		/*
		 * Runs after every navigation, the back button included: the router keeps the old client context.
		 * It must not read a field that an action changes: the change would run it again with the old answer.
		 * It does read "errors" and "invalid" to write into them, so change their fields, never the whole objects.
		 */
		followServer() {
			const server = getServerContext();
			const context = getContext();
			const grid = getGrid();
			context.isBusy = false;

			// What was typed or stopped while the page was loading is newer than the answer.
			if ( grid.isUnsent ) {
				// The router has checked the button of the results.
				for ( const radio of grid.unsentRadios ) {
					radio.checked = true;
				}
			} else {
				// The router leaves a choice that was not applied in its list.
				for ( const list of getElement().ref.querySelectorAll(
					'select'
				) ) {
					list.value = server.lists[ list.name ] ?? list.value;
				}

				const fields = [
					...getElement().ref.querySelectorAll(
						'[data-mbre-context]'
					),
				];
				const floors = fields.filter( isFloorField );
				// The answer has them in order, but the visitor is still there, see leaveFloors().
				const areFloorsKept =
					floors.some( ( floor ) => floor.matches( ':focus' ) ) &&
					isReversed( floors ) &&
					Number( floors[ 0 ].value ) === Number( server.floorMax ) &&
					Number( floors[ 1 ].value ) === Number( server.floorMin );

				for ( const field of fields ) {
					const key = field.dataset.mbreContext;

					if ( ! areFloorsKept || ! isFloorField( field ) ) {
						context[ key ] = server[ key ];
					}

					if ( isFloorField( field ) ) {
						context.errors[ key ] = server.errors[ key ];
						context.invalid[ key ] = server.invalid[ key ];
					}

					// The text in the context may be the same as before, and then the binding changes nothing.
					if ( field.validity.badInput ) {
						field.value = server[ key ];
					}
				}
			}

			// Only opens: a panel that the visitor has opened stays so.
			if ( server.isOpen ) {
				context.isOpen = true;
			}

			if ( grid.isFollowing ) {
				announce( server.found );
			}

			grid.isFollowing = true;
			// The controls work by themselves now: hides the submit button and turns the messages of the browser off.
			context.isLive = true;
		},
		// Says once how the AI mode of the search form has understood the phrase that led to this address.
		showNotice() {
			let note = null;

			try {
				note = JSON.parse( window.sessionStorage.getItem( NOTICE ) );
				window.sessionStorage.removeItem( NOTICE );
			} catch {
				// No storage or not a note: nothing to say.
			}

			if (
				note?.url !== window.location.href ||
				! Object.hasOwn( state.notices, note.notice )
			) {
				return;
			}

			const context = getContext();
			const text = state.notices[ note.notice ];
			context.notice = text;
			announce( text );

			// The notice is the first thing in the panel.
			context.focusOn = 'panel';

			// A phone hides the filters behind a button, and they are what was understood.
			if ( note.notice === 'parsed' ) {
				context.isOpen = true;
			}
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

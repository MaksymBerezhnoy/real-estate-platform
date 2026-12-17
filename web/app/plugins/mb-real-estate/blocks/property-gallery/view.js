import {
	getContext,
	getElement,
	store,
	withSyncEvent,
} from '@wordpress/interactivity';

import { isPlainClick } from '../property-grid/navigation.mjs';
import { getNearby, step } from './photos.mjs';

// The tile to return the focus to. One for the page: only one viewer can be open.
let opener = null;

const show = ( index ) => {
	const context = getContext();
	context.current = index;
	context.nearby = getNearby( index, context.photos.length );
};

const move = ( offset ) => {
	const { current, photos } = getContext();
	show( step( current, offset, photos.length ) );
};

// Every gallery on the page has its own context, so it opens only its own viewer.
store( 'mbre/property-gallery', {
	state: {
		get counter() {
			const { current, photos } = getContext();
			return `${ current + 1 } / ${ photos.length }`;
		},
		get label() {
			const { current, photos } = getContext();
			return photos[ current ].label;
		},
		// The photo of one image of the viewer.
		get photo() {
			const { index, photos } = getContext();
			return photos[ index ];
		},
		get isCurrent() {
			const { current, index } = getContext();
			return index === current;
		},
	},
	actions: {
		open: withSyncEvent( ( event ) => {
			if ( ! isPlainClick( event ) ) {
				return;
			}

			event.preventDefault();
			opener = getElement().ref;
			show( Number( opener.dataset.mbreIndex ) );
			getContext().isOpen = true;
		} ),
		close() {
			getContext().isOpen = false;
		},
		showPrevious() {
			move( -1 );
		},
		showNext() {
			move( 1 );
		},
		handleKey( event ) {
			// Alt and an arrow is the Back button of the browser.
			if ( event.altKey || event.ctrlKey || event.metaKey ) {
				return;
			}

			if ( event.key === 'ArrowLeft' ) {
				move( -1 );
			} else if ( event.key === 'ArrowRight' ) {
				move( 1 );
			}
		},
		// Runs after the close button and after Escape, which the browser handles itself.
		handleClose() {
			const context = getContext();
			context.isOpen = false;
			// The next opening does not flash this photo.
			context.nearby = [];
			// The browser returns the focus too, but Safari does not focus a clicked link.
			opener?.focus( { preventScroll: true } );
			opener = null;
		},
	},
	callbacks: {
		// The context decides, the element follows: only showModal() makes the page behind inert.
		syncViewer() {
			const { ref } = getElement();
			const { isOpen } = getContext();

			if ( isOpen && ! ref.open ) {
				ref.showModal();
			} else if ( ! isOpen && ref.open ) {
				ref.close();
			}
		},
	},
} );

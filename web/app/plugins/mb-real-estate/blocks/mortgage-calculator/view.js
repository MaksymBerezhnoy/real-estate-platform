import { getContext, getElement, store } from '@wordpress/interactivity';

import { toAllowedNumber } from '../../editor/property-panel/number';
import { getLabels } from './calculation.mjs';

// A screen reader hears the payment once the visitor stops, not on every step of a slider.
const ANNOUNCEMENT_DELAY = 1000;

// One for the page: only the last change is worth announcing.
let announcementTimer;

const announce = ( text ) => {
	clearTimeout( announcementTimer );
	announcementTimer = setTimeout( () => {
		// Not a static import: it would delay the store until after the hydration.
		import( '@wordpress/a11y' ).then(
			( { speak } ) => speak( text ),
			() => {}
		);
	}, ANNOUNCEMENT_DELAY );
};

// Every calculator on the page has its own context, so it changes only its own texts.
const recalculate = () => {
	const context = getContext();
	const labels = getLabels( context );

	context.labels = labels;
	// A function, because "$1" in a replacement string has a special meaning.
	announce(
		context.announcement.replace( '%s', () => labels.monthlyPayment )
	);
};

store( 'mbre/mortgage-calculator', {
	actions: {
		moveSlider() {
			const { ref } = getElement();
			getContext()[ ref.dataset.mbreContext ] = ref.valueAsNumber;
			recalculate();
		},
		typePrice() {
			const { ref } = getElement();

			// An unfinished number, such as "12e", reads as empty. The last price stays in use,
			// but its payment is not announced as the result of what is being typed.
			if ( ref.validity.badInput ) {
				clearTimeout( announcementTimer );
				return;
			}

			const context = getContext();

			// The field keeps what is typed; the calculation gets a number that is always valid.
			context.priceText = ref.value;
			context.price = toAllowedNumber( ref.value, {
				type: 'integer',
				minimum: Number( ref.min ),
				maximum: Number( ref.max ),
			} );
			recalculate();
		},
		// Runs when the visitor leaves the field: shows the price that was used.
		correctPrice() {
			const { ref } = getElement();
			const context = getContext();

			context.priceText = String( context.price );

			// The text in the context may be the same as before, and then the binding changes nothing.
			if ( ref.validity.badInput ) {
				ref.value = context.priceText;
				recalculate();
			}
		},
	},
	callbacks: {
		enable() {
			getContext().isLive = true;
		},
	},
} );

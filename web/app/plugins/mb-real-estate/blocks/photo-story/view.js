import { startScene } from './scene';

const START_EVENTS = [ 'scroll', 'pointermove', 'touchstart', 'keydown' ];

const story = document.querySelector( '.photo_story__js[data-mbre-map]' );
let isStarted = false;

/**
 * Loads the scene. Any failure leaves the photo with the first text, as on a page without scripts.
 */
const start = async () => {
	START_EVENTS.forEach( ( name ) =>
		window.removeEventListener( name, start )
	);

	// The styles give the scene its room, but not in an old browser and not to a visitor who asked for less motion.
	const stage = story.querySelector( '.photo_story_stage__js' );
	if ( isStarted || window.getComputedStyle( stage ).position !== 'sticky' ) {
		return;
	}
	isStarted = true;

	try {
		await startScene( story );
	} catch {
		story.classList.add( 'is-static' );
	}
};

if ( story ) {
	// The first screen is only the photo. The scene waits for the visitor and does not slow the page down.
	if ( window.scrollY > 0 ) {
		start();
	} else {
		START_EVENTS.forEach( ( name ) =>
			window.addEventListener( name, start, { passive: true } )
		);
	}

	// A visitor may allow motion when the page is already open. A scene that runs follows this setting itself.
	window
		.matchMedia( '(prefers-reduced-motion: no-preference)' )
		.addEventListener( 'change', ( { matches } ) => {
			if ( matches ) {
				start();
			}
		} );
}

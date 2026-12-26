import { startScene } from './scene';

const START_EVENTS = [ 'scroll', 'pointermove', 'touchstart', 'keydown' ];

const story = document.querySelector( '.photo_story__js[data-mbre-map]' );
const isCalm = window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

/**
 * Loads the scene. Any failure leaves the photo with the first text, as on a page without scripts.
 */
const start = async () => {
	START_EVENTS.forEach( ( name ) =>
		window.removeEventListener( name, start )
	);

	try {
		await startScene( story );
		story.classList.add( 'is-running' );
	} catch {
		story.classList.add( 'is-static' );
	}
};

if ( story && ! isCalm ) {
	// The first screen is only the photo. The scene waits for the visitor and does not slow the page down.
	if ( window.scrollY > 0 ) {
		start();
	} else {
		START_EVENTS.forEach( ( name ) =>
			window.addEventListener( name, start, { passive: true } )
		);
	}
}

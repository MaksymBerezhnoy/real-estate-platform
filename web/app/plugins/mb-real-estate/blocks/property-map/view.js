import { getContext, getElement, store } from '@wordpress/interactivity';
import { control, map as createMap, tileLayer } from 'leaflet';
// Becomes view.css, the "viewStyle" of block.json: the images of the library keep their paths.
import 'leaflet/dist/leaflet.css';

// The tile server of OpenStreetMap. Its usage policy requires the credit that render.php passes.
const TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

store( 'mbre/property-map', {
	callbacks: {
		// Runs once, when the element with data-wp-init appears on the page.
		showMap() {
			const { center, zoom, maxZoom, texts } = getContext();
			// The library does not ask the system itself whether the visitor wants less motion.
			const hasMotion = ! window.matchMedia(
				'(prefers-reduced-motion: reduce)'
			).matches;
			const map = createMap( getElement().ref, {
				// A copy: the context wraps the array, Leaflet wants a plain one.
				center: [ ...center ],
				zoom,
				// Added below, with translated names of the buttons.
				zoomControl: false,
				zoomAnimation: hasMotion,
				fadeAnimation: hasMotion,
				markerZoomAnimation: hasMotion,
				inertia: hasMotion,
			} );

			if ( ! hasMotion ) {
				// The arrow keys move the map with panBy(), which slides unless it is told not to.
				const panBy = map.panBy;
				map.panBy = ( offset, options ) =>
					panBy.call( map, offset, { ...options, animate: false } );
			}

			control
				.zoom( {
					zoomInTitle: texts.zoomIn,
					zoomOutTitle: texts.zoomOut,
				} )
				.addTo( map );
			tileLayer( TILES, {
				attribution: texts.attribution,
				maxZoom,
			} ).addTo( map );

			// Runs when the element leaves the page.
			return () => map.remove();
		},
	},
} );

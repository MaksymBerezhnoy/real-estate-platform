import { getContext, getElement, store } from '@wordpress/interactivity';
import { map as createMap, tileLayer } from 'leaflet';
// Becomes view.css, the "viewStyle" of block.json: the images of the library keep their paths.
import 'leaflet/dist/leaflet.css';

// The tile server and the credit that its usage policy requires on every map.
const TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const ATTRIBUTION =
	'&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

store( 'mbre/property-map', {
	callbacks: {
		// Runs once, when the element with data-wp-init appears on the page.
		showMap() {
			const { center, zoom, maxZoom } = getContext();
			// A copy: the context wraps the array, Leaflet wants a plain one.
			const map = createMap( getElement().ref, {
				center: [ ...center ],
				zoom,
			} );

			tileLayer( TILES, { attribution: ATTRIBUTION, maxZoom } ).addTo(
				map
			);

			// Runs when the element leaves the page.
			return () => map.remove();
		},
	},
} );

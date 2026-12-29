import { getContext, getElement, store } from '@wordpress/interactivity';
import {
	control,
	divIcon,
	latLngBounds,
	map as createMap,
	marker as createMarker,
	tileLayer,
} from 'leaflet';
// Becomes view.css, the "viewStyle" of block.json: the images of the library keep their paths.
import 'leaflet/dist/leaflet.css';

import { fill, getPolygon, getPriceLabel } from './markers.mjs';

// The tile server of OpenStreetMap. Its usage policy requires the credit that render.php passes.
const TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

// Milliseconds the map has to rest before its properties are asked for.
const MOVE_DELAY = 300;

// What a marker needs. The answer has latitude and longitude from the same search as the area.
const FIELDS = [ 'id', 'link', 'title', 'price', 'latitude', 'longitude' ];

// Pixels a pointer may travel on a marker and still click its link, not drag the map.
const CLICK_DISTANCE = 5;

/*
 * What no directive draws from: the objects of the library, the running request and the timer.
 * In the state they would be wrapped in proxies, which the library does not expect.
 * The block is "multiple": false, so there is one map on a page.
 */
const view = {
	map: null,
	// A plain copy of what the request needs from the context.
	search: null,
	// By property ID: { marker, link }.
	markers: new Map(),
	request: null,
	// The area of the answer that the state holds, as it was sent.
	polygon: '',
	timer: 0,
};

const { state, actions } = store( 'mbre/property-map', {
	state: {
		/*
		 * The properties of the last answer, newest first, at most "perPage" of the context:
		 * { id, link, title, price, latitude, longitude }. The markers are drawn from this list.
		 */
		items: [],
		// How many properties the visible area has, the ones without a marker included.
		total: 0,
		// 'idle' before the first request, then 'loading', 'ready' or 'failed'.
		status: 'idle',
		// False until the first answer: "items" and "total" mean nothing yet.
		hasAnswer: false,
		// ID of the property under the pointer or in focus, 0 for none.
		selectedId: 0,
		get isLoading() {
			return state.status === 'loading';
		},
		get hasFailed() {
			return state.status === 'failed';
		},
		// The text under the map. While a request runs, it keeps describing the last answer.
		get notice() {
			const { texts, locale, perPage } = getContext();

			if ( state.hasFailed ) {
				return texts.failed;
			}

			if ( ! state.hasAnswer ) {
				return '';
			}

			const shown = state.items.length;
			const number = new Intl.NumberFormat( locale );

			if ( shown === 0 ) {
				return texts.none;
			}

			return state.total > perPage
				? fill(
						texts.capped,
						number.format( state.total ),
						number.format( shown )
					)
				: fill( texts.found, number.format( shown ) );
		},
	},
	actions: {
		/*
		 * Asks the search for the properties of the visible area. Not a generator: after the
		 * first await it reads nothing from the context, and the map calls it outside any element.
		 */
		async load( isRepeated ) {
			const { map, search } = view;

			if ( ! map ) {
				return;
			}

			// An older answer never replaces a newer one: its request is cancelled, and it checks below.
			view.request?.abort();
			view.request = null;

			const bounds = map.getBounds();
			const polygon = getPolygon(
				[
					[ bounds.getSouth(), bounds.getWest() ],
					[ bounds.getNorth(), bounds.getEast() ],
				],
				search.bounds
			);

			// Without the argument the search would answer for the whole city.
			if ( polygon === '' ) {
				Object.assign( state, {
					items: [],
					total: 0,
					hasAnswer: true,
					status: 'ready',
				} );
				view.polygon = polygon;
				return;
			}

			// The map came back to the area of the answer it has, or did not move at the edge of the box.
			if (
				isRepeated !== true &&
				state.hasAnswer &&
				polygon === view.polygon
			) {
				state.status = 'ready';
				return;
			}

			const request = new AbortController();
			view.request = request;

			const url = new URL( search.restUrl );
			url.searchParams.set( 'polygon', polygon );
			url.searchParams.set( 'per_page', search.perPage );
			url.searchParams.set( 'lang', search.language );
			url.searchParams.set( '_fields', FIELDS.join( ',' ) );

			state.status = 'loading';

			try {
				const response = await window.fetch( url, {
					signal: request.signal,
					headers: { Accept: 'application/json' },
				} );

				if ( ! response.ok ) {
					throw new Error( `HTTP ${ response.status }` );
				}

				const items = await response.json();

				if ( view.request !== request ) {
					return;
				}

				state.items = items;
				state.total =
					Number( response.headers.get( 'X-WP-Total' ) ) ||
					items.length;
				state.hasAnswer = true;
				state.status = 'ready';
				view.polygon = polygon;
			} catch {
				// A cancelled request is not a failure: a newer one is on its way, or the map is gone.
				if ( view.request === request ) {
					state.status = 'failed';
				}
			}
		},
		// The button of a failed request. It hides at once, so the focus goes to the map first.
		retry() {
			view.map?.getContainer().focus( { preventScroll: true } );
			actions.load( true );
		},
	},
	callbacks: {
		// Runs once, when the element with data-wp-init appears on the page.
		showMap() {
			const context = getContext();
			const { center, zoom, maxZoom, texts } = context;
			// Copies: the context wraps its arrays, Leaflet wants plain ones.
			const bounds = context.bounds.map( ( corner ) => [ ...corner ] );
			const box = latLngBounds( bounds );
			// The library does not ask the system itself whether the visitor wants less motion.
			const hasMotion = ! window.matchMedia(
				'(prefers-reduced-motion: reduce)'
			).matches;
			const map = createMap( getElement().ref, {
				center: [ ...center ],
				zoom,
				maxZoom,
				// The search answers only inside the box, so the map does not leave it.
				maxBounds: box,
				maxBoundsViscosity: 1,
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

			// The link of the library comes with an English title. An element escapes the translated one.
			const library = document.createElement( 'a' );
			library.href = 'https://leafletjs.com';
			library.title = texts.library;
			library.textContent = 'Leaflet';
			map.attributionControl.setPrefix( library.outerHTML );

			// The lowest zoom at which the whole element is inside the box. It depends on the size of the element.
			const limitZoom = () => {
				// The library never returns less than the current limit.
				map.setMinZoom( 0 );
				map.setMinZoom( map.getBoundsZoom( box, true ) );
			};

			// Every move, zoom and resize ends with "moveend": one request after the map has rested.
			const loadLater = () => {
				window.clearTimeout( view.timer );
				view.timer = window.setTimeout( actions.load, MOVE_DELAY );
			};

			Object.assign( view, {
				map,
				search: {
					bounds,
					restUrl: context.restUrl,
					language: context.language,
					perPage: context.perPage,
				},
			} );
			// A wide map starts closer, at once: a zoom after the first request would repeat it.
			map.setView(
				map.getCenter(),
				Math.max( zoom, map.getBoundsZoom( box, true ) ),
				{ animate: false }
			);
			limitZoom();
			map.on( 'resize', limitZoom );
			map.on( 'moveend', loadLater );
			actions.load();

			// Runs when the element leaves the page.
			return () => {
				window.clearTimeout( view.timer );
				view.request?.abort();
				view.markers.clear();
				Object.assign( view, {
					map: null,
					search: null,
					request: null,
					polygon: '',
				} );
				map.remove();
			};
		},
		/*
		 * Runs again whenever the state it reads changes: makes the markers on the map match
		 * state.items and marks the one of state.selectedId.
		 */
		drawMarkers() {
			// Read before anything else, so that the callback depends on it; state.selectedId is read below.
			const { items } = state;
			const { texts, locale } = getContext();
			const { map, markers } = view;

			if ( ! map ) {
				return;
			}

			const found = new Map( items.map( ( item ) => [ item.id, item ] ) );

			// A marker that stays on the map keeps its element, and the focus with it.
			markers.forEach( ( { marker, link }, id ) => {
				if ( found.has( id ) ) {
					return;
				}

				// The focus would be lost with the link: the map takes it.
				if ( link === link.ownerDocument.activeElement ) {
					map.getContainer().focus( { preventScroll: true } );
				}

				// A removed link tells nobody that the pointer or the focus left it.
				if ( id === state.selectedId ) {
					state.selectedId = 0;
				}

				marker.remove();
				markers.delete( id );
			} );

			found.forEach( ( item, id ) => {
				if ( ! markers.has( id ) ) {
					markers.set( id, addMarker( map, item, texts, locale ) );
				}
			} );

			markers.forEach( ( { marker, link }, id ) => {
				const isSelected = id === state.selectedId;

				link.classList.toggle(
					'mbre-property-map__marker--selected',
					isSelected
				);
				// Above its neighbours.
				marker.setZIndexOffset( isSelected ? 1000 : 0 );
			} );
		},
	},
} );

// Puts the price of a property on the map as a link to its page. Returns the marker and the link.
function addMarker( map, item, texts, locale ) {
	const { id } = item;
	const link = document.createElement( 'a' );
	const price = getPriceLabel( item.price, texts, locale );

	link.className = 'mbre-property-map__marker';
	link.href = item.link;
	// A property without a price still has something to click.
	link.textContent = price || '•';
	// The name of the link starts with what is visible.
	link.setAttribute(
		'aria-label',
		price ? `${ price }, ${ item.title }` : item.title
	);

	const select = () => {
		state.selectedId = id;
	};
	const unselect = () => {
		if ( state.selectedId === id ) {
			state.selectedId = 0;
		}
	};
	link.addEventListener( 'mouseenter', select );
	link.addEventListener( 'focus', select );
	link.addEventListener( 'mouseleave', unselect );
	link.addEventListener( 'blur', unselect );

	// The map can be dragged by a marker, and the release would then open the property.
	let press = null;
	link.addEventListener( 'pointerdown', ( event ) => {
		press = [ event.clientX, event.clientY ];
	} );
	link.addEventListener( 'click', ( event ) => {
		// A click from the keyboard has no position and no count of presses.
		if (
			event.detail > 0 &&
			press &&
			Math.hypot(
				event.clientX - press[ 0 ],
				event.clientY - press[ 1 ]
			) > CLICK_DISTANCE
		) {
			event.preventDefault();
		}

		press = null;
	} );

	const marker = createMarker( [ item.latitude, item.longitude ], {
		// An empty box at the point; the link centres itself on it.
		icon: divIcon( {
			html: link,
			className: 'mbre-property-map__pin',
			iconSize: null,
		} ),
		// The link is the keyboard stop, not the box around it.
		keyboard: false,
	} ).addTo( map );

	return { marker, link };
}

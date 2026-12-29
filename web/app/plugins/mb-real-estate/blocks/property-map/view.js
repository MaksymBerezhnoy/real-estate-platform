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
import {
	getTail,
	placeLabels,
	placeSelected,
	spreadPoints,
} from './placement.mjs';

// The tile server of OpenStreetMap. Its usage policy requires the credit that render.php passes.
const TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

// Milliseconds the map has to rest before its properties are asked for.
const MOVE_DELAY = 300;

// What a marker needs. The answer has latitude and longitude from the same search as the area.
const FIELDS = [ 'id', 'link', 'title', 'price', 'latitude', 'longitude' ];

// Pixels a pointer may travel on a marker and still click its link, not drag the map.
const CLICK_DISTANCE = 5;

// Pixels between a price label and the edge of the map, and between two labels or a label and a control.
const LABEL_PADDING = 8;
const LABEL_GAP = 4;

// Pixels across a marker that is drawn as a point, as in style.scss.
const POINT_SIZE = 14;

// Pixels between two points that count as lying on each other.
const POINT_NEAR = 5;

/*
 * What no directive draws from: the objects of the library, the running request and the timer.
 * In the state they would be wrapped in proxies, which the library does not expect.
 * The block is "multiple": false, so there is one map on a page.
 */
const view = {
	map: null,
	// A plain copy of what the request needs from the context.
	search: null,
	// By property ID: { marker, link, size, isFull }.
	markers: new Map(),
	// The elements that lie over the map: no price label goes under them.
	controls: [],
	// The "Try again" button, while it is on the page.
	retry: null,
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
				// The markers of the last answer stay on the map, and the text says so.
				return state.items.length > 0 ? texts.failedKept : texts.failed;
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

			// "Try again" hides as soon as the status changes: the focus goes to the map first.
			if (
				view.retry &&
				view.retry === view.retry.ownerDocument.activeElement
			) {
				map.getContainer().focus( { preventScroll: true } );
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
		// The button of a failed request: asks again even for the same area.
		retry() {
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

			const zoomButtons = control
				.zoom( {
					zoomInTitle: texts.zoomIn,
					zoomOutTitle: texts.zoomOut,
				} )
				.addTo( map );
			// The Tab key reaches the controls before the markers: their pane goes after the controls.
			map.getContainer().append( map.getPane( 'mapPane' ) );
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
				controls: [
					zoomButtons.getContainer(),
					map.attributionControl.getContainer(),
				],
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
			// The labels have other neighbours after a zoom, and other edges after a move.
			map.on( 'moveend', placeMarkers );
			map.on( 'moveend', loadLater );
			actions.load();
			// A label is as wide as its text in the font of the site, which may come later.
			document.fonts.ready.then( () => {
				view.markers.forEach( ( record ) => {
					record.size = null;
					record.isFull = true;
					record.link.classList.remove(
						'mbre-property-map__marker--dot'
					);
				} );
				placeMarkers();
			} );

			// Runs when the element leaves the page.
			return () => {
				window.clearTimeout( view.timer );
				view.request?.abort();
				view.markers.clear();
				Object.assign( view, {
					map: null,
					controls: [],
					search: null,
					request: null,
					polygon: '',
				} );
				map.remove();
			};
		},
		/*
		 * Runs again whenever the state it reads changes: makes the markers on the map match
		 * state.items, then placeMarkers() marks the one of state.selectedId.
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

			placeMarkers();
		},
		// Remembers the "Try again" button for actions.load.
		keepRetry() {
			view.retry = getElement().ref;

			return () => {
				view.retry = null;
			};
		},
	},
} );

/*
 * Draws each marker as a price label, over its point or beside it, or, where no place is free, as
 * a point only. The selected marker always has its label, above the others. Runs after every answer,
 * selection, zoom and move.
 */
function placeMarkers() {
	const { map, markers } = view;

	if ( ! map ) {
		return;
	}

	/*
	 * Everything that asks the browser for sizes comes first, and the writes after it: one layout
	 * for all the markers. A label is measured once, when it is new; a zoom measures only the controls.
	 */
	markers.forEach( ( record ) => {
		record.size ??= [ record.link.offsetWidth, record.link.offsetHeight ];
	} );
	const container = map.getContainer();
	const origin = container.getBoundingClientRect();
	const left = origin.left + container.clientLeft;
	const top = origin.top + container.clientTop;
	const size = map.getSize();
	const frame = {
		width: size.x,
		height: size.y,
		padding: LABEL_PADDING,
		gap: LABEL_GAP,
		point: POINT_SIZE,
		blocked: view.controls.map( ( element ) => {
			const box = element.getBoundingClientRect();

			return {
				left: box.left - left,
				top: box.top - top,
				right: box.right - left,
				bottom: box.bottom - top,
			};
		} ),
	};

	// In the order of the answer: the newest property gets its place first.
	const labels = spreadPoints(
		state.items
			.filter( ( { id } ) => markers.has( id ) )
			.map( ( { id } ) => {
				const { marker, size: labelSize } = markers.get( id );
				const point = map.latLngToContainerPoint( marker.getLatLng() );

				return {
					id,
					x: point.x,
					y: point.y,
					width: labelSize[ 0 ],
					height: labelSize[ 1 ],
				};
			} ),
		POINT_SIZE,
		POINT_NEAR
	);
	const full = placeLabels( labels, frame );

	for ( const label of labels ) {
		const record = markers.get( label.id );
		const { marker, link } = record;
		const isSelected = label.id === state.selectedId;
		// The selected label keeps its place or takes one whatever it covers.
		const shift = isSelected
			? ( full.get( label.id ) ?? placeSelected( label, frame ) )
			: full.get( label.id );

		record.isFull = !! shift;
		link.classList.toggle( 'mbre-property-map__marker--dot', ! shift );
		// A label beside its point has a tail that ends at the point.
		const tail = shift ? getTail( label, shift ) : null;
		link.classList.toggle( 'mbre-property-map__marker--beside', !! tail );
		link.style.setProperty( '--mbre-tail-x', `${ tail?.[ 0 ] ?? 0 }px` );
		link.style.setProperty( '--mbre-tail-y', `${ tail?.[ 1 ] ?? 0 }px` );
		link.style.setProperty(
			'--mbre-tail-turn',
			`${ tail ? Math.atan2( tail[ 1 ], tail[ 0 ] ) : 0 }rad`
		);
		link.classList.toggle(
			'mbre-property-map__marker--selected',
			isSelected
		);
		// Where the point is drawn, from its place on the map, and where the label is, from the point.
		link.style.setProperty( '--mbre-point-x', `${ label.moved[ 0 ] }px` );
		link.style.setProperty( '--mbre-point-y', `${ label.moved[ 1 ] }px` );
		link.style.setProperty( '--mbre-label-x', `${ shift?.[ 0 ] ?? 0 }px` );
		link.style.setProperty( '--mbre-label-y', `${ shift?.[ 1 ] ?? 0 }px` );
		// Labels above points, the selected one above the labels.
		marker.setZIndexOffset(
			( isSelected ? 2000 : 0 ) + ( shift ? 1000 : 0 )
		);
	}
}

// Puts the price of a property on the map as a link to its page. Returns the record of view.markers.
function addMarker( map, item, texts, locale ) {
	const { id } = item;
	// A new marker is a label until placeMarkers() has measured it.
	const record = { marker: null, link: null, size: null, isFull: true };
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
	// The pointer or the focus left: the selection goes to the marker that still has the other one.
	const unselect = () => {
		if ( state.selectedId !== id ) {
			return;
		}

		const kept = [ ...view.markers ].find(
			( [ , other ] ) =>
				other.link === link.ownerDocument.activeElement ||
				other.link.matches( ':hover' )
		);
		state.selectedId = kept ? kept[ 0 ] : 0;
	};
	link.addEventListener( 'mouseenter', select );
	link.addEventListener( 'focus', select );
	link.addEventListener( 'mouseleave', unselect );
	link.addEventListener( 'blur', unselect );

	// The map can be dragged by a marker, and the release would then open the property.
	let press = null;
	link.addEventListener( 'pointerdown', ( event ) => {
		// A finger meets a point with no pointer over it first: that tap only opens the label.
		press = [
			event.clientX,
			event.clientY,
			event.pointerType === 'touch' && ! record.isFull,
		];
	} );
	// A drag by a finger ends without a click, and the next click is not a part of it.
	link.addEventListener( 'pointercancel', () => {
		press = null;
	} );
	// The map would zoom in on two quick clicks or taps, which open a property.
	link.addEventListener( 'dblclick', ( event ) => event.stopPropagation() );
	link.addEventListener( 'click', ( event ) => {
		// The map also counts taps by their clicks.
		event.stopPropagation();

		// A click from the keyboard or a script has no press before it, and follows the link.
		if (
			event.detail > 0 &&
			press &&
			( press[ 2 ] ||
				Math.hypot(
					event.clientX - press[ 0 ],
					event.clientY - press[ 1 ]
				) > CLICK_DISTANCE )
		) {
			event.preventDefault();

			// Not every browser tells a link that a finger is over it.
			if ( press[ 2 ] ) {
				select();
			}
		}

		press = null;
	} );

	record.link = link;
	record.marker = createMarker( [ item.latitude, item.longitude ], {
		// An empty box at the point; the link centres itself on it.
		icon: divIcon( {
			html: link,
			className: 'mbre-property-map__pin',
			iconSize: null,
		} ),
		// The link is the keyboard stop, not the box around it.
		keyboard: false,
	} ).addTo( map );

	return record;
}

import { getContext, getElement, store } from '@wordpress/interactivity';
import {
	circleMarker,
	control,
	divIcon,
	latLngBounds,
	layerGroup,
	map as createMap,
	marker as createMarker,
	polygon as createPolygon,
	tileLayer,
} from 'leaflet';
// Becomes view.css, the "viewStyle" of block.json: the images of the library keep their paths.
import 'leaflet/dist/leaflet.css';

import { getArea, getVertices } from './area.mjs';
import { fill, getPolygon, getPriceLabel } from './markers.mjs';

// The tile server of OpenStreetMap. Its usage policy requires the credit that render.php passes.
const TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';

// Milliseconds the map has to rest before its properties are asked for.
const MOVE_DELAY = 300;

// What a marker needs. The answer has latitude and longitude from the same search as the area.
const FIELDS = [ 'id', 'link', 'title', 'price', 'latitude', 'longitude' ];

// What moves or zooms the map under a pointer that marks corners: a drag, a double click, Shift and a drag.
const DRAWING_HANDLERS = [ 'dragging', 'doubleClickZoom', 'boxZoom' ];

// Pixels around the first corner of a drawing in which a new point closes the outline.
const CLOSE_DISTANCE = 8;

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
	// The area of the running request.
	requested: '',
	timer: 0,
	// The "Draw area" button: it takes the focus of a button that hides.
	drawButton: null,
	// The points of the area being drawn, [ latitude, longitude ] each, and what shows them.
	draft: [],
	draftShape: null,
	draftCorners: null,
	// The shape of state.area on the map.
	areaShape: null,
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
		/*
		 * The area the visitor drew, as the search takes it: "lat,lng,lat,lng,...", a closed ring.
		 * Empty while the visible part of the map is searched.
		 */
		area: '',
		// True between "Draw area" and "Done" or Escape: clicks on the map mark corners.
		isDrawing: false,
		// How many corners are marked.
		points: 0,
		// Why the last drawing was not applied: '', 'tooFew' or 'crossing', keys of the texts.
		refusal: '',
		// Whether "items" and "total" are the answer for a drawn area, not for the visible one.
		isAreaAnswer: false,
		get canClear() {
			return state.area !== '' && ! state.isDrawing;
		},
		// The "Try again" button would stand beside the hint of a drawing.
		get canRetry() {
			return state.hasFailed && ! state.isDrawing;
		},
		get isLoading() {
			return state.status === 'loading';
		},
		get hasFailed() {
			return state.status === 'failed';
		},
		// The text under the map. While a request runs, it keeps describing the last answer.
		get notice() {
			const { texts, locale, perPage } = getContext();
			const number = new Intl.NumberFormat( locale );

			if ( state.isDrawing ) {
				return state.points
					? fill( texts.drawPoints, number.format( state.points ) )
					: texts.drawHint;
			}

			const refusal = state.refusal ? texts[ state.refusal ] : '';
			const join = ( text ) =>
				refusal && text ? `${ refusal } ${ text }` : refusal || text;

			if ( state.hasFailed ) {
				return join( texts.failed );
			}

			if ( ! state.hasAnswer ) {
				return refusal;
			}

			const shown = state.items.length;
			/*
			 * The same three texts about the drawn area. The answer decides, not state.area,
			 * which changes before its answer comes.
			 */
			const counts = state.isAreaAnswer ? texts.area : texts;
			let count = counts.none;

			if ( state.total > perPage ) {
				count = fill(
					counts.capped,
					number.format( state.total ),
					number.format( shown )
				);
			} else if ( shown > 0 ) {
				count = fill( counts.found, number.format( shown ) );
			}

			// After a refusal the answer on the map is still the one of the search before the drawing.
			return join( count );
		},
	},
	actions: {
		/*
		 * Asks the search for the properties of the drawn area, or of the visible one when there
		 * is none. Not a generator: after the first await it reads nothing from the context, and
		 * the map calls it outside any element.
		 */
		async load( isRepeated ) {
			const { map, search } = view;

			if ( ! map ) {
				return;
			}

			const bounds = map.getBounds();
			const isArea = state.area !== '';
			const polygon =
				state.area ||
				getPolygon(
					[
						[ bounds.getSouth(), bounds.getWest() ],
						[ bounds.getNorth(), bounds.getEast() ],
					],
					search.bounds
				);

			// The request on its way is for this very area: a move of the map around a drawn area.
			if (
				isRepeated !== true &&
				view.request &&
				polygon === view.requested
			) {
				return;
			}

			// An older answer never replaces a newer one: its request is cancelled, and it checks below.
			view.request?.abort();
			view.request = null;

			// Without the argument the search would answer for the whole city.
			if ( polygon === '' ) {
				Object.assign( state, {
					items: [],
					total: 0,
					hasAnswer: true,
					isAreaAnswer: false,
					status: 'ready',
				} );
				view.polygon = polygon;
				return;
			}

			/*
			 * The map came back to the area of the answer it has, or did not move at the edge of
			 * the box, or moved around a drawn area: the area is the same, so is the answer.
			 */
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
			view.requested = polygon;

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
				state.isAreaAnswer = isArea;
				// A refused drawing is said once, not again with the answers that follow.
				state.refusal = '';
				state.status = 'ready';
				view.polygon = polygon;
				view.request = null;
			} catch {
				// A cancelled request is not a failure: a newer one is on its way, or the map is gone.
				if ( view.request === request ) {
					state.status = 'failed';
					view.request = null;
				}
			}
		},
		// The button of a failed request. It hides at once, so the focus goes to the map first.
		retry() {
			view.map?.getContainer().focus( { preventScroll: true } );
			actions.load( true );
		},
		// The "Draw area" button: starts a drawing, or drops the one in progress.
		draw() {
			if ( state.isDrawing ) {
				stopDrawing();
				return;
			}

			const { map } = view;

			if ( ! map ) {
				return;
			}

			view.draft = [];
			view.draftShape = createPolygon( [], {
				className:
					'mbre-property-map__area mbre-property-map__area--draft',
				interactive: false,
			} ).addTo( map );
			view.draftCorners = layerGroup().addTo( map );
			// A finger or the pointer marks corners now, it does not move the map.
			DRAWING_HANDLERS.forEach( ( name ) => map[ name ].disable() );
			map.on( 'click', addClickedPoint );
			Object.assign( state, { isDrawing: true, points: 0, refusal: '' } );
			// Escape is heard inside the block, and some browsers do not focus a clicked button.
			view.drawButton?.focus( { preventScroll: true } );
		},
		// The "Done" button: the drawing becomes the area of the search, when the search can take it.
		finish() {
			const area = getArea( view.draft, view.search.bounds );

			stopDrawing();

			if ( area.error ) {
				// The previous search stays as it is.
				state.refusal = area.error;
				return;
			}

			state.area = area.polygon;
			actions.load();
		},
		// The "Clear area" button: back to the search of the visible area.
		clear() {
			view.drawButton?.focus( { preventScroll: true } );
			Object.assign( state, { area: '', refusal: '' } );
			actions.load();
		},
		// A key pressed anywhere in the block, while an area is drawn.
		pressKey( event ) {
			const { map } = view;

			if ( ! state.isDrawing || ! map ) {
				return;
			}

			if ( event.key === 'Escape' ) {
				stopDrawing();
			}

			// The keyboard path: the arrow keys move the map, Enter marks its centre.
			if (
				event.key === 'Enter' &&
				event.target === map.getContainer()
			) {
				addPoint( map.getCenter() );
			}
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
				// A refused drawing is said once, not again with every count that follows.
				state.refusal = '';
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
					requested: '',
					draft: [],
					draftShape: null,
					draftCorners: null,
					areaShape: null,
				} );
				// A map that appears again starts without a drawing and without an area.
				Object.assign( state, {
					area: '',
					isDrawing: false,
					points: 0,
					refusal: '',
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

			// Read here, so that the callback runs again when a drawing starts and ends.
			const { isDrawing } = state;

			markers.forEach( ( { marker, link }, id ) => {
				const isSelected = id === state.selectedId;

				// While an area is drawn a price is not a link to follow, for the keyboard too.
				link.tabIndex = isDrawing ? -1 : 0;

				link.classList.toggle(
					'mbre-property-map__marker--selected',
					isSelected
				);
				// Above its neighbours.
				marker.setZIndexOffset( isSelected ? 1000 : 0 );
			} );
		},
		// Runs again whenever state.area changes: the shape on the map is the area of the search.
		drawArea() {
			const { area } = state;
			const { map } = view;

			view.areaShape?.remove();
			view.areaShape =
				map && area
					? createPolygon( getVertices( area ), {
							className: 'mbre-property-map__area',
							interactive: false,
						} ).addTo( map )
					: null;
		},
		// Runs once for the "Draw area" button.
		keepDrawButton() {
			view.drawButton = getElement().ref;

			return () => {
				view.drawButton = null;
			};
		},
	},
} );

// Marks a corner of the area being drawn, a LatLng of the library.
function addPoint( latlng ) {
	const { map, draft } = view;
	const point = [ latlng.lat, latlng.lng ];
	const isNear = ( corner ) =>
		map
			.latLngToContainerPoint( corner )
			.distanceTo( map.latLngToContainerPoint( latlng ) ) <=
		CLOSE_DISTANCE;
	const last = draft[ draft.length - 1 ];

	// The second click of a double click.
	if ( last && last[ 0 ] === point[ 0 ] && last[ 1 ] === point[ 1 ] ) {
		return;
	}

	/*
	 * A point on the first corner closes the outline, as "Done" does. Added as a corner, it
	 * would lie a few pixels off, and the outline would often cross itself there.
	 */
	if ( draft.length && isNear( draft[ 0 ] ) ) {
		if ( draft.length > 2 ) {
			actions.finish();
		}

		return;
	}

	draft.push( point );
	view.draftShape.setLatLngs( draft );
	view.draftCorners.addLayer(
		circleMarker( point, {
			className: 'mbre-property-map__corner',
			interactive: false,
			radius: 5,
		} )
	);
	state.points = draft.length;
}

function addClickedPoint( { latlng } ) {
	addPoint( latlng );
}

// Leaves the drawing mode without changing the area of the search.
function stopDrawing() {
	const { map, drawButton } = view;

	/*
	 * The "Done" button hides, and some browsers do not give the focus to a button that is
	 * clicked: the button beside it takes the focus, unless the visitor is on the map.
	 */
	if (
		! map
			?.getContainer()
			.contains( drawButton?.ownerDocument.activeElement )
	) {
		drawButton?.focus( { preventScroll: true } );
	}

	view.draftShape?.remove();
	view.draftCorners?.remove();
	Object.assign( view, { draft: [], draftShape: null, draftCorners: null } );
	map?.off( 'click', addClickedPoint );
	DRAWING_HANDLERS.forEach( ( name ) => map?.[ name ].enable() );
	Object.assign( state, { isDrawing: false, points: 0 } );
}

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

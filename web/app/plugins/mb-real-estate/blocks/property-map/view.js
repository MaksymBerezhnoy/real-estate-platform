import {
	getContext,
	getElement,
	store,
	withSyncEvent,
} from '@wordpress/interactivity';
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
import { getCardNodes } from './cards.mjs';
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

// What a marker needs, and the card of the list. One answer draws both, so they always match.
const FIELDS = [
	'id',
	'link',
	'title',
	'price',
	'latitude',
	'longitude',
	'card_html',
];

// What moves or zooms the map under a pointer that marks corners: a drag, a double click, Shift and a drag.
const DRAWING_HANDLERS = [ 'dragging', 'doubleClickZoom', 'boxZoom' ];

// Cards of a list under the map before "Show all", and milliseconds the pointer rests on a marker
// before the list beside the map scrolls to its card.
const LIST_LIMIT = 10;
const HOVER_DELAY = 300;

// Pixels around the first corner of a drawing in which a new point closes the outline.
const CLOSE_DISTANCE = 8;

// Pixels a pointer may travel on a marker and still click its link, not drag the map.
// The same for a press that marks a corner.
const CLICK_DISTANCE = 5;

// The pane of the library for the area being drawn. The script adds it, above the pane of the markers.
const DRAFT_PANE = 'mbreDraft';

// Milliseconds after a click closed an outline in which the map takes no other click: the second one of a double click.
const QUIET_TIME = 500;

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
	// The list beside the map, and its items by property ID.
	list: null,
	cards: new Map(),
	// The area whose answer the list shows: the answer of another one starts at its top.
	listPolygon: null,
	// Index of the card that takes the focus of "Show all" when the button hides, or null.
	focusIndex: null,
	// The "Show all" button under the list.
	more: null,
	hoverTimer: 0,
	// The elements that lie over the map: no price label goes under them.
	controls: [],
	// The "Try again" button, while it is on the page.
	retry: null,
	request: null,
	// The area of the answer that the state holds, as it was sent.
	polygon: '',
	// The area that actions.load() dealt with last, whether or not it sent a request for it.
	requested: '',
	timer: 0,
	// The "Draw area" button: it takes the focus of a button that hides.
	drawButton: null,
	// The "Clear area" button, and whether it takes the focus when it shows.
	clearButton: null,
	isClearNext: false,
	// Whether the move of the map in progress started after the refusal on the screen.
	isLateMove: false,
	// The buttons over the map. One that shows or hides changes where a price label fits.
	tools: new Set(),
	toolsObserver: null,
	// The points of the area being drawn, [ latitude, longitude ] each, and what shows them.
	draft: [],
	draftShape: null,
	draftCorners: null,
	// The shape of state.area on the map.
	areaShape: null,
	// Where the pointer or a finger went down on the map, [ x, y ] of the screen.
	press: null,
	// The time of the page until which the map takes no click.
	quietUntil: 0,
};

const { state, actions } = store( 'mbre/property-map', {
	state: {
		/*
		 * The properties of the last answer, newest first, at most "perPage" of the context:
		 * { id, link, title, price, latitude, longitude, card_html }. The markers and the cards
		 * of the list are drawn from this list.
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
		// How many cards a list under the map shows. Beside the map the stylesheet shows them all.
		limit: LIST_LIMIT,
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
		// Whether the drawing in progress started on a device with a finger as its pointer.
		isTouch: false,
		/*
		 * The text over the map, which is also the first part of what is announced: about the
		 * drawing in progress, or why the last one was not applied.
		 */
		get hint() {
			const { texts, locale } = getContext();

			if ( ! state.isDrawing ) {
				return state.refusal ? texts[ state.refusal ] : '';
			}

			if ( state.points ) {
				return fill(
					texts.drawPoints,
					new Intl.NumberFormat( locale ).format( state.points )
				);
			}

			// A finger has no arrow keys, and the long text would cover a fifth of a small map.
			return state.isTouch ? texts.drawTouch : texts.drawHint;
		},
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
		// Before the first answer the list has nothing to show but that it is on its way.
		get isWaiting() {
			return ! state.hasAnswer && ! state.hasFailed;
		},
		get hasCards() {
			return state.items.length > 0;
		},
		get hasMore() {
			return state.items.length > state.limit;
		},
		// The name of the button under a list that shows only its first cards.
		get moreLabel() {
			const { texts, locale } = getContext();

			return fill(
				texts.showAll,
				new Intl.NumberFormat( locale ).format( state.items.length )
			);
		},
		get hasFailed() {
			return state.status === 'failed';
		},
		/*
		 * The text under the map, about the search. While a request runs, it keeps describing the
		 * last answer. What state.hint says is not repeated here.
		 */
		get notice() {
			const { texts, locale, perPage } = getContext();
			const number = new Intl.NumberFormat( locale );

			if ( state.isDrawing ) {
				return '';
			}

			if ( state.hasFailed ) {
				// The markers of the last answer stay on the map, and the text says so.
				return state.items.length > 0 ? texts.failedKept : texts.failed;
			}

			if ( ! state.hasAnswer ) {
				return '';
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

			return count;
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

			// The markers do not matter while an area is drawn: the search waits for its end.
			if ( state.isDrawing ) {
				return;
			}

			// "Try again" hides as soon as the status changes: the focus goes to the map first.
			if (
				view.retry &&
				view.retry === view.retry.ownerDocument.activeElement
			) {
				map.getContainer().focus( { preventScroll: true } );
			}

			const isArea = state.area !== '';
			const polygon = getSearchArea();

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
			// Also when nothing is sent below: the map is back at the answer it has.
			view.requested = polygon;

			// Without the argument the search would answer for the whole city.
			if ( polygon === '' ) {
				keepFocus( [] );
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

				// The list of another area starts short again. Before the items: the list is drawn as they change.
				if ( polygon !== view.polygon ) {
					state.limit = LIST_LIMIT;
				}

				view.polygon = polygon;
				keepFocus( items );
				state.items = items;
				state.total =
					Number( response.headers.get( 'X-WP-Total' ) ) ||
					items.length;
				state.hasAnswer = true;
				state.isAreaAnswer = isArea;
				state.status = 'ready';
				view.request = null;
			} catch {
				// A cancelled request is not a failure: a newer one is on its way, or the map is gone.
				if ( view.request === request ) {
					state.status = 'failed';
					view.request = null;
				}
			}
		},
		// The button of a failed request: asks again even for the same area.
		retry() {
			state.refusal = '';
			actions.load( true );
		},
		// The "Show all" button under the list: the first of the new cards takes its focus.
		showAll() {
			view.focusIndex = state.limit;
			state.limit = state.items.length;
		},
		// The "Draw area" button: starts a drawing, or drops the one in progress.
		draw( event ) {
			if ( state.isDrawing ) {
				stopDrawing();
				loadStale();
				return;
			}

			const { map } = view;

			if ( ! map ) {
				return;
			}

			// A map that still slides after a drag would move under the first corner.
			map.stop();
			// Stopping counts as a move. Whether the map did move is asked when the drawing ends.
			window.clearTimeout( view.timer );
			view.draft = [];
			view.draftShape = createPolygon( [], {
				className:
					'mbre-property-map__area mbre-property-map__area--draft',
				interactive: false,
				pane: DRAFT_PANE,
			} ).addTo( map );
			view.draftCorners = layerGroup().addTo( map );
			// A finger or the pointer marks corners now, it does not move the map.
			DRAWING_HANDLERS.forEach( ( name ) => map[ name ].disable() );
			map.on( 'click', addClickedPoint );
			Object.assign( state, {
				isDrawing: true,
				points: 0,
				refusal: '',
				isTouch: window.matchMedia( '(pointer: coarse)' ).matches,
			} );
			/*
			 * From the keyboard, where a click has no count of presses, the visitor goes on with
			 * the map: the arrow keys and Enter. Otherwise the button keeps the focus, which
			 * some browsers do not give to a clicked button: Escape is heard inside the block.
			 */
			const target =
				event?.detail === 0 ? map.getContainer() : view.drawButton;
			target?.focus( { preventScroll: true } );
		},
		// The "Done" button: the drawing becomes the area of the search, when the search can take it.
		finish( event ) {
			const area = getArea( view.draft, view.search.bounds );

			stopDrawing();

			if ( area.error ) {
				// The previous search stays as it is.
				state.refusal = area.error;
				loadStale();
				return;
			}

			/*
			 * From the keyboard "Done" had the focus, and "Clear area" takes its place: it gets
			 * the focus when it shows. All the prices are between "Draw area" and it.
			 */
			view.isClearNext = event?.detail === 0;
			state.area = area.polygon;
			actions.load();
		},
		// A press on the text over the map: the focus stays where it is, inside the block.
		keepFocus: withSyncEvent( ( event ) => {
			event.preventDefault();
		} ),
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
				loadStale();
				return;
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

			// The library gives the focus to the map after a click on a zoom button: the page stays where it is.
			const mapElement = map.getContainer();
			const focusMap = mapElement.focus.bind( mapElement );
			mapElement.focus = ( options ) =>
				focusMap( { ...options, preventScroll: true } );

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
				const { isLateMove } = view;
				view.isLateMove = false;

				if ( state.isDrawing ) {
					return;
				}

				// A refused drawing is said until the visitor does something else: a move that began before it does not count.
				if ( isLateMove ) {
					state.refusal = '';
				}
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
			map.on( 'movestart', () => {
				view.isLateMove = state.refusal !== '';
			} );
			map.on( 'moveend', loadLater );
			// A class, so that the stylesheet places the pane and lets presses through it.
			map.createPane( DRAFT_PANE ).classList.add(
				'mbre-property-map__draft'
			);

			// Before the listeners of the library and of the markers, which are further down.
			const container = map.getContainer();
			const keepPress = ( event ) => {
				view.press = [ event.clientX, event.clientY ];
			};
			const skipClick = ( event ) => {
				if ( event.timeStamp < view.quietUntil ) {
					event.stopImmediatePropagation();
					event.preventDefault();
				}
			};
			container.addEventListener( 'pointerdown', keepPress, true );
			container.addEventListener( 'click', skipClick, true );
			container.addEventListener( 'dblclick', skipClick, true );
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
				view.cards.forEach( ( card ) => card.remove() );
				view.cards.clear();
				window.clearTimeout( view.hoverTimer );
				Object.assign( view, {
					map: null,
					controls: [],
					list: null,
					listPolygon: null,
					focusIndex: null,
					search: null,
					request: null,
					polygon: '',
					requested: '',
					draft: [],
					draftShape: null,
					draftCorners: null,
					areaShape: null,
					press: null,
					quietUntil: 0,
					isClearNext: false,
					isLateMove: false,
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

			// Read here, so that the callback runs again when a drawing starts and ends.
			const { isDrawing } = state;

			// While an area is drawn a marker is not a link to follow, for the keyboard too.
			markers.forEach( ( { link } ) => {
				link.tabIndex = isDrawing ? -1 : 0;
			} );

			placeMarkers();
		},
		/*
		 * Runs again whenever state.items, state.limit or state.selectedId changes: makes the
		 * items of the list match the answer, in its order. A card that stays keeps its element,
		 * and the focus with it.
		 */
		drawList() {
			const { items } = state;
			const { ref } = getElement();
			const { cards } = view;

			if ( ! ref ) {
				return;
			}

			view.list = ref;
			const found = new Set( items.map( ( { id } ) => id ) );

			cards.forEach( ( card, id ) => {
				if ( found.has( id ) ) {
					return;
				}

				// The focus would be lost with the card: the map takes it, as for a marker.
				if ( card.contains( card.ownerDocument.activeElement ) ) {
					view.map?.getContainer().focus( { preventScroll: true } );
				}

				if ( id === state.selectedId ) {
					state.selectedId = 0;
				}

				card.remove();
				cards.delete( id );
			} );

			let previous = null;

			for ( const item of items ) {
				const card = cards.get( item.id ) ?? addCard( ref, item );
				const next = previous ? previous.nextSibling : ref.firstChild;

				// An element that is moved loses the focus: only one out of place is.
				if ( card !== next ) {
					ref.insertBefore( card, next );
				}

				previous = card;
			}

			// A card with the focus is never hidden with the rest: the focus would drop to the page.
			const active = ref.ownerDocument.activeElement;
			const focused = items.findIndex( ( { id } ) =>
				cards.get( id ).contains( active )
			);

			if ( focused >= state.limit ) {
				state.limit = focused + 1;
			}

			const { selectedId, limit } = state;

			items.forEach( ( { id }, index ) => {
				const { classList } = cards.get( id );

				classList.toggle(
					'mbre-property-map__item--selected',
					id === selectedId
				);
				// Only a list under the map hides them, see the stylesheet.
				classList.toggle(
					'mbre-property-map__item--extra',
					index >= limit
				);
			} );

			// The answer of another area is read from its newest property.
			if ( view.listPolygon !== view.polygon ) {
				view.listPolygon = view.polygon;
				ref.scrollTop = 0;
			}

			if ( view.focusIndex !== null ) {
				cards
					.get( items[ view.focusIndex ]?.id )
					?.querySelector( 'a' )
					?.focus( { preventScroll: true } );
				view.focusIndex = null;
			}
		},
		// Remembers the "Show all" button for keepFocus().
		keepMore() {
			view.more = getElement().ref;

			return () => {
				view.more = null;
			};
		},
		// Remembers the "Try again" button for actions.load.
		keepRetry() {
			view.retry = getElement().ref;

			return () => {
				view.retry = null;
			};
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
			const { ref } = getElement();
			const dropTool = keepTool( ref );

			view.drawButton = ref;

			return () => {
				view.drawButton = null;
				dropTool();
			};
		},
		// Runs once for the "Clear area" button.
		keepClearButton() {
			const { ref } = getElement();
			const dropTool = keepTool( ref );

			view.clearButton = ref;

			return () => {
				view.clearButton = null;
				dropTool();
			};
		},
		// Runs once for each of the other elements over the map.
		keepTool() {
			return keepTool( getElement().ref );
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
			/*
			 * Many close an outline with a double click. Its second click would zoom the map,
			 * or open the property whose marker lies under the corner.
			 */
			view.quietUntil = window.performance.now() + QUIET_TIME;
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
			pane: DRAFT_PANE,
			radius: 5,
		} )
	);
	state.points = draft.length;
}

// A click of the map. A drag ends with a click too while the map does not move under the pointer.
function addClickedPoint( { latlng, originalEvent } ) {
	const { press } = view;

	if (
		press &&
		Math.hypot(
			originalEvent.clientX - press[ 0 ],
			originalEvent.clientY - press[ 1 ]
		) > CLICK_DISTANCE
	) {
		return;
	}

	addPoint( latlng );
}

// What the search is asked for: the drawn area, or the visible part of the map.
function getSearchArea() {
	const bounds = view.map.getBounds();

	return (
		state.area ||
		getPolygon(
			[
				[ bounds.getSouth(), bounds.getWest() ],
				[ bounds.getNorth(), bounds.getEast() ],
			],
			view.search.bounds
		)
	);
}

/*
 * After a drawing that left the search as it was: searches if the map moved meanwhile. A request
 * that failed before the drawing is not repeated behind the visitor's back.
 */
function loadStale() {
	if ( view.map && getSearchArea() !== view.requested ) {
		actions.load();
	}
}

/*
 * Before an answer changes the list. An empty answer hides the list, and a short one hides
 * "Show all": the focus inside would drop to the page. The map takes it, as for a card that leaves.
 */
function keepFocus( items ) {
	const { map, list, more } = view;
	const active = map?.getContainer().ownerDocument.activeElement;

	if ( ! active ) {
		return;
	}

	const isListHidden = items.length === 0 && list?.contains( active );
	const isMoreHidden = active === more && items.length <= state.limit;

	if ( isListHidden || isMoreHidden ) {
		map.getContainer().focus( { preventScroll: true } );
	}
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

/*
 * No price label goes under a button over the map. The observer also tells when a button shows
 * or hides, after the page has changed: a hidden element has no size. Returns what forgets the button.
 */
function keepTool( button ) {
	view.toolsObserver ??= new window.ResizeObserver( () => {
		placeMarkers();

		// "Clear area" is on the page now.
		if ( view.isClearNext && view.clearButton?.offsetWidth ) {
			view.isClearNext = false;
			view.clearButton.focus( { preventScroll: true } );
		}
	} );
	view.tools.add( button );
	view.toolsObserver.observe( button );

	return () => {
		view.tools.delete( button );
		view.toolsObserver.unobserve( button );
	};
}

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
		// The buttons each, not the strip they stand in, which is as wide as the map.
		blocked: [ ...view.controls, ...view.tools ]
			.map( ( element ) => element.getBoundingClientRect() )
			// A hidden button covers nothing.
			.filter( ( box ) => box.width > 0 )
			.map( ( box ) => ( {
				left: box.left - left,
				top: box.top - top,
				right: box.right - left,
				bottom: box.bottom - top,
			} ) ),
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

/*
 * The pointer or the focus left a marker or a card: the selection goes to the marker or the card
 * that still has the other one.
 */
function release( id ) {
	if ( state.selectedId !== id ) {
		return;
	}

	const isHeld = ( element ) =>
		element.contains( element.ownerDocument.activeElement ) ||
		element.matches( ':hover' );
	const kept =
		[ ...view.markers ].find( ( [ , { link } ] ) => isHeld( link ) ) ??
		[ ...view.cards ].find( ( [ , card ] ) => isHeld( card ) );
	state.selectedId = kept ? kept[ 0 ] : 0;
}

/*
 * Scrolls the list, and nothing but the list, until the card of a property is in view. Under the
 * map, where the list does not scroll by itself, the page stays where it is: the visitor is
 * looking at the map. There a card that the list has not shown yet is shown, with those before
 * it, unless the pointer only rests on the marker.
 */
function showCard( id, isRevealing = true ) {
	const { list } = view;
	const card = view.cards.get( id );

	if ( ! list || ! card ) {
		return;
	}

	const index = state.items.findIndex( ( item ) => item.id === id );

	if ( isRevealing && index >= state.limit ) {
		state.limit = index + 1;
	}

	const frame = list.getBoundingClientRect();
	const box = card.getBoundingClientRect();
	const above = box.top - frame.top - list.clientTop;
	const below = box.bottom - frame.top - list.clientTop - list.clientHeight;

	if ( above >= 0 && below <= 0 ) {
		return;
	}

	list.scrollTo( {
		top: list.scrollTop + ( above < 0 ? above : below ),
		behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' )
			.matches
			? 'auto'
			: 'smooth',
	} );
}

// Puts the card of a property into the list beside the map. Returns the item of the list.
function addCard( list, item ) {
	const { id } = item;
	const card = list.ownerDocument.createElement( 'li' );

	card.className = 'mbre-property-map__item';
	card.append( ...getCardNodes( item.card_html, list.ownerDocument ) );

	const select = () => {
		state.selectedId = id;
	};
	const unselect = () => release( id );
	// The marker of the card shows its price above the others.
	card.addEventListener( 'mouseenter', select );
	// The link of a card has no size of its own, so the browser would leave the card half out of the list.
	card.addEventListener( 'focusin', () => {
		select();
		showCard( id );
	} );
	card.addEventListener( 'mouseleave', unselect );
	card.addEventListener( 'focusout', unselect );
	view.cards.set( id, card );

	return card;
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
	const unselect = () => release( id );
	// Where the pointer was when the marker came under it: a marker drawn under a resting pointer scrolls nothing.
	let origin = null;
	link.addEventListener( 'mouseenter', ( event ) => {
		select();
		window.clearTimeout( view.hoverTimer );
		origin = [ event.clientX, event.clientY ];
	} );
	link.addEventListener( 'mousemove', ( event ) => {
		const { clientX, clientY } = event;

		// A pointer that moved over the marker and now rests on it, not one that passes or a finger.
		if (
			! origin ||
			( origin[ 0 ] === clientX && origin[ 1 ] === clientY ) ||
			! window.matchMedia( '(hover: hover)' ).matches
		) {
			return;
		}

		origin = [ clientX, clientY ];
		window.clearTimeout( view.hoverTimer );
		view.hoverTimer = window.setTimeout(
			() => showCard( id, false ),
			HOVER_DELAY
		);
	} );
	link.addEventListener( 'mouseleave', () =>
		window.clearTimeout( view.hoverTimer )
	);
	// The keyboard has no pointer to look for the card with: the list brings it into view.
	link.addEventListener( 'focus', () => {
		select();
		showCard( id );
	} );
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
				showCard( id );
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

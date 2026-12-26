import {
	HOME_FRAGMENT,
	HOME_VERTEX,
	LIGHT_FRAGMENT,
	LIGHT_VERTEX,
	LINE_FRAGMENT,
	LINE_VERTEX,
	PHOTO_FRAGMENT,
	PHOTO_VERTEX,
} from './shaders';
import { clamp, getProgress, getState, getStop, getView } from './timeline.mjs';

const PHOTO = { width: 1920, height: 1280 };

// More pixels than this do not make the picture better, but make a phone hot.
const MOST_PIXELS = 2_600_000;

// The embankment road and the bridge, from near to far: x, y, half of the width.
const ROADS = [
	{
		points: [
			[ 835, 905, 20 ],
			[ 930, 868, 18 ],
			[ 1003, 812, 15 ],
			[ 1052, 757, 12 ],
			[ 1088, 712, 9 ],
			[ 1120, 684, 6 ],
		],
		cars: 24,
	},
	{
		points: [
			[ 1296, 688, 3 ],
			[ 1500, 655, 4 ],
			[ 1700, 641, 4 ],
			[ 1916, 634, 4 ],
		],
		cars: 10,
	},
];

// Roofs that get a dot, in the order they get it: x, y, size.
const HOMES = [
	[ 621, 834, 1 ],
	[ 704, 700, 1 ],
	[ 856, 690, 1 ],
	[ 824, 766, 1 ],
	[ 577, 586, 0.9 ],
	[ 712, 568, 0.9 ],
	[ 848, 610, 0.9 ],
	[ 1117, 458, 0.65 ],
	[ 1172, 460, 0.65 ],
	[ 1302, 458, 0.65 ],
];

const loadImage = async ( url ) => {
	const image = new window.Image();
	image.src = url;
	await image.decode();
	return image;
};

// How near every place of the photo is: the scene moves near points more than far ones.
const readDepths = ( map, places ) => {
	const context = Object.assign( document.createElement( 'canvas' ), {
		width: map.width,
		height: map.height,
	} ).getContext( '2d' );
	context.drawImage( map, 0, 0 );
	const { data } = context.getImageData( 0, 0, map.width, map.height );

	return places.map( ( { x, y } ) => {
		const row = Math.floor( y * map.height );
		const pixel = row * map.width + Math.floor( x * map.width );
		return data[ pixel * 4 + 1 ] / 255;
	} );
};

const loadNumbers = async ( url ) => {
	const response = await window.fetch( url );
	if ( ! response.ok ) {
		throw new Error( `The lines of the photo: ${ response.status }` );
	}
	return new Uint16Array( await response.arrayBuffer() );
};

const createProgram = ( gl, vertex, fragment ) => {
	const program = gl.createProgram();
	[
		[ gl.VERTEX_SHADER, vertex ],
		[ gl.FRAGMENT_SHADER, fragment ],
	].forEach( ( [ type, source ] ) => {
		const shader = gl.createShader( type );
		gl.shaderSource( shader, source );
		gl.compileShader( shader );
		gl.attachShader( program, shader );
	} );
	gl.linkProgram( program );

	if ( ! gl.getProgramParameter( program, gl.LINK_STATUS ) ) {
		throw new Error( gl.getProgramInfoLog( program ) );
	}

	const uniforms = {};
	const count = gl.getProgramParameter( program, gl.ACTIVE_UNIFORMS );
	for ( let index = 0; index < count; index++ ) {
		const { name } = gl.getActiveUniform( program, index );
		uniforms[ name ] = gl.getUniformLocation( program, name );
	}
	return { program, uniforms };
};

const createTexture = ( gl, unit, image ) => {
	gl.activeTexture( gl.TEXTURE0 + unit );
	gl.bindTexture( gl.TEXTURE_2D, gl.createTexture() );
	gl.texImage2D(
		gl.TEXTURE_2D,
		0,
		gl.RGBA,
		gl.RGBA,
		gl.UNSIGNED_BYTE,
		image
	);
	gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_MIN_FILTER, gl.LINEAR );
	gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_WRAP_S, gl.CLAMP_TO_EDGE );
	gl.texParameteri( gl.TEXTURE_2D, gl.TEXTURE_WRAP_T, gl.CLAMP_TO_EDGE );
};

// One row of numbers for every copy of a four-point strip.
const createStrips = ( gl, data, attributes, stride, usage ) => {
	const array = gl.createVertexArray();
	const buffer = gl.createBuffer();
	gl.bindVertexArray( array );
	gl.bindBuffer( gl.ARRAY_BUFFER, buffer );
	gl.bufferData( gl.ARRAY_BUFFER, data, usage );
	attributes.forEach( ( { type, offset }, location ) => {
		gl.enableVertexAttribArray( location );
		// Whole numbers come to the shader as shares of 65535.
		gl.vertexAttribPointer(
			location,
			4,
			type,
			type === gl.UNSIGNED_SHORT,
			stride,
			offset
		);
		gl.vertexAttribDivisor( location, 1 );
	} );
	return { array, buffer };
};

const createCars = () =>
	ROADS.flatMap( ( { points, cars } ) =>
		Array.from( { length: cars }, ( _, index ) => ( {
			points,
			// Two directions, and a different start and speed for every car.
			isLeaving: index % 2 === 0,
			start: ( index * 0.618 ) % 1,
			speed: 0.022 + 0.012 * ( ( index * 0.37 ) % 1 ),
		} ) )
	);

const moveCar = ( { points, isLeaving, start, speed }, time ) => {
	const share = ( start + time * speed ) % 1;
	const way = ( isLeaving ? share : 1 - share ) * ( points.length - 1 );
	const index = Math.min( points.length - 2, Math.floor( way ) );
	const from = points[ index ];
	const to = points[ index + 1 ];
	const [ x, y, half ] = from.map(
		( value, key ) => value + ( to[ key ] - value ) * ( way - index )
	);
	const size = 1.5 + half * 0.16;
	const lane = ( isLeaving ? 0.45 : -0.45 ) * half;

	return [
		( x + lane ) / 2048,
		( y + lane * 0.35 ) / 2048,
		size / 2048,
		size / 2048,
		...( isLeaving ? [ 1, 0.24, 0.14 ] : [ 1, 0.93, 0.8 ] ),
		// Cars do not appear out of nothing at the ends of the road.
		0.01 + clamp( Math.min( share, 1 - share ) * 12 ),
	];
};

/**
 * Prepares the scene of a story and draws it while the visitor scrolls.
 *
 * The scene gives way to the photo while the visitor asks for less motion, and for good when the browser takes its picture away.
 *
 * @param {HTMLElement} story Element of the block.
 * @return {Promise<void>} Resolves after the first picture is drawn.
 */
export const startScene = async ( story ) => {
	const stage = story.querySelector( '.photo_story_stage__js' );
	const photo = story.querySelector( '.photo_story_photo__js' );
	const canvas = story.querySelector( '.photo_story_scene__js' );
	const steps = [ ...story.querySelectorAll( '.photo_story_step__js' ) ];
	const places = [
		...story.querySelectorAll( '.photo_story_place__js' ),
	].map( ( element ) => ( {
		element,
		isLink: element.matches( 'a' ),
		isShown: false,
		isFlipped: false,
		x: Number( element.dataset.mbreX ) / PHOTO.width,
		y: Number( element.dataset.mbreY ) / PHOTO.height,
	} ) );

	const gl = canvas.getContext( 'webgl2', { alpha: false } );
	if ( ! gl ) {
		throw new Error( 'WebGL 2 is not available' );
	}

	const [ map, numbers ] = await Promise.all( [
		loadImage( story.dataset.mbreMap ),
		loadNumbers( story.dataset.mbreLines ),
		photo.decode(),
	] );
	const depths = readDepths( map, places );
	const [ lineCount, lightCount ] = numbers;
	const lineEnd = 2 + lineCount * 4;

	createTexture( gl, 0, photo );
	createTexture( gl, 1, map );

	const picture = createProgram( gl, PHOTO_VERTEX, PHOTO_FRAGMENT );
	const line = createProgram( gl, LINE_VERTEX, LINE_FRAGMENT );
	const home = createProgram( gl, HOME_VERTEX, HOME_FRAGMENT );
	const light = createProgram( gl, LIGHT_VERTEX, LIGHT_FRAGMENT );
	const empty = gl.createVertexArray();
	const shorts = [ { type: gl.UNSIGNED_SHORT, offset: 0 } ];
	const lines = createStrips(
		gl,
		numbers.subarray( 2, lineEnd ),
		shorts,
		8,
		gl.STATIC_DRAW
	);
	const lights = createStrips(
		gl,
		numbers.subarray( lineEnd, lineEnd + lightCount * 4 ),
		shorts,
		8,
		gl.STATIC_DRAW
	);
	const homes = createStrips(
		gl,
		new Float32Array(
			HOMES.flatMap( ( roof, turn ) => [ ...roof, turn ] )
		),
		[ { type: gl.FLOAT, offset: 0 } ],
		16,
		gl.STATIC_DRAW
	);
	const cars = createCars();
	const traffic = createStrips(
		gl,
		new Float32Array( cars.length * 8 ),
		[
			{ type: gl.FLOAT, offset: 0 },
			{ type: gl.FLOAT, offset: 16 },
		],
		32,
		gl.DYNAMIC_DRAW
	);

	const pointer = { x: 0, y: 0, goalX: 0, goalY: 0 };
	const calm = window.matchMedia( '(prefers-reduced-motion: reduce)' );
	let quality = 1;
	let size = { width: 1, height: 1 };
	let stops = [];

	const resize = () => {
		const { clientWidth: width, clientHeight: height } = stage;
		const density =
			quality *
			Math.min(
				window.devicePixelRatio,
				2,
				Math.sqrt( MOST_PIXELS / ( width * height ) )
			);
		size = { width, height };
		canvas.width = Math.max( 1, Math.round( width * density ) );
		canvas.height = Math.max( 1, Math.round( height * density ) );

		// A text waits in its holder, so its stop comes from the step, which moves with the page.
		const { top, height: whole } = story.getBoundingClientRect();
		stops = steps.map( ( step ) => {
			const box = step.getBoundingClientRect();
			const holder = step.firstElementChild;
			return getStop(
				box.top - top,
				box.height,
				holder.offsetHeight,
				parseFloat( window.getComputedStyle( holder ).top ) || 0
			);
		} );
		stops.push( whole - height );
	};

	const draw = ( progress, time ) => {
		const state = getState( progress );
		const view = getView(
			progress,
			size.width / size.height,
			PHOTO.width / PHOTO.height
		);
		// The first picture has to match the photo, so the pointer gets its power on the way.
		const power = clamp( progress * 8 ) * 0.012;
		const move = [
			pointer.x * power,
			pointer.y * power * 0.6,
			view.relief,
		];

		const activate = ( { program, uniforms } ) => {
			gl.useProgram( program );
			gl.uniform1i( uniforms.photo, 0 );
			gl.uniform1i( uniforms.map, 1 );
			gl.uniform4f(
				uniforms.view,
				view.x,
				view.y,
				view.width,
				view.height
			);
			gl.uniform3fv( uniforms.move, move );
			gl.uniform2f( uniforms.pixels, canvas.width, canvas.height );
			gl.uniform1f( uniforms.time, time );
			[ 'plan', 'homes', 'build', 'night' ].forEach( ( name ) =>
				gl.uniform1f( uniforms[ name ], state[ name ] )
			);
		};
		const drawStrips = ( { array }, count ) => {
			gl.bindVertexArray( array );
			gl.drawArraysInstanced( gl.TRIANGLE_STRIP, 0, 4, count );
		};

		gl.viewport( 0, 0, canvas.width, canvas.height );
		gl.disable( gl.BLEND );
		activate( picture );
		gl.bindVertexArray( empty );
		gl.drawArrays( gl.TRIANGLE_STRIP, 0, 3 );

		gl.enable( gl.BLEND );
		if ( state.plan > 0 && state.build < 1 ) {
			gl.blendFunc( gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA );
			activate( line );
			drawStrips( lines, lineCount );
			activate( home );
			// On a phone the photo is small, but the dots are not.
			gl.uniform1f(
				home.uniforms.scale,
				clamp( ( view.height * PHOTO.height ) / size.height, 1, 1.4 )
			);
			drawStrips( homes, HOMES.length );
		}
		if ( state.night > 0 ) {
			gl.blendFunc( gl.ONE, gl.ONE );
			activate( light );
			// The windows have no color of their own: the shader chooses it.
			gl.vertexAttrib4f( 1, 0, 0, 0, 0 );
			drawStrips( lights, lightCount );
			gl.bindBuffer( gl.ARRAY_BUFFER, traffic.buffer );
			gl.bufferSubData(
				gl.ARRAY_BUFFER,
				0,
				new Float32Array(
					cars.flatMap( ( car ) => moveCar( car, time ) )
				)
			);
			drawStrips( traffic, cars.length );
		}

		stage.style.setProperty( '--mbre-dim', state.dim.toFixed( 3 ) );
		places.forEach( ( place, index ) => {
			const { element, isLink, x, y } = place;
			const depth = depths[ index ];
			const scale = 1 - view.relief * depth;
			const [ left, top ] = [
				[
					x - move[ 0 ] * ( depth - 0.4 ) - view.x,
					view.width,
					size.width,
				],
				[
					y - move[ 1 ] * ( depth - 0.4 ) - view.y,
					view.height,
					size.height,
				],
			].map(
				( [ shift, part, length ] ) =>
					( shift / scale / part + 0.5 ) * length
			);
			// A label stands to the right of its point, or to the left where the picture ends. One that fits neither side is not shown.
			const reach = element.firstElementChild.offsetWidth - 20;
			const fitsRight = left > 24 && left + reach < size.width;
			const fitsLeft = left > reach && left + 24 < size.width;
			const isShown =
				( fitsRight || fitsLeft ) &&
				top > 90 &&
				top < size.height &&
				( isLink ? state.links : state.names );
			// A visible label keeps its side while it fits there, so it does not jump.
			const keepsSide =
				place.isShown && ( place.isFlipped ? fitsLeft : fitsRight );
			if ( isShown && ! keepsSide ) {
				place.isFlipped = ! fitsRight;
			}
			place.isShown = isShown;
			element.classList.toggle( 'is-flipped', place.isFlipped );
			element.classList.toggle( 'is-visible', isShown );
			element.style.transform = `translate(${ left }px, ${ top }px)`;
		} );
	};

	const readProgress = () =>
		getProgress( -story.getBoundingClientRect().top, stops );

	let isInSight = true;
	let isLost = false;
	// Read once: Chrome sends no event for a change that a script has already seen in "matches".
	let isCalm = calm.matches;
	let frame = 0;
	let shown = 0;
	let time = 0;
	let last = 0;
	let frames = 0;
	let slowFrames = 0;

	const isOn = () => ! isLost && ! isCalm;

	const animate = ( now ) => {
		frame = 0;
		if ( ! isOn() || ! isInSight ) {
			last = 0;
			return;
		}
		frame = window.requestAnimationFrame( animate );

		const delta = last ? Math.min( ( now - last ) / 1000, 0.1 ) : 0;
		last = now;
		time += delta;
		// Hides the steps of a mouse wheel.
		shown += ( readProgress() - shown ) * ( 1 - Math.exp( -delta * 8 ) );
		pointer.x +=
			( pointer.goalX - pointer.x ) * ( 1 - Math.exp( -delta * 4 ) );
		pointer.y +=
			( pointer.goalY - pointer.y ) * ( 1 - Math.exp( -delta * 4 ) );
		draw( shown, time );

		// A slow device gets a smaller picture.
		frames++;
		slowFrames += delta > 0.026 ? 1 : 0;
		if ( frames === 40 ) {
			if ( slowFrames > 24 && quality > 0.5 ) {
				quality *= 0.8;
				resize();
				// A new size clears the canvas.
				draw( shown, time );
			}
			frames = 0;
			slowFrames = 0;
		}
	};

	// One loop at a time, and none while there is nothing to draw.
	const wake = () => {
		if ( ! frame && isOn() && isInSight ) {
			frame = window.requestAnimationFrame( animate );
		}
	};

	// Shows the scene where the page is now, or the photo under its dark layer.
	const show = () => {
		story.classList.toggle( 'is-running', isOn() );
		if ( ! isOn() ) {
			stage.style.removeProperty( '--mbre-dim' );
			return;
		}
		resize();
		shown = readProgress();
		draw( shown, time );
		wake();
	};

	const sizes = new window.ResizeObserver( () => {
		if ( isOn() ) {
			resize();
			draw( shown, time );
		}
	} );
	sizes.observe( stage );
	const sight = new window.IntersectionObserver( ( entries ) => {
		isInSight = entries.at( -1 ).isIntersecting;
		wake();
	} );
	sight.observe( stage );
	const follow = ( { pointerType, clientX, clientY } ) => {
		if ( pointerType === 'mouse' ) {
			pointer.goalX = ( clientX / window.innerWidth ) * 2 - 1;
			pointer.goalY = ( clientY / window.innerHeight ) * 2 - 1;
		}
	};
	window.addEventListener( 'pointermove', follow, { passive: true } );
	// The styles take the room of the scene away and give it back, the scene follows them.
	const heed = ( { matches } ) => {
		isCalm = matches;
		show();
	};
	calm.addEventListener( 'change', heed );
	// The browser took the picture away. From now on the story is the photo.
	canvas.addEventListener( 'webglcontextlost', () => {
		isLost = true;
		sizes.disconnect();
		sight.disconnect();
		window.removeEventListener( 'pointermove', follow );
		calm.removeEventListener( 'change', heed );
		show();
		story.classList.add( 'is-static' );
	} );
	show();
};

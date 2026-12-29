import { expect, test } from './fixtures.js';

const SITES = [
	{
		path: '/',
		catalog: '/properties/',
		districts: [ 'Подільський', 'Оболонський' ],
		lastText: 'Перегляньте, що продається',
		bridge: 'Гаванський міст',
		station: 'Річковий вокзал',
	},
	{
		path: '/en/',
		catalog: '/en/properties/',
		districts: [ 'Podilskyi', 'Obolonskyi' ],
		lastText: 'Open the homes for sale',
		bridge: 'Havanskyi Bridge',
		station: 'River Station',
	},
];

const DESKTOP = { width: 1280, height: 760 };
const PHONE = { width: 390, height: 780 };

const findStory = ( page ) => page.locator( '.photo_story__js' );

// A browser without WebGL 2 shows the photo, see the tests of the story without its scene.
const openScene = async ( page, path, viewport ) => {
	await page.setViewportSize( viewport );
	await page.goto( path );
	const hasWebgl = await page.evaluate(
		() => !! document.createElement( 'canvas' ).getContext( 'webgl2' )
	);
	// The browsers of CI have it. If they lose it, these tests must not turn themselves off unnoticed.
	if ( process.env.CI ) {
		expect( hasWebgl, 'This browser has no WebGL 2.' ).toBe( true );
	}
	test.skip( ! hasWebgl, 'This browser has no WebGL 2.' );

	return findStory( page );
};

const scroll = ( page, top ) =>
	page.evaluate(
		( distance ) =>
			window.scrollBy( { top: distance, behavior: 'instant' } ),
		top
	);

const scrollTo = ( page, top ) =>
	page.evaluate(
		( place ) => window.scrollTo( { top: place, behavior: 'instant' } ),
		top
	);

// To the last picture: the end of the story at the bottom of the screen.
const scrollToLastPicture = ( story ) =>
	story.evaluate( ( element ) =>
		window.scrollBy( {
			top: element.getBoundingClientRect().bottom - window.innerHeight,
			behavior: 'instant',
		} )
	);

const findScene = ( story ) => story.locator( '.photo_story_scene__js' );

// How dark the layer over the photo is: 0.6 under the first text, less while the scene shows the photo.
const readDim = ( story ) =>
	story
		.locator( '.photo_story_stage__js' )
		.evaluate( ( stage ) =>
			Number( window.getComputedStyle( stage, '::after' ).opacity )
		);

const waitFrames = ( page, count ) =>
	page.evaluate( async ( frames ) => {
		for ( let frame = 0; frame < frames; frame++ ) {
			await new Promise( ( resolve ) =>
				window.requestAnimationFrame( resolve )
			);
		}
	}, count );

// Scrolls a little, so the scene starts and lifts a part of the dark layer.
const runScene = async ( page, story ) => {
	await scroll( page, 480 );
	await expect( findScene( story ) ).toBeVisible();
	await expect.poll( () => readDim( story ) ).toBeLessThan( 0.5 );
};

const loseContext = ( story ) =>
	findScene( story ).evaluate( ( canvas ) =>
		canvas
			.getContext( 'webgl2' )
			.getExtension( 'WEBGL_lose_context' )
			.loseContext()
	);

const isSceneFile = async ( page ) => {
	const urls = await findStory( page ).evaluate( ( { dataset } ) => [
		dataset.mbreMap,
		dataset.mbreLines,
	] );
	return ( request ) => urls.includes( request.url() );
};

// The scene asks for its files in the handler of the first action, so two seconds are more than enough.
const expectNoScene = async ( page ) => {
	const request = page
		.waitForRequest( await isSceneFile( page ), { timeout: 2000 } )
		.then(
			() => 'asked for a file of the scene',
			() => 'did not ask'
		);
	await scroll( page, 400 );

	expect( await request ).toBe( 'did not ask' );
	await expect( findScene( findStory( page ) ) ).toBeHidden();
};

// What a visitor gets where the scene cannot run: the photo under its dark layer with the first text, and no room for the pictures.
const expectPhoto = async ( story ) => {
	await expect( findScene( story ) ).toBeHidden();
	await expect(
		story.locator( '.photo_story_step__js' ).first()
	).toBeHidden();
	await expect( story.getByRole( 'heading', { level: 1 } ) ).toBeVisible();
	await expect.poll( () => readDim( story ) ).toBe( 0.6 );
	// The stage lies behind the first text, which is the second element of the story.
	expect(
		await story.evaluate(
			( { offsetHeight, children } ) =>
				offsetHeight - children[ 1 ].offsetHeight
		)
	).toBe( 0 );
};

/*
 * Scrolls through the story from its second text and returns where a label stands when it comes into sight.
 *
 * The names of the places come while the second text waits, so the way to it is skipped.
 */
const meetLabel = ( label ) =>
	label.evaluate( async ( element ) => {
		const story = element.closest( '.photo_story__js' );
		story
			.querySelectorAll( '.photo_story_step__js' )[ 1 ]
			.scrollIntoView( { block: 'start', behavior: 'instant' } );
		while ( story.getBoundingClientRect().bottom > window.innerHeight ) {
			window.scrollBy( { top: 40, behavior: 'instant' } );
			await new Promise( ( resolve ) =>
				window.requestAnimationFrame( resolve )
			);
			if ( element.checkVisibility( { visibilityProperty: true } ) ) {
				const { left, right } = element.getBoundingClientRect();
				return { left, right };
			}
		}
		return null;
	} );

/*
 * Scrolls through the story and returns for how many pixels of the way a text stands still in full sight.
 */
const measureWait = ( text ) =>
	text.evaluate( ( element ) => {
		const story = element.closest( '.photo_story__js' );
		const pace = 20;
		let wait = 0;
		let last = null;
		while ( story.getBoundingClientRect().bottom > window.innerHeight ) {
			window.scrollBy( { top: pace, behavior: 'instant' } );
			const { top, bottom } = element.getBoundingClientRect();
			// A hidden text has an empty box at the top of the screen.
			const isInSight =
				element.checkVisibility() &&
				top >= 0 &&
				bottom <= window.innerHeight;
			if ( isInSight && last !== null && Math.abs( top - last ) < 1 ) {
				wait += pace;
			}
			last = top;
		}
		return wait;
	} );

for ( const site of SITES ) {
	for ( const [ screen, viewport ] of [
		[ 'a phone', PHONE ],
		[ 'a desktop', DESKTOP ],
	] ) {
		test( `the first text of the story on ${ site.path } waits in its place on ${ screen }`, async ( {
			page,
		} ) => {
			await page.setViewportSize( viewport );
			await page.goto( site.path );
			const text = findStory( page )
				.locator( '.photo_story_step__js' )
				.first()
				.locator( 'p' )
				.first();

			// Long enough to read it while the picture behind it changes.
			expect( await measureWait( text ) ).toBeGreaterThanOrEqual(
				viewport.height / 2
			);
		} );
	}

	test( `the scene of ${ site.path } waits for the first action of a visitor`, async ( {
		page,
	} ) => {
		const requests = [];
		page.on( 'request', ( request ) => requests.push( request ) );
		await openScene( page, site.path, DESKTOP );
		const isFile = await isSceneFile( page );
		expect( requests.filter( isFile ) ).toEqual( [] );

		const request = page.waitForRequest( isFile );
		await scroll( page, 1 );
		await request;
	} );

	for ( const [ screen, viewport, districts ] of [
		// A screen that is taller than wide shows the part of the photo with one of the two districts.
		[ 'a phone', PHONE, site.districts.slice( 0, 1 ) ],
		[ 'a desktop', DESKTOP, site.districts ],
	] ) {
		for ( const district of districts ) {
			test( `"${ district }" on the last picture of ${ site.path } opens its catalog on ${ screen }`, async ( {
				page,
			} ) => {
				const story = await openScene( page, site.path, viewport );
				await scrollToLastPicture( story );

				const link = story.getByRole( 'link', { name: district } );
				const label = link.getByText( district );
				await expect( label ).toBeVisible();
				const address = await link.getAttribute( 'href' );
				expect( new URL( address ).pathname ).toBe( site.catalog );

				// The link is a point of the photo, its label is what a visitor clicks. The room after the last text lies over the lower part of the label.
				const { x, y, width, height } = await label.boundingBox();
				await page.mouse.click( x + width / 2, y + height * 0.8 );
				await expect( page ).toHaveURL( address );
			} );
		}
	}

	// On a phone the texts pass over the links of the districts.
	test( `the last text of the story on ${ site.path } takes its own clicks`, async ( {
		page,
	} ) => {
		const story = await openScene( page, site.path, PHONE );
		const text = story.getByText( site.lastText );

		const isOnTop = await text.evaluate( ( element ) => {
			element.scrollIntoView( { block: 'center', behavior: 'instant' } );
			const { x, y, width, height } = element.getBoundingClientRect();
			return element.contains(
				document.elementFromPoint( x + width / 2, y + height / 2 )
			);
		} );
		expect( isOnTop ).toBe( true );
	} );

	// Such a browser skips the styles that give the scene its room: Safari before 17, Chrome before 120.
	test( `the story of ${ site.path } stays a photo in a browser that does not know the "scripting" media feature`, async ( {
		page,
	} ) => {
		await page.setViewportSize( DESKTOP );
		await page.goto( site.path );
		await page.evaluate( () => {
			for ( const sheet of document.styleSheets ) {
				// From the end, so the numbers of the rules that are left stay.
				for (
					let index = sheet.cssRules.length - 1;
					index >= 0;
					index--
				) {
					const { conditionText } = sheet.cssRules[ index ];
					if ( conditionText?.includes( 'scripting' ) ) {
						sheet.deleteRule( index );
					}
				}
			}
		} );

		await expectNoScene( page );
		await expectPhoto( findStory( page ) );
	} );

	test( `the story of ${ site.path } stays a photo for a visitor who asked for less motion`, async ( {
		page,
	} ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		await page.setViewportSize( DESKTOP );
		await page.goto( site.path );

		await expectNoScene( page );
		await expectPhoto( findStory( page ) );
	} );

	for ( const [ screen, viewport, place ] of [
		[ 'a phone', PHONE, site.station ],
		[ 'a desktop', DESKTOP, site.bridge ],
	] ) {
		test( `"${ place }" at the right edge of the picture has its name on ${ screen }`, async ( {
			page,
		} ) => {
			const story = await openScene( page, site.path, viewport );
			await scroll( page, 1 );
			await expect(
				story.locator( '.photo_story_scene__js' )
			).toBeVisible();

			const box = await meetLabel( story.getByText( place ) );
			expect( box, 'The name never came into sight.' ).not.toBeNull();
			expect( box.left ).toBeGreaterThanOrEqual( 0 );
			expect( box.right ).toBeLessThanOrEqual( viewport.width );
		} );
	}
}

test( 'the story is the photo under its dark layer again after the browser takes the WebGL context away', async ( {
	page,
} ) => {
	const story = await openScene( page, '/', DESKTOP );
	await runScene( page, story );

	await loseContext( story );

	await expectPhoto( story );
} );

test( 'a scene without its WebGL context stays off when the story comes back into sight', async ( {
	page,
} ) => {
	const story = await openScene( page, '/', DESKTOP );
	await runScene( page, story );
	await loseContext( story );
	await expect( findScene( story ) ).toBeHidden();

	await scrollTo( page, 100000 );
	await expect( story ).not.toBeInViewport();
	// Back to a place where a running scene shows the photo without its dark layer.
	await scrollTo( page, 300 );
	await expect( story ).toBeInViewport();
	await waitFrames( page, 10 );

	expect( await readDim( story ) ).toBe( 0.6 );
} );

test( 'the keyboard goes from the search to the districts of the last picture', async ( {
	page,
	browserName,
} ) => {
	const story = await openScene( page, '/', DESKTOP );
	// Safari goes through links with Option and Tab unless its settings say otherwise.
	const tab = browserName === 'webkit' ? 'Alt+Tab' : 'Tab';
	// The last button of the form sends it; before it there may be the switch of the search modes.
	await story.getByRole( 'search' ).getByRole( 'button' ).last().focus();
	await scrollToLastPicture( story );

	for ( const district of SITES[ 0 ].districts ) {
		const link = story.getByRole( 'link', { name: district } );
		// The link is a point of the photo, its label is what a visitor sees.
		await expect( link.getByText( district ) ).toBeVisible();
		await page.keyboard.press( tab );
		await expect( link ).toBeFocused();
	}
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'the story is the photo with the first text', async ( { page } ) => {
		await page.setViewportSize( DESKTOP );
		await page.goto( '/' );

		await expectPhoto( findStory( page ) );
	} );
} );

test( 'the story is the photo with the first text in a browser without WebGL 2', async ( {
	page,
} ) => {
	await page.addInitScript( () => {
		const { getContext } = window.HTMLCanvasElement.prototype;
		window.HTMLCanvasElement.prototype.getContext = function (
			type,
			...options
		) {
			return type === 'webgl2'
				? null
				: getContext.call( this, type, ...options );
		};
	} );
	await page.setViewportSize( DESKTOP );
	await page.goto( '/' );
	await scroll( page, 400 );

	await expectPhoto( findStory( page ) );
} );

test( 'the story is the photo with the first text when a file of the scene does not load', async ( {
	page,
} ) => {
	const story = await openScene( page, '/', DESKTOP );
	const lines = await story.getAttribute( 'data-mbre-lines' );
	await page.route( lines, ( route ) => route.fulfill( { status: 404 } ) );
	const answer = page.waitForResponse( lines );
	await scroll( page, 400 );
	await answer;

	await expectPhoto( story );
} );

test( 'the scene of a page that opens scrolled starts without an action of the visitor', async ( {
	page,
} ) => {
	// The address leads to a section below the story.
	const story = await openScene( page, '/#agencies', DESKTOP );
	expect( await page.evaluate( () => window.scrollY ) ).toBeGreaterThan( 0 );

	await expect( findScene( story ) ).toBeVisible();
} );

test( 'the scene gives way to the photo when a visitor asks for less motion on the way', async ( {
	page,
} ) => {
	const story = await openScene( page, '/', DESKTOP );
	await runScene( page, story );

	await page.emulateMedia( { reducedMotion: 'reduce' } );

	await expectPhoto( story );
} );

test( 'the scene comes back when the visitor allows motion again', async ( {
	page,
} ) => {
	const story = await openScene( page, '/', DESKTOP );
	await runScene( page, story );
	await page.emulateMedia( { reducedMotion: 'reduce' } );
	await expect( findScene( story ) ).toBeHidden();

	await page.emulateMedia( { reducedMotion: 'no-preference' } );

	await expect( findScene( story ) ).toBeVisible();
	await expect.poll( () => readDim( story ) ).toBeLessThan( 0.5 );
} );

test( 'the scene starts when a visitor who asked for less motion allows it later', async ( {
	page,
} ) => {
	await page.emulateMedia( { reducedMotion: 'reduce' } );
	const story = await openScene( page, '/', DESKTOP );
	await expectNoScene( page );

	await page.emulateMedia( { reducedMotion: 'no-preference' } );

	await expect( findScene( story ) ).toBeVisible();
	await expect.poll( () => readDim( story ) ).toBeLessThan( 0.6 );
} );

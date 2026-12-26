import { expect, test } from './fixtures.js';

const SITES = [
	{
		path: '/',
		catalog: '/properties/',
		district: 'Подільський',
		lastText: 'Перегляньте, що продається',
		bridge: 'Гаванський міст',
		station: 'Річковий вокзал',
	},
	{
		path: '/en/',
		catalog: '/en/properties/',
		district: 'Podilskyi',
		lastText: 'Open the homes for sale',
		bridge: 'Havanskyi Bridge',
		station: 'River Station',
	},
];

const DESKTOP = { width: 1280, height: 760 };
const PHONE = { width: 390, height: 780 };

const findStory = ( page ) => page.locator( '.photo_story__js' );

// Where the scene cannot run the story is a photo, and the tests of the home page cover it.
const openScene = async ( page, path, viewport ) => {
	await page.setViewportSize( viewport );
	await page.goto( path );
	test.skip(
		! ( await page.evaluate(
			() => !! document.createElement( 'canvas' ).getContext( 'webgl2' )
		) ),
		'This browser has no WebGL 2.'
	);

	return findStory( page );
};

const scroll = ( page, top ) =>
	page.evaluate(
		( distance ) =>
			window.scrollBy( { top: distance, behavior: 'instant' } ),
		top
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
	await expect(
		findStory( page ).locator( '.photo_story_scene__js' )
	).toBeHidden();
};

/*
 * Scrolls through the story and returns where a label stands when it comes into sight.
 */
const meetLabel = ( label ) =>
	label.evaluate( async ( element ) => {
		const story = element.closest( '.photo_story__js' );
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
			const isInSight = top >= 0 && bottom <= window.innerHeight;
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

	for ( const [ screen, viewport ] of [
		[ 'a phone', PHONE ],
		[ 'a desktop', DESKTOP ],
	] ) {
		test( `a district on the last picture of ${ site.path } opens its catalog on ${ screen }`, async ( {
			page,
		} ) => {
			const story = await openScene( page, site.path, viewport );
			await story.evaluate( ( element ) =>
				window.scrollBy( {
					top:
						element.getBoundingClientRect().bottom -
						window.innerHeight,
					behavior: 'instant',
				} )
			);

			const link = story.getByRole( 'link', { name: site.district } );
			const address = await link.getAttribute( 'href' );
			expect( new URL( address ).pathname ).toBe( site.catalog );

			// The link is a point of the photo, its label is what a visitor clicks. The room after the last text lies over the lower part of the label.
			const { x, y, width, height } = await link
				.getByText( site.district )
				.boundingBox();
			await page.mouse.click( x + width / 2, y + height * 0.8 );
			await expect( page ).toHaveURL( address );
		} );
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
	} );

	test( `the story of ${ site.path } stays a photo for a visitor who asked for less motion`, async ( {
		page,
	} ) => {
		await page.emulateMedia( { reducedMotion: 'reduce' } );
		await page.setViewportSize( DESKTOP );
		await page.goto( site.path );

		await expectNoScene( page );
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

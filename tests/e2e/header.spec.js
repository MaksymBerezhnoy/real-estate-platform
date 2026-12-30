import { expect, test } from './fixtures.js';

// In px. A row of the header is 44 px high, or 48 px with the links of the menu, and has 25 px around it.
const PHONE_HEIGHT = 72;
const ROW_HEIGHT = 73;
const TOUCH_TARGET = 44;
// Text one and a half times larger, as a visitor with weak sight sets it.
const TEXT_SCALE = 1.5;

const SITES = [
	{
		path: '/',
		open: 'Відкрити меню',
		close: 'Закрити меню',
		menu: 'Меню',
		language: 'Мова',
		links: [ 'Купити', 'Карта', 'Агентства', 'Іпотека', 'Про проєкт' ],
		target: '/mortgage/',
	},
	{
		path: '/en/',
		open: 'Open menu',
		close: 'Close menu',
		menu: 'Menu',
		language: 'Language',
		links: [ 'Buy', 'Map', 'Agencies', 'Mortgage', 'About the project' ],
		target: '/en/mortgage-calculator/',
	},
];

const readHeader = ( page ) =>
	page.getByRole( 'banner' ).evaluate( ( header ) => ( {
		height: header.getBoundingClientRect().height,
		sideScroll:
			document.documentElement.scrollWidth -
			document.documentElement.clientWidth,
	} ) );

for ( const site of SITES ) {
	const { path, open, close, menu, language, links, target } = site;

	test( `the header of ${ path } is one row at every width`, async ( {
		page,
	} ) => {
		for ( const width of [
			320, 375, 599, 600, 767, 768, 960, 1024, 1280, 1440,
		] ) {
			await test.step( `${ width } px`, async () => {
				await page.setViewportSize( { width, height: 812 } );
				await page.goto( path );
				const banner = page.getByRole( 'banner' );
				const { height, sideScroll } = await readHeader( page );

				expect( sideScroll ).toBeLessThanOrEqual( 0 );
				expect( height ).toBeLessThanOrEqual(
					width < 600 ? PHONE_HEIGHT : ROW_HEIGHT
				);
				await expect(
					banner.getByRole( 'link', { name: 'Real Estate Platform' } )
				).toBeInViewport( { ratio: 1 } );
				await expect(
					banner.getByLabel( language, { exact: true } )
				).toBeInViewport( { ratio: 1 } );

				const languages = banner
					.getByRole( 'navigation', { name: language, exact: true } )
					.getByRole( 'link' );
				await expect( languages ).toHaveCount( 2 );
				for ( const link of await languages.all() ) {
					const box = await link.boundingBox();
					expect( box.width ).toBeGreaterThanOrEqual( TOUCH_TARGET );
					expect( box.height ).toBeGreaterThanOrEqual( TOUCH_TARGET );
				}

				// Also the hidden ones: a button or a link that is not in the page would pass for hidden.
				const button = banner.getByRole( 'button', {
					name: open,
					includeHidden: true,
				} );
				await expect( button ).toHaveCount( 1 );

				if ( width < 600 ) {
					await expect( button ).toBeInViewport( { ratio: 1 } );
					const box = await button.boundingBox();
					expect( box.width ).toBeGreaterThanOrEqual( TOUCH_TARGET );
					expect( box.height ).toBeGreaterThanOrEqual( TOUCH_TARGET );

					for ( const name of links ) {
						const link = banner.getByRole( 'link', {
							name,
							exact: true,
							includeHidden: true,
						} );
						await expect( link ).toHaveCount( 1 );
						await expect( link ).toBeHidden();
					}
				} else {
					await expect( button ).toBeHidden();

					for ( const name of links ) {
						await expect(
							banner.getByRole( 'link', { name, exact: true } )
						).toBeInViewport( { ratio: 1 } );
					}
				}
			} );
		}
	} );

	test( `the header of ${ path } takes more rows for larger text and does not scroll sideways`, async ( {
		page,
	} ) => {
		for ( const width of [ 600, 768, 960 ] ) {
			await test.step( `${ width } px`, async () => {
				await page.setViewportSize( { width, height: 812 } );
				await page.goto( path );
				// What "zoom text only" of a browser does: every font size grows, lengths in px stay.
				// The sizes of the theme are in px, so a larger font size of the root would change nothing.
				await page.evaluate( ( scale ) => {
					const elements = [
						...document.querySelectorAll( 'body, body *' ),
					];
					const sizes = elements.map( ( element ) =>
						parseFloat(
							window.getComputedStyle( element ).fontSize
						)
					);
					elements.forEach( ( element, index ) =>
						element.style.setProperty(
							'font-size',
							`${ sizes[ index ] * scale }px`,
							'important'
						)
					);
				}, TEXT_SCALE );
				const banner = page.getByRole( 'banner' );
				const { height, sideScroll } = await readHeader( page );

				expect( sideScroll ).toBeLessThanOrEqual( 0 );
				// The text did grow: the header is higher than its one row.
				expect( height ).toBeGreaterThan( ROW_HEIGHT );
				for ( const name of links ) {
					await expect(
						banner.getByRole( 'link', { name, exact: true } )
					).toBeInViewport( { ratio: 1 } );
				}
			} );
		}
	} );

	test( `the languages of ${ path } come before the menu button on a phone`, async ( {
		page,
		browserName,
	} ) => {
		await page.setViewportSize( { width: 375, height: 812 } );
		await page.goto( path );
		const banner = page.getByRole( 'banner' );
		const button = banner.getByRole( 'button', { name: open } );
		const languages = banner
			.getByRole( 'navigation', { name: language, exact: true } )
			.getByRole( 'link' );

		const last = await languages.last().boundingBox();
		expect( last.x + last.width ).toBeLessThanOrEqual(
			( await button.boundingBox() ).x
		);

		// Only Chromium knows "reading-flow". In the HTML the button is before the languages.
		if ( browserName === 'chromium' ) {
			await banner
				.getByRole( 'link', { name: 'Real Estate Platform' } )
				.focus();

			for ( const next of [ ...( await languages.all() ), button ] ) {
				await page.keyboard.press( 'Tab' );
				await expect( next ).toBeFocused();
			}
		}
	} );

	test( `the menu button of ${ path } stays at the edge without the languages`, async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 375, height: 812 } );
		await page.goto( path );
		const banner = page.getByRole( 'banner' );
		const button = banner.getByRole( 'button', { name: open } );
		const { x } = await button.boundingBox();

		// The switcher is not there without Polylang and on a site with one language.
		await banner
			.getByRole( 'navigation', { name: language, exact: true } )
			.evaluate( ( switcher ) => switcher.remove() );

		expect( ( await button.boundingBox() ).x ).toBeCloseTo( x, 0 );
	} );

	test( `the menu of ${ path } works on a phone with the keyboard`, async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 375, height: 812 } );
		await page.goto( path );
		const button = page
			.getByRole( 'banner' )
			.getByRole( 'button', { name: open } );
		const dialog = page.getByRole( 'dialog', { name: menu, exact: true } );

		await test.step( 'Enter opens it and Escape closes it', async () => {
			await button.focus();
			await page.keyboard.press( 'Enter' );
			await expect( dialog ).toBeVisible();
			await expect( dialog.locator( ':focus' ) ).toHaveCount( 1 );
			await expect(
				dialog.getByRole( 'button', { name: close } )
			).toBeInViewport( { ratio: 1 } );

			await page.keyboard.press( 'Escape' );
			await expect( dialog ).toBeHidden();
			await expect( button ).toBeFocused();
		} );

		await test.step( 'its links are large enough and lead to the pages', async () => {
			await page.keyboard.press( 'Enter' );
			await expect( dialog.getByRole( 'link' ) ).toHaveText( links );

			for ( const link of await dialog.getByRole( 'link' ).all() ) {
				await expect( link ).toBeInViewport( { ratio: 1 } );
				const { height } = await link.boundingBox();
				expect( height ).toBeGreaterThanOrEqual( TOUCH_TARGET );
			}

			const link = dialog.getByRole( 'link', { name: links[ 3 ] } );
			await link.focus();
			await page.keyboard.press( 'Enter' );
			await expect( page ).toHaveURL( target );
		} );
	} );
}

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'the links of the menu are on a phone without a button', async ( {
		page,
	} ) => {
		await page.setViewportSize( { width: 375, height: 812 } );
		await page.goto( '/' );
		const banner = page.getByRole( 'banner' );

		await expect( banner.getByRole( 'button' ) ).toHaveCount( 0 );
		for ( const name of SITES[ 0 ].links ) {
			await expect(
				banner.getByRole( 'link', { name, exact: true } )
			).toBeInViewport( { ratio: 1 } );
		}
	} );
} );

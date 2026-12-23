import { readFileSync } from 'node:fs';

import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { PropertyPage } from './property-page.js';

const ENGLISH_CATALOG = '/en/properties/';

// What the photos of the generated properties show, in English.
const { categories } = JSON.parse(
	readFileSync( new URL( '../../data/photos.json', import.meta.url ) )
);
const ALTS = Object.values( categories ).map( ( { alt_en: alt } ) => alt );

// The names of the links for screen readers.
const UKRAINIAN = 'UA, Українська';
const ENGLISH = 'EN, English';

const languageLink = ( page, language ) =>
	page
		.getByRole( 'banner' )
		.getByRole( 'link', { name: language, exact: true } );

const switchTo = ( page, language ) => languageLink( page, language ).click();

for ( const [ path, group, current, other ] of [
	[ '/', 'Мова', UKRAINIAN, ENGLISH ],
	[ '/en/', 'Language', ENGLISH, UKRAINIAN ],
] ) {
	test( `the language switcher on ${ path } shows short labels`, async ( {
		page,
	} ) => {
		await page.goto( path );

		const links = page
			.getByRole( 'banner' )
			.getByLabel( group, { exact: true } )
			.getByRole( 'link' );
		await expect( links ).toHaveText( [ 'UA', 'EN' ] );
		await expect( languageLink( page, current ) ).toHaveAttribute(
			'aria-current',
			'true'
		);
		await expect( languageLink( page, other ) ).not.toHaveAttribute(
			'aria-current'
		);
	} );
}

test( 'the language switcher keeps the filters of the catalog and the property', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page );
	const total = await catalog.readTotal();

	// The panel changes the page without a load, and the links of the switcher must follow.
	await catalog.waitForScript();
	await catalog.type.selectOption( 'Будинок' );
	await expect.poll( () => catalog.readTotal() ).toBeLessThan( total );
	const houses = await catalog.readTotal();
	await catalog.rooms( '4+' ).check();
	await expect.poll( () => catalog.readTotal() ).toBeLessThan( houses );
	await catalog.expectBigHouses();

	const bigHouses = await catalog.readTotal();
	const prices = await catalog.readPrices();
	const original = await catalog.read( catalog.cards.first() );

	await switchTo( page, ENGLISH );
	const english = await CatalogPage.on( page, ENGLISH_CATALOG );

	await test.step( 'the English catalog has the same filters and properties', async () => {
		await expect( english.type.locator( 'option:checked' ) ).toHaveText(
			'House'
		);
		await expect( english.rooms( '4+' ) ).toBeChecked();
		await english.expectBigHouses();
		expect( await english.readTotal() ).toBe( bigHouses );
		expect( await english.readPrices() ).toEqual( prices );
	} );

	await test.step( 'an English property leads to the same one in Ukrainian', async () => {
		const property = await PropertyPage.open(
			english,
			english.cards.first()
		);
		await expect( property.type ).toHaveText( 'House' );

		await switchTo( page, UKRAINIAN );
		await expect( page ).toHaveURL( original.address );
		await expect( property.heading ).toHaveText( original.title );
	} );
} );

test( 'an English property shows its photos with English texts', async ( {
	page,
} ) => {
	const catalog = await CatalogPage.open( page, '', ENGLISH_CATALOG );
	const property = await PropertyPage.open(
		catalog,
		catalog.cardWithPhotos()
	);

	const text = new RegExp( `: (${ ALTS.join( '|' ) })$` );
	await expect( property.firstPhoto ).toHaveAccessibleName( text );

	await expect( property.photo( 1 ) ).toBeAttached();
	await property.firstPhoto.click();
	await property.nextPhoto.click();
	await expect( property.photo( 2 ) ).toHaveText( text );
	const photo = property.viewer.getByRole( 'img' );
	await expect( photo ).toBeVisible();
	expect( ALTS ).toContain( await photo.getAttribute( 'alt' ) );
} );

// The names of the links in the header and in the footer, and the title.
for ( const [ ukrainian, english ] of [
	[
		{ path: '/about/', title: 'Про проєкт', footer: 'Про проєкт' },
		{
			path: '/en/about-the-project/',
			title: 'About the project',
			footer: 'About the project',
		},
	],
	[
		{ path: '/agencies/', title: 'Агентства', footer: 'Агентствам' },
		{
			path: '/en/real-estate-agencies/',
			title: 'Agencies',
			footer: 'For agencies',
		},
	],
	[
		{ path: '/mortgage/', title: 'Іпотека' },
		{ path: '/en/mortgage-calculator/', title: 'Mortgage' },
	],
] ) {
	test( `the header, the footer and the languages lead to ${ ukrainian.path } and its translation`, async ( {
		page,
	} ) => {
		const link = ( landmark, name ) =>
			page
				.getByRole( landmark )
				.getByRole( 'link', { name, exact: true } );
		const expectPage = async ( { path, title } ) => {
			await expect( page ).toHaveURL( path );
			await expect(
				page.getByRole( 'heading', { level: 1 } )
			).toHaveText( title );
			// The header marks the page, and only it.
			await expect(
				page.getByRole( 'banner' ).locator( 'a[aria-current="page"]' )
			).toHaveText( [ title ] );
		};

		await page.goto( '/' );
		await link( 'banner', ukrainian.title ).click();
		await expectPage( ukrainian );

		await switchTo( page, ENGLISH );
		await expectPage( english );

		await page.goto( '/en/' );
		await link( 'banner', english.title ).click();
		await expectPage( english );

		await switchTo( page, UKRAINIAN );
		await expectPage( ukrainian );

		for ( const [ home, target ] of [
			[ '/', ukrainian ],
			[ '/en/', english ],
		] ) {
			if ( target.footer ) {
				await page.goto( home );
				await link( 'contentinfo', target.footer ).click();
				await expectPage( target );
			}
		}
	} );
}

// What WordPress itself prints, not the plugin or the theme: it needs its translation on the disk.
for ( const [ catalogPath, missingPath, strings ] of [
	[
		'/properties/',
		'/no-such-page/',
		{
			skipLink: 'Перейти до вмісту',
			notFound: /^Сторінку не знайдено/,
			area: /^\d+(,\d)? м²$/,
			areaFact: 'Площа',
			decimalPoint: ',',
		},
	],
	[
		ENGLISH_CATALOG,
		'/en/no-such-page/',
		{
			skipLink: 'Skip to content',
			notFound: /^Page not found/,
			area: /^\d+(\.\d)? m²$/,
			areaFact: 'Area',
			decimalPoint: '.',
		},
	],
] ) {
	test( `WordPress prints its texts and numbers in the language of ${ catalogPath }`, async ( {
		page,
	} ) => {
		const catalog = await CatalogPage.open( page, '', catalogPath );

		await expect(
			page.getByRole( 'link', { name: strings.skipLink, exact: true } )
		).toBeAttached();

		const areas = await catalog.cards
			.getByRole( 'listitem' )
			.filter( { hasText: '²' } )
			.allInnerTexts();
		expect( areas.length ).toBeGreaterThan( 0 );
		for ( const area of areas ) {
			expect( area.trim() ).toMatch( strings.area );
		}
		// Otherwise the loop above has told nothing about the decimal point.
		const card = catalog.cards
			.filter( { hasText: /\d[.,]\d\s[мm]²/ } )
			.first();
		await expect( card ).toBeVisible();

		await test.step( 'the numbers for programs do not follow the language', async () => {
			const property = await PropertyPage.open( catalog, card );
			const shown = await property.fact( strings.areaFact ).innerText();
			expect( shown ).toContain( strings.decimalPoint );

			const schema = await page
				.locator( 'script[type="application/ld+json"]' )
				.textContent();
			const [ , size ] = schema.match(
				/"floorSize":\{[^}]*"value":([^,}]+)/
			);
			expect( size ).toMatch( /^\d+\.\d$/ );
			expect( size.replace( '.', strings.decimalPoint ) ).toBe(
				shown.match( /[\d.,]+/ )[ 0 ]
			);

			for ( const slider of await property.calculator.sliders.all() ) {
				for ( const name of [ 'min', 'max', 'step', 'value' ] ) {
					expect(
						await slider.evaluate(
							( element, attribute ) => element[ attribute ],
							name
						)
					).toMatch( /^\d+(\.\d+)?$/ );
				}
			}
		} );

		await test.step( 'the page that does not exist has a title in the language', async () => {
			const response = await page.goto( missingPath );
			expect( response.status() ).toBe( 404 );
			await expect( page ).toHaveTitle( strings.notFound );
		} );
	} );
}

import { CatalogPage } from './catalog-page.js';
import { expect, test } from './fixtures.js';
import { HomePage } from './home-page.js';
import { pickStrings } from './strings.js';

/*
 * The AI mode of the search form. The parser is never called: every test answers for it, and a request that
 * no test has answered is stopped. The mode is offered only on a site with an API key, see the README.
 */
const PARSER = /\/mbre\/v1\/search\/parse/;

// What the catalog says about the phrase, by site language.
const NOTICES = {
	en: {
		parsed: /^Your request was turned into the filters below/,
		unrecognised: /^No filters were found in your request/,
		unavailable: /^The AI search is not available right now/,
		plain: /^Your request was searched as text\.$/,
		empty: /^Nothing to search by was found in your request/,
	},
	uk: {
		parsed: /^Ваш запит перетворено на фільтри нижче/,
		unrecognised: /^У вашому запиті не знайшлося фільтрів/,
		unavailable: /^AI-пошук зараз недоступний/,
		plain: /^Пошук виконано за текстом вашого запиту\.$/,
		empty: /^У вашому запиті не знайшлося, за чим шукати/,
	},
};

const PHRASE = 'двокімнатна квартира на Подолі до 90 тисяч';

const answerWith = ( body, status = 200, headers = {} ) => ( {
	status,
	headers,
	contentType: 'application/json',
	body: JSON.stringify( body ),
} );

const parsed = ( filters ) =>
	answerWith( { status: 'parsed', reason: null, lang: 'uk', filters } );

const fallback = ( reason, text ) =>
	answerWith( {
		status: 'fallback',
		reason,
		lang: 'uk',
		filters: text ? { text } : {},
	} );

// Answers for the parser and returns the requests it has got.
const stubParser = async ( page, answer ) => {
	const requests = [];

	await page.route( PARSER, async ( route ) => {
		requests.push( route.request() );
		await ( typeof answer === 'function'
			? answer( route )
			: route.fulfill( answer ) );
	} );

	return requests;
};

// Opens the home page in the AI mode. A site without a key has no such mode: only CI must have it.
const openAiMode = async ( page, path = '/' ) => {
	const home = await HomePage.open( page, path );

	if ( ! process.env.CI && ! ( await home.aiMode.count() ) ) {
		test.skip( true, 'The site has no API key, so no AI mode.' );
	}

	// A district the catalog can filter by, read while the classic fields are there.
	const option = home.district.locator( 'option:not([value=""])' ).first();
	home.firstDistrict = {
		id: Number( await option.getAttribute( 'value' ) ),
		name: ( await option.textContent() ).trim(),
	};

	await home.aiMode.click();
	await expect( home.aiMode ).toHaveAttribute( 'aria-pressed', 'true' );

	return home;
};

const readFilters = ( page ) =>
	Object.fromEntries(
		[ ...new URL( page.url() ).searchParams ].filter( ( [ name ] ) =>
			name.startsWith( 'mbre_' )
		)
	);

const expectNotice = async ( catalog, kind ) => {
	const notices = await pickStrings( catalog.page, NOTICES );
	await expect( catalog.form.getByText( notices[ kind ] ) ).toBeVisible();
	// The notice is the first thing in the panel, so the keyboard goes on from there.
	await expect( catalog.form ).toBeFocused();
};

test.beforeEach( async ( { page } ) => {
	await page.route( PARSER, ( route ) => route.abort() );
} );

test( 'a parsed phrase opens the catalog with its filters, which can be changed there', async ( {
	page,
} ) => {
	const home = await openAiMode( page );
	const district = home.firstDistrict;
	const requests = await stubParser(
		page,
		parsed( { district: district.id, rooms: 2, price_max: 90000 } )
	);

	await expect( home.note ).toBeVisible();
	await home.phrase.fill( PHRASE );
	await home.findButton.click();
	const catalog = await CatalogPage.on( page );

	await test.step( 'the parser was asked once, with the phrase and the language', async () => {
		expect( requests ).toHaveLength( 1 );
		expect( requests[ 0 ].method() ).toBe( 'POST' );
		expect( requests[ 0 ].postDataJSON() ).toEqual( {
			text: PHRASE,
			lang: 'uk',
		} );
	} );

	await test.step( 'the address is an ordinary one of the catalog', async () => {
		expect( readFilters( page ) ).toEqual( {
			mbre_district: String( district.id ),
			mbre_rooms: '2',
			mbre_price_max: '90000',
		} );
	} );

	await test.step( 'the panel shows what was understood', async () => {
		await expectNotice( catalog, 'parsed' );
		await expect( catalog.district.locator( 'option:checked' ) ).toHaveText(
			district.name
		);
		await expect( catalog.twoRooms ).toBeChecked();
		// A price that is not in the list of the catalog is an option now.
		await expect( catalog.price ).toHaveValue( '90000' );
		await expect( catalog.price.locator( 'option:checked' ) ).toHaveText(
			/90\s000/
		);
	} );

	await test.step( 'a changed filter removes the notice and keeps the others', async () => {
		const notices = await pickStrings( page, NOTICES );
		await catalog.rooms( '3' ).check();
		await expect( page ).toHaveURL(
			( url ) => url.searchParams.get( 'mbre_rooms' ) === '3'
		);
		await expect( catalog.form.getByText( notices.parsed ) ).toBeHidden();
		await expect( catalog.price ).toHaveValue( '90000' );
	} );

	await test.step( 'a reload does not repeat the notice', async () => {
		const notices = await pickStrings( page, NOTICES );
		await page.reload();
		await expect( catalog.price ).toHaveValue( '90000' );
		await expect( catalog.form.getByText( notices.parsed ) ).toBeHidden();
	} );
} );

test( 'the answer of the parser is not trusted', async ( { page } ) => {
	const home = await openAiMode( page );
	const text = '<img src=x onerror="document.title=1"> Поділ';

	await stubParser(
		page,
		parsed( {
			rooms: 7,
			price_max: '90000',
			price_min: -5,
			floor_min: 3.5,
			area_max: 60.4,
			sort: 'price-asc',
			page: 9,
			agency_id: 1,
			text,
			'"><script>': 1,
		} )
	);
	await home.phrase.fill( PHRASE );
	await home.findButton.click();
	const catalog = await CatalogPage.on( page );

	expect( readFilters( page ) ).toEqual( {
		mbre_area_max: '61',
		mbre_text: text,
	} );
	await expect( catalog.text ).toHaveValue( text );
	await expect( catalog.areaTo ).toHaveValue( '61' );
	await expect( page.locator( 'img[src="x"]' ) ).toHaveCount( 0 );
	expect( await page.title() ).not.toBe( '1' );
} );

for ( const [ reason, notice ] of [
	[ 'nothing_recognised', 'unrecognised' ],
	[ 'timeout', 'unavailable' ],
	[ 'provider_error', 'unavailable' ],
	[ 'invalid_answer', 'unavailable' ],
	[ 'unavailable', 'unavailable' ],
	[ 'not_configured', 'unavailable' ],
] ) {
	test( `a phrase that was not parsed (${ reason }) is searched as text`, async ( {
		page,
	} ) => {
		const home = await openAiMode( page );
		// The parser sends the phrase back cleaned.
		await stubParser( page, fallback( reason, 'квартира на подолі' ) );

		await home.phrase.fill( '  Квартира   на Подолі ' );
		await home.phrase.press( 'Enter' );
		const catalog = await CatalogPage.on( page );

		expect( readFilters( page ) ).toEqual( {
			mbre_text: 'квартира на подолі',
		} );
		await expect( catalog.text ).toHaveValue( 'квартира на подолі' );
		await expectNotice( catalog, notice );
	} );
}

test( 'a phrase without words opens the whole catalog', async ( { page } ) => {
	const home = await openAiMode( page );
	await stubParser( page, fallback( 'nothing_recognised' ) );

	await home.phrase.fill( '!!!' );
	await home.findButton.click();
	const catalog = await CatalogPage.on( page );

	expect( readFilters( page ) ).toEqual( {} );
	await expectNotice( catalog, 'empty' );
} );

for ( const [ name, answer, notice ] of [
	[
		'a parsed answer without a filter the catalog takes',
		parsed( { rooms: 9, sort: 'price-asc' } ),
		'plain',
	],
	[
		'a phrase the parser refuses',
		answerWith( { code: 'rest_invalid_param' }, 400 ),
		'plain',
	],
	[
		'a fallback that has lost the phrase',
		fallback( 'timeout' ),
		'unavailable',
	],
] ) {
	test( `${ name } searches the phrase as typed and says only what is true`, async ( {
		page,
	} ) => {
		const home = await openAiMode( page );
		await stubParser( page, answer );

		await home.phrase.fill( PHRASE );
		await home.findButton.click();
		const catalog = await CatalogPage.on( page );

		expect( readFilters( page ) ).toEqual( { mbre_text: PHRASE } );
		await expectNotice( catalog, notice );
	} );
}

test( 'the English home page asks in English and opens the English catalog', async ( {
	page,
} ) => {
	const home = await openAiMode( page, '/en/' );
	const requests = await stubParser(
		page,
		parsed( { district: home.firstDistrict.id, price_min: 45000 } )
	);

	await home.phrase.fill( 'in the first district from 45,000' );
	await home.findButton.click();
	const catalog = await CatalogPage.on( page, '/en/properties/' );

	expect( requests[ 0 ].postDataJSON().lang ).toBe( 'en' );
	expect( readFilters( page ) ).toEqual( {
		mbre_district: String( home.firstDistrict.id ),
		mbre_price_min: '45000',
	} );
	await expectNotice( catalog, 'parsed' );
	await expect( catalog.district.locator( 'option:checked' ) ).toHaveText(
		home.firstDistrict.name
	);
	await expect( catalog.priceFrom ).toHaveValue( '45000' );
} );

test( 'a parser that does not answer in ten seconds is not waited for', async ( {
	page,
} ) => {
	const home = await openAiMode( page );
	const requests = await stubParser( page, () => new Promise( () => {} ) );

	// The wait of ten seconds takes a moment here; every other timer of the page is left alone. A clock
	// set by Playwright would stay for the catalog page and break its scripts.
	await page.evaluate( () => {
		const { setTimeout: wait } = window;
		window.mbreWaits = [];
		window.setTimeout = ( callback, delay, ...rest ) => {
			window.mbreWaits.push( delay );
			return wait( callback, delay === 10000 ? 500 : delay, ...rest );
		};
	} );
	await home.phrase.fill( PHRASE );
	await home.findButton.click();
	await expect.poll( () => requests.length ).toBe( 1 );
	await expect( home.request ).toHaveAttribute( 'aria-busy', 'true' );
	expect( await page.evaluate( () => window.mbreWaits ) ).toContain( 10000 );

	const catalog = await CatalogPage.on( page );

	expect( readFilters( page ) ).toEqual( { mbre_text: PHRASE } );
	await expectNotice( catalog, 'unavailable' );
} );

test( 'a refusal for too many requests says when to try again and offers the plain search', async ( {
	page,
} ) => {
	const home = await openAiMode( page );
	const requests = await stubParser(
		page,
		answerWith(
			{ code: 'mbre_too_many_requests', data: { status: 429 } },
			429,
			{ 'Retry-After': '40' }
		)
	);

	await home.phrase.fill( PHRASE );
	await home.findButton.click();

	await expect( home.status ).toHaveText( home.strings.limited );
	// A screen reader holds back what changes inside a busy element.
	await expect( home.request.getByRole( 'status' ) ).toHaveCount( 0 );
	await expect( home.request ).toHaveAttribute( 'aria-busy', 'false' );
	await expect( home.findButton ).toHaveAttribute( 'aria-disabled', 'false' );
	await expect( home.phrase ).toHaveValue( PHRASE );
	expect( new URL( page.url() ).pathname ).toBe( '/' );

	// The visitor may also try again.
	await home.findButton.click();
	await expect.poll( () => requests.length ).toBe( 2 );
	await expect( home.plainSearch ).toBeVisible();

	await home.plainSearch.click();
	const catalog = await CatalogPage.on( page );
	const notices = await pickStrings( page, NOTICES );

	expect( readFilters( page ) ).toEqual( { mbre_text: PHRASE } );
	await expect( catalog.text ).toHaveValue( PHRASE );
	// The visitor has chosen the plain search: nothing to explain.
	await expect( catalog.form.getByText( notices.unavailable ) ).toBeHidden();
} );

for ( const [ name, answer ] of [
	[ 'no connection', ( route ) => route.abort() ],
	[ 'an error of the server', answerWith( { code: 'internal' }, 500 ) ],
	[ 'an answer that is not JSON', { status: 200, body: '<html>' } ],
	[ 'an answer without a status', answerWith( [ 'parsed' ] ) ],
] ) {
	test( `with ${ name } the phrase is searched as text`, async ( {
		page,
	} ) => {
		const home = await openAiMode( page );
		await stubParser( page, answer );

		await home.phrase.fill( PHRASE );
		await home.findButton.click();
		const catalog = await CatalogPage.on( page );

		expect( readFilters( page ) ).toEqual( { mbre_text: PHRASE } );
		await expectNotice( catalog, 'unavailable' );
	} );
}

test( 'the form waits for the answer without a second request, and Back returns a working form', async ( {
	page,
} ) => {
	const home = await openAiMode( page );
	let release;
	const held = new Promise( ( resolve ) => {
		release = resolve;
	} );
	const requests = await stubParser( page, async ( route ) => {
		await held;
		await route.fulfill( parsed( { rooms: 2 } ) );
	} );

	await home.phrase.fill( PHRASE );
	await home.findButton.click();

	await expect( home.request ).toHaveAttribute( 'aria-busy', 'true' );
	await expect( home.status ).toHaveText( home.strings.pending );
	await expect( home.findButton ).toHaveAttribute( 'aria-disabled', 'true' );
	// The phrase stays readable, and the page is not blocked.
	await expect( home.phrase ).toHaveValue( PHRASE );
	await expect( home.phrase ).toHaveJSProperty( 'readOnly', true );

	// By force: Playwright itself would wait until the button is enabled again.
	await home.findButton.click( { force: true } );
	await home.phrase.press( 'Enter' );
	expect( requests ).toHaveLength( 1 );

	await test.step( 'the mode cannot be left while the parser reads', async () => {
		await expect( home.classicMode ).toHaveAttribute(
			'aria-disabled',
			'true'
		);
		// Playwright itself would wait for the button to be enabled.
		await home.classicMode.click( { force: true } );
		await expect( home.aiMode ).toHaveAttribute( 'aria-pressed', 'true' );
		await expect( home.phrase ).toBeVisible();
	} );

	await test.step( 'only a page restored from the cache stops waiting', async () => {
		const show = ( persisted ) =>
			page.evaluate(
				( isPersisted ) =>
					window.dispatchEvent(
						new window.PageTransitionEvent( 'pageshow', {
							persisted: isPersisted,
						} )
					),
				persisted
			);

		// The event of a usual load, which may come after a quick visitor has sent a phrase.
		await show( false );
		await expect( home.request ).toHaveAttribute( 'aria-busy', 'true' );
		await home.findButton.click( { force: true } );
		expect( requests ).toHaveLength( 1 );

		await show( true );
		await expect( home.request ).toHaveAttribute( 'aria-busy', 'false' );
		await expect( home.status ).toBeEmpty();
	} );

	release();
	const catalog = await CatalogPage.on( page );
	await expect( catalog.twoRooms ).toBeChecked();
	expect( requests ).toHaveLength( 1 );

	await page.goBack();
	await expect( home.modes ).toBeVisible();
	await home.aiMode.click();
	await expect( home.request ).toHaveAttribute( 'aria-busy', 'false' );
	await expect( home.status ).toBeEmpty();
} );

test( 'the modes are switched and a phrase is sent from the keyboard', async ( {
	page,
} ) => {
	const home = await HomePage.open( page );
	test.skip(
		! process.env.CI && ! ( await home.modes.count() ),
		'The site has no API key, so no AI mode.'
	);
	await stubParser( page, parsed( { rooms: 2 } ) );

	await expect( home.classicMode ).toHaveAttribute( 'aria-pressed', 'true' );
	await expect( home.aiMode ).toHaveAttribute( 'aria-pressed', 'false' );
	await expect( home.text ).toBeVisible();

	await home.aiMode.focus();
	await page.keyboard.press( 'Space' );
	await expect( home.aiMode ).toHaveAttribute( 'aria-pressed', 'true' );
	await expect( home.aiMode ).toBeFocused();
	// The classic fields are gone, also for the keyboard: the phrase is the next stop.
	await expect( home.text ).toBeHidden();
	await page.keyboard.press( 'Tab' );
	await expect( home.phrase ).toBeFocused();

	await test.step( 'an empty phrase is not sent', async () => {
		await page.keyboard.press( 'Enter' );
		expect( new URL( page.url() ).pathname ).toBe( '/' );
		await expect( home.status ).toBeEmpty();
	} );

	await test.step( 'an example fills the field and can be changed', async () => {
		const example = home.examples.first();
		const text = ( await example.textContent() ).trim();
		await example.focus();
		await page.keyboard.press( 'Enter' );
		await expect( home.phrase ).toHaveValue( text );
		await expect( home.phrase ).toBeFocused();
	} );

	await test.step( 'the classic mode comes back with its fields', async () => {
		await home.classicMode.focus();
		await page.keyboard.press( 'Enter' );
		await expect( home.text ).toBeVisible();
		await expect( home.phrase ).toBeHidden();
		await home.aiMode.click();
	} );

	await home.phrase.press( 'Enter' );
	const catalog = await CatalogPage.on( page );
	await expect( catalog.twoRooms ).toBeChecked();
} );

test.describe( 'on a phone', () => {
	test.use( { viewport: { width: 375, height: 812 } } );

	test( 'the AI mode fits the screen and the catalog opens its filters', async ( {
		page,
	} ) => {
		const home = await openAiMode( page );
		await stubParser( page, parsed( { rooms: 2, price_max: 90000 } ) );

		const overflow = () =>
			page.evaluate( () => {
				const { clientWidth, scrollWidth } = document.documentElement;
				return scrollWidth - clientWidth;
			} );
		expect( await overflow() ).toBeLessThanOrEqual( 0 );

		for ( const control of [
			home.aiMode,
			home.classicMode,
			home.phrase,
			home.findButton,
			...( await home.examples.all() ),
		] ) {
			const box = await control.boundingBox();
			expect( box.height ).toBeGreaterThanOrEqual( 44 );
			expect( box.x + box.width ).toBeLessThanOrEqual( 375 );
		}

		await home.phrase.fill( PHRASE );
		await home.findButton.click();
		const catalog = await CatalogPage.on( page );

		await expectNotice( catalog, 'parsed' );
		// The filters that were understood are in sight, not behind the button.
		await expect( catalog.moreFilters( 2 ) ).toHaveAttribute(
			'aria-expanded',
			'true'
		);
		await expect( catalog.price ).toBeVisible();
		expect( await overflow() ).toBeLessThanOrEqual( 0 );
	} );
} );

test.describe( 'without JavaScript', () => {
	test.use( { javaScriptEnabled: false } );

	test( 'the form has no switch and searches by its fields', async ( {
		page,
	} ) => {
		const home = await HomePage.open( page );

		await expect( home.modes ).toBeHidden();
		await expect( home.phrase ).toBeHidden();
		await home.text.fill( 'Поділ' );
		await home.searchButton.click();
		const catalog = await CatalogPage.on( page );

		// A plain form also sends its empty lists.
		expect( readFilters( page ).mbre_text ).toBe( 'Поділ' );
		await expect( catalog.text ).toHaveValue( 'Поділ' );
	} );
} );

import { EditorPage } from './editor-page.js';
import { expect, test } from './fixtures.js';

const password = process.env.E2E_ADMIN_PASSWORD;

// Such as "$158 500". The space may be one that does not break the line.
const toPrice = ( number ) =>
	new RegExp(
		`\\$${ number.toLocaleString( 'en-US' ).replaceAll( ',', '\\s' ) }`
	);

// Drawing the previews takes a few requests to the server, which answers other tests at the same time.
const PREVIEW = { timeout: 15_000 };

const LOCAL_HOSTS = [ '127.0.0.1', 'localhost' ];

test.setTimeout( 60_000 );

// In GitHub Actions a missing password or another host is an error, not a reason to skip: the test itself
// checks both.
test.skip(
	! password && ! process.env.CI,
	'Changes a property, so it needs a site made for the tests and E2E_ADMIN_PASSWORD.'
);
// The password may be left in the shell from an earlier run.
test.skip(
	( { baseURL } ) =>
		! LOCAL_HOSTS.includes( new URL( baseURL ).hostname ) &&
		! process.env.CI,
	'Changes a property, so it runs only on a site at 127.0.0.1 or localhost.'
);
test.skip(
	( { browserName } ) => browserName !== 'chromium',
	'Two browsers would change the same property at the same time.'
);

test( 'the preview of the grid on an English page shows English properties', async ( {
	page,
	baseURL,
} ) => {
	expect( password, 'E2E_ADMIN_PASSWORD has to be set' ).toBeTruthy();
	expect( LOCAL_HOSTS, 'E2E_BASE_URL has to be a local site' ).toContain(
		new URL( baseURL ).hostname
	);

	await EditorPage.logIn( page, password );
	const editor = await EditorPage.openNewPage( page, 'en' );
	await editor.addBlocks( [ 'mbre/property-grid', { count: 3 } ] );

	const links = editor
		.block( 'mbre/property-grid' )
		.getByRole( 'article' )
		.getByRole( 'heading' )
		.getByRole( 'link' );
	await expect( links ).toHaveCount( 3, PREVIEW );
	for ( const link of await links.all() ) {
		await expect( link ).toHaveAttribute( 'href', /\/en\/property\// );
	}
} );

test( 'an editor changes the price, and the previews of the blocks follow without a page load', async ( {
	page,
	baseURL,
} ) => {
	expect( password, 'E2E_ADMIN_PASSWORD has to be set' ).toBeTruthy();
	expect( LOCAL_HOSTS, 'E2E_BASE_URL has to be a local site' ).toContain(
		new URL( baseURL ).hostname
	);

	// The oldest property is on the last page of the catalog, where no other test looks. In Ukrainian, not a sold one:
	// it has no calculator.
	const response = await page.request.get(
		'/wp-json/wp/v2/properties?lang=uk&order=asc&per_page=20&_fields=id,meta'
	);
	const properties = await response.json();
	const { id, meta } = properties.find(
		( property ) => ! property.meta.mbre_sold
	);
	const oldPrice = meta.mbre_price;
	const newPrice = oldPrice + 1000;

	await EditorPage.logIn( page, password );
	const editor = await EditorPage.open( page, id );
	const card = editor.block( 'mbre/property-card' );
	const summary = editor.block( 'mbre/property-summary' );
	const payment = editor.monthlyPayment;
	let oldPayment;

	await test.step( 'the previews show the saved price', async () => {
		await editor.addBlocks(
			[ 'mbre/property-card' ],
			[ 'mbre/property-summary', { part: 'price' } ],
			[ 'mbre/mortgage-calculator' ]
		);
		await expect( card ).toContainText( toPrice( oldPrice ), PREVIEW );
		await expect( summary ).toContainText( toPrice( oldPrice ), PREVIEW );
		await expect( payment ).toHaveText( /^\$\d/, PREVIEW );
		oldPayment = await payment.innerText();
	} );

	await test.step( 'after saving they show the new one', async () => {
		// A page load would remove the mark.
		await page.evaluate( () => ( window.isMarked = true ) );
		await editor.openDetails();
		await expect( editor.price ).toHaveValue( `${ oldPrice }` );
		await editor.price.fill( `${ newPrice }` );
		const saved = await editor.save( id );
		expect( saved.status(), 'Answer to the save request' ).toBe( 200 );

		await expect( card ).toContainText( toPrice( newPrice ), PREVIEW );
		await expect( summary ).toContainText( toPrice( newPrice ), PREVIEW );
		await expect( payment ).not.toHaveText( oldPayment, PREVIEW );
		expect( await page.evaluate( () => window.isMarked ) ).toBe( true );
	} );

	await test.step( 'the price is still there after a page load', async () => {
		await page.reload();
		await editor.waitUntilReady();
		await editor.openDetails();
		await expect( editor.price ).toHaveValue( `${ newPrice }` );
	} );
} );

test( 'the canvas of the site editor is not wider than its window', async ( {
	page,
	baseURL,
} ) => {
	expect( password, 'E2E_ADMIN_PASSWORD has to be set' ).toBeTruthy();
	expect( LOCAL_HOSTS, 'E2E_BASE_URL has to be a local site' ).toContain(
		new URL( baseURL ).hostname
	);

	await EditorPage.logIn( page, password );
	// The template of the home page. Its header is the fullest row: the name of the site, the menu and the languages.
	await page.goto(
		'/wp/wp-admin/site-editor.php?p=%2Fwp_template%2Fmb-real-estate-theme%2F%2Ffront-page&canvas=edit'
	);
	const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
	// The server draws the language switcher after the rest of the header is there.
	await expect(
		canvas.getByText( 'English', { exact: true } ).first()
	).toBeVisible( PREVIEW );

	const sideScroll = await canvas
		.locator( 'html' )
		.evaluate(
			( { scrollWidth, clientWidth } ) => scrollWidth - clientWidth
		);
	expect( sideScroll ).toBe( 0 );
} );

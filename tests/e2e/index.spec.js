import { EditorPage } from './editor-page.js';
import { expect, test } from './fixtures.js';
import { IndexPage } from './index-page.js';

const password = process.env.E2E_ADMIN_PASSWORD;

const LOCAL_HOSTS = [ '127.0.0.1', 'localhost' ];

// Made up: a rebuild on this site is one step, too short to be caught in the middle.
const INDEX = /\/mbre\/v1\/index(\?|$)/;
const START = /\/mbre\/v1\/index\/rebuild(\?|$)/;
const STEP = /\/mbre\/v1\/index\/rebuild\/step(\?|$)/;

const STATUS = {
	summary: { status: 'good', label: 'Fine', paragraphs: [] },
	published: 97000,
	rows: 97000,
	is_matching: true,
	last_rebuild: null,
	running: null,
	problems: [],
};

const getProgress = ( processed ) => ( {
	token: '6f1c1c39-5c55-4b0e-9e43-0b7e4f0a7f11',
	processed,
	total: 97000,
	is_done: processed === 97000,
} );

// Answers a request only when the test says so.
const hold = async ( page, url, json ) => {
	let release;
	const isReleased = new Promise( ( resolve ) => ( release = resolve ) );
	await page.route( url, async ( route ) => {
		await isReleased;
		await route.fulfill( { json } );
	} );

	return release;
};

test.setTimeout( 60_000 );

// The same rules as in editor.spec.js: in GitHub Actions a missing password or another host is an error.
test.skip(
	! password && ! process.env.CI,
	'Rebuilds the index, so it needs a site made for the tests and E2E_ADMIN_PASSWORD.'
);
test.skip(
	( { baseURL } ) =>
		! LOCAL_HOSTS.includes( new URL( baseURL ).hostname ) &&
		! process.env.CI,
	'Rebuilds the index, so it runs only on a site at 127.0.0.1 or localhost.'
);
test.skip(
	( { browserName } ) => browserName !== 'chromium',
	'Two browsers would stop the rebuild of each other.'
);

test.beforeEach( async ( { page, baseURL } ) => {
	expect( password, 'E2E_ADMIN_PASSWORD has to be set' ).toBeTruthy();
	expect( LOCAL_HOSTS, 'E2E_BASE_URL has to be a local site' ).toContain(
		new URL( baseURL ).hostname
	);
	await EditorPage.logIn( page, password );
} );

test( 'an administrator rebuilds the index', async ( { page } ) => {
	const index = await IndexPage.open( page );
	await expect( index.published ).toHaveText( /^[1-9]\d*$/ );

	const start = page.waitForRequest( START );
	await index.rebuildButton.click();
	await expect( index.root ).toContainText( 'The index is rebuilt.', {
		timeout: 30_000,
	} );
	// Never by force without being asked.
	expect( ( await start ).postDataJSON() ).toEqual( { force: false } );

	await expect( index.rows ).toHaveText( await index.published.innerText() );
	// A keyboard user goes on from the same place.
	await expect( index.rebuildButton ).toBeFocused();
	await expect( index.rebuildButton ).toBeEnabled();
} );

test( 'a rebuild of somebody else is replaced on purpose, and an error is shown as text', async ( {
	page,
} ) => {
	let sent;
	const running = {
		processed: 4,
		total: 10,
		is_background: false,
		is_abandoned: false,
	};
	await page.route( INDEX, ( route ) =>
		route.fulfill( { json: { ...STATUS, running } } )
	);
	await page.route( START, ( route ) => {
		sent = route.request().postDataJSON();

		return route.fulfill( {
			status: 500,
			json: {
				code: 'mbre_index_rebuild_failed',
				message: 'The index could not be rebuilt.',
				data: { status: 500, details: 'Table <b>full</b>' },
			},
		} );
	} );

	const index = await IndexPage.open( page );
	await expect( index.root ).toContainText( '4 of 10 properties' );
	await index.startOverButton.click();

	await expect( index.root ).toContainText( 'Table <b>full</b>' );
	await expect( index.alert ).toContainText( 'could not be rebuilt' );
	expect( sent ).toEqual( { force: true } );
	await expect( index.startOverButton ).toBeFocused();
} );

test( 'the page never shows or announces an outdated state', async ( {
	page,
} ) => {
	const warning = 'different numbers of properties';
	await page.route( INDEX, ( route ) =>
		route.fulfill( {
			json: { ...STATUS, rows: 96000, is_matching: false },
		} )
	);
	await page.route( START, ( route ) =>
		route.fulfill( { json: getProgress( 0 ) } )
	);
	const finishStep = await hold( page, STEP, getProgress( 97000 ) );

	const index = await IndexPage.open( page );
	await expect( index.root ).toContainText( warning );
	await expect( index.published ).toHaveText( '97,000' );

	await test.step( 'the warning stays during the rebuild', async () => {
		await index.rebuildButton.click();
		await expect( index.root ).toContainText( '0 of 97,000 properties' );
		await expect( index.root ).toContainText( warning );
		await expect( index.root ).not.toContainText( 'Fine' );
		await expect( index.announcement ).toContainText(
			'The rebuild has started.'
		);
	} );

	await test.step( 'after it nothing old is shown until the new state is there', async () => {
		// The route added last wins.
		const sendStatus = await hold( page, INDEX, STATUS );
		finishStep();
		await expect( index.root ).toContainText( 'The index is rebuilt.' );
		await expect( index.root ).not.toContainText( warning );
		await expect( index.rebuildButton ).toBeDisabled();
		await expect( index.refreshButton ).toBeDisabled();

		sendStatus();
		await expect( index.root ).toContainText( 'Fine' );
		await expect( index.root ).not.toContainText( warning );
		await expect( index.announcement ).toContainText(
			'The index is rebuilt.'
		);
		await expect( index.rebuildButton ).toBeFocused();
	} );

	await test.step( 'a second refresh waits for the first one', async () => {
		const sendStatus = await hold( page, INDEX, STATUS );
		await index.refreshButton.click();
		await expect( index.refreshButton ).toBeDisabled();
		await expect( index.rebuildButton ).toBeDisabled();

		sendStatus();
		await expect( index.refreshButton ).toBeEnabled();
		await expect( index.root ).not.toContainText( 'The index is rebuilt.' );
	} );
} );

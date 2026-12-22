import { EditorPage } from './editor-page.js';
import { expect, test } from './fixtures.js';
import { IndexPage } from './index-page.js';

const password = process.env.E2E_ADMIN_PASSWORD;

const LOCAL_HOSTS = [ '127.0.0.1', 'localhost' ];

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

	await index.rebuildButton.click();
	await expect( index.root ).toContainText( 'The index is rebuilt.', {
		timeout: 30_000,
	} );

	await expect( index.rows ).toHaveText( await index.published.innerText() );
	// A keyboard user goes on from the same place.
	await expect( index.rebuildButton ).toBeFocused();
	await expect( index.rebuildButton ).toBeEnabled();
} );

// The answers are made up here: a rebuild on this site is too short to be caught in the middle.
test( 'a rebuild of somebody else is replaced on purpose, and an error is shown as text', async ( {
	page,
} ) => {
	let sent;
	await page.route( /\/mbre\/v1\/index(\?|$)/, ( route ) =>
		route.fulfill( {
			json: {
				summary: { status: 'good', label: 'Fine', paragraphs: [] },
				published: 10,
				rows: 10,
				is_matching: true,
				last_rebuild: null,
				running: {
					processed: 4,
					total: 10,
					is_background: false,
					is_abandoned: false,
				},
				problems: [],
			},
		} )
	);
	await page.route( /\/mbre\/v1\/index\/rebuild(\?|$)/, ( route ) => {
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
	expect( sent ).toEqual( { force: true } );
	await expect( index.startOverButton ).toBeFocused();
} );

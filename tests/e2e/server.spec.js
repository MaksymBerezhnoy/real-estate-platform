import { readdirSync } from 'node:fs';

import { expect, test } from './fixtures.js';

const PLUGIN = 'app/plugins/mb-real-estate';
const sources = readdirSync(
	new URL( `../../web/${ PLUGIN }/src/`, import.meta.url ),
	{ recursive: true }
).filter( ( file ) => file.endsWith( '.php' ) );

test( 'the bootstrap of the PHP tests does nothing when it is opened by its address', async ( {
	request,
} ) => {
	const response = await request.get(
		'/app/plugins/mb-real-estate/tests/bootstrap.php'
	);

	// 200 means that the file is there: without it the site answers with its own 404 page.
	expect( response.status() ).toBe( 200 );
	expect( await response.text() ).toBe( '' );
} );

test( 'a class of the plugin does nothing when it is opened by its address', async ( {
	request,
} ) => {
	const answers = {};

	for ( const file of sources ) {
		const response = await request.get( `/${ PLUGIN }/src/${ file }` );
		answers[ file ] = [ response.status(), await response.text() ];
	}

	expect( sources.length ).toBeGreaterThan( 0 );
	// An error would be a 500, or a text with the path on the server when PHP shows errors.
	expect( answers ).toEqual(
		Object.fromEntries( sources.map( ( file ) => [ file, [ 200, '' ] ] ) )
	);
} );

import { readdirSync } from 'node:fs';

import { expect, test } from './fixtures.js';

const PLUGIN = '/app/plugins/mb-real-estate';
const THEME = '/app/themes/mb-real-estate-theme';

// Every class of the plugin, and one file of each other kind. DirectAccessTest looks into all of them.
const files = readdirSync(
	new URL( `../../web${ PLUGIN }/src/`, import.meta.url ),
	{ recursive: true }
)
	.filter( ( file ) => file.endsWith( '.php' ) )
	.map( ( file ) => `${ PLUGIN }/src/${ file }` )
	.concat(
		`${ PLUGIN }/mb-real-estate.php`,
		`${ PLUGIN }/uninstall.php`,
		`${ PLUGIN }/build/property-grid/render.php`,
		`${ THEME }/functions.php`,
		`${ THEME }/patterns/header.php`
	);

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

test( 'a file of the plugin or the theme does nothing when it is opened by its address', async ( {
	request,
} ) => {
	const answers = {};

	for ( const file of files ) {
		const response = await request.get( file );
		answers[ file ] = [ response.status(), await response.text() ];
	}

	// An error would be a 500, or a text with the path on the server when PHP shows errors.
	expect( answers ).toEqual(
		Object.fromEntries( files.map( ( file ) => [ file, [ 200, '' ] ] ) )
	);
} );

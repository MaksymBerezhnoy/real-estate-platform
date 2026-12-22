import { expect, test } from './fixtures.js';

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

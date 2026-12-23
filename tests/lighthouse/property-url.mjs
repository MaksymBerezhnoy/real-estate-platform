// Prints the address of the first property with a photo in a catalog, such as https://example.org/en/properties/.
const [ , , catalog ] = process.argv;

const response = await fetch( catalog );
const cards = ( await response.text() ).split( '<article' ).slice( 1 );
const card = cards.find( ( html ) => html.includes( '<img' ) );
const [ , url ] = card?.match( /href="([^"]+)"/ ) ?? [];

if ( ! url ) {
	throw new Error( `No property with a photo in ${ catalog }` );
}

process.stdout.write( url );

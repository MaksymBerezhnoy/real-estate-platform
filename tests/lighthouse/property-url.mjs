// Prints the address of the first property in the catalog that has a photo.
const [ , , site ] = process.argv;

const response = await fetch( new URL( '/properties/', site ) );
const cards = ( await response.text() ).split( '<article' ).slice( 1 );
const card = cards.find( ( html ) => html.includes( '<img' ) );
const [ , url ] = card?.match( /href="([^"]+)"/ ) ?? [];

if ( ! url ) {
	throw new Error( `No property with a photo in the catalog of ${ site }` );
}

process.stdout.write( url );

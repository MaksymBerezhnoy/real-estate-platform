<?php
// A new process that compiles much code and runs it once, as a request without a cache of compiled code.
$code = '';
for ( $i = 0; $i < 6000; $i++ ) {
	$code .= "function mbre_f_$i( \$value, \$list = array() ) { if ( \$value ) { \$list[] = \$value . '-$i'; } foreach ( \$list as \$key => \$item ) { \$list[ \$key ] = array( 'name' => strtoupper( \$item ), 'size' => strlen( \$item ) ); } return \$list; }\n";
}
eval( $code );
$all = array();
for ( $i = 0; $i < 6000; $i++ ) { $all[] = ( "mbre_f_$i" )( "item $i" ); }
if ( 'mixed' === ( $argv[1] ?? '' ) ) {
	$html = '';
	for ( $i = 0; $i < 40000; $i++ ) { $html .= sprintf( '<a href="/%s/">%s</a>', md5( (string) $i ), htmlspecialchars( "Item & $i" ) ); }
	preg_replace_callback( '/href="([^"]*)"/', static fn( $m ) => strtoupper( $m[1] ), $html );
}

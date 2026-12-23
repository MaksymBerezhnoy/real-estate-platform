<?php
// php loop.php 8 command...: runs the command again and again, prints the time of each in ms.
$command = implode( ' ', array_map( 'escapeshellarg', array_slice( $argv, 2 ) ) );
for ( $i = 0; $i < (int) $argv[1]; $i++ ) {
	$start = hrtime( true );
	exec( "$command 2>&1", $out, $status );
	if ( $status ) { fwrite( STDERR, implode( "\n", $out ) ); exit( 1 ); }
	echo ( hrtime( true ) - $start ) / 1e6 . "\n";
}

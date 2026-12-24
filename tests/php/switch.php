<?php
function kind( $v ) {
	$out = '';
	switch ( $v ) {
		case 1:
		case 2: $out .= 'low '; break;
		case 3: $out .= 'three ';
		case 4: $out .= 'four '; break;
		default: $out .= 'other ';
		case 5: { $out .= 'five '; break; }
		case 'x': if ( $out ) { break; } $out .= 'x '; switch ( strlen( $out ) ) { case 2: $out .= 'two '; break 2; case 9: $out .= 'never'; } $out .= 'never'; break;
	}
	return $out . '|';
}
foreach ( array( 1, 2, 3, 4, 5, 'x', 'zzz', null, '3' ) as $v ) { echo kind( $v ); } echo "\n";
for ( $i = 0; $i < 6; $i++ ) {
	switch ( $i ) {
		case 1: continue 2;
		case 2: echo 'two '; continue 2;
		case 3: while ( true ) { switch ( $i ) { case 3: echo 'inner '; break 2; } } echo 'out '; break;
		case 4: foreach ( array( 1, 2 ) as $x ) { if ( 2 === $x ) { continue 3; } echo "x$x "; } break;
		case 5: break 2;
	}
	echo "end$i ";
}
echo "stopped at $i\n";
function calls( $n ) { echo "[$n]"; return $n; }
switch ( calls( 2 ) ) { case calls( 1 ): echo 'a'; break; case calls( 2 ): echo 'b'; break; case calls( 3 ): echo 'c'; } echo "\n";
switch ( true ) { case strlen( 'abc' ) > 5: echo 'long'; break; case strlen( 'abc' ) > 2: echo 'medium'; break; } switch ( 9 ) { case 1: echo 'no'; } echo "\n";
function early( $x ) { switch ( $x ) { case 'r': return 'returned'; case 't': throw new Exception( 'thrown' ); } return 'fell out'; }
echo early( 'r' ), ' ', early( 'q' ), ' '; try { early( 't' ); } catch ( Exception $e ) { echo $e->getMessage(), "\n"; }

<?php
function step( $op ) {
	switch ( $op ) {
		case 'a': return 'returned a';
		case 'b': echo '[b] '; goto anything_else;
		case 'c': foreach ( array( 1, 2, 3 ) as $x ) { while ( true ) { if ( 2 === $x ) { goto anything_else; } break; } echo "c$x "; } break;
		default: echo '[default] ';
	}
	echo 'after switch ';
	anything_else:
	return "else $op";
}
foreach ( array( 'a', 'b', 'c', 'd' ) as $op ) { echo step( $op ), "\n"; }
function walk( $n ) {
	$i = 0;
	again:
	if ( $i >= $n ) { goto done; }
	echo $i++, ' ';
	if ( 3 === $i ) { goto done; }
	goto again;
	done:
	return 'done at ' . $i;
}
echo walk( 2 ), ' ', walk( 9 ), "\n";
function ladder( $n ) {
	if ( 1 === $n ) { return 'one'; } elseif ( 2 === $n ) { $r = 'two'; } elseif ( 3 === $n ) { $r = 'three'; } elseif ( 4 === $n ) { $r = 'four'; }
	elseif ( 5 === $n ) { $r = 'five'; } elseif ( 6 === $n ) { $r = 'six'; } elseif ( 7 === $n ) { $r = 'seven'; } else { $r = 'many'; }
	return $r;
}
for ( $i = 1; $i < 10; $i++ ) { echo ladder( $i ), ' '; }
$a = 'x'; echo $a . 1 . $a . 2.5 . null . true . "|$a-{$a}|\n";
// Into an `if` beside the goto, as WordPress's HTML processor does, and code after a return.
function into( $x, $y ) {
	switch ( $x ) {
		case 'in': echo 'in '; goto inside;
		case 'after': echo 'after '; break;
	}
	if ( $y ) {
		echo 'top ';
		if ( 'skip' === $x ) { goto inside; }
		again: echo 'loop ', $y--, ' ';
		if ( $y > 0 ) { goto again; }
		inside: echo 'inside ';
		if ( 'out' === $x ) { return 'left'; }
	}
	echo 'end ';
	return 'done';
	strtoupper( 'never' );
	echo 'never';
}
foreach ( array( 'in', 'after', 'skip', 'out', 'x' ) as $x ) { foreach ( array( 0, 2 ) as $y ) { echo $x, $y, ': ', into( $x, $y ), "\n"; } }

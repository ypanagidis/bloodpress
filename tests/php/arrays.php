<?php
function show( $v, $depth = 0 ) {
	if ( gettype( $v ) !== 'array' ) { return gettype( $v ) === 'string' ? "'$v'" : ( null === $v ? 'null' : ( true === $v ? 'true' : ( false === $v ? 'false' : (string) $v ) ) ); }
	$out = '[';
	foreach ( $v as $k => $x ) { $out .= ( '[' === $out ? '' : ', ' ) . show( $k ) . '=>' . show( $x, $depth + 1 ); }
	return $out . ']';
}
$a = array( 1, 2, 3 ); $b = $a; $b[] = 4; $b[0] = 'changed';
echo show( $a ), ' ', show( $b ), "\n";
$a['k']['deep'][] = 1; $a['k']['deep'][] = 2; $a['k']['other'] = true;
$copy = $a; $copy['k']['deep'][0] = 99;
echo show( $a ), "\n", show( $copy ), "\n";
unset( $a['k']['deep'][0], $a[1] ); $a[] = 'next'; echo show( $a ), "\n";
function by_value( $p ) { $p['new'] = 1; return $p; }
function by_ref( &$p ) { $p['new'] = 1; }
$c = array( 'old' => 0 ); by_value( $c ); echo show( $c ); by_ref( $c ); echo show( $c ), "\n";
by_ref( $c['nested']['made'] ); echo show( $c ), "\n";
$r = &$c['old']; $r = 'through'; $d = $c; $r = 'both'; echo show( $c['old'] ), show( $d['old'] ), "\n";
foreach ( $a as $k => $v ) { if ( 'k' === $k ) { continue; } $a[ $k ] = 'x' . show( $v ); } echo show( $a ), "\n";
$e = array( 1, 2, 3 ); foreach ( $e as &$v ) { $v *= 10; } unset( $v ); echo show( $e ), "\n";
$f = array( 1, 2, 3 ); foreach ( $f as $i => $v ) { if ( 0 === $i ) { $f[] = 'late'; } echo $v; } echo count( $f ), "\n";
list( $p, , $q ) = array( 'P', 'skip', 'Q' ); [ 'a' => $m, 'b' => [ $n1, $n2 ] ] = array( 'a' => 1, 'b' => array( 2, 3 ) ); echo $p, $q, $m, $n1, $n2, "\n";
[ $p, $q ] = array( $q, $p ); echo $p, $q, "\n";
echo show( array( '5' => 'int', '05' => 'str', 1.7 => 'float', true => 'bool', null => 'null' ) ), "\n";
echo show( array( ...array( 1, 2 ), ...array( 'k' => 3 ), 4 ) ), show( array( 1, 2 ) + array( 5, 6, 7 ) ), "\n";
$g = array( 3 => 'a' ); $g[] = 'b'; unset( $g[4] ); $g[] = 'c'; echo show( $g ), "\n";
$h = 'str'; $z = array( 'v' => &$h ); $h = 'new'; echo $z['v'], "\n";
$i = array(); $i['x'] ??= 'default'; $i['x'] ??= 'not'; $i['n'] = ( $i['n'] ?? 0 ) + 5; $i['n'] .= '!'; echo show( $i ), "\n";
$grid = array(); for ( $y = 0; $y < 3; $y++ ) { for ( $x = 0; $x < 3; $x++ ) { $grid[ $y ][ $x ] = $x * $y; } } echo show( $grid ), "\n";

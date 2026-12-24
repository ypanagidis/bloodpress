<?php
// Prints what PHP answers for every operator and conversion over a set of awkward values.
// `tools/operators.sh` compares this with the runtime's own answers.
// usage: php operators.php > operators.expected
error_reporting( 0 );

// The runtime's test builds the same list in the same order.
$values = array(
	null, false, true,
	0, 1, -1, 7, 255, PHP_INT_MAX, PHP_INT_MIN,
	0.0, -0.0, 0.5, -1.5, 1.0, 1e3, 1e15, 1e14, 123456789012345678.0, 0.1 + 0.2, 1e-5, 0.0001, 1.5e-7, 1e100, INF, -INF, NAN, 9.2233720368547758e18,
	'', '0', '1', '-1', '7', ' 7', '7 ', '7a', 'abc', 'ABC', '0.0', '1e3', '.5', '1.', '-', '0x1A', '9223372036854775807', '9223372036854775808', '1.5abc', "\n1", 'null', '1e1000',
	array(), array( 0 ), array( 1, 2 ), array( 'a' => 1 ), array( 'a' => 1, 'b' => 2 ), array( 1 => 'x' ),
);

function show( $v ) {
	if ( is_array( $v ) ) {
		$out = array();
		foreach ( $v as $k => $x ) {
			$out[] = show( $k ) . '=>' . show( $x );
		}
		return '[' . implode( ',', $out ) . ']';
	}
	if ( is_null( $v ) ) {
		return 'null';
	}
	if ( is_bool( $v ) ) {
		return $v ? 'true' : 'false';
	}
	if ( is_int( $v ) ) {
		return "i$v";
	}
	if ( is_float( $v ) ) {
		return 'f' . $v;
	}
	return 's' . strlen( $v ) . ':' . str_replace( "\n", '\n', $v );
}

function attempt( $f ) {
	try {
		return show( $f() );
	} catch ( Throwable $e ) {
		return get_class( $e ) . ': ' . $e->getMessage();
	}
}

$one = array(
	'int'        => fn( $a ) => (int) $a,
	'float'      => fn( $a ) => (float) $a,
	'string'     => fn( $a ) => is_array( $a ) ? 'Array' : (string) $a,
	'bool'       => fn( $a ) => (bool) $a,
	'array'      => fn( $a ) => (array) $a,
	'is_numeric' => fn( $a ) => is_numeric( $a ),
	'export'     => fn( $a ) => is_float( $a ) ? var_export( $a, true ) : '',
	'neg'        => fn( $a ) => -$a,
	'not'        => fn( $a ) => ~$a,
	'inc'        => function ( $a ) { $a++; return $a; },
	'dec'        => function ( $a ) { $a--; return $a; },
	'key'        => function ( $a ) { $x = array(); $x[ $a ] = 1; return array_keys( $x )[0]; },
);
$two = array(
	'+'   => fn( $a, $b ) => $a + $b,
	'-'   => fn( $a, $b ) => $a - $b,
	'*'   => fn( $a, $b ) => $a * $b,
	'/'   => fn( $a, $b ) => $a / $b,
	'%'   => fn( $a, $b ) => $a % $b,
	'**'  => fn( $a, $b ) => $a ** $b,
	'.'   => fn( $a, $b ) => is_array( $a ) || is_array( $b ) ? '' : $a . $b,
	'=='  => fn( $a, $b ) => $a == $b,
	'===' => fn( $a, $b ) => $a === $b,
	'<'   => fn( $a, $b ) => $a < $b,
	'<='  => fn( $a, $b ) => $a <= $b,
	'<=>' => fn( $a, $b ) => $a <=> $b,
	'&'   => fn( $a, $b ) => $a & $b,
	'|'   => fn( $a, $b ) => $a | $b,
	'^'   => fn( $a, $b ) => $a ^ $b,
	'<<'  => fn( $a, $b ) => $a << $b,
	'>>'  => fn( $a, $b ) => $a >> $b,
);

foreach ( $one as $name => $f ) {
	foreach ( $values as $i => $a ) {
		echo "$name $i ", attempt( fn() => $f( $a ) ), "\n";
	}
}
foreach ( $two as $name => $f ) {
	foreach ( $values as $i => $a ) {
		foreach ( $values as $j => $b ) {
			// A power this large takes PHP seconds and tells us nothing.
			echo "$name $i $j ", attempt( fn() => $f( $a, $b ) ), "\n";
		}
	}
}

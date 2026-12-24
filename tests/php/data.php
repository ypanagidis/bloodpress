<?php
// Constant arrays large enough to be stored as data.
function table() {
	return array(
		'name' => 'block', 'version' => 3, 'ratio' => 1.5, 'low' => -7, 'tiny' => -0.25, 'yes' => true, 'no' => false, 'none' => null,
		'nested' => array( 'list' => array( 1, 2, array( 'deep' => 'end' ) ), 'empty' => array(), '5' => 'five', '05' => 'text', 9 => 'nine', 'ten' ),
		"quoted \"x\"\n" => 'it\'s', "bytes" => "\xff\x00\x01", 'big' => 9223372036854775808, 'hex' => 0x1F, 'a', 'b', 'c', 'd', 'e', 'f', 'g',
	);
}
function show( $v ) {
	if ( 'array' !== gettype( $v ) ) { return gettype( $v ) . ':' . ( true === $v ? 'true' : $v ); }
	$out = '';
	foreach ( $v as $k => $x ) { $out .= gettype( $k ) . " $k => " . show( $x ) . "\n"; }
	return "[\n$out]";
}
$first = table();
echo show( $first ), "\n";
// Changing one copy must not reach the next.
$first['nested']['list'][2]['deep'] = 'changed'; $first['name'] = 'renamed'; unset( $first['version'] ); $first[] = 'more';
$second = table();
echo $second['nested']['list'][2]['deep'], ' ', $second['name'], ' ', $second['version'], ' ', count( $second ), ' ', count( $first ), "\n";
echo $first['nested']['list'][2]['deep'], ' ', $first['name'], ' ', $first['nested'][10], "\n";
class Box { const ALL = array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25 ); public $own = array( 1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25 ); }
$a = new Box; $b = new Box; $a->own[0] = 'mine'; echo $a->own[0], $b->own[0], Box::ALL[24], count( Box::ALL ), "\n";

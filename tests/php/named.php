<?php
function make( string $title, int $size = 3, ?array $tags = null, bool $loud = false ) {
	return $title . '/' . $size . '/' . json_encode( $tags ) . '/' . var_export( $loud, true ) . '/' . func_num_args();
}
echo make( title: 'a' ), "\n", make( 'a', loud: true ), "\n", make( loud: true, title: 'b', size: '7' ), "\n", make( 'c', tags: array( 1 ), size: 2 ), "\n";
class Point {
	public function __construct( public int $x = 0, public int $y = 0, private string $label = 'none' ) {}
	public function moved( int $dx = 0, int $dy = 0 ): static {
		return new static( x: $this->x + $dx, y: $this->y + $dy, label: $this->label . '+' );
	}
	public static function origin( string $label ): self {
		return new self( label: $label );
	}
	public function __call( $name, $args ) {
		return $name . json_encode( $args );
	}
}
print_r( ( new Point( y: 5 ) )->moved( dy: 2 ) );
print_r( Point::origin( label: 'home' )->moved( dx: 1 ) );
function gather( $first, ...$rest ) {
	return json_encode( array( $first, $rest ) );
}
echo gather( 1, 2, 3 ), "\n", gather( 1, x: 2, y: 3 ), "\n", gather( first: 'only' ), "\n", gather( 1, 2, z: 9 ), "\n";
$f = fn( $a, $b = 'B', $c = 'C' ) => "$a$b$c";
echo $f( 1, c: 2 ), ' ', $f( b: 1, a: 2 ), "\n";
$order = function ( $a, $b ) {
	return "$a-$b";
};
function say( $x ) {
	echo $x;
	return $x;
}
echo $order( b: say( 'b' ), a: say( 'a' ) ), "\n";
echo htmlspecialchars( '&amp; <b>', double_encode: false ), ' ', json_encode( value: array( 'a/b' ), flags: JSON_UNESCAPED_SLASHES ), ' ', str_pad( 'x', 5, pad_type: STR_PAD_LEFT ), ' ', number_format( num: 1234.5, decimals: 2 ), "\n";
print_r( array_slice( array( 5 => 'a', 6 => 'b', 7 => 'c' ), 1, preserve_keys: true ) );
print_r( array_filter( array( 'a' => 1, 'b' => 2 ), fn( $k ) => 'b' === $k, mode: ARRAY_FILTER_USE_KEY ) );
var_dump( in_array( '1', array( 1 ), strict: true ), explode( separator: ',', string: 'a,b,c', limit: 2 ) );
try {
	make( 'a', nothing: 1 );
} catch ( Error $e ) {
	echo $e->getMessage(), "\n";
}
try {
	make( 'a', title: 1 );
} catch ( Error $e ) {
	echo $e->getMessage(), "\n";
}

<?php
// Code that only exists while the program runs, together with code that was there before
class Known {
	protected $n = 1;
	const C = 'const';
	public static function make( &$out, $x = 2 ) {
		$out = "made $x";
		return new static();
	}
	public function run() {
		$local = 5;
		$got   = eval( '$local++; $this->n += 10; return self::C . $local . $this->n . static::class . __CLASS__;' );
		return $got . $local;
	}
	public function __call( $name, $args ) {
		return $name . count( $args );
	}
}
$a = 1;
var_dump( eval( '$a = $a + 1; $b = [ $a, "x$a" ];' ) );
echo $a, json_encode( $b ), "\n";
echo ( new Known() )->run(), "\n";
eval( 'namespace Late; interface Says { const HI = "hi"; } trait Loud { public function loud() { return strtoupper( $this->say() ) . "!"; } } class Child extends \Known implements Says { use Loud; public $list = [ self::HI => [ 1, 2 ] ]; public function __construct( private string $who = "me" ) {} public function say() { return self::HI . " " . $this->who . $this->n; } public function __get( $k ) { return "magic $k"; } } function helper( int $x, ...$rest ) { return $x * 2 + array_sum( $rest ); }' );
$c = new Late\Child( who: 'you' );
echo $c->say(), ' ', $c->loud(), ' ', $c->nothing, ' ', $c->unknown( 1, 2 ), ' ', json_encode( $c->list ), ' ', Late\helper( '4', 1, 2 ), "\n";
var_dump( $c instanceof Known, $c instanceof Late\Says, is_callable( 'Late\helper' ), ( new ReflectionMethod( 'Late\Child', '__construct' ) )->getParameters()[0]->getName() );
$out = '';
$k   = eval( 'return Known::make( $out, x: 9 );' );
echo $out, get_class( $k ), "\n";
$list = array( 3, 1, 2 );
eval( 'sort( $list ); $f = fn( $x ) => $x * $a; $g = function () use ( &$a ) { static $n = 0; return ++$n + $a; };' );
echo json_encode( $list ), $f( 3 ), $g(), $g(), json_encode( array_map( $f, array( 1, 2 ) ) ), "\n";
try {
	eval( 'throw new DomainException( "inside" );' );
} catch ( DomainException $e ) {
	echo $e->getMessage(), "\n";
}
try {
	eval( 'this is not php' );
} catch ( ParseError $e ) {
	echo get_class( $e ), "\n";
}
eval( '?><p><?= $a ?></p><?php echo "after\n";' );
function gen_from_eval() {
	return eval( 'return ( function () { yield 1; yield "k" => 2; return 3; } )();' );
}
foreach ( gen_from_eval() as $key => $v ) {
	echo "$key=>$v ";
}
echo "\n", eval( 'return match ( true ) { $a > 5 => "big", default => "small" };' ), "\n";

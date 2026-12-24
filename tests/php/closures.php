<?php
class Srv {
	protected $name = 'srv';
	private static $made = 0;
	protected function match( $r ) { return array( '/x/(?P<id>[\d]+)', array( 'methods' => array( 'GET' => true ), 'cb' => array( $this, 'hidden' ) ) ); }
	private function hidden( $x ) { return "hidden $x"; }
	public static function links( $items ) {
		$data = array();
		foreach ( $items as $rel => $hrefs ) {
			$data[ $rel ] = array();
			foreach ( $hrefs as $item ) {
				$attributes         = $item['attributes'];
				$attributes['href'] = $item['href'];
				if ( 'self' !== $rel ) { $data[ $rel ][] = $attributes; continue; }
				$hints = self::hints( $attributes );
				if ( $hints ) { $attributes['hints'] = $hints; }
				$data[ $rel ][] = $attributes;
			}
		}
		return $data;
	}
	protected static function hints( $link ) {
		if ( isset( $link['hints']['allow'] ) ) { return null; }
		$server = new static();
		$match  = $server->match( $link );
		$out    = array();
		$req    = new Req();
		foreach ( array( 'Allow' => 'GET, POST' ) as $name => $value ) {
			$name         = $req::canon( $name );
			$out[ $name ] = array_map( 'trim', explode( ',', $value ) );
		}
		$out['matched'] = $match[0];
		return $out;
	}
}
class Req { public static function canon( $k ) { return str_replace( '-', '_', strtolower( $k ) ); } }
echo json_encode( Srv::links( array( 'self' => array( array( 'href' => 'h1', 'attributes' => array() ) ), 'up' => array( array( 'href' => 'h2', 'attributes' => array( 'e' => true ) ) ) ) ) ), "\n";
$f = function ( $x ) { return $this->name . $this->hidden( $x ) . static::class . self::class; }; echo $f->call( new Srv, 'a' ), "\n"; $b = Closure::bind( $f, new Srv, 'Srv' ); echo $b( 'b' ), "\n"; $c = $f->bindTo( new Srv, new Srv ); echo $c( 'c' ), "\n"; $s = Closure::bind( static function () { return ++self::$made; }, null, 'Srv' ); echo $s(), $s(), "\n";
class Maker { private $v = 5; public function get() { return function ( $x ) { return $this->v * $x; }; } public function arrow() { return fn( $x ) => $this->v + $x; } public function named() { return array_map( array( $this, 'twice' ), array( 1, 2 ) ); } private function twice( $x ) { return 2 * $x; } public function fcc() { return $this->twice( ... ); } public static function st() { return array_map( array( self::class, 'priv' ), array( 3 ) ); } private static function priv( $x ) { return $x . 'p'; } } $m = new Maker; echo $m->get()( 3 ), $m->arrow()( 4 ), json_encode( $m->named() ), $m->fcc()( 9 ), json_encode( Maker::st() ), "\n";
try { $m->twice( 1 ); } catch ( Error $e ) { echo $e->getMessage(), "\n"; } echo Closure::fromCallable( 'strtoupper' )( 'up' ), is_callable( array( $m, 'get' ) ) ? 'T' : 'F', "\n";
function &refs( array &$a ) { return $a; } $arr = array( 1 ); $z = &refs( $arr ); $z[] = 2; echo count( $arr ), "\n"; $counter = function () { static $n = 0; return ++$n; }; echo $counter(), $counter(), "\n"; $o = new class( 3 ) { public function __construct( public int $n ) {} public function __invoke( $x ) { return $x * $this->n; } }; echo implode( ',', array_map( $o, array( 1, 2 ) ) ), "\n"; echo array_sum( array_filter( array( 1, 2, 3, 4 ), fn( $x ) => $x % 2 ) ), implode( ',', array_filter( array( 'a' => 1, 'b' => 2 ), fn( $k ) => 'b' === $k, ARRAY_FILTER_USE_KEY ) ), "\n";
class Named { public static function one( $x ) { return "one$x"; } public static function go( $n ) { return static::$n( 1 ) . self::$n( 2 ); } } $nm = 'one'; echo Named::$nm( 3 ), Named::go( 'one' ), "\n";
class Held { public $cb; public static $st; public function cb( $x ) { return "method$x"; } public function both() { $this->cb = function ( $x ) { return "closure$x"; }; self::$st = 'strtoupper'; return $this->cb( 1 ) . ( $this->cb )( 2 ) . ( self::$st )( 'x' ); } } echo ( new Held )->both(), "\n";

// Each closure object has its own static variables
function counter( $name ) {
	return function ( $step = 1 ) use ( $name ) {
		static $count = 0, $made = null;
		$made   = $made ?? $name . '!';
		$count += $step;
		return "$made $count";
	};
}
$one = counter( 'one' );
$two = counter( 'two' );
echo $one(), ', ', $one( 5 ), ', ', $two(), ', ', $one(), ', ', $two( 2 ), "\n";
$plain = array();
foreach ( array( 1, 2, 3 ) as $i ) {
	$plain[] = static function () {
		static $calls = array();
		$calls[] = count( $calls );
		return implode( '', $calls );
	};
}
echo $plain[0](), $plain[0](), ' ', $plain[1](), ' ', $plain[0](), ' ', $plain[2](), "\n";
$memo = fn( $x ) => ( function () use ( $x ) {
	static $n = 10;
	return $n++ + $x;
} )();
echo $memo( 1 ), $memo( 1 ), "\n";

<?php
interface Shape { const SIDES = 0; public function area(); }
abstract class Base implements Shape {
	public $name = 'base'; protected $hidden = 'h'; private $own = 'base-own'; public static $made = 0; public $list = array( 1 );
	public function __construct( $name = null ) { if ( $name ) { $this->name = $name; } static::$made++; self::log( 'new ' . $this->name ); }
	public static function log( $m ) { echo '[', static::class, ' ', $m, '] '; }
	public function own() { return $this->own; }
	abstract public function area();
	public function describe() { return $this->name . ' ' . $this->area() . ' sides ' . static::SIDES . ' ' . self::SIDES; }
	public static function create( ...$args ) { return new static( ...$args ); }
}
class Square extends Base {
	const SIDES = 4; private $own = 'square-own'; private $size;
	public function __construct( $size ) { parent::__construct( 'square' ); $this->size = $size; }
	public function area() { return $this->size ** 2; }
	public function both() { return $this->own . '/' . $this->own(); }
	public function __get( $n ) { return "magic($n)"; }
	public function __isset( $n ) { return 'virtual' === $n; }
	public function __call( $n, $args ) { return $n . '(' . count( $args ) . ')'; }
	public static function __callStatic( $n, $args ) { return 'static ' . $n; }
	public function __toString() { return "Square {$this->size}"; }
}
$s = new Square( 3 ); echo $s->describe(), "\n";
echo $s->virtual, ' ', isset( $s->virtual ) ? 'isset' : 'no', ' ', isset( $s->other ) ? 'isset' : 'no', ' ', $s->size, ' ', $s->undefinedCall( 1, 2 ), ' ', Square::anything(), ' ', "$s", "\n";
$t = $s; $t->name = 'renamed'; $u = clone $s; $u->name = 'cloned'; $u->list[] = 2; echo $s->name, ' ', $u->name, ' ', count( $s->list ), count( $u->list ), "\n";
echo Square::create( 2 )->area(), ' ', Base::$made, ' ', Square::$made, "\n";
echo $s instanceof Shape ? 'shape ' : '', $s instanceof Base ? 'base ' : '', $s == $t ? 'eq ' : 'ne ', $s === $u ? 'same' : 'different', "\n";
$method = 'area'; $prop = 'name'; $class = 'Square'; echo $s->$method(), $s->$prop, ( new $class( 5 ) )->area(), $s->{'na' . 'me'}, "\n";
$o = new stdClass; $o->a = 1; $o->{'b c'} = 2; $o->list['x'][] = 5; foreach ( $o as $k => $v ) { echo $k, gettype( $v ), ' '; } echo "\n";
$cast = (object) array( 'p' => 1, 'q' => array( 2 ) ); $cast->p++; $arr = (array) $cast; echo $arr['p'], count( $arr ), "\n";
trait Counts { private $count = 0; public static $shared = 0; public function bump() { $this->count++; self::$shared++; return $this; } public function total() { return $this->count . '/' . self::$shared . ' ' . __CLASS__; } }
class A { use Counts; } class B { use Counts { bump as protected quietBump; total as sum; } public function go() { return $this->quietBump()->quietBump()->sum(); } }
$a = new A; echo $a->bump()->bump()->total(), ' ', ( new B )->go(), "\n";
$mul = 3; $times = function ( $x ) use ( $mul ) { return $x * $mul; }; $mul = 100; $arrow = fn( $x ) => $x + $mul; echo $times( 5 ), ' ', $arrow( 1 ), "\n";
$count = 0; $inc = function () use ( &$count ) { return ++$count; }; $inc(); $inc(); echo $count, "\n";
class Holder { private $secret = 's3'; public function reader() { return function () { return $this->secret; }; } public function __invoke( $x ) { return "invoked $x"; } }
$h = new Holder; $f = $h->reader(); echo $f(), ' ', $h( 'now' ), "\n";
function apply( $f, ...$args ) { return $f( ...$args ); } class St { public static function go( $x ) { return "St $x"; } public function inst( $x ) { return "inst $x"; } }
echo apply( 'strlen', 'four' ), apply( array( 'St', 'go' ), 1 ), apply( 'St::go', 2 ), apply( array( new St, 'inst' ), 3 ), apply( strlen( ... ), 'xx' ), "\n";
class Bag implements ArrayAccess, IteratorAggregate, Countable { private $d = array(); public function offsetExists( $o ): bool { return isset( $this->d[ $o ] ); } #[\ReturnTypeWillChange] public function offsetGet( $o ) { return $this->d[ $o ] ?? "no $o"; } public function offsetSet( $o, $v ): void { if ( null === $o ) { $this->d[] = $v; } else { $this->d[ $o ] = $v; } } public function offsetUnset( $o ): void { unset( $this->d[ $o ] ); } public function getIterator(): Iterator { return new ArrayIterator( $this->d ); } public function count(): int { return count( $this->d ); } }
$bag = new Bag; $bag['a'] = 1; $bag[] = 2; $bag['c'] = 3; unset( $bag['c'] ); echo $bag['a'], $bag['zz'], isset( $bag['a'] ) ? 'Y' : 'N', isset( $bag['zz'] ) ? 'Y' : 'N', empty( $bag['a'] ) ? 'E' : 'F', count( $bag ), ' '; foreach ( $bag as $k => $v ) { echo "$k=$v,"; } echo "\n";
try { $s->own; ( new St )->missing(); } catch ( Error $e ) { echo $e->getMessage(), "\n"; }
try { echo ( new Holder )->secret; } catch ( Error $e ) { echo $e->getMessage(), "\n"; }
try { new Shape; } catch ( Error $e ) { echo $e->getMessage(), "\n"; } try { new Nope; } catch ( Error $e ) { echo $e->getMessage(), "\n"; }
$anon = new class( 7 ) extends St { public $v; public function __construct( $v ) { $this->v = $v; } }; echo $anon->v, $anon->inst( 'a' ), "\n";
class Chain { public $next; public $val; public $map = array(); } $c = new Chain; $c->next = new Chain; $c->next->val = 'deep'; $c->next->map['k']['j'] = 1; $c->next->map['k']['j'] += 4; echo $c->next->val, $c->next->map['k']['j'], $c?->next?->next?->val ?? ' nullsafe', "\n";
class Promo { public function __construct( public int $x = 1, protected ?string $y = null ) {} public function y() { return $this->y ?? 'null'; } } $p = new Promo( '5' ); echo gettype( $p->x ), $p->y(), "\n";
echo __LINE__, ' ', __FUNCTION__, '|', "\n";

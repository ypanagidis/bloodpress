<?php
// Private properties of parents, values worked out late, and variables that files share.
class A { private $p = 'A'; private $only = 'a-only'; protected $q = 'q'; public $r = 1; public function a() { return $this->p . $this->only; } public function set( $v ) { $this->p = $v; $this->arr['x'][] = $v; return isset( $this->p ); } private $arr = array(); public function arr() { return $this->arr; } public function all() { return get_object_vars( $this ); } public function each() { $o = ''; foreach ( $this as $k => $v ) { $o .= $k . ' '; } return $o; } }
class B extends A { private $p = 'B'; public function b() { return $this->p; } public function touch() { $this->only = 'dynamic'; return $this->only; } public function all2() { return get_object_vars( $this ); } }
class C extends B { public $p = 'C'; public function c() { return $this->p; } }
$b = new B; echo $b->a(), $b->b(), $b->set( 'new' ) ? 'T' : 'F', $b->a(), $b->b(), json_encode( $b->arr() ), $b->touch(), $b->a(), "\n"; $c = new C; $c->set( 'z' ); echo $c->a(), $c->b(), $c->c(), $c->p, "\n";
print_r( $b ); var_dump( $c ); echo json_encode( $c ), json_encode( $b->all() ), json_encode( $b->all2() ), $b->each(), "\n"; $s = serialize( $c ); echo str_replace( "\0", '~', $s ), "\n"; $u = unserialize( $s ); echo $u->a(), $u->b(), $u->c(), $u == $c ? 'eq' : 'ne', "\n"; echo implode( ',', array_map( function ( $k ) { return str_replace( "\0", '~', $k ); }, array_keys( (array) $c ) ) ), "\n"; $d = clone $c; $d->set( 'only d' ); echo $c->a(), $d->a(), "\n";
try { echo ( new A )->p; } catch ( Error $e ) { echo $e->getMessage(), "\n"; }
class Late { const X = LATER . '!'; const Y = self::X . self::Z; const Z = 'z'; public $v = array( LATER => self::Y ); public static $s = LATER; public static $t = array( self::Z, Late2::W ); public $w = Late2::W; }
class Late2 extends Late { const W = 2 * 21; public static $s = parent::X; }
define( 'LATER', 'later' ); echo Late::Y, Late2::Y, json_encode( new Late ), json_encode( new Late2 ), Late::$s, Late2::$s, json_encode( Late::$t ), constant( 'Late::X' ), defined( 'Late2::Z' ) ? 'T' : 'F', isset( Late::$s ) ? 'T' : 'F', json_encode( get_class_vars( 'Late2' ) ), "\n"; Late::$s = 'changed'; echo Late::$s, Late2::$s, "\n"; interface HasConst { const I = LATER . PHP_EOL; } class Uses implements HasConst {} echo Uses::I;
$shared = 'one'; $gone = 'two'; $ref = 'three'; $alias = &$ref; include __DIR__ . '/parts/unset.inc.php'; echo isset( $shared ) ? 'set' : 'unset', isset( $gone ) ? 'set' : 'unset', $ref; $shared = 'again'; function reads() { global $shared; return $shared; } echo reads(), "\n"; $list = array( 1, 2, 3 ); foreach ( $list as &$item ) { $item *= 2; } unset( $item ); $item = 'free'; echo json_encode( $list ), "\n";
$x = new SimpleXMLElement( '<?xml version="1.0"?><?xml-stylesheet href="a.xsl"?><r xmlns="urn:r" xmlns:m="urn:m" id="7"><i k="1">one &amp; two</i><i k="2">2</i><m:t>em</m:t><e/></r>' ); echo $x->i, '|', $x->i[1], '|', $x->i[1]['k'], '|', $x['id'], '|', count( $x->i ), count( $x ), '|', isset( $x->i ) ? 'T' : 'F', isset( $x->zz ) ? 'T' : 'F', isset( $x['id'] ) ? 'T' : 'F', '|', $x->children( 'urn:m' )->t, '|', $x->getName(), "\n"; foreach ( $x->i as $k => $v ) { echo $k, '=', $v, ' '; } foreach ( $x->children() as $k => $v ) { echo $k, ':', $v, ' '; } foreach ( $x->i[0]->attributes() as $k => $v ) { echo $k, '~', $v; } echo "\n"; $n = $x->addChild( 'new', 'a &lt; b' ); $n->addAttribute( 'q', '"x"' ); $n->addChild( 'in', 'deep' ); $x->i[1] = 'changed'; $x->added = 'p'; echo $x->asXML(), $n->asXML(), "\n"; var_dump( @simplexml_load_string( '<a>' ) );
function pairs() { yield 'k' => 1; yield 'k' => 2; yield 'plain'; yield 7 => 'seven'; yield 'eight'; $got = yield from inner(); yield $got; return 'done'; } function inner() { yield 1; yield 'k' => 'in'; return 'returned'; } $g = pairs(); foreach ( $g as $k => $v ) { echo $k, '=>', $v, ' '; } echo $g->getReturn(), "\n"; echo json_encode( iterator_to_array( pairs() ) ), json_encode( iterator_to_array( pairs(), false ) ), "\n"; $w = new WeakMap; $o1 = new stdClass; $w[ $o1 ] = 5; echo count( $w ), $w[ $o1 ]; foreach ( $w as $key => $v ) { echo $key === $o1 ? 'same' : 'other', $v, "\n"; }
class Base {
	public function run() {
		return $this->step() . $this->shared() . self::fixed();
	}
	private function step() {
		return 'base-step ';
	}
	protected function shared() {
		return 'base-shared ';
	}
	private static function fixed() {
		return 'base-fixed';
	}
}
class Child extends Base {
	private function step() {
		return 'child-step ';
	}
	protected function shared() {
		return 'child-shared ' . $this->step();
	}
	private static function fixed() {
		return 'child-fixed';
	}
	public function view() {
		return include __DIR__ . '/parts/scope.inc.php';
	}
	private $own = 'mine';
	const NAME = 'child';
}
echo ( new Child() )->run(), "\n", ( new Child() )->view(), "\n";
$loose = function () {
	return self::NAME;
};
try {
	$loose();
} catch ( Error $e ) {
	echo $e->getMessage(), "\n";
}
echo Closure::bind( $loose, null, Child::class )(), "\n";

<?php
function pass( $x ) { return $x; }
function filt( $list, $ns ) { $out = array(); foreach ( $list as $k => $v ) { if ( $v['namespace'] === $ns ) { $out[ $k ] = $v; } } return $out; }
class S {
	public $endpoints = array(); public $options = array();
	public function add( $route, $args ) { $this->endpoints[ $route ] = isset( $this->endpoints[ $route ] ) ? array_merge( $this->endpoints[ $route ], $args ) : $args; }
	public function routes( $ns = '' ) {
		$endpoints = $this->endpoints;
		if ( $ns ) { $endpoints = filt( $endpoints, $ns ); }
		$endpoints = pass( $endpoints );
		foreach ( $endpoints as $route => &$handlers ) {
			if ( isset( $handlers['callback'] ) ) { $handlers = array( $handlers ); }
			$this->options[ $route ] ??= array();
			foreach ( $handlers as $key => &$handler ) {
				if ( ! is_numeric( $key ) ) { $this->options[ $route ][ $key ] = $handler; unset( $handlers[ $key ] ); continue; }
				$handler = array_merge( array( 'x' => 1 ), $handler );
				$methods = is_string( $handler['methods'] ) ? explode( ',', $handler['methods'] ) : array( 'ARRAY!' );
				$handler['methods'] = array();
				foreach ( $methods as $method ) { $method = strtoupper( trim( $method ) ); $handler['methods'][ $method ] = true; }
			}
		}
		return $endpoints;
	}
}
$s = new S; $s->add( '/a', array( 'namespace' => 'n', array( 'methods' => 'GET', 'callback' => 1 ), array( 'methods' => 'POST, PUT' ), 'schema' => 's' ) ); $s->add( '/b', array( 'namespace' => 'm', array( 'methods' => 'GET' ) ) );
echo json_encode( $s->endpoints ), "\n", json_encode( $s->routes() ), "\n", json_encode( $s->endpoints ), "\n", json_encode( $s->routes( 'n' ) ), "\n", json_encode( $s->endpoints ), "\n", json_encode( $s->routes() ), "\n";
$a = array( array( 'v' => array( 1 ) ) ); $b = $a; foreach ( $b as &$x ) { $x['v'][] = 2; } unset( $x ); $c = $b; $c[0]['v'][] = 3; foreach ( $c as &$y ) { $y['v'][] = 4; } unset( $y ); echo json_encode( array( $a, $b, $c ) ), "\n";
$r = array( 1, 2 ); foreach ( $r as &$v ) { $v++; } unset( $v ); $s2 = $r; $s2[0] = 'changed'; echo json_encode( array( $r, $s2 ) ), "\n"; function mod( $arr ) { $arr[0] = 'in'; return $arr; } mod( $r ); echo json_encode( $r ), "\n";
$o = array( 'k' => 1 ); $p = &$o['k']; $q = $o; $q['k'] = 'shared'; echo $o['k'], "\n"; unset( $p ); $q = $o; $q['k'] = 'own'; echo $o['k'], "\n";
class Holder { public $list = array( 'a' => array( 3, 1, 2 ), 'b' => 1 ); private $kept; public function sorts() { $before = $this->list; sort( $this->list['a'] ); $after = $this->list; $after['a'][] = 9; $after['b'] = 5; return json_encode( array( $before, $this->list, $after ) ); } public function keep( &$x ) { $this->kept = &$x; } public function bump() { $this->kept++; } public function &give() { return $this->list; } }
$h = new Holder; echo $h->sorts(), "\n"; $d = array( 'n' => 1 ); $h->keep( $d['n'] ); $copy = $d; $h->bump(); echo $d['n'], $copy['n'], "\n"; $g = &$h->give(); $g['new'] = 1; echo count( $h->list ), "\n";
function set_path( &$input, $path, $value ) { foreach ( $path as $p ) { if ( ! isset( $input[ $p ] ) || ! is_array( $input[ $p ] ) ) { $input[ $p ] = array(); } $input = &$input[ $p ]; } $input = $value; } $t = array( 'x' => array( 'y' => 1 ) ); set_path( $t, array( 'x', 'z', 'w' ), 'deep' ); $u = $t; $u['x']['z']['w'] = 'other'; $u['x']['y'] = 2; echo json_encode( array( $t, $u ) ), "\n";
function tree( $flat ) { $by = array(); foreach ( $flat as $id => $parent ) { $by[ $id ] = array( 'id' => $id, 'kids' => array() ); } $root = array(); foreach ( $flat as $id => $parent ) { if ( $parent ) { $by[ $parent ]['kids'][] = &$by[ $id ]; } else { $root[] = &$by[ $id ]; } } return $root; } echo json_encode( tree( array( 1 => 0, 2 => 1, 3 => 2, 4 => 1 ) ) ), "\n";
$m = array( 'x' => null, 'k' => 'v' ); preg_match( '/a(b)/', 'ab', $m['x'] ); $n = $m; $n['x'][1] = 'changed'; echo json_encode( array( $m, $n ) ), "\n"; $f = array( 1, 2 ); $add = function () use ( &$f ) { $f[] = 3; }; $add(); $f2 = $f; $add(); echo count( $f ), count( $f2 ), "\n"; $lits = array( 'r' => &$f, 'v' => 1 ); $l2 = $lits; $l2['r'] = 'both'; echo json_encode( $f ), "\n"; function gen_refs() { $a = array( 1, 2, 3 ); foreach ( $a as $k => &$v ) { if ( 2 === $v ) { unset( $a[ $k ] ); continue; } $v = array( $v ); } return $a; } $x = gen_refs(); $y = $x; $y[0][] = 7; $y[2][] = 8; echo json_encode( array( $x, $y ) ), "\n"; $w = array( array( 'n' => 1 ), array( 'n' => 2 ) ); foreach ( $w as &$row ) { $first = &$row['n']; $first *= 10; unset( $first ); } $w2 = $w; $w2[1]['n'] = 0; echo json_encode( $w ), "\n";
class Reg { public $all = array(); public function take( $name, $args ) { $args['ns'] = 'n'; $this->all[ $name ] = $args; } public function read() { $all = $this->all; foreach ( $all as $k => &$v ) { if ( isset( $v['cb'] ) ) { $v = array( $v ); } foreach ( $v as $i => &$one ) { if ( ! is_int( $i ) ) { unset( $v[ $i ] ); continue; } $one['m'] = is_string( $one['m'] ) ? array( $one['m'] => true ) : 'BROKEN'; } } return $all; } }
function reg( $reg, $name, $args ) { if ( isset( $args['cb'] ) ) { $args = array( $args ); } foreach ( $args as $k => &$group ) { if ( ! is_numeric( $k ) ) { continue; } $group = array_merge( array( 'd' => 1 ), $group ); } $reg->take( $name, $args ); }
$reg = new Reg; reg( $reg, 'flat', array( 'm' => 'GET', 'cb' => 'x' ) ); reg( $reg, 'two', array( array( 'm' => 'GET' ), array( 'm' => 'POST' ), 'schema' => 's' ) ); reg( $reg, 'last', array( array( 'm' => 'PUT' ) ) ); echo json_encode( $reg->read() ), "\n", json_encode( $reg->read() ), "\n", json_encode( $reg->all ), "\n";
class Hooks { public $all = array(); public function on( $cb ) { $this->all[0][] = $cb; } public function run( $name, $parameters = array() ) { $parameters = array_values( $parameters ); foreach ( $this->all as $p => $list ) { foreach ( $list as $callback ) { $callback( ...$parameters ); } } } public function run2( $parameters ) { call_user_func_array( $this->all[0][0], $parameters ); } }
class Jar { public function before( $url, &$headers, &$data ) { $headers['Cookie'] = "for $url"; $data .= '+'; } }
$hooks = new Hooks; $hooks->on( array( new Jar, 'before' ) ); $hooks->on( function ( &$url, &$headers ) { $url = strtoupper( $url ); $headers['n'] = count( $headers ); } ); $url = 'u'; $headers = array( 'A' => 1 ); $data = 'd'; $hooks->run( 'x', array( &$url, &$headers, &$data ) ); echo $url, json_encode( $headers ), $data, "\n"; $hooks->run2( array( &$url, &$headers, &$data ) ); echo json_encode( $headers ), $data, "\n";

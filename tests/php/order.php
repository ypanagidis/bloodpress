<?php
// What runs first when an assignment changes what it reads.
$a = array( 1, 2, 3 ); $a[] = array_pop_one( $a ); echo implode_one( $a ), "\n";
function array_pop_one( &$x ) { $last = null; foreach ( $x as $k => $v ) { $last = $k; } $v = $x[ $last ]; unset( $x[ $last ] ); return $v; }
function implode_one( $x ) { $o = ''; foreach ( $x as $k => $v ) { $o .= "$k:" . ( gettype( $v ) === 'array' ? '[' . implode_one( $v ) . ']' : $v ) . ' '; } return $o; }
$n = 1; $n += $n++ + ++$n; echo $n, "\n";
$s = 'a'; $s .= ( $s = 'b' ) . $s; echo $s, "\n";
$i = 5; $i = $i++ + 1; echo $i, "\n";
class Counter { public $n = 1; public $log = ''; public $list = array(); public function bump() { $this->n *= 10; return 1; } public function run() { $this->n += $this->bump(); $this->log .= $this->note() . '!'; $this->list['k'] = $this->fill(); $this->list['n'] ??= 'new'; ++$this->list['c']; $this->list['c'] += 2; return $this; } public function note() { $this->log .= 'noted '; return 'N'; } public function fill() { $this->list['other'] = 1; return 2; } }
$c = ( new Counter )->run(); echo $c->n, ' ', $c->log, ' ', implode_one( $c->list ), "\n";
$t = array( 'x' => 1 ); $u = $t['x']++ + $t['x']; echo $u, ' ', $t['x'], "\n";
$m = array(); $m['a']['b'] = count( $m ); $m['n'] = count( $m ); echo implode_one( $m ), "\n";
$p = array( 3, 1 ); [ $p[0], $p[1] ] = array( $p[1], $p[0] ); echo implode_one( $p ), "\n";
$q = 1; $r = ( $q = 2 ) + $q; echo $r, "\n"; $w = null; $w[] = 1; $w['z'][] = 2; echo implode_one( $w ), "\n";
function &counter_ref() { static $x = 0; $x++; return $x; } counter_ref(); counter_ref(); echo counter_ref(), "\n";

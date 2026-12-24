<?php
interface I {}
trait T { function t() { return "t"; } }
foreach (['A','B','C','D','E','F'] as $c) echo $c, class_exists($c, false) ? " yes" : " no", "\n";
class A {}
class B implements I {}
class C { use T; }
class D extends A {}
class E implements Countable { function count(): int { return 1; } }
class F extends B {}
foreach (['A','B','C','D','E','F'] as $c) echo $c, class_exists($c, false) ? " yes" : " no", "\n";

// What PHP can only declare when it gets there
foreach (['A2','B2','C2','D2','G','H','K','L','M','N','O'] as $c) echo $c, (class_exists($c, false)||interface_exists($c,false)||trait_exists($c,false)) ? " yes" : " no", "\n";
class A2 { function __toString(): string { return ''; } }
class B2 extends A2 {}
abstract class C2 {}
enum D2 { case X; }
class G extends Exception {}
interface K extends Countable {}
interface L {}
interface M extends L {}
trait N { }
trait O { use N; }
class H extends C2 {}
// An autoloader that asks for the class it is loading
spl_autoload_register(function ($name) {
	echo "loading $name\n";
	var_dump(class_exists($name));
	if ($name === 'Found') {
		eval_free_declare();
	}
});
function eval_free_declare() {
	class Found {
		const X = 1;
	}
}
var_dump(class_exists('Missing'), Found::X);
try {
	new Missing();
} catch (Error $e) {
	echo $e->getMessage(), "\n";
}
// Names in strings may start with a backslash
class Slashed {
	public static $made = 0;
	const A = 'a';
	public static function go() {
		return ++self::$made;
	}
}
$name = '\Slashed';
$made = new $name();
var_dump( class_exists( '\Slashed' ), $made instanceof $name, is_a( $made, '\Slashed' ), is_subclass_of( $made, '\Slashed' ), $name::A, $name::go(), call_user_func( '\Slashed::go' ), call_user_func( array( '\Slashed', 'go' ) ), constant( '\Slashed::A' ), method_exists( '\Slashed', 'go' ), get_class( $made ) );
var_dump( function_exists( '\strlen' ), call_user_func( '\strlen', 'abc' ), is_callable( '\Slashed::go' ), class_exists( '\Nowhere\Missing' ) );
// A callback loads its class too
spl_autoload_register( function ( $name ) {
	if ( 'FromCallback' === $name ) {
		declare_from_callback();
	}
	if ( 'FromText' === $name ) {
		declare_from_text();
	}
} );
function declare_from_callback() {
	class FromCallback {
		public static function go( $x = 0 ) {
			return $x + 1;
		}
	}
}
function declare_from_text() {
	class FromText {
		public static function go( $x = 0 ) {
			return $x + 2;
		}
	}
}
echo call_user_func_array( array( 'FromCallback', 'go' ), array( 5 ) ), implode( ',', array_map( 'FromText::go', array( 1, 2 ) ) ), "\n";
var_dump( is_callable( array( 'Nowhere', 'go' ) ) );

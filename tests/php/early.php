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

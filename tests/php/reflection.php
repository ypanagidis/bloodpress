<?php
namespace App\Core;
use App\Other\Thing as T;
interface Runs {}
/** A trait. */
trait Loud { public function shout() { return 'HEY'; } }
/**
 * The base.
 */
abstract class Base implements Runs { const LIMIT = 5; protected static $count = 3; private $secret = 'base'; abstract protected function work( array $x ); public function getSecret() { return $this->secret; } }
final class Child extends Base {
	use Loud;
	const NAME = 'child';
	/** The id. */
	public ?int $id = 7;
	public $plain;
	private string $hidden = 'h';
	/** Makes one. */
	public function __construct( T $thing, int|string $id = 5, ?array $list = null, string $s = 'it\'s', $k = self::LIMIT, &...$rest ) { $this->plain = array( $id, $s, $k ); }
	protected function work( array $x ) { return count( $x ); }
	private static function maker( $a, $b = array() ) { return "made $a"; }
}
/** Adds. */
function add( int $a, $b = 2 ): int { return $a + $b; }
namespace App\Other;
class Thing {}
namespace Main;
function yes( $v ) { return var_export( $v, true ); }
$c = new \ReflectionClass( 'App\Core\Child' );
echo $c->getName(), ' ', $c->getShortName(), ' ', $c->getNamespaceName(), ' ', yes( $c->isFinal() ), yes( $c->isInstantiable() ), yes( $c->isInterface() ), ' ', $c->getParentClass()->getName(), ' ', implode( ',', $c->getInterfaceNames() ), ' ', implode( ',', $c->getTraitNames() ), ' ', basename( $c->getFileName() ), ' ', $c->getStartLine(), ' ', yes( $c->getDocComment() ), ' ', json_encode( $c->getParentClass()->getDocComment() ), yes( $c->getParentClass()->isAbstract() ), yes( $c->getParentClass()->isInstantiable() ), "\n";
foreach ( $c->getConstructor()->getParameters() as $p ) { echo $p->getPosition(), $p->getName(), ' ', $p->hasType() ? $p->getType() : '-', ' ', yes( $p->isOptional() ), yes( $p->allowsNull() ), yes( $p->isDefaultValueAvailable() ), $p->isDefaultValueAvailable() ? json_encode( $p->getDefaultValue() ) : '', yes( $p->isVariadic() ), yes( $p->isPassedByReference() ), $p->hasType() && $p->getType() instanceof \ReflectionNamedType ? $p->getType()->getName() . yes( $p->getType()->isBuiltin() ) : '', "\n"; }
echo $c->getConstructor()->getNumberOfParameters(), $c->getConstructor()->getNumberOfRequiredParameters(), $c->getConstructor()->getDocComment(), "\n";
$o = $c->newInstanceArgs( array( new \App\Other\Thing(), 9 ) ); echo json_encode( $o ), json_encode( $c->newInstance( new \App\Other\Thing() ) ), json_encode( $c->newInstanceWithoutConstructor() ), "\n";
$m = new \ReflectionMethod( $o, 'work' ); echo yes( $m->isProtected() ), $m->class, $m->name, $m->invoke( $o, array( 1, 2 ) ); $m = new \ReflectionMethod( 'App\Core\Child::maker' ); echo yes( $m->isStatic() ), yes( $m->isPrivate() ), $m->invoke( null, 'x' ), $m->getNumberOfRequiredParameters(), "\n"; $m = new \ReflectionMethod( $o, 'getSecret' ); echo $m->getDeclaringClass()->getName(), $m->invoke( $o ), "\n";
$p = new \ReflectionProperty( $o, 'hidden' ); $p->setAccessible( true ); echo $p->getValue( $o ), $p->getType(); $p->setValue( $o, 'new' ); echo $p->getValue( $o ), yes( $p->isPrivate() ), "\n"; $p = new \ReflectionProperty( 'App\Core\Base', 'secret' ); echo $p->getValue( $o ), $p->class, "\n"; $p = $c->getProperty( 'id' ); echo $p->getType(), $p->getDocComment(), yes( $p->getType()->allowsNull() ), $p->getDefaultValue(), "\n"; $p = new \ReflectionProperty( 'App\Core\Child', 'count' ); echo yes( $p->isStatic() ), $p->getValue(), "\n";
$n = array(); foreach ( $c->getMethods() as $m ) { $n[] = $m->name; } sort( $n ); echo implode( ',', $n ); $n = array(); foreach ( $c->getMethods( \ReflectionMethod::IS_PUBLIC ) as $m ) { $n[] = $m->name; } sort( $n ); echo ' ', implode( ',', $n ); $n = array(); foreach ( $c->getProperties() as $m ) { $n[] = $m->name; } sort( $n ); echo ' ', implode( ',', $n ), ' ', json_encode( $c->getConstants() ), $c->getConstant( 'LIMIT' ), yes( $c->hasMethod( 'nope' ) ), yes( $c->hasProperty( 'plain' ) ), yes( $c->implementsInterface( 'App\Core\Runs' ) ), yes( $c->isSubclassOf( 'App\Core\Base' ) ), "\n";
$f = new \ReflectionFunction( 'App\Core\add' ); echo $f->getName(), $f->getShortName(), $f->getReturnType(), $f->getDocComment(), $f->invoke( 1 ), $f->invokeArgs( array( 2, 3 ) ), $f->getStartLine(), basename( $f->getFileName() ), yes( $f->isInternal() ), yes( ( new \ReflectionFunction( 'strlen' ) )->isInternal() ), "\n"; $f = new \ReflectionFunction( function ( \App\Core\Runs $r, $x = 'd' ): ?string { return $x; } ); echo $f->getNumberOfParameters(), $f->getParameters()[0]->getType()->getName(), $f->getReturnType()->getName(), yes( $f->getReturnType()->allowsNull() ), "\n";
foreach ( array( function () { new \ReflectionClass( 'No\Such' ); }, function () { new \ReflectionMethod( 'App\Core\Child', 'gone' ); }, function () { new \ReflectionFunction( 'gone' ); }, function () use ( $o ) { new \ReflectionProperty( $o, 'gone' ); } ) as $t ) { try { $t(); } catch ( \ReflectionException $e ) { echo $e->getMessage(), "\n"; } }

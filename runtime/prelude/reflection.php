<?php
// Reflection, from the facts that the converter keeps about functions and classes.

class ReflectionException extends Exception {}
interface Reflector extends Stringable {}

/** Fields of a record are split by \x1f, and records by \x1e. */
function bp_facts( $text ) {
	return array_map( function ( $record ) { return explode( "\x1f", $record ); }, '' === $text ? array() : explode( "\x1e", $text ) );
}
function bp_fact_path( $path ) { return '' === $path || 0 === strpos( $path, 'prelude/' ) ? false : bp_site_path( $path ); }

abstract class ReflectionType implements Stringable {
	protected $bp_text;
	public function __construct( $text ) { $this->bp_text = $text; }
	public static function bp_make( $text ) {
		if ( '' === $text ) {
			return null;
		}
		if ( false !== strpos( $text, '|' ) ) {
			// PHP lists classes first, and then its own types in an order of its own.
			$order = array_flip( array( 'static', 'array', 'string', 'int', 'float', 'iterable', 'object', 'callable', 'bool', 'false', 'true', 'void', 'never', 'null' ) );
			$parts = explode( '|', $text );
			usort( $parts, function ( $a, $b ) use ( $order ) { return ( $order[ strtolower( $a ) ] ?? -1 ) <=> ( $order[ strtolower( $b ) ] ?? -1 ); } );
			$text = 2 === count( $parts ) && 'null' === strtolower( $parts[1] ) ? '?' . $parts[0] : implode( '|', $parts );
		}
		return false !== strpos( $text, '|' ) ? new ReflectionUnionType( $text ) : ( false !== strpos( $text, '&' ) ? new ReflectionIntersectionType( $text ) : new ReflectionNamedType( $text ) );
	}
	public function getName() { return ltrim( $this->bp_text, '?' ); }
	public function allowsNull() { return '?' === $this->bp_text[0] || in_array( 'null', explode( '|', strtolower( $this->bp_text ) ), true ) || 'mixed' === strtolower( $this->bp_text ); }
	public function isBuiltin() { return in_array( strtolower( $this->getName() ), array( 'int', 'float', 'string', 'bool', 'array', 'mixed', 'void', 'null', 'callable', 'iterable', 'object', 'never', 'false', 'true', 'static' ), true ); }
	public function __toString(): string { return $this->bp_text; }
}

class ReflectionNamedType extends ReflectionType {}
class ReflectionUnionType extends ReflectionType {
	public function getTypes() { return array_map( function ( $name ) { return new ReflectionNamedType( $name ); }, explode( '|', $this->bp_text ) ); }
}
class ReflectionIntersectionType extends ReflectionType {
	public function getTypes() { return array_map( function ( $name ) { return new ReflectionNamedType( $name ); }, explode( '&', $this->bp_text ) ); }
}
/** The value of a default as it is written. */
function bp_default_value( $text, $class ) {
	$text = trim( $text );
	$low  = strtolower( $text );
	if ( 'null' === $low || 'true' === $low || 'false' === $low ) {
		return 'null' === $low ? null : 'true' === $low;
	}
	if ( is_numeric( $text ) ) {
		return $text + 0;
	}
	if ( 'array()' === preg_replace( '/\s+/', '', $low ) || '[]' === preg_replace( '/\s+/', '', $text ) ) {
		return array();
	}
	if ( preg_match( '/^\'(.*)\'$/s', $text, $m ) ) {
		return str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $m[1] );
	}
	if ( preg_match( '/^"(.*)"$/s', $text, $m ) ) {
		return stripcslashes( $m[1] );
	}
	if ( 0 === strpos( $low, 'self::' ) || 0 === strpos( $low, 'static::' ) ) {
		$text = $class . strstr( $text, '::' );
	}
	if ( preg_match( '/^[\w\\\\]+(?:::\w+)?$/', $text ) ) {
		return constant( ltrim( $text, '\\' ) );
	}
	throw new ReflectionException( 'BloodPress cannot work out this default value: ' . $text );
}

class ReflectionParameter implements Reflector {
	public $name;
	private $bp_function;
	private $bp_at;
	private $bp_facts;
	public function __construct( $function, $param, $facts = null ) {
		if ( null === $facts ) {
			$owner = is_array( $function ) ? new ReflectionMethod( $function[0], $function[1] ) : new ReflectionFunction( $function );
			foreach ( $owner->getParameters() as $known ) {
				if ( $known->name === $param || $known->bp_at === $param ) {
					$function = $owner;
					$param    = $known->bp_at;
					$facts    = $known->bp_facts;
				}
			}
			if ( null === $facts ) {
				throw new ReflectionException( 'The parameter specified by its name could not be found' );
			}
		}
		$this->bp_function = $function;
		$this->bp_at       = $param;
		$this->bp_facts    = $facts;
		$this->name        = $facts[0];
	}
	public function getName() { return $this->name; }
	public function getPosition() { return $this->bp_at; }
	public function getType() { return ReflectionType::bp_make( $this->bp_facts[1] ); }
	public function hasType() { return '' !== $this->bp_facts[1]; }
	public function allowsNull() { return ! $this->hasType() || $this->getType()->allowsNull(); }
	public function isPassedByReference() { return (bool) ( $this->bp_facts[2] & 1 ); }
	public function canBePassedByValue() { return ! $this->isPassedByReference(); }
	public function isVariadic() { return (bool) ( $this->bp_facts[2] & 2 ); }
	public function isPromoted() { return (bool) ( $this->bp_facts[2] & 224 ); }
	public function isDefaultValueAvailable() { return '' !== $this->bp_facts[3]; }
	public function isOptional() { return $this->isVariadic() || $this->bp_at >= $this->bp_function->getNumberOfRequiredParameters(); }
	public function getDefaultValue() {
		if ( ! $this->isDefaultValueAvailable() ) {
			throw new ReflectionException( 'Internal error: Failed to retrieve the default value' );
		}
		return bp_default_value( $this->bp_facts[3], $this->bp_function instanceof ReflectionMethod ? $this->bp_function->class : '' );
	}
	public function isDefaultValueConstant() { return $this->isDefaultValueAvailable() && preg_match( '/^[A-Za-z_\\\\][\w\\\\]*(?:::\w+)?$/', $this->bp_facts[3] ) && ! in_array( strtolower( $this->bp_facts[3] ), array( 'null', 'true', 'false' ), true ); }
	public function getDefaultValueConstantName() { return $this->bp_facts[3]; }
	public function getDeclaringFunction() { return $this->bp_function; }
	public function getDeclaringClass() { return $this->bp_function instanceof ReflectionMethod ? $this->bp_function->getDeclaringClass() : null; }
	public function getClass() { return $this->hasType() && ! $this->getType()->isBuiltin() ? new ReflectionClass( $this->getType()->getName() ) : null; }
	public function isArray() { return $this->hasType() && 'array' === $this->getType()->getName(); }
	public function isCallable() { return $this->hasType() && 'callable' === $this->getType()->getName(); }
	public function getAttributes( $name = null, $flags = 0 ) { return array(); }
	public function __toString(): string { return "Parameter #{$this->bp_at} [ <" . ( $this->isOptional() ? 'optional' : 'required' ) . "> \${$this->name} ]"; }
}

abstract class ReflectionFunctionAbstract implements Reflector {
	public $name = '';
	protected $bp_all = array();
	protected $bp_internal = false;
	private function bp_fact( $i ) { return $this->bp_all[0][ $i ] ?? ''; }
	public function getName() { return $this->name; }
	public function getShortName() { return false === strrpos( $this->name, '\\' ) ? $this->name : substr( $this->name, strrpos( $this->name, '\\' ) + 1 ); }
	public function getNamespaceName() { return false === strrpos( $this->name, '\\' ) ? '' : substr( $this->name, 0, strrpos( $this->name, '\\' ) ); }
	public function inNamespace() { return '' !== $this->getNamespaceName(); }
	public function getFileName() { return bp_fact_path( $this->bp_fact( 0 ) ); }
	public function getStartLine() { return '' === $this->bp_fact( 1 ) ? false : (int) $this->bp_fact( 1 ); }
	public function getEndLine() { return '' === $this->bp_fact( 2 ) ? false : (int) $this->bp_fact( 2 ); }
	public function getDocComment() { return '' === $this->bp_fact( 5 ) ? false : $this->bp_fact( 5 ); }
	public function isInternal() { return $this->bp_internal || false === $this->getFileName(); }
	public function isUserDefined() { return ! $this->isInternal(); }
	public function returnsReference() { return (bool) ( (int) $this->bp_fact( 3 ) & 1 ); }
	public function isGenerator() { return (bool) ( (int) $this->bp_fact( 3 ) & 1024 ); }
	public function isClosure() { return '{closure}' === $this->name; }
	public function isDeprecated() { return false; }
	public function isVariadic() {
		foreach ( $this->getParameters() as $p ) {
			if ( $p->isVariadic() ) {
				return true;
			}
		}
		return false;
	}
	public function getReturnType() { return ReflectionType::bp_make( $this->bp_fact( 4 ) ); }
	public function hasReturnType() { return '' !== $this->bp_fact( 4 ); }
	public function getParameters() {
		$out = array();
		foreach ( array_slice( $this->bp_all, 1 ) as $i => $facts ) {
			$out[] = new ReflectionParameter( $this, $i, $facts );
		}
		return $out;
	}
	public function getNumberOfParameters() { return max( 0, count( $this->bp_all ) - 1 ); }
	public function getNumberOfRequiredParameters() {
		$n = 0;
		foreach ( array_slice( $this->bp_all, 1 ) as $i => $facts ) {
			if ( '' === $facts[3] && ! ( $facts[2] & 2 ) ) {
				$n = $i + 1;
			}
		}
		return $n;
	}
	public function getStaticVariables() { return array(); }
	public function getAttributes( $name = null, $flags = 0 ) { return array(); }
	public function __toString(): string { return "Function [ {$this->name} ]"; }
}
class ReflectionFunction extends ReflectionFunctionAbstract {
	const IS_DEPRECATED = 2048;
	private $bp_callable;
	public function __construct( $function ) {
		$found = bp_function( $function );
		if ( ! $found || ( ! $function instanceof Closure && ! is_string( $function ) ) ) {
			throw new ReflectionException( 'Function ' . ( is_string( $function ) ? $function : '' ) . '() does not exist' );
		}
		$this->bp_callable = $function;
		$this->bp_all      = bp_facts( $found[0] );
		$this->bp_internal = $found[1];
		$this->name        = $this->bp_all[0][6] ?? ( is_string( $function ) ? strtolower( $function ) : '{closure}' );
	}
	public function invoke( ...$args ) { return ( $this->bp_callable )( ...$args ); }
	public function invokeArgs( $args = array() ) { return call_user_func_array( $this->bp_callable, $args ); }
	public function getClosure() { return Closure::fromCallable( $this->bp_callable ); }
	public function isDisabled() { return false; }
	public function isStatic() { return (bool) ( (int) ( $this->bp_all[0][3] ?? 0 ) & 4 ); }
}
class ReflectionMethod extends ReflectionFunctionAbstract {
	const IS_STATIC    = 16;
	const IS_PUBLIC    = 1;
	const IS_PROTECTED = 2;
	const IS_PRIVATE   = 4;
	const IS_ABSTRACT  = 64;
	const IS_FINAL     = 32;
	public $class = '';
	private $bp_flags;
	public function __construct( $objectOrMethod, $method = null ) {
		if ( null === $method && is_string( $objectOrMethod ) ) {
			$parts = explode( '::', $objectOrMethod, 2 );
			if ( ! isset( $parts[1] ) ) {
				throw new ReflectionException( 'ReflectionMethod::__construct(): Argument #1 ($objectOrMethod) must be a valid method name' );
			}
			list( $objectOrMethod, $method ) = $parts;
		}
		if ( $objectOrMethod instanceof Closure && '__invoke' === strtolower( $method ) ) {
			$this->bp_all   = bp_facts( bp_function( $objectOrMethod )[0] );
			$this->name     = '__invoke';
			$this->class    = 'Closure';
			$this->bp_flags = 32;
			return;
		}
		if ( is_string( $objectOrMethod ) && ! class_exists( $objectOrMethod ) && ! interface_exists( $objectOrMethod ) && ! trait_exists( $objectOrMethod ) ) {
			throw new ReflectionException( "Class \"$objectOrMethod\" does not exist" );
		}
		$found = bp_method( $objectOrMethod, $method );
		if ( ! $found ) {
			throw new ReflectionException( 'Method ' . ( is_object( $objectOrMethod ) ? get_class( $objectOrMethod ) : $objectOrMethod ) . "::$method() does not exist" );
		}
		list( $this->class, $this->name, $this->bp_flags, $facts ) = $found;
		$this->bp_all = bp_facts( $facts );
	}
	public static function createFromMethodName( $method ) { return new static( $method ); }
	public function isPublic() { return ! ( $this->bp_flags & 192 ); }
	public function isProtected() { return (bool) ( $this->bp_flags & 64 ); }
	public function isPrivate() { return (bool) ( $this->bp_flags & 128 ); }
	public function isStatic() { return (bool) ( $this->bp_flags & 4 ); }
	public function isAbstract() { return (bool) ( $this->bp_flags & 8 ); }
	public function isFinal() { return (bool) ( $this->bp_flags & 16 ); }
	public function isConstructor() { return '__construct' === strtolower( $this->name ); }
	public function isDestructor() { return '__destruct' === strtolower( $this->name ); }
	public function getModifiers() { return ( $this->isPrivate() ? 4 : ( $this->isProtected() ? 2 : 1 ) ) | ( $this->isStatic() ? 16 : 0 ) | ( $this->isFinal() ? 32 : 0 ) | ( $this->isAbstract() ? 64 : 0 ); }
	public function getDeclaringClass() { return new ReflectionClass( $this->class ); }
	public function setAccessible( $accessible ) {}
	public function getClosure( $object = null ) {
		$name = $this->name;
		// Bound to the class, the closure may call what is private there.
		return $this->isStatic() ? Closure::bind( static function ( ...$args ) use ( $name ) { return static::$name( ...$args ); }, null, $this->class ) : Closure::bind( function ( ...$args ) use ( $name ) { return $this->$name( ...$args ); }, $object, $this->class );
	}
	public function invoke( $object = null, ...$args ) { return $this->invokeArgs( $object, $args ); }
	public function invokeArgs( $object = null, $args = array() ) {
		if ( $this->isAbstract() ) {
			throw new ReflectionException( "Trying to invoke abstract method {$this->class}::{$this->name}()" );
		}
		if ( ! $this->isStatic() && ! is_object( $object ) ) {
			throw new ReflectionException( "Trying to invoke non static method {$this->class}::{$this->name}() without an object" );
		}
		return call_user_func_array( $this->getClosure( $object ), $args );
	}
	public function hasPrototype() { return false; }
}
class ReflectionProperty implements Reflector {
	const IS_STATIC    = 16;
	const IS_READONLY  = 128;
	const IS_PUBLIC    = 1;
	const IS_PROTECTED = 2;
	const IS_PRIVATE   = 4;
	public $name;
	public $class;
	private $bp_flags = 32;
	private $bp_first = null;
	private $bp_facts = null;
	public function __construct( $class, $property ) {
		$all = bp_props( $class );
		if ( null === $all ) {
			throw new ReflectionException( "Class \"$class\" does not exist" );
		}
		$this->name = $property;
		if ( isset( $all[ $property ] ) ) {
			list( $this->bp_flags, $this->class, $this->bp_first ) = $all[ $property ];
		} elseif ( is_object( $class ) && property_exists( $class, $property ) ) {
			$this->class = get_class( $class );
		} else {
			throw new ReflectionException( 'Property ' . ( is_object( $class ) ? get_class( $class ) : $class ) . "::\$$property does not exist" );
		}
		// A public property belongs to the class nearest to the top that declares it.
		for ( $k = $this->class; $k; $k = get_parent_class( $k ) ) {
			foreach ( array_slice( bp_facts( bp_class( $k )[2] ), 1 ) as $facts ) {
				if ( $facts[0] === $property ) {
					$this->bp_facts = $facts;
					$this->class    = $k;
					break 2;
				}
			}
		}
	}
	public function getName() { return $this->name; }
	public function isPublic() { return ! ( $this->bp_flags & 192 ); }
	public function isProtected() { return (bool) ( $this->bp_flags & 64 ); }
	public function isPrivate() { return (bool) ( $this->bp_flags & 128 ); }
	public function isStatic() { return (bool) ( $this->bp_flags & 4 ); }
	public function isReadOnly() { return (bool) ( ( $this->bp_facts[3] ?? 0 ) & 256 ); }
	public function isDefault() { return null !== $this->bp_facts; }
	public function isPromoted() { return false; }
	public function getModifiers() { return ( $this->isPrivate() ? 4 : ( $this->isProtected() ? 2 : 1 ) ) | ( $this->isStatic() ? 16 : 0 ) | ( $this->isReadOnly() ? 128 : 0 ); }
	public function getDeclaringClass() { return new ReflectionClass( $this->class ); }
	public function getDocComment() { return empty( $this->bp_facts[2] ) ? false : $this->bp_facts[2]; }
	public function getType() { return ReflectionType::bp_make( $this->bp_facts[1] ?? '' ); }
	public function hasType() { return ! empty( $this->bp_facts[1] ); }
	public function hasDefaultValue() { return null !== $this->bp_facts && ( ! $this->hasType() || null !== $this->bp_first ); }
	public function getDefaultValue() { return $this->bp_first; }
	public function setAccessible( $accessible ) {}
	public function isInitialized( $object = null ) {
		$name = $this->name;
		return $this->isStatic() || Closure::bind( function () use ( $name ) { return array_key_exists( $name, get_object_vars( $this ) ); }, $object, $this->class )();
	}
	public function getValue( $object = null ) {
		$name = $this->name;
		return $this->isStatic() ? Closure::bind( static function () use ( $name ) { return static::$$name; }, null, $this->class )() : Closure::bind( function () use ( $name ) { return $this->$name; }, $object, $this->class )();
	}
	public function setValue( $object = null, $value = null ) {
		$name = $this->name;
		if ( $this->isStatic() ) {
			$value = func_num_args() > 1 ? $value : $object;
			Closure::bind( static function () use ( $name, $value ) { static::$$name = $value; }, null, $this->class )();
		} else {
			Closure::bind( function () use ( $name, $value ) { $this->$name = $value; }, $object, $this->class )();
		}
	}
	public function getAttributes( $name = null, $flags = 0 ) { return array(); }
	public function __toString(): string { return "Property [ \${$this->name} ]"; }
}
class ReflectionClassConstant implements Reflector {
	public $name;
	public $class;
	private $bp_value;
	public function __construct( $class, $constant ) {
		$all = bp_constants( $class );
		if ( ! array_key_exists( $constant, (array) $all ) ) {
			throw new ReflectionException( 'Constant ' . ( is_object( $class ) ? get_class( $class ) : $class ) . "::$constant does not exist" );
		}
		$this->name     = $constant;
		$this->class    = is_object( $class ) ? get_class( $class ) : $class;
		$this->bp_value = $all[ $constant ];
	}
	public function getName() { return $this->name; }
	public function getValue() { return $this->bp_value; }
	public function isPublic() { return true; }
	public function getDeclaringClass() { return new ReflectionClass( $this->class ); }
	public function __toString(): string { return "Constant [ {$this->name} ]"; }
}
class ReflectionClass implements Reflector {
	const IS_IMPLICIT_ABSTRACT = 16;
	const IS_EXPLICIT_ABSTRACT = 64;
	const IS_FINAL             = 32;
	public $name = '';
	private $bp_flags;
	private $bp_all;
	public function __construct( $objectOrClass ) {
		$found = is_object( $objectOrClass ) || class_exists( $objectOrClass ) || interface_exists( $objectOrClass ) || trait_exists( $objectOrClass ) ? bp_class( $objectOrClass ) : null;
		if ( ! $found ) {
			throw new ReflectionException( "Class \"$objectOrClass\" does not exist", -1 );
		}
		$this->name     = $found[0];
		$this->bp_flags = $found[1];
		$this->bp_all   = bp_facts( $found[2] );
	}
	public function getName() { return $this->name; }
	public function getShortName() { return false === strrpos( $this->name, '\\' ) ? $this->name : substr( $this->name, strrpos( $this->name, '\\' ) + 1 ); }
	public function getNamespaceName() { return false === strrpos( $this->name, '\\' ) ? '' : substr( $this->name, 0, strrpos( $this->name, '\\' ) ); }
	public function inNamespace() { return false !== strpos( $this->name, '\\' ); }
	public function getFileName() { return bp_fact_path( $this->bp_all[0][0] ?? '' ); }
	public function getStartLine() { return isset( $this->bp_all[0][1] ) ? (int) $this->bp_all[0][1] : false; }
	public function getDocComment() { return empty( $this->bp_all[0][2] ) ? false : $this->bp_all[0][2]; }
	public function isInternal() { return false === $this->getFileName(); }
	public function isUserDefined() { return ! $this->isInternal(); }
	public function isInterface() { return (bool) ( $this->bp_flags & 2048 ); }
	public function isTrait() { return (bool) ( $this->bp_flags & 4096 ); }
	public function isEnum() { return (bool) ( $this->bp_flags & 8192 ); }
	public function isFinal() { return (bool) ( $this->bp_flags & 16 ); }
	public function isReadOnly() { return (bool) ( $this->bp_flags & 256 ); }
	public function isAnonymous() { return 0 === strpos( $this->name, 'class@anonymous' ); }
	public function isAbstract() {
		if ( $this->bp_flags & 8 ) {
			return true;
		}
		foreach ( $this->isInterface() || $this->isTrait() ? $this->getMethods() : array() as $method ) {
			if ( $method->isAbstract() ) {
				return true;
			}
		}
		return false;
	}
	public function isInstantiable() { return ! ( $this->bp_flags & ( 8 | 2048 | 4096 | 8192 ) ) && ( ! $this->hasMethod( '__construct' ) || $this->getMethod( '__construct' )->isPublic() ); }
	public function isCloneable() { return $this->isInstantiable() && ( ! $this->hasMethod( '__clone' ) || $this->getMethod( '__clone' )->isPublic() ); }
	public function isIterable() { return ! ( $this->bp_flags & ( 8 | 2048 | 4096 ) ) && $this->implementsInterface( 'Traversable' ); }
	public function isInstance( $object ) { return $object instanceof $this->name; }
	public function isSubclassOf( $class ) { return is_subclass_of( $this->name, $class instanceof ReflectionClass ? $class->name : $class, true ); }
	public function implementsInterface( $interface ) {
		$name = $interface instanceof ReflectionClass ? $interface->name : $interface;
		if ( ! interface_exists( $name ) ) {
			throw new ReflectionException( class_exists( $name ) ? "$name is not an interface" : "Interface \"$name\" does not exist" );
		}
		return is_a( $this->name, $name, true );
	}
	public function getParentClass() {
		$up = get_parent_class( $this->name );
		return $up ? new ReflectionClass( $up ) : false;
	}
	public function getInterfaceNames() { return array_values( class_implements( $this->name ) ); }
	public function getInterfaces() {
		$out = array();
		foreach ( $this->getInterfaceNames() as $name ) {
			$out[ $name ] = new ReflectionClass( $name );
		}
		return $out;
	}
	public function getTraitNames() { return array_values( class_uses( $this->name ) ); }
	public function getTraits() {
		$out = array();
		foreach ( $this->getTraitNames() as $name ) {
			$out[ $name ] = new ReflectionClass( $name );
		}
		return $out;
	}
	public function getConstructor() { return $this->hasMethod( '__construct' ) ? new ReflectionMethod( $this->name, '__construct' ) : null; }
	public function hasMethod( $name ) { return null !== bp_method( $this->name, $name ); }
	public function getMethod( $name ) { return new ReflectionMethod( $this->name, $name ); }
	public function getMethods( $filter = null ) {
		$own = array();
		$out = array();
		foreach ( bp_methods( $this->name ) as $name ) {
			$method = new ReflectionMethod( $this->name, $name );
			if ( null !== $filter && ! ( $method->getModifiers() & $filter ) ) {
				continue;
			}
			// Its own come first, then its parent's.
			if ( $method->class === $this->name ) {
				$own[] = $method;
			} else {
				$out[] = $method;
			}
		}
		return array_merge( $own, $out );
	}
	public function hasProperty( $name ) { return isset( bp_props( $this->name )[ $name ] ); }
	public function getProperty( $name ) { return new ReflectionProperty( $this->name, $name ); }
	public function getProperties( $filter = null ) {
		$own = array();
		$out = array();
		foreach ( bp_props( $this->name ) as $name => $unused ) {
			$property = new ReflectionProperty( $this->name, $name );
			if ( null !== $filter && ! ( $property->getModifiers() & $filter ) ) {
				continue;
			}
			if ( $property->class === $this->name ) {
				$own[] = $property;
			} else {
				$out[] = $property;
			}
		}
		return array_merge( $own, $out );
	}
	public function getDefaultProperties() { return array_map( function ( $p ) { return $p[2]; }, bp_props( $this->name ) ); }
	public function getStaticProperties() {
		$out = array();
		foreach ( bp_props( $this->name ) as $name => $p ) {
			if ( $p[0] & 4 ) {
				$out[ $name ] = $p[2];
			}
		}
		return $out;
	}
	public function getStaticPropertyValue( $name, $default = null ) { return $this->hasProperty( $name ) ? $this->getProperty( $name )->getValue() : $default; }
	public function setStaticPropertyValue( $name, $value ) { $this->getProperty( $name )->setValue( null, $value ); }
	public function getConstants( $filter = null ) { return bp_constants( $this->name ); }
	public function hasConstant( $name ) { return array_key_exists( $name, bp_constants( $this->name ) ); }
	public function getConstant( $name ) { return bp_constants( $this->name )[ $name ] ?? false; }
	public function getReflectionConstants( $filter = null ) { return array_map( function ( $name ) { return new ReflectionClassConstant( $this->name, $name ); }, array_keys( bp_constants( $this->name ) ) ); }
	public function newInstance( ...$args ) { return $this->newInstanceArgs( $args ); }
	public function newInstanceArgs( $args = array() ) {
		$name = $this->name;
		if ( $this->getConstructor() && ! $this->getConstructor()->isPublic() ) {
			throw new ReflectionException( "Access to non-public constructor of class $name" );
		}
		return new $name( ...array_values( $args ) );
	}
	public function newInstanceWithoutConstructor() { return bp_blank( $this->name ); }
	public function getAttributes( $name = null, $flags = 0 ) { return array(); }
	public function getModifiers() { return ( $this->bp_flags & 8 ? 64 : 0 ) | ( $this->isFinal() ? 32 : 0 ); }
	public function getExtension() { return null; }
	public function getExtensionName() { return false; }
	public function __toString(): string { return "Class [ {$this->name} ]"; }
}
class ReflectionObject extends ReflectionClass {}

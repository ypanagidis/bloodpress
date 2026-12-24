<?php
// PHP's built-in classes, written in PHP. The converter adds this file to every program.

interface Traversable {}
interface Iterator extends Traversable {
	public function current();
	public function key();
	public function next();
	public function rewind();
	public function valid();
}
interface IteratorAggregate extends Traversable {
	public function getIterator();
}
interface ArrayAccess {
	public function offsetExists( $offset );
	public function offsetGet( $offset );
	public function offsetSet( $offset, $value );
	public function offsetUnset( $offset );
}
interface Countable {
	public function count();
}
interface Stringable {}
interface JsonSerializable {
	public function jsonSerialize();
}
interface Serializable {}
interface UnitEnum {}
interface BackedEnum extends UnitEnum {}

class stdClass {}
class __PHP_Incomplete_Class {}
final class Closure {}

interface Throwable extends Stringable {}

class Exception implements Throwable {
	protected $message = '';
	protected $code    = 0;
	protected string $file = '';
	protected int $line    = 0;
	private $previous      = null;

	public function __construct( $message = '', $code = 0, $previous = null ) {
		$this->message  = $message;
		$this->code     = $code;
		$this->previous = $previous;
	}
	final public function getMessage() { return $this->message; }
	final public function getCode() { return $this->code; }
	final public function getPrevious() { return $this->previous; }
	final public function getFile() { return $this->file; }
	final public function getLine() { return $this->line; }
	final public function getTrace() { return array(); }
	final public function getTraceAsString() { return '#0 {main}'; }
	public function __toString() { return get_class( $this ) . ': ' . $this->message; }
}

class Error implements Throwable {
	protected $message = '';
	protected $code    = 0;
	protected string $file = '';
	protected int $line    = 0;
	private $previous      = null;

	public function __construct( $message = '', $code = 0, $previous = null ) {
		$this->message  = $message;
		$this->code     = $code;
		$this->previous = $previous;
	}
	final public function getMessage() { return $this->message; }
	final public function getCode() { return $this->code; }
	final public function getPrevious() { return $this->previous; }
	final public function getFile() { return $this->file; }
	final public function getLine() { return $this->line; }
	final public function getTrace() { return array(); }
	final public function getTraceAsString() { return '#0 {main}'; }
	public function __toString() { return get_class( $this ) . ': ' . $this->message; }
}

class ErrorException extends Exception {}
class TypeError extends Error {}
class ValueError extends Error {}
class ArithmeticError extends Error {}
class DivisionByZeroError extends ArithmeticError {}
class ArgumentCountError extends TypeError {}
class AssertionError extends Error {}
class UnhandledMatchError extends Error {}
class JsonException extends Exception {}
class LogicException extends Exception {}
class BadFunctionCallException extends LogicException {}
class BadMethodCallException extends BadFunctionCallException {}
class DomainException extends LogicException {}
class InvalidArgumentException extends LogicException {}
class LengthException extends LogicException {}
class OutOfRangeException extends LogicException {}
class RuntimeException extends Exception {}
class OutOfBoundsException extends RuntimeException {}
class OverflowException extends RuntimeException {}
class RangeException extends RuntimeException {}
class UnderflowException extends RuntimeException {}
class UnexpectedValueException extends RuntimeException {}

// Holds what a generator function yielded. The function has already run to its end.
final class Generator implements Iterator {
	private $keys;
	private $values;
	private $at = 0;

	public function __construct( $made ) {
		$this->keys   = array();
		$this->values = array();
		foreach ( $made as $key => $value ) {
			$this->keys[]   = $key;
			$this->values[] = $value;
		}
	}
	public function current() { return $this->values[ $this->at ] ?? null; }
	public function key() { return $this->keys[ $this->at ] ?? null; }
	public function next() { ++$this->at; }
	public function rewind() { $this->at = 0; }
	public function valid() { return $this->at < count( $this->keys ); }
}

class ArrayIterator implements Iterator, ArrayAccess, Countable {
	private $storage;
	private $keys = array();
	private $at   = 0;

	public function __construct( $array = array() ) {
		$this->storage = $array;
		$this->rewind();
	}
	public function current() { return $this->storage[ $this->keys[ $this->at ] ]; }
	public function key() { return $this->keys[ $this->at ] ?? null; }
	public function next() { ++$this->at; }
	public function rewind() {
		$this->keys = array();
		foreach ( $this->storage as $key => $unused ) {
			$this->keys[] = $key;
		}
		$this->at = 0;
	}
	public function valid() { return $this->at < count( $this->keys ); }
	public function count() { return count( $this->storage ); }
	public function offsetExists( $offset ) { return isset( $this->storage[ $offset ] ); }
	public function offsetGet( $offset ) { return $this->storage[ $offset ]; }
	public function offsetSet( $offset, $value ) {
		if ( null === $offset ) {
			$this->storage[] = $value;
		} else {
			$this->storage[ $offset ] = $value;
		}
	}
	public function offsetUnset( $offset ) { unset( $this->storage[ $offset ] ); }
	public function getArrayCopy() { return $this->storage; }
}

class ArrayObject implements IteratorAggregate, ArrayAccess, Countable {
	private $storage;

	public function __construct( $array = array() ) { $this->storage = $array; }
	public function getIterator() { return new ArrayIterator( $this->storage ); }
	public function count() { return count( $this->storage ); }
	public function offsetExists( $offset ) { return isset( $this->storage[ $offset ] ); }
	public function offsetGet( $offset ) { return $this->storage[ $offset ]; }
	public function offsetSet( $offset, $value ) {
		if ( null === $offset ) {
			$this->storage[] = $value;
		} else {
			$this->storage[ $offset ] = $value;
		}
	}
	public function offsetUnset( $offset ) { unset( $this->storage[ $offset ] ); }
	public function getArrayCopy() { return $this->storage; }
}

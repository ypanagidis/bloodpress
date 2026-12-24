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
// What a resource is to the runtime. gettype() and is_object() treat it apart.
final class __resource {}
final class HashContext {}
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

interface DateTimeInterface {
	const ATOM             = 'Y-m-d\TH:i:sP';
	const COOKIE           = 'l, d-M-Y H:i:s T';
	const RFC822           = 'D, d M y H:i:s O';
	const RFC850           = 'l, d-M-y H:i:s T';
	const RFC1036          = 'D, d M y H:i:s O';
	const RFC1123          = 'D, d M Y H:i:s O';
	const RFC7231          = 'D, d M Y H:i:s \G\M\T';
	const RFC2822          = 'D, d M Y H:i:s O';
	const RFC3339          = 'Y-m-d\TH:i:sP';
	const RFC3339_EXTENDED = 'Y-m-d\TH:i:s.vP';
	const RSS              = 'D, d M Y H:i:s O';
	const W3C              = 'Y-m-d\TH:i:sP';
}

class DateException extends Exception {}
class DateMalformedStringException extends DateException {}
class DateInvalidTimeZoneException extends DateException {}
class DateMalformedIntervalStringException extends DateException {}

class DateTimeZone {
	const AFRICA      = 1;
	const AMERICA     = 2;
	const ANTARCTICA  = 4;
	const ARCTIC      = 8;
	const ASIA        = 16;
	const ATLANTIC    = 32;
	const AUSTRALIA   = 64;
	const EUROPE      = 128;
	const INDIAN      = 256;
	const PACIFIC     = 512;
	const UTC         = 1024;
	const ALL         = 2047;
	const ALL_WITH_BC = 4095;
	const PER_COUNTRY = 4096;
	private $zone;

	public function __construct( $timezone ) {
		$zone = bp_date_zone( $timezone );
		if ( false === $zone ) {
			throw new DateInvalidTimeZoneException( "DateTimeZone::__construct(): Unknown or bad timezone ($timezone)" );
		}
		$this->zone = $zone;
	}
	public function getName() { return $this->zone; }
	public function getOffset( $datetime ) { return bp_date_offset( $this->zone, $datetime->getTimestamp() )[0]; }
	public function getLocation() { return false; }
	// The moment it starts, then each change found by looking a day at a time.
	public function getTransitions( $begin = PHP_INT_MIN, $end = 2147483647 ) {
		$begin = max( $begin, -2208988800 );
		$end   = min( $end, 2147483647 );
		$out   = array( $this->transition( $begin ) );
		$last  = $out[0];
		for ( $at = $begin; $at < $end; $at += 604800 ) {
			$next = min( $at + 604800, $end );
			$now  = $this->transition( $next );
			if ( $now['offset'] === $last['offset'] && $now['isdst'] === $last['isdst'] ) {
				continue;
			}
			$low  = $at;
			$high = $next;
			while ( $high - $low > 1 ) {
				$middle = intdiv( $low + $high, 2 );
				$there  = $this->transition( $middle );
				if ( $there['offset'] === $last['offset'] && $there['isdst'] === $last['isdst'] ) {
					$low = $middle;
				} else {
					$high = $middle;
				}
			}
			$last  = $this->transition( $high );
			$out[] = $last;
		}
		return $out;
	}
	private function transition( $at ) {
		$o = bp_date_offset( $this->zone, $at );
		return array( 'ts' => $at, 'time' => gmdate( 'Y-m-d\TH:i:sP', $at ), 'offset' => $o[0], 'isdst' => $o[1], 'abbr' => $o[2] );
	}
	public static function listIdentifiers( $group = self::ALL, $country = null ) { return timezone_identifiers_list( $group, $country ); }
	public static function listAbbreviations() { return array(); }
	public function __serialize(): array { return array( 'timezone_type' => 3, 'timezone' => $this->zone ); }
	public function __unserialize( array $data ): void { $this->zone = $data['timezone']; }
}

class DateInterval {
	public $y = 0;
	public $m = 0;
	public $d = 0;
	public $h = 0;
	public $i = 0;
	public $s = 0;
	public $f = 0;
	public $invert = 0;
	public $days = false;
	public $from_string = false;

	public function __construct( $duration ) {
		if ( ! preg_match( '/^P(?=.)(?:(\d+)Y)?(?:(\d+)M)?(?:(\d+)W)?(?:(\d+)D)?(?:T(?=.)(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', $duration, $p ) ) {
			throw new DateMalformedIntervalStringException( "DateInterval::__construct(): Unknown or bad format ($duration)" );
		}
		$this->y = (int) ( $p[1] ?? 0 );
		$this->m = (int) ( $p[2] ?? 0 );
		$this->d = (int) ( $p[3] ?? 0 ) * 7 + (int) ( $p[4] ?? 0 );
		$this->h = (int) ( $p[5] ?? 0 );
		$this->i = (int) ( $p[6] ?? 0 );
		$this->s = (int) ( $p[7] ?? 0 );
	}
	public function format( $format ) {
		$parts = array(
			'Y' => sprintf( '%02d', $this->y ), 'y' => $this->y, 'M' => sprintf( '%02d', $this->m ), 'm' => $this->m, 'D' => sprintf( '%02d', $this->d ), 'd' => $this->d,
			'H' => sprintf( '%02d', $this->h ), 'h' => $this->h, 'I' => sprintf( '%02d', $this->i ), 'i' => $this->i, 'S' => sprintf( '%02d', $this->s ), 's' => $this->s,
			'F' => sprintf( '%06d', $this->f * 1000000 ), 'f' => (int) ( $this->f * 1000000 ), 'a' => false === $this->days ? '(unknown)' : $this->days,
			'R' => $this->invert ? '-' : '+', 'r' => $this->invert ? '-' : '', '%' => '%',
		);
		return preg_replace_callback( '/%(.)/s', fn( $m ) => $parts[ $m[1] ] ?? $m[0], $format );
	}
}

// Everything DateTime and DateTimeImmutable share. `moved` is the object a change happens on.
trait BP_Date {
	private $at     = 0;
	private $micros = 0;
	private $zone   = 'UTC';

	public function __construct( $datetime = 'now', $timezone = null ) {
		$zone = $timezone ? $timezone->getName() : date_default_timezone_get();
		$read = '' === (string) $datetime ? bp_date_read( 'now', $zone ) : bp_date_read( $datetime, $zone );
		if ( false === $read ) {
			throw new DateMalformedStringException( static::class . "::__construct(): Failed to parse time string ($datetime) at position 0 (" . substr( $datetime, 0, 1 ) . '): The timezone could not be found in the database' );
		}
		list( $this->at, $this->micros, $this->zone ) = $read;
	}
	public function format( $format ) { return bp_date_format( $format, $this->at, $this->micros, 'Z' === $this->zone ? 'UTC' : $this->zone ); }
	public function getTimestamp() { return $this->at; }
	public function getMicrosecond() { return $this->micros; }
	public function getTimezone() { return new DateTimeZone( $this->zone ); }
	public function getOffset() { return bp_date_offset( $this->zone, $this->at )[0]; }
	public function setTimestamp( $timestamp ) { $d = $this->moved(); $d->at = (int) $timestamp; $d->micros = 0; return $d; }
	public function setTimezone( $timezone ) { $d = $this->moved(); $d->zone = $timezone->getName(); return $d; }
	public function setTime( $hour, $minute, $second = 0, $microsecond = 0 ) {
		$d         = $this->moved();
		$d->at     = bp_date_make( $d->zone, (int) $d->format( 'Y' ), (int) $d->format( 'n' ), (int) $d->format( 'j' ), $hour, $minute, $second );
		$d->micros = $microsecond;
		return $d;
	}
	public function setDate( $year, $month, $day ) {
		$d     = $this->moved();
		$d->at = bp_date_make( $d->zone, $year, $month, $day, (int) $d->format( 'G' ), (int) $d->format( 'i' ), (int) $d->format( 's' ) );
		return $d;
	}
	public function setISODate( $year, $week, $day = 1 ) {
		$d      = $this->moved();
		$fourth = (int) gmdate( 'N', gmmktime( 0, 0, 0, 1, 4, $year ) );
		return $d->setDate( $year, 1, 4 - $fourth + 1 + ( $week - 1 ) * 7 + $day - 1 );
	}
	public function modify( $modifier ) {
		$read = bp_date_read( $modifier, $this->zone, $this->at, $this->micros );
		if ( false === $read ) {
			throw new DateMalformedStringException( static::class . "::modify(): Failed to parse time string ($modifier) at position 0 (" . substr( $modifier, 0, 1 ) . '): The timezone could not be found in the database' );
		}
		$d         = $this->moved();
		$d->at     = $read[0];
		$d->micros = $read[1];
		return $d;
	}
	public function add( $interval ) { return $this->shift( $interval, $interval->invert ? -1 : 1 ); }
	public function sub( $interval ) { return $this->shift( $interval, $interval->invert ? 1 : -1 ); }
	private function shift( $v, $sign ) {
		$d     = $this->moved();
		$days  = false !== $v->days && $v->from_string ? $v->days : $v->d;
		$d->at = bp_date_make( $d->zone, (int) $d->format( 'Y' ) + $sign * $v->y, (int) $d->format( 'n' ) + $sign * $v->m, (int) $d->format( 'j' ) + $sign * $days, (int) $d->format( 'G' ), (int) $d->format( 'i' ), (int) $d->format( 's' ) );
		$d->at += $sign * ( $v->h * 3600 + $v->i * 60 + $v->s );
		return $d;
	}
	public function diff( $other, $absolute = false ) {
		$out = new DateInterval( 'PT0S' );
		$a   = $this;
		$b   = $other;
		if ( $b->getTimestamp() < $a->getTimestamp() || ( $b->getTimestamp() === $a->getTimestamp() && $b->getMicrosecond() < $a->getMicrosecond() ) ) {
			$out->invert = $absolute ? 0 : 1;
			$a           = $other;
			$b           = $this;
		}
		$from  = array_map( 'intval', explode( ' ', $a->format( 'Y n j G i s u' ) ) );
		$to    = array_map( 'intval', explode( ' ', $b->format( 'Y n j G i s u' ) ) );
		$parts = array();
		foreach ( $from as $k => $v ) {
			$parts[ $k ] = $to[ $k ] - $v;
		}
		// Borrow from the next larger unit, smallest first.
		foreach ( array( 6 => 1000000, 5 => 60, 4 => 60, 3 => 24 ) as $k => $size ) {
			if ( $parts[ $k ] < 0 ) {
				$parts[ $k ] += $size;
				--$parts[ $k - 1 ];
			}
		}
		// A short month may not be enough, so go on to the one before it.
		for ( $back = 1; $parts[2] < 0; $back++ ) {
			$parts[2] += (int) gmdate( 't', gmmktime( 0, 0, 0, $to[1] - $back, 1, $to[0] ) );
			--$parts[1];
		}
		if ( $parts[1] < 0 ) {
			$parts[1] += 12;
			--$parts[0];
		}
		list( $out->y, $out->m, $out->d, $out->h, $out->i, $out->s ) = $parts;
		$out->f    = $parts[6] / 1000000;
		$out->days = (int) floor( ( $b->getTimestamp() + $b->getOffset() - $a->getTimestamp() - $a->getOffset() ) / 86400 );
		return $out;
	}
	public static function createFromFormat( $format, $datetime, $timezone = null ) {
		$read = bp_date_scan( $format, $datetime, $timezone ? $timezone->getName() : date_default_timezone_get() );
		return false === $read ? false : self::made( $read );
	}
	public static function createFromInterface( $object ) { return self::made( array( $object->getTimestamp(), $object->getMicrosecond(), $object->getTimezone()->getName() ) ); }
	private static function made( $read ) {
		$d = new static( '@0' );
		list( $d->at, $d->micros, $d->zone ) = $read;
		return $d;
	}
	public static function getLastErrors() { return false; }
	public function __serialize(): array { return array( 'date' => $this->format( 'Y-m-d H:i:s.u' ), 'timezone_type' => 3, 'timezone' => $this->zone ); }
	public function __unserialize( array $data ): void { list( $this->at, $this->micros, $this->zone ) = bp_date_read( $data['date'], $data['timezone'] ); }
}

class DateTime implements DateTimeInterface {
	use BP_Date;
	private function moved() { return $this; }
	public static function createFromImmutable( $object ) { return self::createFromInterface( $object ); }
}

class DateTimeImmutable implements DateTimeInterface {
	use BP_Date;
	private function moved() { return clone $this; }
	public static function createFromMutable( $object ) { return self::createFromInterface( $object ); }
}

class DatePeriod implements IteratorAggregate {
	const EXCLUDE_START_DATE = 1;
	public $start;
	public $end;
	public $interval;
	public $recurrences;
	private $options;

	public function __construct( $start, $interval, $end, $options = 0 ) {
		$this->start    = $start;
		$this->interval = $interval;
		$this->options  = $options;
		if ( is_int( $end ) ) {
			$this->recurrences = $end;
		} else {
			$this->end = $end;
		}
	}
	public function getIterator(): Iterator {
		$out = array();
		$at  = clone $this->start;
		for ( $n = 0; null === $this->end ? $n <= $this->recurrences : $at->getTimestamp() < $this->end->getTimestamp(); $n++ ) {
			if ( $n || ! ( $this->options & self::EXCLUDE_START_DATE ) ) {
				$out[] = clone $at;
			}
			$at = ( clone $at )->add( $this->interval );
		}
		return new ArrayIterator( $out );
	}
}

function date_create( $datetime = 'now', $timezone = null ) {
	try {
		return new DateTime( $datetime, $timezone );
	} catch ( Exception $e ) {
		return false;
	}
}
function date_create_immutable( $datetime = 'now', $timezone = null ) {
	try {
		return new DateTimeImmutable( $datetime, $timezone );
	} catch ( Exception $e ) {
		return false;
	}
}
function date_create_from_format( $format, $datetime, $timezone = null ) { return DateTime::createFromFormat( $format, $datetime, $timezone ); }
function date_create_immutable_from_format( $format, $datetime, $timezone = null ) { return DateTimeImmutable::createFromFormat( $format, $datetime, $timezone ); }
function date_format( $object, $format ) { return $object->format( $format ); }
function date_diff( $a, $b, $absolute = false ) { return $a->diff( $b, $absolute ); }
function timezone_open( $timezone ) {
	try {
		return new DateTimeZone( $timezone );
	} catch ( Exception $e ) {
		return false;
	}
}
function timezone_offset_get( $zone, $datetime ) { return $zone->getOffset( $datetime ); }
function timezone_transitions_get( $zone, $begin = PHP_INT_MIN, $end = 2147483647 ) { return $zone->getTransitions( $begin, $end ); }
function date_parse( $datetime ) {
	$at = strtotime( $datetime );
	$d  = date_create( $datetime );
	return array( 'year' => $d ? (int) $d->format( 'Y' ) : false, 'month' => $d ? (int) $d->format( 'n' ) : false, 'day' => $d ? (int) $d->format( 'j' ) : false, 'hour' => $d ? (int) $d->format( 'G' ) : false, 'minute' => $d ? (int) $d->format( 'i' ) : false, 'second' => $d ? (int) $d->format( 's' ) : false, 'warning_count' => 0, 'error_count' => false === $at ? 1 : 0 );
}

class mysqli_sql_exception extends RuntimeException {}
class mysqli {
	public $affected_rows = 0;
	public $client_info   = 'mysqlnd 8.4';
	public $connect_errno = 0;
	public $connect_error = null;
	public $errno         = 0;
	public $error         = '';
	public $field_count   = 0;
	public $host_info     = 'BloodPress';
	public $insert_id     = 0;
	public $server_info   = '8.0.0-bloodpress';
	public $server_version = 80000;

	public function __construct( $host = null, $user = null, $password = null, $database = null, $port = null, $socket = null ) {
		if ( null !== $host ) {
			mysqli_real_connect( $this, $host, $user, $password, $database, $port, $socket );
		}
	}
	public function real_connect( $host = null, $user = null, $password = null, $database = null, $port = null, $socket = null ) { return mysqli_real_connect( $this, $host, $user, $password, $database, $port, $socket ); }
	public function select_db( $name ) { return mysqli_select_db( $this, $name ); }
	public function query( $sql ) { return mysqli_query( $this, $sql ); }
	public function real_query( $sql ) { return mysqli_real_query( $this, $sql ); }
	public function real_escape_string( $text ) { return mysqli_real_escape_string( $this, $text ); }
	public function escape_string( $text ) { return mysqli_real_escape_string( $this, $text ); }
	public function set_charset( $charset ) { return true; }
	public function character_set_name() { return 'utf8mb4'; }
	public function get_server_info() { return $this->server_info; }
	public function more_results() { return false; }
	public function next_result() { return false; }
	public function options( $option, $value ) { return true; }
	public function ping() { return true; }
	public function begin_transaction() { return mysqli_real_query( $this, 'START TRANSACTION' ); }
	public function commit() { return mysqli_real_query( $this, 'COMMIT' ); }
	public function rollback() { return mysqli_real_query( $this, 'ROLLBACK' ); }
	public function close() { return true; }
}
class mysqli_result implements IteratorAggregate {
	public $field_count = 0;
	public $num_rows    = 0;

	public function fetch_array( $mode = MYSQLI_BOTH ) { return mysqli_fetch_array( $this, $mode ); }
	public function fetch_assoc() { return mysqli_fetch_assoc( $this ); }
	public function fetch_row() { return mysqli_fetch_row( $this ); }
	public function fetch_all( $mode = MYSQLI_NUM ) { return mysqli_fetch_all( $this, $mode ); }
	public function fetch_object( $class = 'stdClass' ) { return mysqli_fetch_object( $this, $class ); }
	public function fetch_field() { return mysqli_fetch_field( $this ); }
	public function fetch_fields() { return mysqli_fetch_fields( $this ); }
	public function data_seek( $row ) { return mysqli_data_seek( $this, $row ); }
	public function free() { mysqli_free_result( $this ); }
	public function free_result() { mysqli_free_result( $this ); }
	public function close() { mysqli_free_result( $this ); }
	public function getIterator(): Iterator { return new ArrayIterator( mysqli_fetch_all( $this, MYSQLI_ASSOC ) ); }
}

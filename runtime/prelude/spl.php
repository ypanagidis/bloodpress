<?php
// PHP's standard library of iterators and data structures.

interface OuterIterator extends Iterator {
	public function getInnerIterator();
}
interface RecursiveIterator extends Iterator {
	public function hasChildren();
	public function getChildren();
}
interface SeekableIterator extends Iterator {
	public function seek( int $offset );
}
interface SplObserver {
	public function update( SplSubject $subject );
}
interface SplSubject {
	public function attach( SplObserver $observer );
	public function detach( SplObserver $observer );
	public function notify();
}

class EmptyIterator implements Iterator {
	public function current(): mixed { throw new BadMethodCallException( 'Accessing the value of an EmptyIterator' ); }
	public function key(): mixed { throw new BadMethodCallException( 'Accessing the key of an EmptyIterator' ); }
	public function next(): void {}
	public function rewind(): void {}
	public function valid(): bool { return false; }
}

class IteratorIterator implements OuterIterator {
	private $bp_inner;
	public function __construct( Traversable $iterator, ?string $class = null ) {
		while ( $iterator instanceof IteratorAggregate ) {
			$iterator = $iterator->getIterator();
		}
		$this->bp_inner = $iterator;
	}
	public function getInnerIterator() { return $this->bp_inner; }
	public function rewind(): void { $this->bp_inner->rewind(); }
	public function valid(): bool { return $this->bp_inner->valid(); }
	public function key(): mixed { return $this->bp_inner->key(); }
	public function current(): mixed { return $this->bp_inner->current(); }
	public function next(): void { $this->bp_inner->next(); }
	public function __call( $name, $args ) { return $this->bp_inner->$name( ...$args ); }
}
class NoRewindIterator extends IteratorIterator {
	private $bp_started = false;
	public function rewind(): void {
		if ( ! $this->bp_started ) {
			$this->bp_started = true;
			parent::rewind();
		}
	}
}
class InfiniteIterator extends IteratorIterator {
	public function next(): void {
		parent::next();
		if ( ! $this->valid() ) {
			$this->rewind();
		}
	}
}
abstract class FilterIterator extends IteratorIterator {
	abstract public function accept(): bool;
	public function __construct( Iterator $iterator ) { parent::__construct( $iterator ); }
	private function bp_skip() {
		while ( $this->getInnerIterator()->valid() && ! $this->accept() ) {
			$this->getInnerIterator()->next();
		}
	}
	public function rewind(): void {
		$this->getInnerIterator()->rewind();
		$this->bp_skip();
	}
	public function next(): void {
		$this->getInnerIterator()->next();
		$this->bp_skip();
	}
}
class CallbackFilterIterator extends FilterIterator {
	private $bp_callback;
	public function __construct( Iterator $iterator, callable $callback ) {
		parent::__construct( $iterator );
		$this->bp_callback = $callback;
	}
	public function accept(): bool { return (bool) call_user_func( $this->bp_callback, $this->current(), $this->key(), $this->getInnerIterator() ); }
}
abstract class RecursiveFilterIterator extends FilterIterator implements RecursiveIterator {
	public function __construct( RecursiveIterator $iterator ) { parent::__construct( $iterator ); }
	public function hasChildren() { return $this->getInnerIterator()->hasChildren(); }
	public function getChildren() { return new static( $this->getInnerIterator()->getChildren() ); }
}
class ParentIterator extends RecursiveFilterIterator {
	public function accept(): bool { return $this->getInnerIterator()->hasChildren(); }
}
class RecursiveCallbackFilterIterator extends CallbackFilterIterator implements RecursiveIterator {
	private $bp_callback2;
	public function __construct( RecursiveIterator $iterator, callable $callback ) {
		parent::__construct( $iterator, $callback );
		$this->bp_callback2 = $callback;
	}
	public function hasChildren() { return $this->getInnerIterator()->hasChildren(); }
	public function getChildren() { return new static( $this->getInnerIterator()->getChildren(), $this->bp_callback2 ); }
}
class LimitIterator extends IteratorIterator {
	private $bp_offset;
	private $bp_limit;
	private $bp_at = 0;
	public function __construct( Iterator $iterator, int $offset = 0, int $limit = -1 ) {
		parent::__construct( $iterator );
		$this->bp_offset = $offset;
		$this->bp_limit  = $limit;
	}
	public function rewind(): void {
		parent::rewind();
		for ( $this->bp_at = 0; $this->bp_at < $this->bp_offset && parent::valid(); $this->bp_at++ ) {
			parent::next();
		}
	}
	public function valid(): bool { return ( -1 === $this->bp_limit || $this->bp_at < $this->bp_offset + $this->bp_limit ) && parent::valid(); }
	public function next(): void {
		$this->bp_at++;
		if ( -1 === $this->bp_limit || $this->bp_at < $this->bp_offset + $this->bp_limit ) {
			parent::next();
		}
	}
	public function getPosition() { return $this->bp_at; }
}
class AppendIterator extends IteratorIterator {
	private $bp_all = array();
	private $bp_at  = 0;
	public function __construct() { parent::__construct( new EmptyIterator() ); }
	public function append( Iterator $iterator ) {
		$this->bp_all[] = $iterator;
		if ( 1 === count( $this->bp_all ) ) {
			$iterator->rewind();
		}
	}
	public function getInnerIterator() { return $this->bp_all[ $this->bp_at ] ?? null; }
	private function bp_skip() {
		while ( isset( $this->bp_all[ $this->bp_at ] ) && ! $this->bp_all[ $this->bp_at ]->valid() ) {
			$this->bp_at++;
			if ( isset( $this->bp_all[ $this->bp_at ] ) ) {
				$this->bp_all[ $this->bp_at ]->rewind();
			}
		}
	}
	public function rewind(): void {
		$this->bp_at = 0;
		if ( $this->bp_all ) {
			$this->bp_all[0]->rewind();
			$this->bp_skip();
		}
	}
	public function valid(): bool { return isset( $this->bp_all[ $this->bp_at ] ) && $this->bp_all[ $this->bp_at ]->valid(); }
	public function current(): mixed { return $this->valid() ? $this->bp_all[ $this->bp_at ]->current() : null; }
	public function key(): mixed { return $this->valid() ? $this->bp_all[ $this->bp_at ]->key() : null; }
	public function next(): void {
		if ( isset( $this->bp_all[ $this->bp_at ] ) ) {
			$this->bp_all[ $this->bp_at ]->next();
			$this->bp_skip();
		}
	}
}
class RegexIterator extends FilterIterator {
	const USE_KEY      = 1;
	const INVERT_MATCH = 2;
	const MATCH        = 0;
	const GET_MATCH    = 1;
	const ALL_MATCHES  = 2;
	const SPLIT        = 3;
	const REPLACE      = 4;
	public $replacement = null;
	private $bp_rule;
	private $bp_found = null;
	public function __construct( Iterator $iterator, string $pattern, int $mode = self::MATCH, int $flags = 0, int $pregFlags = 0 ) {
		parent::__construct( $iterator );
		$this->bp_rule = array( $pattern, $mode, $flags, $pregFlags );
	}
	public function accept(): bool {
		list( $pattern, $mode, $flags, $preg_flags ) = $this->bp_rule;
		$this->bp_found = null;
		$text           = (string) ( $flags & self::USE_KEY ? parent::key() : parent::current() );
		switch ( $mode ) {
			case self::MATCH:
				$ok = preg_match( $pattern, $text ) > 0;
				break;
			case self::GET_MATCH:
				$ok = preg_match( $pattern, $text, $this->bp_found, $preg_flags ) > 0;
				break;
			case self::ALL_MATCHES:
				preg_match_all( $pattern, $text, $this->bp_found, $preg_flags ? $preg_flags : PREG_PATTERN_ORDER );
				$ok = true;
				break;
			case self::SPLIT:
				$this->bp_found = preg_split( $pattern, $text, -1, $preg_flags );
				$ok             = count( $this->bp_found ) > 1;
				break;
			default:
				$ok             = preg_match( $pattern, $text ) > 0;
				$this->bp_found = preg_replace( $pattern, (string) $this->replacement, $text );
		}
		return $flags & self::INVERT_MATCH ? ! $ok : $ok;
	}
	public function current(): mixed { return null === $this->bp_found ? parent::current() : $this->bp_found; }
	public function getRegex() { return $this->bp_rule[0]; }
	public function getMode() { return $this->bp_rule[1]; }
	public function getFlags() { return $this->bp_rule[2]; }
}
class RecursiveRegexIterator extends RegexIterator implements RecursiveIterator {
	private $bp_args;
	public function __construct( RecursiveIterator $iterator, string $pattern, int $mode = self::MATCH, int $flags = 0, int $pregFlags = 0 ) {
		parent::__construct( $iterator, $pattern, $mode, $flags, $pregFlags );
		$this->bp_args = array( $pattern, $mode, $flags, $pregFlags );
	}
	public function hasChildren() { return $this->getInnerIterator()->hasChildren(); }
	public function getChildren() { return new static( $this->getInnerIterator()->getChildren(), ...$this->bp_args ); }
}
class RecursiveArrayIterator extends ArrayIterator implements RecursiveIterator {
	const CHILD_ARRAYS_ONLY = 4;
	public function hasChildren() {
		$v = $this->current();
		return is_array( $v ) || is_object( $v );
	}
	public function getChildren() { return new static( $this->current() ); }
}
class RecursiveIteratorIterator implements OuterIterator {
	const LEAVES_ONLY     = 0;
	const SELF_FIRST      = 1;
	const CHILD_FIRST     = 2;
	const CATCH_GET_CHILD = 16;
	private $bp_mode;
	private $bp_max = -1;
	private $bp_stack;
	private $bp_states;
	public function __construct( Traversable $iterator, int $mode = self::LEAVES_ONLY, int $flags = 0 ) {
		while ( $iterator instanceof IteratorAggregate ) {
			$iterator = $iterator->getIterator();
		}
		$this->bp_mode   = $mode;
		$this->bp_stack  = array( $iterator );
		$this->bp_states = array( 'start' );
	}
	public function rewind(): void {
		while ( count( $this->bp_stack ) > 1 ) {
			array_pop( $this->bp_stack );
			$this->endChildren();
		}
		$this->bp_states = array( 'start' );
		$this->bp_stack[0]->rewind();
		$this->beginIteration();
		$this->bp_step();
	}
	public function next(): void { $this->bp_step(); }
	private function bp_step() {
		while ( true ) {
			$level = count( $this->bp_stack ) - 1;
			$it    = $this->bp_stack[ $level ];
			$state = $this->bp_states[ $level ];
			if ( 'next' === $state ) {
				$it->next();
				$state = 'start';
			}
			if ( 'start' === $state ) {
				if ( $it->valid() ) {
					$is_branch = $this->callHasChildren();
					if ( $is_branch && ( -1 === $this->bp_max || $this->bp_max > $level ) ) {
						$state = self::SELF_FIRST === $this->bp_mode ? 'self' : 'call';
					} elseif ( $is_branch && self::LEAVES_ONLY === $this->bp_mode ) {
						// Too deep to enter, and not a leaf either.
						$this->bp_states[ $level ] = 'next';
						continue;
					} else {
						$this->nextElement();
						$this->bp_states[ $level ] = 'next';
						return;
					}
				}
			}
			if ( 'self' === $state ) {
				$this->nextElement();
				$this->bp_states[ $level ] = 'call';
				return;
			}
			if ( 'child' === $state ) {
				$this->nextElement();
				$this->bp_states[ $level ] = 'next';
				return;
			}
			if ( 'call' === $state ) {
				$child                     = $this->callGetChildren();
				$this->bp_states[ $level ] = self::CHILD_FIRST === $this->bp_mode ? 'child' : 'next';
				if ( null === $child ) {
					continue;
				}
				$this->bp_stack[]  = $child;
				$this->bp_states[] = 'start';
				$child->rewind();
				$this->beginChildren();
				continue;
			}
			if ( 0 === $level ) {
				$this->endIteration();
				return;
			}
			array_pop( $this->bp_stack );
			array_pop( $this->bp_states );
			$this->endChildren();
		}
	}
	public function valid(): bool {
		for ( $i = count( $this->bp_stack ) - 1; $i >= 0; $i-- ) {
			if ( $this->bp_stack[ $i ]->valid() ) {
				return true;
			}
		}
		return false;
	}
	public function key(): mixed { return $this->getInnerIterator()->key(); }
	public function current(): mixed { return $this->getInnerIterator()->current(); }
	public function getDepth() { return count( $this->bp_stack ) - 1; }
	public function getSubIterator( ?int $level = null ) { return $this->bp_stack[ $level ?? count( $this->bp_stack ) - 1 ] ?? null; }
	public function getInnerIterator() { return $this->bp_stack[ count( $this->bp_stack ) - 1 ]; }
	public function beginIteration() {}
	public function endIteration() {}
	public function callHasChildren() { return $this->getInnerIterator()->hasChildren(); }
	public function callGetChildren() { return $this->getInnerIterator()->getChildren(); }
	public function beginChildren() {}
	public function endChildren() {}
	public function nextElement() {}
	public function setMaxDepth( int $maxDepth = -1 ) { $this->bp_max = $maxDepth; }
	public function getMaxDepth() { return -1 === $this->bp_max ? false : $this->bp_max; }
	public function __call( $name, $args ) { return $this->getInnerIterator()->$name( ...$args ); }
}

// Files and folders

class SplFileInfo implements Stringable {
	private $bp_path;
	public function __construct( string $filename ) { $this->bp_path = $filename; }
	public function getPathname() { return $this->bp_path; }
	public function getFilename() { return basename( $this->bp_path ); }
	public function getBasename( string $suffix = '' ) { return basename( $this->bp_path, $suffix ); }
	public function getExtension() { return pathinfo( $this->bp_path, PATHINFO_EXTENSION ); }
	public function getPath() {
		$at = strrpos( $this->bp_path, '/' );
		return false === $at ? '' : substr( $this->bp_path, 0, $at );
	}
	public function getRealPath() { return realpath( $this->bp_path ); }
	public function getSize() { return filesize( $this->bp_path ); }
	public function getMTime() { return filemtime( $this->bp_path ); }
	public function getCTime() { return filectime( $this->bp_path ); }
	public function getATime() { return fileatime( $this->bp_path ); }
	public function getPerms() { return fileperms( $this->bp_path ); }
	public function getInode() { return fileinode( $this->bp_path ); }
	public function getOwner() { return fileowner( $this->bp_path ); }
	public function getGroup() { return filegroup( $this->bp_path ); }
	public function getType() { return is_link( $this->bp_path ) ? 'link' : ( is_dir( $this->bp_path ) ? 'dir' : 'file' ); }
	public function isFile() { return is_file( $this->bp_path ); }
	public function isDir() { return is_dir( $this->bp_path ); }
	public function isLink() { return is_link( $this->bp_path ); }
	public function isReadable() { return is_readable( $this->bp_path ); }
	public function isWritable() { return is_writable( $this->bp_path ); }
	public function isExecutable() { return is_executable( $this->bp_path ); }
	public function getFileInfo( ?string $class = null ) {
		$class = $class ? $class : 'SplFileInfo';
		return new $class( $this->bp_path );
	}
	public function __toString(): string { return $this->bp_path; }
	protected function bp_move( $path ) { $this->bp_path = $path; }
}
class DirectoryIterator extends SplFileInfo implements SeekableIterator {
	protected $bp_folder;
	protected $bp_names;
	protected $bp_at = 0;
	public function __construct( string $directory ) {
		$names = scandir( $directory );
		if ( false === $names ) {
			throw new UnexpectedValueException( static::class . "::__construct($directory): Failed to open directory: No such file or directory" );
		}
		$this->bp_folder = rtrim( $directory, '/' );
		$this->bp_names  = $this->bp_wanted( $names );
		parent::__construct( $directory );
		$this->bp_show();
	}
	protected function bp_wanted( $names ) { return $names; }
	protected function bp_show() { $this->bp_move( isset( $this->bp_names[ $this->bp_at ] ) ? $this->bp_folder . '/' . $this->bp_names[ $this->bp_at ] : '' ); }
	public function getFilename() { return $this->bp_names[ $this->bp_at ] ?? ''; }
	public function getPath() { return $this->bp_folder; }
	public function isDot() { return '.' === $this->getFilename() || '..' === $this->getFilename(); }
	public function rewind(): void { $this->seek( 0 ); }
	public function valid(): bool { return isset( $this->bp_names[ $this->bp_at ] ); }
	public function key(): mixed { return $this->bp_at; }
	public function current(): mixed { return $this; }
	public function next(): void { $this->seek( $this->bp_at + 1 ); }
	public function seek( int $offset ) {
		$this->bp_at = $offset;
		$this->bp_show();
	}
}
class FilesystemIterator extends DirectoryIterator {
	const CURRENT_MODE_MASK   = 240;
	const CURRENT_AS_PATHNAME = 32;
	const CURRENT_AS_FILEINFO = 0;
	const CURRENT_AS_SELF     = 16;
	const KEY_MODE_MASK       = 3840;
	const KEY_AS_PATHNAME     = 0;
	const FOLLOW_SYMLINKS     = 16384;
	const KEY_AS_FILENAME     = 256;
	const NEW_CURRENT_AND_KEY = 256;
	const OTHER_MODE_MASK     = 28672;
	const SKIP_DOTS           = 4096;
	const UNIX_PATHS          = 8192;
	protected $bp_flags;
	public function __construct( string $directory, int $flags = 4096 ) {
		$this->bp_flags = $flags | self::SKIP_DOTS;
		parent::__construct( $directory );
	}
	protected function bp_wanted( $names ) { return $this->bp_flags & self::SKIP_DOTS ? array_values( array_diff( $names, array( '.', '..' ) ) ) : $names; }
	public function key(): mixed { return $this->bp_flags & self::KEY_AS_FILENAME ? $this->getFilename() : $this->getPathname(); }
	public function current(): mixed {
		if ( $this->bp_flags & self::CURRENT_AS_PATHNAME ) {
			return $this->getPathname();
		}
		return $this->bp_flags & self::CURRENT_AS_SELF ? $this : new SplFileInfo( $this->getPathname() );
	}
	public function getFlags() { return $this->bp_flags; }
	public function setFlags( int $flags ) { $this->bp_flags = $flags; }
}
class RecursiveDirectoryIterator extends FilesystemIterator implements RecursiveIterator {
	private $bp_sub = '';
	public function __construct( string $directory, int $flags = 0 ) {
		$this->bp_flags = $flags;
		DirectoryIterator::__construct( $directory );
	}
	public function hasChildren( bool $allowLinks = false ) { return ! $this->isDot() && is_dir( $this->getPathname() ) && ( $allowLinks || $this->bp_flags & self::FOLLOW_SYMLINKS || ! is_link( $this->getPathname() ) ); }
	public function getChildren() {
		$child         = new static( $this->getPathname(), $this->bp_flags );
		$child->bp_sub = $this->getSubPathname();
		return $child;
	}
	public function getSubPath() { return $this->bp_sub; }
	public function getSubPathname() { return ( '' === $this->bp_sub ? '' : $this->bp_sub . '/' ) . $this->getFilename(); }
}
class Directory {
	public $path;
	public $handle;
	public function read() { return readdir( $this->handle ); }
	public function rewind() { rewinddir( $this->handle ); }
	public function close() { closedir( $this->handle ); }
}
function dir( $directory ) {
	$handle = opendir( $directory );
	if ( ! $handle ) {
		return false;
	}
	$dir         = new Directory();
	$dir->path   = $directory;
	$dir->handle = $handle;
	return $dir;
}

// Data structures

class SplObjectStorage implements Countable, Iterator, ArrayAccess {
	private $bp_objects = array();
	private $bp_data    = array();
	private $bp_at      = 0;
	public function attach( object $object, mixed $info = null ) {
		$id                      = spl_object_id( $object );
		$this->bp_objects[ $id ] = $object;
		$this->bp_data[ $id ]    = $info;
	}
	public function detach( object $object ) {
		$id = spl_object_id( $object );
		unset( $this->bp_objects[ $id ], $this->bp_data[ $id ] );
	}
	public function contains( object $object ) { return isset( $this->bp_objects[ spl_object_id( $object ) ] ); }
	public function addAll( SplObjectStorage $storage ) {
		foreach ( $storage->bp_objects as $id => $object ) {
			$this->attach( $object, $storage->bp_data[ $id ] );
		}
		return count( $this->bp_objects );
	}
	public function removeAll( SplObjectStorage $storage ) {
		foreach ( $storage->bp_objects as $object ) {
			$this->detach( $object );
		}
		return count( $this->bp_objects );
	}
	public function count( int $mode = COUNT_NORMAL ): int { return count( $this->bp_objects ); }
	public function rewind(): void { $this->bp_at = 0; }
	public function valid(): bool { return $this->bp_at < count( $this->bp_objects ); }
	public function key(): mixed { return $this->bp_at; }
	public function current(): mixed { return array_values( $this->bp_objects )[ $this->bp_at ]; }
	public function next(): void { $this->bp_at++; }
	public function getInfo() { return array_values( $this->bp_data )[ $this->bp_at ] ?? null; }
	public function setInfo( mixed $info ) {
		$ids = array_keys( $this->bp_objects );
		if ( isset( $ids[ $this->bp_at ] ) ) {
			$this->bp_data[ $ids[ $this->bp_at ] ] = $info;
		}
	}
	public function offsetExists( $object ): bool { return $this->contains( $object ); }
	public function offsetGet( $object ): mixed {
		if ( ! $this->contains( $object ) ) {
			throw new UnexpectedValueException( 'Object not found' );
		}
		return $this->bp_data[ spl_object_id( $object ) ];
	}
	public function offsetSet( mixed $object = null, mixed $info = null ): void { $this->attach( $object, $info ); }
	public function offsetUnset( $object ): void { $this->detach( $object ); }
	public function getHash( object $object ) { return spl_object_hash( $object ); }
}
final class WeakMap implements ArrayAccess, Countable, IteratorAggregate {
	private $bp_objects = array();
	private $bp_data    = array();
	public function offsetExists( $object ): bool { return isset( $this->bp_data[ spl_object_id( $object ) ] ); }
	public function offsetGet( $object ): mixed {
		$id = spl_object_id( $object );
		if ( ! isset( $this->bp_objects[ $id ] ) ) {
			throw new Error( 'Object ' . get_class( $object ) . '#' . $id . ' not contained in WeakMap' );
		}
		return $this->bp_data[ $id ];
	}
	public function offsetSet( $object, mixed $value ): void {
		$this->bp_objects[ spl_object_id( $object ) ] = $object;
		$this->bp_data[ spl_object_id( $object ) ]    = $value;
	}
	public function offsetUnset( $object ): void { unset( $this->bp_objects[ spl_object_id( $object ) ], $this->bp_data[ spl_object_id( $object ) ] ); }
	public function count(): int { return count( $this->bp_objects ); }
	public function getIterator(): Iterator {
		foreach ( $this->bp_objects as $id => $object ) {
			yield $object => $this->bp_data[ $id ];
		}
	}
}
final class WeakReference {
	private $bp_object;
	public static function create( object $object ) {
		$made            = new WeakReference();
		$made->bp_object = $object;
		return $made;
	}
	public function get() { return $this->bp_object; }
}
class SplDoublyLinkedList implements Iterator, Countable, ArrayAccess {
	const IT_MODE_LIFO   = 2;
	const IT_MODE_FIFO   = 0;
	const IT_MODE_DELETE = 1;
	const IT_MODE_KEEP   = 0;
	protected $bp_items = array();
	protected $bp_mode  = 0;
	protected $bp_at    = 0;
	private function bp_need() {
		if ( ! $this->bp_items ) {
			throw new RuntimeException( "Can't peek at an empty datastructure" );
		}
	}
	public function push( mixed $value ) { $this->bp_items[] = $value; }
	public function pop() {
		if ( ! $this->bp_items ) {
			throw new RuntimeException( "Can't pop from an empty datastructure" );
		}
		return array_pop( $this->bp_items );
	}
	public function shift() {
		if ( ! $this->bp_items ) {
			throw new RuntimeException( "Can't shift from an empty datastructure" );
		}
		return array_shift( $this->bp_items );
	}
	public function unshift( mixed $value ) { array_unshift( $this->bp_items, $value ); }
	public function top() {
		$this->bp_need();
		return $this->bp_items[ count( $this->bp_items ) - 1 ];
	}
	public function bottom() {
		$this->bp_need();
		return $this->bp_items[0];
	}
	public function isEmpty() { return ! $this->bp_items; }
	public function setIteratorMode( int $mode ) { return $this->bp_mode = $mode; }
	public function getIteratorMode() { return $this->bp_mode; }
	public function count(): int { return count( $this->bp_items ); }
	public function rewind(): void { $this->bp_at = $this->bp_mode & 2 ? count( $this->bp_items ) - 1 : 0; }
	public function valid(): bool { return isset( $this->bp_items[ $this->bp_at ] ) || array_key_exists( $this->bp_at, $this->bp_items ); }
	public function key(): mixed { return $this->bp_at; }
	public function current(): mixed { return $this->bp_items[ $this->bp_at ] ?? null; }
	public function next(): void {
		if ( $this->bp_mode & 1 ) {
			if ( $this->bp_mode & 2 ) {
				array_pop( $this->bp_items );
				$this->bp_at = count( $this->bp_items ) - 1;
			} else {
				array_shift( $this->bp_items );
			}
		} else {
			$this->bp_at += $this->bp_mode & 2 ? -1 : 1;
		}
	}
	public function offsetExists( $index ): bool { return $index >= 0 && $index < count( $this->bp_items ); }
	public function offsetGet( $index ): mixed {
		if ( ! $this->offsetExists( $index ) ) {
			throw new OutOfRangeException( 'SplDoublyLinkedList::offsetGet(): Argument #1 ($index) is out of range' );
		}
		return $this->bp_items[ $index ];
	}
	public function offsetSet( $index, mixed $value ): void {
		if ( null === $index ) {
			$this->bp_items[] = $value;
		} else {
			$this->bp_items[ $index ] = $value;
		}
	}
	public function offsetUnset( $index ): void { array_splice( $this->bp_items, $index, 1 ); }
}
class SplQueue extends SplDoublyLinkedList {
	public function enqueue( mixed $value ) { $this->push( $value ); }
	public function dequeue() { return $this->shift(); }
}
class SplStack extends SplDoublyLinkedList {
	protected $bp_mode = 2;
}
abstract class SplHeap implements Iterator, Countable {
	private $bp_heap = array();
	abstract protected function compare( mixed $value1, mixed $value2 );
	public function insert( mixed $value ) {
		$i                   = count( $this->bp_heap );
		$this->bp_heap[ $i ] = $value;
		while ( $i > 0 ) {
			$up = ( $i - 1 ) >> 1;
			if ( $this->compare( $this->bp_heap[ $i ], $this->bp_heap[ $up ] ) <= 0 ) {
				break;
			}
			list( $this->bp_heap[ $i ], $this->bp_heap[ $up ] ) = array( $this->bp_heap[ $up ], $this->bp_heap[ $i ] );
			$i = $up;
		}
		return true;
	}
	public function extract() {
		if ( ! $this->bp_heap ) {
			throw new RuntimeException( "Can't extract from an empty heap" );
		}
		$top  = $this->bp_heap[0];
		$last = array_pop( $this->bp_heap );
		$n    = count( $this->bp_heap );
		if ( $n ) {
			$this->bp_heap[0] = $last;
			$i                = 0;
			while ( true ) {
				$best = $i;
				foreach ( array( 2 * $i + 1, 2 * $i + 2 ) as $k ) {
					if ( $k < $n && $this->compare( $this->bp_heap[ $k ], $this->bp_heap[ $best ] ) > 0 ) {
						$best = $k;
					}
				}
				if ( $best === $i ) {
					break;
				}
				list( $this->bp_heap[ $i ], $this->bp_heap[ $best ] ) = array( $this->bp_heap[ $best ], $this->bp_heap[ $i ] );
				$i = $best;
			}
		}
		return $top;
	}
	public function top() {
		if ( ! $this->bp_heap ) {
			throw new RuntimeException( "Can't peek at an empty heap" );
		}
		return $this->bp_heap[0];
	}
	public function isEmpty() { return ! $this->bp_heap; }
	public function count(): int { return count( $this->bp_heap ); }
	public function rewind(): void {}
	public function valid(): bool { return (bool) $this->bp_heap; }
	public function key(): mixed { return count( $this->bp_heap ) - 1; }
	public function current(): mixed { return $this->bp_heap[0] ?? null; }
	public function next(): void { $this->bp_heap && $this->extract(); }
	public function recoverFromCorruption() { return true; }
	public function isCorrupted() { return false; }
}
class SplMinHeap extends SplHeap {
	protected function compare( mixed $value1, mixed $value2 ) { return $value2 <=> $value1; }
}
class SplMaxHeap extends SplHeap {
	protected function compare( mixed $value1, mixed $value2 ) { return $value1 <=> $value2; }
}
final class BP_PriorityHeap extends SplHeap {
	public $queue;
	protected function compare( mixed $value1, mixed $value2 ) { return $this->queue->compare( $value1[1], $value2[1] ); }
}
class SplPriorityQueue implements Iterator, Countable {
	const EXTR_BOTH     = 3;
	const EXTR_PRIORITY = 2;
	const EXTR_DATA     = 1;
	private $bp_heap;
	private $bp_flags = 1;
	public function __construct() {
		$this->bp_heap        = new BP_PriorityHeap();
		$this->bp_heap->queue = $this;
	}
	public function compare( mixed $priority1, mixed $priority2 ) { return $priority1 <=> $priority2; }
	public function insert( mixed $value, mixed $priority ) { return $this->bp_heap->insert( array( $value, $priority ) ); }
	private function bp_pick( $entry ) {
		if ( null === $entry ) {
			return null;
		}
		return 3 === $this->bp_flags ? array( 'data' => $entry[0], 'priority' => $entry[1] ) : $entry[ $this->bp_flags - 1 ];
	}
	public function setExtractFlags( int $flags ) { return $this->bp_flags = $flags & 3; }
	public function extract() { return $this->bp_pick( $this->bp_heap->extract() ); }
	public function top() { return $this->bp_pick( $this->bp_heap->top() ); }
	public function isEmpty() { return $this->bp_heap->isEmpty(); }
	public function count(): int { return count( $this->bp_heap ); }
	public function rewind(): void {}
	public function valid(): bool { return $this->bp_heap->valid(); }
	public function key(): mixed { return $this->bp_heap->key(); }
	public function current(): mixed { return $this->bp_pick( $this->bp_heap->current() ); }
	public function next(): void { $this->bp_heap->next(); }
}
class SplFixedArray implements IteratorAggregate, ArrayAccess, Countable, JsonSerializable {
	private $bp_items = array();
	private $bp_size;
	public function __construct( int $size = 0 ) { $this->setSize( $size ); }
	public static function fromArray( array $array, bool $preserveKeys = true ) {
		$made = new SplFixedArray( $preserveKeys && $array ? max( array_keys( $array ) ) + 1 : count( $array ) );
		foreach ( $preserveKeys ? $array : array_values( $array ) as $i => $v ) {
			$made[ $i ] = $v;
		}
		return $made;
	}
	public function toArray() { return $this->bp_items; }
	public function getSize() { return $this->bp_size; }
	public function setSize( int $size ) {
		$this->bp_items = array_slice( array_pad( $this->bp_items, $size, null ), 0, $size );
		$this->bp_size  = $size;
		return true;
	}
	public function count(): int { return $this->bp_size; }
	private function bp_check( $index ) {
		if ( ! is_numeric( $index ) || $index < 0 || $index >= $this->bp_size ) {
			throw new RuntimeException( 'Index invalid or out of range' );
		}
		return (int) $index;
	}
	public function offsetExists( $index ): bool { return isset( $this->bp_items[ $index ] ); }
	public function offsetGet( $index ): mixed { return $this->bp_items[ $this->bp_check( $index ) ]; }
	public function offsetSet( $index, mixed $value ): void { $this->bp_items[ $this->bp_check( $index ) ] = $value; }
	public function offsetUnset( $index ): void { $this->bp_items[ $this->bp_check( $index ) ] = null; }
	public function getIterator(): Iterator { return new ArrayIterator( $this->bp_items ); }
	public function jsonSerialize(): array { return $this->bp_items; }
}

function iterator_count( $iterator ) {
	$n = 0;
	foreach ( $iterator as $unused ) {
		$n++;
	}
	return $n;
}
function iterator_apply( $iterator, $callback, $args = null ) {
	$n = 0;
	foreach ( $iterator as $unused ) {
		$n++;
		if ( true !== call_user_func_array( $callback, $args ?? array() ) ) {
			break;
		}
	}
	return $n;
}

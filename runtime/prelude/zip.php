<?php
// ZipArchive. An archive is read whole, and written whole when it is closed.

class ZipArchive implements Countable {
	const CREATE = 1, EXCL = 2, CHECKCONS = 4, OVERWRITE = 8, RDONLY = 16;
	const FL_NOCASE = 1, FL_NODIR = 2, FL_COMPRESSED = 4, FL_UNCHANGED = 8, FL_ENC_GUESS = 0, FL_ENC_UTF_8 = 2048, FL_OVERWRITE = 8192;
	const CM_DEFAULT = -1, CM_STORE = 0, CM_DEFLATE = 8;
	const ER_OK = 0, ER_MULTIDISK = 1, ER_RENAME = 2, ER_CLOSE = 3, ER_SEEK = 4, ER_READ = 5, ER_WRITE = 6, ER_CRC = 7, ER_ZIPCLOSED = 8, ER_NOENT = 9, ER_EXISTS = 10, ER_OPEN = 11, ER_TMPOPEN = 12, ER_ZLIB = 13, ER_MEMORY = 14, ER_CHANGED = 15, ER_COMPNOTSUPP = 16, ER_EOF = 17, ER_INVAL = 18, ER_NOZIP = 19, ER_INTERNAL = 20, ER_INCONS = 21, ER_REMOVE = 22, ER_DELETED = 23;
	public $status = 0;
	public $statusSys = 0;
	public $numFiles = 0;
	public $filename = '';
	public $comment = '';
	public $lastId = -1;
	private $bp_entries = array();
	private $bp_is_open = false;
	private $bp_is_new = false;
	private $bp_changed = false;

	public function open( $filename, $flags = 0 ) {
		$has = is_file( $filename );
		if ( ! $has && ! ( $flags & self::CREATE ) ) {
			return self::ER_NOENT;
		}
		if ( $has && ( $flags & self::EXCL ) ) {
			return self::ER_EXISTS;
		}
		$this->bp_entries = array();
		$this->comment    = '';
		if ( $has && ! ( $flags & self::OVERWRITE ) && filesize( $filename ) ) {
			$code = $this->bp_read( file_get_contents( $filename ) );
			if ( $code ) {
				return $code;
			}
		}
		$this->filename   = false !== realpath( $filename ) ? realpath( $filename ) : ( '/' === $filename[0] ? $filename : getcwd() . '/' . $filename );
		$this->bp_is_open = true;
		$this->bp_changed = (bool) ( $flags & self::OVERWRITE );
		$this->numFiles   = count( $this->bp_entries );
		return true;
	}
	private function bp_read( $s ) {
		$end = strrpos( $s, "PK\5\6" );
		if ( false === $end ) {
			return self::ER_NOZIP;
		}
		$tail          = unpack( 'vdisk/vstart/vhere/vcount/Vsize/Vat/vcomment', substr( $s, $end + 4, 18 ) );
		$this->comment = substr( $s, $end + 22, $tail['comment'] );
		$at            = $tail['at'];
		for ( $i = 0; $i < $tail['count']; $i++ ) {
			if ( "PK\1\2" !== substr( $s, $at, 4 ) ) {
				return self::ER_INCONS;
			}
			$h    = unpack( 'vmade/vneeds/vflags/vmethod/vtime/vdate/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vinner/Vouter/Voffset', substr( $s, $at + 4, 42 ) );
			$name = substr( $s, $at + 46, $h['name'] );
			$l    = unpack( 'vname/vextra', substr( $s, $h['offset'] + 26, 4 ) );
			$this->bp_entries[] = array(
				'name'    => $name,
				'method'  => $h['method'],
				'crc'     => $h['crc'],
				'size'    => $h['size'],
				'data'    => substr( $s, $h['offset'] + 30 + $l['name'] + $l['extra'], $h['packed'] ),
				'mtime'   => mktime( $h['time'] >> 11, ( $h['time'] >> 5 ) & 63, ( $h['time'] & 31 ) * 2, ( $h['date'] >> 5 ) & 15, $h['date'] & 31, ( $h['date'] >> 9 ) + 1980 ),
				'outer'   => $h['outer'],
				'made'    => $h['made'],
				'comment' => substr( $s, $at + 46 + $h['name'] + $h['extra'], $h['comment'] ),
			);
			$at += 46 + $h['name'] + $h['extra'] + $h['comment'];
		}
		return 0;
	}
	public function close() {
		if ( ! $this->bp_is_open ) {
			throw new ValueError( 'Invalid or uninitialized Zip object' );
		}
		$this->bp_is_open = false;
		if ( ! $this->bp_changed ) {
			return true;
		}
		$entries = array_values( array_filter( $this->bp_entries ) );
		if ( ! $entries ) {
			// An archive with nothing in it is not kept.
			if ( is_file( $this->filename ) ) {
				unlink( $this->filename );
			}
			return true;
		}
		$body = '';
		$list = '';
		foreach ( $entries as $e ) {
			$t     = getdate( $e['mtime'] );
			$time  = $t['hours'] << 11 | $t['minutes'] << 5 | $t['seconds'] >> 1;
			$date  = ( max( 1980, $t['year'] ) - 1980 ) << 9 | $t['mon'] << 5 | $t['mday'];
			$flags = preg_match( '/[\x80-\xff]/', $e['name'] ) ? 2048 : 0;
			$same  = pack( 'vvvvvVVVvv', 20, $flags, $e['method'], $time, $date, $e['crc'], strlen( $e['data'] ), $e['size'], strlen( $e['name'] ), 0 );
			$list .= "PK\1\2" . pack( 'v', $e['made'] ) . $same . pack( 'vvvVV', strlen( $e['comment'] ), 0, 0, $e['outer'], strlen( $body ) ) . $e['name'] . $e['comment'];
			$body .= "PK\3\4" . $same . $e['name'] . $e['data'];
		}
		$tail = "PK\5\6" . pack( 'vvvvVVv', 0, 0, count( $entries ), count( $entries ), strlen( $list ), strlen( $body ), strlen( $this->comment ) ) . $this->comment;
		return false !== file_put_contents( $this->filename, $body . $list . $tail );
	}
	private function bp_add( $name, $data, $mtime = null, $outer = null ) {
		$at     = $this->locateName( $name );
		$packed = strlen( $data ) > 0 ? gzdeflate( $data ) : '';
		$shrank = strlen( $packed ) < strlen( $data );
		$entry  = array( 'name' => $name, 'method' => $shrank ? 8 : 0, 'crc' => crc32( $data ), 'size' => strlen( $data ), 'data' => $shrank ? $packed : $data, 'mtime' => $mtime ?? time(), 'outer' => $outer ?? 0100644 << 16, 'made' => 0x0314, 'comment' => '' );
		if ( false === $at ) {
			$at                   = count( $this->bp_entries );
			$this->bp_entries[]   = $entry;
		} else {
			$this->bp_entries[ $at ] = $entry;
		}
		$this->lastId     = $at;
		$this->numFiles   = count( $this->bp_entries );
		$this->bp_changed = true;
		return true;
	}
	public function count(): int { return $this->numFiles; }
	public function addFromString( $name, $content, $flags = self::FL_OVERWRITE ) { return $this->bp_add( $name, (string) $content ); }
	public function addFile( $filepath, $entryname = '', $start = 0, $length = 0, $flags = self::FL_OVERWRITE ) {
		if ( ! is_file( $filepath ) ) {
			$this->status = self::ER_NOENT;
			return false;
		}
		$data = file_get_contents( $filepath );
		return $this->bp_add( '' === $entryname ? $filepath : $entryname, $length ? substr( $data, $start, $length ) : substr( $data, $start ), filemtime( $filepath ), ( 0100000 | fileperms( $filepath ) & 0777 ) << 16 );
	}
	public function addEmptyDir( $dirname, $flags = 0 ) { return false === $this->locateName( rtrim( $dirname, '/' ) . '/' ) && $this->bp_add( rtrim( $dirname, '/' ) . '/', '', null, 040755 << 16 | 16 ); }
	private function bp_add_all( $files, $options ) {
		$out = array();
		foreach ( $files as $file ) {
			if ( ! is_file( $file ) ) {
				continue;
			}
			$name = $file;
			if ( ! empty( $options['remove_all_path'] ) ) {
				$name = basename( $file );
			} elseif ( ! empty( $options['remove_path'] ) && 0 === strpos( $file, $options['remove_path'] ) ) {
				$name = ltrim( substr( $file, strlen( $options['remove_path'] ) ), '/' );
			}
			$this->addFile( $file, ( $options['add_path'] ?? '' ) . $name );
			$out[] = $file;
		}
		return $out;
	}
	public function addGlob( $pattern, $flags = 0, $options = array() ) { return $this->bp_add_all( glob( $pattern, $flags ), $options ); }
	public function addPattern( $pattern, $path = '.', $options = array() ) { return $this->bp_add_all( array_map( function ( $name ) use ( $path ) { return "$path/$name"; }, array_values( preg_grep( $pattern, scandir( $path ) ) ) ), $options ); }
	public function locateName( $name, $flags = 0 ) {
		foreach ( $this->bp_entries as $i => $e ) {
			$known = $flags & self::FL_NODIR ? basename( $e['name'] ?? '' ) : ( $e['name'] ?? null );
			if ( $e && ( $known === $name || ( ( $flags & self::FL_NOCASE ) && strtolower( $known ) === strtolower( $name ) ) ) ) {
				return $i;
			}
		}
		return false;
	}
	public function getNameIndex( $index, $flags = 0 ) { return $this->bp_entries[ $index ]['name'] ?? false; }
	public function statIndex( $index, $flags = 0 ) {
		$e = $this->bp_entries[ $index ] ?? null;
		return $e ? array( 'name' => $e['name'], 'index' => $index, 'crc' => $e['crc'], 'size' => $e['size'], 'mtime' => $e['mtime'], 'comp_size' => strlen( $e['data'] ), 'comp_method' => $e['method'], 'encryption_method' => 0 ) : false;
	}
	public function statName( $name, $flags = 0 ) {
		$at = $this->locateName( $name, $flags );
		return false === $at ? false : $this->statIndex( $at );
	}
	public function getFromIndex( $index, $len = 0, $flags = 0 ) {
		$e = $this->bp_entries[ $index ] ?? null;
		if ( ! $e ) {
			return false;
		}
		$data = 8 === $e['method'] ? gzinflate( $e['data'] ) : ( 0 === $e['method'] ? $e['data'] : false );
		if ( false === $data || crc32( $data ) !== $e['crc'] ) {
			$this->status = self::ER_CRC;
			return false;
		}
		return $len ? substr( $data, 0, $len ) : $data;
	}
	public function getFromName( $name, $len = 0, $flags = 0 ) {
		$at = $this->locateName( $name, $flags );
		return false === $at ? false : $this->getFromIndex( $at, $len );
	}
	public function getStream( $name ) {
		$data = $this->getFromName( $name );
		if ( false === $data ) {
			return false;
		}
		$stream = fopen( 'php://memory', 'r+' );
		fwrite( $stream, $data );
		rewind( $stream );
		return $stream;
	}
	public function extractTo( $pathto, $files = null ) {
		foreach ( $this->bp_entries as $i => $e ) {
			if ( ! $e || ( null !== $files && ! in_array( $e['name'], (array) $files, true ) ) ) {
				continue;
			}
			// A name must not lead out of the folder.
			$parts = array_filter( explode( '/', str_replace( '\\', '/', $e['name'] ) ), function ( $part ) { return '' !== $part && '.' !== $part && '..' !== $part; } );
			$to    = rtrim( $pathto, '/' ) . '/' . implode( '/', $parts );
			if ( '/' === substr( $e['name'], -1 ) ) {
				is_dir( $to ) || mkdir( $to, 0777, true );
				continue;
			}
			is_dir( dirname( $to ) ) || mkdir( dirname( $to ), 0777, true );
			$data = $this->getFromIndex( $i );
			if ( false === $data || false === file_put_contents( $to, $data ) ) {
				return false;
			}
		}
		return true;
	}
	public function deleteIndex( $index ) {
		if ( empty( $this->bp_entries[ $index ] ) ) {
			return false;
		}
		$this->bp_entries[ $index ] = null;
		$this->bp_changed           = true;
		return true;
	}
	public function deleteName( $name ) {
		$at = $this->locateName( $name );
		return false !== $at && $this->deleteIndex( $at );
	}
	public function renameIndex( $index, $new_name ) {
		if ( empty( $this->bp_entries[ $index ] ) || false !== $this->locateName( $new_name ) ) {
			return false;
		}
		$this->bp_entries[ $index ]['name'] = $new_name;
		$this->bp_changed                   = true;
		return true;
	}
	public function renameName( $name, $new_name ) {
		$at = $this->locateName( $name );
		return false !== $at && $this->renameIndex( $at, $new_name );
	}
	public function setArchiveComment( $comment ) {
		$this->comment    = $comment;
		$this->bp_changed = true;
		return true;
	}
	public function getArchiveComment( $flags = 0 ) { return $this->comment; }
	public function setCompressionIndex( $index, $method, $compflags = 0 ) { return isset( $this->bp_entries[ $index ] ); }
	public function setCompressionName( $name, $method, $compflags = 0 ) { return false !== $this->locateName( $name ); }
	public function setExternalAttributesName( $name, $opsys, $attr, $flags = 0 ) {
		$at = $this->locateName( $name );
		if ( false === $at ) {
			return false;
		}
		$this->bp_entries[ $at ]['outer'] = $attr;
		return true;
	}
	public function getStatusString() { return self::ER_OK === $this->status ? 'No error' : ( self::ER_NOENT === $this->status ? 'No such file' : ( self::ER_CRC === $this->status ? 'CRC error' : 'Error' ) ); }
}

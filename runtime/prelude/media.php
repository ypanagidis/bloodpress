<?php
final class GdImage {}

// What kind of file some bytes are: getimagesize(), finfo and their relatives.

/** Width, height, IMAGETYPE_ number, and bits and channels where the format has them. */
function bp_image_facts( $s ) {
	if ( "\x89PNG\r\n\x1a\n" === substr( $s, 0, 8 ) && strlen( $s ) > 25 ) {
		$n = unpack( 'Nw/Nh/Cbits', substr( $s, 16, 9 ) );
		return array( $n['w'], $n['h'], IMAGETYPE_PNG, $n['bits'], null );
	}
	if ( 'GIF87a' === substr( $s, 0, 6 ) || 'GIF89a' === substr( $s, 0, 6 ) ) {
		$n = unpack( 'vw/vh/Cflags', substr( $s, 6, 5 ) );
		return array( $n['w'], $n['h'], IMAGETYPE_GIF, $n['flags'] & 0x80 ? ( $n['flags'] & 7 ) + 1 : 0, 3 );
	}
	if ( "\xff\xd8\xff" === substr( $s, 0, 3 ) ) {
		$i = 2;
		$n = strlen( $s );
		while ( $i + 9 < $n ) {
			if ( "\xff" !== $s[ $i ] ) {
				$i++;
				continue;
			}
			$mark = ord( $s[ $i + 1 ] );
			if ( 0xff === $mark || 0 === $mark || 0xd8 === $mark || ( $mark >= 0xd0 && $mark <= 0xd7 ) ) {
				$i += 0xff === $mark ? 1 : 2;
				continue;
			}
			if ( $mark >= 0xc0 && $mark <= 0xcf && 0xc4 !== $mark && 0xc8 !== $mark && 0xcc !== $mark ) {
				$n = unpack( 'Cbits/nh/nw/Cchannels', substr( $s, $i + 4, 6 ) );
				return array( $n['w'], $n['h'], IMAGETYPE_JPEG, $n['bits'], $n['channels'] );
			}
			$i += 2 + unpack( 'n', substr( $s, $i + 2, 2 ) )[1];
		}
		return null;
	}
	if ( 'RIFF' === substr( $s, 0, 4 ) && 'WEBP' === substr( $s, 8, 4 ) && strlen( $s ) >= 30 ) {
		switch ( substr( $s, 12, 4 ) ) {
			case 'VP8 ':
				$n = unpack( 'vw/vh', substr( $s, 26, 4 ) );
				return array( $n['w'] & 0x3fff, $n['h'] & 0x3fff, IMAGETYPE_WEBP, 8, null );
			case 'VP8L':
				$n = unpack( 'V', substr( $s, 21, 4 ) )[1];
				return array( ( $n & 0x3fff ) + 1, ( ( $n >> 14 ) & 0x3fff ) + 1, IMAGETYPE_WEBP, 8, null );
			case 'VP8X':
				$n = unpack( 'C6', substr( $s, 24, 6 ) );
				return array( ( $n[1] | $n[2] << 8 | $n[3] << 16 ) + 1, ( $n[4] | $n[5] << 8 | $n[6] << 16 ) + 1, IMAGETYPE_WEBP, 8, null );
		}
	}
	if ( 'BM' === substr( $s, 0, 2 ) && strlen( $s ) >= 30 ) {
		$n = unpack( 'Vw/lh/vplanes/vbits', substr( $s, 18, 12 ) );
		return array( $n['w'], abs( $n['h'] ), IMAGETYPE_BMP, $n['bits'], null );
	}
	if ( 'ftyp' === substr( $s, 4, 4 ) && in_array( substr( $s, 8, 4 ), array( 'avif', 'avis' ), true ) ) {
		$at = strpos( $s, 'ispe' );
		if ( $at ) {
			$n = unpack( 'Nw/Nh', substr( $s, $at + 8, 8 ) );
			return array( $n['w'], $n['h'], IMAGETYPE_AVIF, 8, null );
		}
	}
	if ( "\0\0\1\0" === substr( $s, 0, 4 ) && strlen( $s ) >= 22 ) {
		$n = unpack( 'Cw/Ch/x4/vbits', substr( $s, 6, 8 ) );
		return array( $n['w'] ? $n['w'] : 256, $n['h'] ? $n['h'] : 256, IMAGETYPE_ICO, $n['bits'], null );
	}
	return null;
}
function getimagesizefromstring( $string, &$image_info = null ) {
	$image_info = array();
	$facts      = bp_image_facts( $string );
	if ( ! $facts ) {
		return false;
	}
	list( $w, $h, $type, $bits, $channels ) = $facts;
	$out                                    = array( $w, $h, $type, "width=\"$w\" height=\"$h\"" );
	if ( null !== $bits ) {
		$out['bits'] = $bits;
	}
	if ( null !== $channels ) {
		$out['channels'] = $channels;
	}
	$out['mime'] = image_type_to_mime_type( $type );
	if ( IMAGETYPE_JPEG === $type ) {
		// The marker segments, which hold what a camera wrote.
		for ( $i = 2; $i + 4 < strlen( $string ) && "\xff" === $string[ $i ]; $i += 2 + $size ) {
			$mark = ord( $string[ $i + 1 ] );
			$size = unpack( 'n', substr( $string, $i + 2, 2 ) )[1];
			if ( $mark >= 0xe0 && $mark <= 0xef && ! isset( $image_info[ 'APP' . ( $mark - 0xe0 ) ] ) ) {
				$image_info[ 'APP' . ( $mark - 0xe0 ) ] = substr( $string, $i + 4, $size - 2 );
			}
			if ( 0xda === $mark ) {
				break;
			}
		}
	}
	return $out;
}
function getimagesize( $filename, &$image_info = null ) {
	$s = is_file( $filename ) ? file_get_contents( $filename ) : false;
	return false === $s ? false : getimagesizefromstring( $s, $image_info );
}
function exif_imagetype( $filename ) {
	$facts = is_file( $filename ) ? bp_image_facts( file_get_contents( $filename ) ) : null;
	return $facts ? $facts[2] : false;
}
function image_type_to_mime_type( $type ) {
	$known = array( 1 => 'image/gif', 2 => 'image/jpeg', 3 => 'image/png', 4 => 'application/x-shockwave-flash', 5 => 'image/psd', 6 => 'image/bmp', 7 => 'image/tiff', 8 => 'image/tiff', 9 => 'application/octet-stream', 10 => 'image/jp2', 15 => 'image/vnd.wap.wbmp', 16 => 'image/xbm', 17 => 'image/vnd.microsoft.icon', 18 => 'image/webp', 19 => 'image/avif' );
	return $known[ $type ] ?? 'application/octet-stream';
}
function image_type_to_extension( $type, $dot = true ) {
	$known = array( 1 => 'gif', 2 => 'jpeg', 3 => 'png', 6 => 'bmp', 7 => 'tiff', 8 => 'tiff', 17 => 'ico', 18 => 'webp', 19 => 'avif' );
	return isset( $known[ $type ] ) ? ( $dot ? '.' : '' ) . $known[ $type ] : false;
}

/** The type of some bytes, by the marks that formats start with. */
function bp_mime_of( $s ) {
	if ( '' === $s ) {
		return 'application/x-empty';
	}
	$facts = bp_image_facts( $s );
	if ( $facts ) {
		return IMAGETYPE_BMP === $facts[2] ? 'image/bmp' : image_type_to_mime_type( $facts[2] );
	}
	$marks = array(
		'%PDF-'            => 'application/pdf',
		"\x1f\x8b"         => 'application/gzip',
		"7z\xbc\xaf\x27\x1c" => 'application/x-7z-compressed',
		'Rar!'             => 'application/x-rar',
		'ID3'              => 'audio/mpeg',
		"\xff\xfb"         => 'audio/mpeg',
		"\xff\xf3"         => 'audio/mpeg',
		'OggS'             => 'audio/ogg',
		'fLaC'             => 'audio/flac',
		"\x1a\x45\xdf\xa3" => 'video/webm',
		"II*\0"            => 'image/tiff',
		"MM\0*"            => 'image/tiff',
		'8BPS'             => 'image/vnd.adobe.photoshop',
		'{\rtf'            => 'text/rtf',
		'wOFF'             => 'font/woff',
		'wOF2'             => 'font/woff2',
		"\0\1\0\0\0"       => 'font/sfnt',
		'OTTO'             => 'application/vnd.ms-opentype',
		"\xd0\xcf\x11\xe0" => 'application/msword',
		'FLV'              => 'video/x-flv',
		'FWS'              => 'application/x-shockwave-flash',
		'CWS'              => 'application/x-shockwave-flash',
		"\x7fELF"          => 'application/x-executable',
		'MZ'               => 'application/x-dosexec',
	);
	foreach ( $marks as $mark => $type ) {
		if ( 0 === strncmp( $s, $mark, strlen( $mark ) ) ) {
			return $type;
		}
	}
	if ( "PK\3\4" === substr( $s, 0, 4 ) ) {
		$head = substr( $s, 0, 4096 );
		foreach ( array( 'word/' => 'wordprocessingml.document', 'xl/' => 'spreadsheetml.sheet', 'ppt/' => 'presentationml.presentation' ) as $folder => $kind ) {
			if ( false !== strpos( $head, $folder ) ) {
				return 'application/vnd.openxmlformats-officedocument.' . $kind;
			}
		}
		if ( preg_match( '/^.{26}\x08\0..mimetype(application\/[a-z.\-+]+)/s', $s, $m ) ) {
			return $m[1];
		}
		return 'application/zip';
	}
	if ( 'ftyp' === substr( $s, 4, 4 ) ) {
		$brand = substr( $s, 8, 4 );
		$known = array( 'M4A ' => 'audio/x-m4a', 'qt  ' => 'video/quicktime', 'heic' => 'image/heic', 'heix' => 'image/heic', 'mif1' => 'image/heif', 'M4V ' => 'video/x-m4v', '3gp4' => 'video/3gpp', '3gp5' => 'video/3gpp' );
		return $known[ $brand ] ?? 'video/mp4';
	}
	if ( 'RIFF' === substr( $s, 0, 4 ) ) {
		return 'WAVE' === substr( $s, 8, 4 ) ? 'audio/x-wav' : ( 'AVI ' === substr( $s, 8, 4 ) ? 'video/x-msvideo' : 'application/octet-stream' );
	}
	$start = ltrim( substr( $s, 0, 1024 ) );
	if ( preg_match( '/[\x00-\x08\x0e-\x1a\x1c-\x1f]/', substr( $s, 0, 8192 ) ) ) {
		return 'application/octet-stream';
	}
	if ( preg_match( '/^(?:<\?xml[^>]*>\s*)?(?:<!--.*?-->\s*)?(?:<!DOCTYPE svg[^>]*>\s*)?<svg[\s>]/is', $start ) ) {
		return 'image/svg+xml';
	}
	if ( 0 === strpos( $start, '<?php' ) ) {
		return 'text/x-php';
	}
	if ( 0 === strpos( $start, '<?xml' ) ) {
		return 'text/xml';
	}
	if ( preg_match( '/^<(?:!DOCTYPE html|html|head|body|title|script|table|a\s)/i', $start ) ) {
		return 'text/html';
	}
	if ( ( '{' === $start[0] || '[' === $start[0] ) && null !== json_decode( $s ) ) {
		return 'application/json';
	}
	return 'text/plain';
}
class finfo {
	private $bp_flags;
	public function __construct( $flags = FILEINFO_NONE, $magic_database = null ) { $this->bp_flags = $flags; }
	public function set_flags( $flags ) {
		$this->bp_flags = $flags;
		return true;
	}
	public function buffer( $string, $flags = null, $context = null ) {
		$flags = $flags ? $flags : $this->bp_flags;
		$type  = bp_mime_of( $string );
		$set   = 0 === strpos( $type, 'text/' ) || 'application/json' === $type || 'image/svg+xml' === $type ? ( preg_match( '/[\x80-\xff]/', $string ) ? 'utf-8' : 'us-ascii' ) : 'binary';
		if ( FILEINFO_MIME_ENCODING === ( $flags & FILEINFO_MIME ) ) {
			return $set;
		}
		return FILEINFO_MIME === ( $flags & FILEINFO_MIME ) ? "$type; charset=$set" : $type;
	}
	public function file( $filename, $flags = null, $context = null ) {
		$s = is_file( $filename ) ? file_get_contents( $filename ) : false;
		return false === $s ? false : $this->buffer( $s, $flags );
	}
}
function finfo_open( $flags = FILEINFO_NONE, $magic_database = null ) { return new finfo( $flags ); }
function finfo_close( $finfo ) { return true; }
function finfo_set_flags( $finfo, $flags ) { return $finfo->set_flags( $flags ); }
function finfo_file( $finfo, $filename, $flags = null, $context = null ) { return $finfo->file( $filename, $flags ); }
function finfo_buffer( $finfo, $string, $flags = null, $context = null ) { return $finfo->buffer( $string, $flags ); }
function mime_content_type( $filename ) { return finfo_file( new finfo( FILEINFO_MIME_TYPE ), $filename ); }

/** The records of an IPTC block, as `2#120 => array( value, ... )`. */
function iptcparse( $iptc_block ) {
	$out = array();
	$at  = strpos( $iptc_block, "\x1c" );
	while ( false !== $at && isset( $iptc_block[ $at + 4 ] ) && "\x1c" === $iptc_block[ $at ] ) {
		$n                                                          = unpack( 'Cset/Ctag/nsize', substr( $iptc_block, $at + 1, 4 ) );
		$out[ sprintf( '%d#%03d', $n['set'], $n['tag'] ) ][] = substr( $iptc_block, $at + 5, $n['size'] );
		$at                                                        += 5 + $n['size'];
	}
	return $out ? $out : false;
}

// Compressed files. They are held whole, as every file is.

function gzopen( $filename, $mode, $use_include_path = 0 ) {
	if ( 'r' === $mode[0] ) {
		$s = is_file( $filename ) ? file_get_contents( $filename ) : false;
		if ( false === $s ) {
			return false;
		}
		$stream = fopen( 'php://memory', 'r+' );
		$plain  = gzdecode( $s );
		fwrite( $stream, false === $plain ? $s : $plain );
		rewind( $stream );
		return $stream;
	}
	$stream = fopen( $filename, str_replace( range( '0', '9' ), '', $mode ) );
	if ( $stream ) {
		bp_compress_stream( $stream );
	}
	return $stream;
}
function gzclose( $stream ) { return fclose( $stream ); }
function gzread( $stream, $length ) { return fread( $stream, $length ); }
function gzgets( $stream, $length = null ) { return fgets( $stream, $length ); }
function gzeof( $stream ) { return feof( $stream ); }
function gzwrite( $stream, $data, $length = null ) { return fwrite( $stream, $data, $length ); }
function gzputs( $stream, $data, $length = null ) { return fwrite( $stream, $data, $length ); }
function gzrewind( $stream ) { return rewind( $stream ); }
function gzseek( $stream, $offset, $whence = SEEK_SET ) { return fseek( $stream, $offset, $whence ); }
function gztell( $stream ) { return ftell( $stream ); }

<?php
// Functions that WordPress core leaves alone and popular plugins use.

function class_parents( $object_or_class, $autoload = true ) {
	$class = is_object( $object_or_class ) ? get_class( $object_or_class ) : $object_or_class;
	if ( ! class_exists( $class, $autoload ) && ! interface_exists( $class, false ) ) {
		return false;
	}
	$out = array();
	while ( $class = get_parent_class( $class ) ) {
		$out[ $class ] = $class;
	}
	return $out;
}
function filter_input( $type, $var_name, $filter = FILTER_DEFAULT, $options = 0 ) {
	$from  = array( INPUT_GET => $_GET, INPUT_POST => $_POST, INPUT_COOKIE => $_COOKIE, INPUT_SERVER => $_SERVER, INPUT_ENV => $_ENV )[ $type ] ?? array();
	$flags = is_array( $options ) ? ( $options['flags'] ?? 0 ) : $options;
	if ( ! isset( $from[ $var_name ] ) ) {
		return $flags & FILTER_NULL_ON_FAILURE ? false : null;
	}
	// WordPress adds slashes to these arrays. PHP's own copy has none.
	return bp_filter( stripslashes_deep_if_needed( $from[ $var_name ] ), $filter, $options );
}
function stripslashes_deep_if_needed( $value ) {
	if ( ! function_exists( 'wp_magic_quotes' ) || ! did_action_if_there( 'sanitize_comment_cookies' ) ) {
		return $value;
	}
	return is_array( $value ) ? array_map( 'stripslashes_deep_if_needed', $value ) : stripslashes( $value );
}
function did_action_if_there( $name ) { return function_exists( 'did_action' ) && did_action( $name ); }
function bp_filter( $value, $filter, $options ) {
	$flags = is_array( $options ) ? ( $options['flags'] ?? 0 ) : $options;
	if ( is_array( $value ) ) {
		if ( ! ( $flags & ( FILTER_REQUIRE_ARRAY | FILTER_FORCE_ARRAY ) ) ) {
			return $flags & FILTER_NULL_ON_FAILURE ? null : false;
		}
		return array_map( function ( $v ) use ( $filter, $options ) { return is_array( $v ) ? bp_filter( $v, $filter, $options ) : filter_var( $v, $filter, $options ); }, $value );
	}
	if ( $flags & FILTER_REQUIRE_ARRAY ) {
		return $flags & FILTER_NULL_ON_FAILURE ? null : false;
	}
	if ( FILTER_CALLBACK === $filter ) {
		return call_user_func( $options['options'], $value );
	}
	$out = filter_var( $value, $filter, $options );
	return $flags & FILTER_FORCE_ARRAY ? array( $out ) : $out;
}
function filter_var_array( $array, $options = FILTER_DEFAULT, $add_empty = true ) {
	if ( ! is_array( $options ) ) {
		return array_map( function ( $v ) use ( $options ) { return bp_filter( $v, $options, is_array( $v ) ? FILTER_REQUIRE_ARRAY : 0 ); }, $array );
	}
	$out = array();
	foreach ( $options as $name => $rule ) {
		if ( ! isset( $array[ $name ] ) ) {
			if ( $add_empty ) {
				$out[ $name ] = null;
			}
			continue;
		}
		$out[ $name ] = is_array( $rule ) ? bp_filter( $array[ $name ], $rule['filter'] ?? FILTER_DEFAULT, $rule ) : bp_filter( $array[ $name ], $rule, 0 );
	}
	return $out;
}
function filter_input_array( $type, $options = FILTER_DEFAULT, $add_empty = true ) {
	$from = array( INPUT_GET => $_GET, INPUT_POST => $_POST, INPUT_COOKIE => $_COOKIE, INPUT_SERVER => $_SERVER, INPUT_ENV => $_ENV )[ $type ] ?? array();
	return $from ? filter_var_array( stripslashes_deep_if_needed( $from ), $options, $add_empty ) : null;
}
function filter_has_var( $input_type, $var_name ) { return null !== filter_input( $input_type, $var_name ); }

function hash_hkdf( $algo, $key, $length = 0, $info = '', $salt = '' ) {
	$size   = strlen( hash( $algo, '', true ) );
	$length = $length ? $length : $size;
	$pseudo = hash_hmac( $algo, $key, '' === $salt ? str_repeat( "\0", $size ) : $salt, true );
	$out    = '';
	$block  = '';
	for ( $i = 1; strlen( $out ) < $length; $i++ ) {
		$block = hash_hmac( $algo, $block . $info . chr( $i ), $pseudo, true );
		$out  .= $block;
	}
	return substr( $out, 0, $length );
}
function hash_hmac_file( $algo, $filename, $key, $binary = false ) { return hash_hmac( $algo, file_get_contents( $filename ), $key, $binary ); }

/** One value of an ini file. */
function bp_ini_value( $text, $mode ) {
	$text = trim( $text );
	if ( '' !== $text && ( '"' === $text[0] || ( "'" === $text[0] && INI_SCANNER_RAW !== $mode ) ) ) {
		$end  = strrpos( $text, $text[0] );
		$body = substr( $text, 1, max( 0, $end - 1 ) );
		return '"' === $text[0] && INI_SCANNER_RAW !== $mode ? str_replace( array( '\\"', '\\\\' ), array( '"', '\\' ), $body ) : $body;
	}
	$text = trim( preg_replace( '/\s*;.*$/', '', $text ) );
	if ( INI_SCANNER_RAW === $mode ) {
		return $text;
	}
	$low = strtolower( $text );
	if ( in_array( $low, array( 'true', 'on', 'yes' ), true ) ) {
		return INI_SCANNER_TYPED === $mode ? true : '1';
	}
	if ( in_array( $low, array( 'false', 'off', 'no', 'none' ), true ) ) {
		return INI_SCANNER_TYPED === $mode ? false : '';
	}
	if ( 'null' === $low ) {
		return INI_SCANNER_TYPED === $mode ? null : '';
	}
	if ( INI_SCANNER_TYPED === $mode && preg_match( '/^-?(?:0|[1-9]\d*)$/', $text ) ) {
		return (int) $text;
	}
	return defined( $text ) ? (string) constant( $text ) : $text;
}
function parse_ini_string( $ini_string, $process_sections = false, $scanner_mode = INI_SCANNER_NORMAL ) {
	$out  = array();
	$into = &$out;
	foreach ( preg_split( '/\r\n|\r|\n/', $ini_string ) as $line ) {
		$line = trim( $line );
		if ( '' === $line || ';' === $line[0] || '#' === $line[0] ) {
			continue;
		}
		if ( preg_match( '/^\[([^\]]*)\]/', $line, $m ) ) {
			if ( $process_sections ) {
				$out[ $m[1] ] = array();
				unset( $into );
				$into = &$out[ $m[1] ];
			}
			continue;
		}
		$parts = explode( '=', $line, 2 );
		$name  = trim( $parts[0] );
		$value = isset( $parts[1] ) ? bp_ini_value( $parts[1], $scanner_mode ) : null;
		if ( preg_match( '/^(.*?)\[(.*?)\]$/', $name, $m ) ) {
			if ( ! isset( $into[ $m[1] ] ) || ! is_array( $into[ $m[1] ] ) ) {
				$into[ $m[1] ] = array();
			}
			if ( '' === $m[2] ) {
				$into[ $m[1] ][] = $value;
			} else {
				$into[ $m[1] ][ trim( $m[2], '"\'' ) ] = $value;
			}
		} else {
			$into[ $name ] = $value;
		}
	}
	unset( $into );
	return $out;
}
function parse_ini_file( $filename, $process_sections = false, $scanner_mode = INI_SCANNER_NORMAL ) { return is_file( $filename ) ? parse_ini_string( file_get_contents( $filename ), $process_sections, $scanner_mode ) : false; }

function get_include_path() { return '.'; }
function set_include_path( $include_path ) { return '.'; }
function stream_resolve_include_path( $filename ) { return realpath( $filename ); }
function php_ini_loaded_file() { return false; }
function php_ini_scanned_files() { return false; }
function connection_aborted() { return 0; }
function gc_status() { return array( 'running' => false, 'protected' => false, 'full' => false, 'buffer_size' => 0, 'runs' => 0, 'collected' => 0, 'threshold' => 10001, 'roots' => 0 ); }
function getrusage( $mode = 0 ) {
	$t = microtime( true ) - ( $_SERVER['REQUEST_TIME_FLOAT'] ?? microtime( true ) );
	return array( 'ru_utime.tv_sec' => (int) $t, 'ru_utime.tv_usec' => (int) ( fmod( $t, 1 ) * 1000000 ), 'ru_stime.tv_sec' => 0, 'ru_stime.tv_usec' => 0 );
}
function gethostbynamel( $hostname ) { return array( gethostbyname( $hostname ) ); }
function dns_get_record( $hostname, $type = 268435456 ) { return false; }
function checkdnsrr( $hostname, $type = 'MX' ) { return true; }
function date_timezone_get( $object ) { return $object->getTimezone(); }
function date_timezone_set( $object, $timezone ) { return $object->setTimezone( $timezone ); }
function date_timestamp_get( $object ) { return $object->getTimestamp(); }
function date_add( $object, $interval ) { return $object->add( $interval ); }
function date_sub( $object, $interval ) { return $object->sub( $interval ); }
function date_modify( $object, $modifier ) { return $object->modify( $modifier ); }
function timezone_name_from_abbr( $abbr, $utcOffset = -1, $isDST = -1 ) {
	$known = array( 'utc' => 'UTC', 'gmt' => 'UTC', 'est' => 'America/New_York', 'edt' => 'America/New_York', 'cst' => 'America/Chicago', 'cdt' => 'America/Chicago', 'mst' => 'America/Denver', 'mdt' => 'America/Denver', 'pst' => 'America/Los_Angeles', 'pdt' => 'America/Los_Angeles', 'akst' => 'America/Anchorage', 'hst' => 'Pacific/Honolulu', 'cet' => 'Europe/Berlin', 'cest' => 'Europe/Berlin', 'bst' => 'Europe/London', 'wet' => 'Europe/Lisbon', 'eet' => 'Europe/Helsinki', 'eest' => 'Europe/Helsinki', 'msk' => 'Europe/Moscow', 'ist' => 'Asia/Kolkata', 'jst' => 'Asia/Tokyo', 'kst' => 'Asia/Seoul', 'aest' => 'Australia/Melbourne', 'aedt' => 'Australia/Melbourne', 'nzst' => 'Pacific/Auckland' );
	if ( isset( $known[ strtolower( $abbr ) ] ) ) {
		return $known[ strtolower( $abbr ) ];
	}
	$zones = array( -43200 => 'Pacific/Kwajalein', -39600 => 'Pacific/Apia', -36000 => 'Pacific/Honolulu', -32400 => 'America/Anchorage', -28800 => 'America/Los_Angeles', -25200 => 'America/Denver', -21600 => 'America/Chicago', -18000 => 'America/New_York', -14400 => 'America/Halifax', -12600 => 'America/St_Johns', -10800 => 'America/Sao_Paulo', -7200 => 'America/Noronha', -3600 => 'Atlantic/Azores', 0 => 'Europe/London', 3600 => 'Europe/Paris', 7200 => 'Europe/Helsinki', 10800 => 'Europe/Moscow', 12600 => 'Asia/Tehran', 14400 => 'Asia/Dubai', 16200 => 'Asia/Kabul', 18000 => 'Asia/Karachi', 19800 => 'Asia/Kolkata', 20700 => 'Asia/Katmandu', 21600 => 'Asia/Yekaterinburg', 25200 => 'Asia/Krasnoyarsk', 28800 => 'Asia/Shanghai', 32400 => 'Asia/Tokyo', 34200 => 'Australia/Darwin', 36000 => 'Australia/Melbourne', 39600 => 'Asia/Magadan', 43200 => 'Pacific/Auckland' );
	return -1 === $utcOffset ? false : ( $zones[ $utcOffset - ( 1 === $isDST ? 3600 : 0 ) ] ?? false );
}
function mb_strcut( $string, $start, $length = null, $encoding = null ) {
	$n     = strlen( $string );
	$start = $start < 0 ? max( 0, $n + $start ) : min( $start, $n );
	while ( $start > 0 && $start < $n && 0x80 === ( ord( $string[ $start ] ) & 0xc0 ) ) {
		$start--;
	}
	$end = null === $length ? $n : ( $length < 0 ? max( $start, $n + $length ) : min( $n, $start + $length ) );
	while ( $end > $start && $end < $n && 0x80 === ( ord( $string[ $end ] ) & 0xc0 ) ) {
		$end--;
	}
	return substr( $string, $start, $end - $start );
}
function get_headers( $url, $associative = false, $context = null ) {
	$c = curl_init( $url );
	curl_setopt( $c, CURLOPT_NOBODY, true );
	curl_setopt( $c, CURLOPT_HEADER, true );
	curl_setopt( $c, CURLOPT_RETURNTRANSFER, true );
	$page = curl_exec( $c );
	if ( false === $page ) {
		return false;
	}
	$out = array();
	foreach ( array_filter( explode( "\r\n", $page ) ) as $line ) {
		$parts = explode( ': ', $line, 2 );
		if ( $associative && isset( $parts[1] ) ) {
			$out[ $parts[0] ] = $parts[1];
		} else {
			$out[] = $line;
		}
	}
	return $out;
}

/** One label of a domain name in Punycode. */
function bp_punycode( $label ) {
	if ( ! preg_match( '/[\x80-\xff]/', $label ) ) {
		return $label;
	}
	$points = array_map( 'mb_ord', mb_str_split( mb_strtolower( $label ) ) );
	$out    = implode( '', array_map( 'chr', array_filter( $points, function ( $p ) { return $p < 128; } ) ) );
	$done   = strlen( $out );
	$basic  = $done;
	$out   .= $basic ? '-' : '';
	$n      = 128;
	$delta  = 0;
	$bias   = 72;
	while ( $done < count( $points ) ) {
		$next   = min( array_filter( $points, function ( $p ) use ( $n ) { return $p >= $n; } ) );
		$delta += ( $next - $n ) * ( $done + 1 );
		$n      = $next;
		foreach ( $points as $p ) {
			if ( $p < $n ) {
				$delta++;
			}
			if ( $p !== $n ) {
				continue;
			}
			$q = $delta;
			for ( $k = 36; ; $k += 36 ) {
				$t = max( 1, min( 26, $k - $bias ) );
				if ( $q < $t ) {
					break;
				}
				$d    = $t + ( $q - $t ) % ( 36 - $t );
				$out .= chr( $d < 26 ? $d + 97 : $d + 22 );
				$q    = intdiv( $q - $t, 36 - $t );
			}
			$out  .= chr( $q < 26 ? $q + 97 : $q + 22 );
			$x     = $done === $basic ? intdiv( $delta, 700 ) : intdiv( $delta, 2 );
			$x    += intdiv( $x, $done + 1 );
			for ( $k = 0; $x > 455; $k += 36 ) {
				$x = intdiv( $x, 35 );
			}
			$bias  = $k + intdiv( 36 * $x, $x + 38 );
			$delta = 0;
			$done++;
		}
		$delta++;
		$n++;
	}
	return "xn--$out";
}
function idn_to_ascii( $domain, $flags = 0, $variant = 1, &$idna_info = null ) { return implode( '.', array_map( 'bp_punycode', explode( '.', $domain ) ) ); }

// Numbers of any size, as text

/** Splits a number into its sign and its digits, with `$scale` digits after the point. */
function bp_bc_read( $num, $scale ) {
	if ( ! preg_match( '/^([+-]?)(\d*)(?:\.(\d*))?$/', (string) $num, $m ) || '' === $m[2] . ( $m[3] ?? '' ) ) {
		throw new ValueError( 'bcmath function argument is not well-formed' );
	}
	$digits = ltrim( $m[2] . str_pad( substr( $m[3] ?? '', 0, $scale ), $scale, '0' ), '0' );
	return array( '-' === $m[1] && '' !== $digits, '' === $digits ? '0' : $digits );
}
function bp_bc_write( $negative, $digits, $scale ) {
	$digits = str_pad( ltrim( $digits, '0' ), $scale + 1, '0', STR_PAD_LEFT );
	$zero   = '' === trim( $digits, '0' );
	return ( $negative && ! $zero ? '-' : '' ) . ( $scale ? substr( $digits, 0, -$scale ) . '.' . substr( $digits, -$scale ) : $digits );
}
function bp_bc_order( $a, $b ) { return strlen( $a ) <=> strlen( $b ) ?: strcmp( $a, $b ) <=> 0; }
function bp_bc_plus( $a, $b ) {
	$n     = max( strlen( $a ), strlen( $b ) );
	$a     = str_pad( $a, $n, '0', STR_PAD_LEFT );
	$b     = str_pad( $b, $n, '0', STR_PAD_LEFT );
	$out   = '';
	$carry = 0;
	for ( $i = $n - 1; $i >= 0; $i-- ) {
		$x     = (int) $a[ $i ] + (int) $b[ $i ] + $carry;
		$out   = $x % 10 . $out;
		$carry = $x > 9 ? 1 : 0;
	}
	return ltrim( $carry . $out, '0' ) ?: '0';
}
function bp_bc_minus( $a, $b ) {
	$n      = strlen( $a );
	$b      = str_pad( $b, $n, '0', STR_PAD_LEFT );
	$out    = '';
	$borrow = 0;
	for ( $i = $n - 1; $i >= 0; $i-- ) {
		$x      = (int) $a[ $i ] - (int) $b[ $i ] - $borrow;
		$borrow = $x < 0 ? 1 : 0;
		$out    = $x + 10 * $borrow . $out;
	}
	return ltrim( $out, '0' ) ?: '0';
}
function bp_bc_times( $a, $b ) {
	$cells = array_fill( 0, strlen( $a ) + strlen( $b ), 0 );
	for ( $i = strlen( $a ) - 1; $i >= 0; $i-- ) {
		for ( $j = strlen( $b ) - 1; $j >= 0; $j-- ) {
			$x                    = (int) $a[ $i ] * (int) $b[ $j ] + $cells[ $i + $j + 1 ];
			$cells[ $i + $j + 1 ] = $x % 10;
			$cells[ $i + $j ]    += intdiv( $x, 10 );
		}
	}
	return ltrim( implode( '', $cells ), '0' ) ?: '0';
}
/** The whole quotient and the rest. */
function bp_bc_over( $a, $b ) {
	$out  = '';
	$rest = '0';
	for ( $i = 0, $n = strlen( $a ); $i < $n; $i++ ) {
		$rest = ltrim( $rest . $a[ $i ], '0' ) ?: '0';
		$d    = 0;
		while ( bp_bc_order( $rest, $b ) >= 0 ) {
			$rest = bp_bc_minus( $rest, $b );
			$d++;
		}
		$out .= $d;
	}
	return array( ltrim( $out, '0' ) ?: '0', $rest );
}
function bcscale( $scale = null ) {
	static $now = 0;
	$old        = $now;
	if ( null !== $scale ) {
		$now = $scale;
	}
	return $old;
}
function bp_bc_places( $num ) { return strlen( explode( '.', (string) $num )[1] ?? '' ); }
function bcadd( $num1, $num2, $scale = null ) {
	$scale              = $scale ?? bcscale();
	$most               = max( bp_bc_places( $num1 ), bp_bc_places( $num2 ), $scale );
	list( $p, $a )      = bp_bc_read( $num1, $most );
	list( $q, $b )      = bp_bc_read( $num2, $most );
	if ( $p === $q ) {
		$out = bp_bc_plus( $a, $b );
	} elseif ( bp_bc_order( $a, $b ) >= 0 ) {
		$out = bp_bc_minus( $a, $b );
	} else {
		$out = bp_bc_minus( $b, $a );
		$p   = $q;
	}
	$cut = $most - $scale;
	return bp_bc_write( $p, $cut ? ( strlen( $out ) > $cut ? substr( $out, 0, -$cut ) : '0' ) : $out, $scale );
}
function bcsub( $num1, $num2, $scale = null ) { return bcadd( $num1, '-' === ( (string) $num2 )[0] ? substr( $num2, 1 ) : "-$num2", $scale ); }
function bcmul( $num1, $num2, $scale = null ) {
	$scale         = $scale ?? bcscale();
	$x             = bp_bc_places( $num1 );
	$y             = bp_bc_places( $num2 );
	list( $p, $a ) = bp_bc_read( $num1, $x );
	list( $q, $b ) = bp_bc_read( $num2, $y );
	$out           = bp_bc_times( $a, $b );
	$cut           = $x + $y - $scale;
	return bp_bc_write( $p !== $q, $cut > 0 ? ( strlen( $out ) > $cut ? substr( $out, 0, -$cut ) : '0' ) : $out . str_repeat( '0', -$cut ), $scale );
}
function bcdiv( $num1, $num2, $scale = null ) {
	$scale         = $scale ?? bcscale();
	$most          = max( bp_bc_places( $num1 ), bp_bc_places( $num2 ) );
	list( $p, $a ) = bp_bc_read( $num1, $most );
	list( $q, $b ) = bp_bc_read( $num2, $most );
	if ( '0' === $b ) {
		throw new DivisionByZeroError( 'Division by zero' );
	}
	return bp_bc_write( $p !== $q, bp_bc_over( $a . str_repeat( '0', $scale ), $b )[0], $scale );
}
function bcmod( $num1, $num2, $scale = null ) {
	$scale         = $scale ?? bcscale();
	$most          = max( bp_bc_places( $num1 ), bp_bc_places( $num2 ), $scale );
	list( $p, $a ) = bp_bc_read( $num1, $most );
	list( , $b )   = bp_bc_read( $num2, $most );
	if ( '0' === $b ) {
		throw new DivisionByZeroError( 'Modulo by zero' );
	}
	$rest = bp_bc_over( $a, $b )[1];
	$cut  = $most - $scale;
	return bp_bc_write( $p, $cut ? ( strlen( $rest ) > $cut ? substr( $rest, 0, -$cut ) : '0' ) : $rest, $scale );
}
function bccomp( $num1, $num2, $scale = null ) {
	$scale         = $scale ?? bcscale();
	list( $p, $a ) = bp_bc_read( $num1, $scale );
	list( $q, $b ) = bp_bc_read( $num2, $scale );
	return $p !== $q ? ( $p ? -1 : 1 ) : ( $p ? -1 : 1 ) * bp_bc_order( $a, $b );
}
function bcpow( $num, $exponent, $scale = null ) {
	$out = '1';
	for ( $i = 0; $i < abs( (int) $exponent ); $i++ ) {
		$out = bcmul( $out, $num, bp_bc_places( $num ) * ( $i + 1 ) );
	}
	$scale = $scale ?? bcscale();
	return $exponent < 0 ? bcdiv( '1', $out, $scale ) : bcadd( $out, '0', $scale );
}

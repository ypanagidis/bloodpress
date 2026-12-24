<?php
// Text and array functions that are short enough to say in PHP.

function array_find( $array, $callback ) {
	foreach ( $array as $k => $v ) {
		if ( $callback( $v, $k ) ) {
			return $v;
		}
	}
	return null;
}
function array_find_key( $array, $callback ) {
	foreach ( $array as $k => $v ) {
		if ( $callback( $v, $k ) ) {
			return $k;
		}
	}
	return null;
}
function array_any( $array, $callback ) {
	foreach ( $array as $k => $v ) {
		if ( $callback( $v, $k ) ) {
			return true;
		}
	}
	return false;
}
function array_all( $array, $callback ) {
	foreach ( $array as $k => $v ) {
		if ( ! $callback( $v, $k ) ) {
			return false;
		}
	}
	return true;
}
function count_chars( $string, $mode = 0 ) {
	$all = array_fill( 0, 256, 0 );
	for ( $i = 0, $n = strlen( $string ); $i < $n; $i++ ) {
		$all[ ord( $string[ $i ] ) ]++;
	}
	if ( 0 === $mode ) {
		return $all;
	}
	$used = array_filter( $all );
	if ( 1 === $mode ) {
		return $used;
	}
	$unused = array_diff_key( $all, $used );
	return 2 === $mode ? $unused : implode( '', array_map( 'chr', array_keys( 3 === $mode ? $used : $unused ) ) );
}
function stripcslashes( $string ) {
	return preg_replace_callback(
		'/\\\\(?:x([0-9a-fA-F]{1,2})|([0-7]{1,3})|(.)|$)/s',
		function ( $m ) {
			if ( isset( $m[1] ) && '' !== $m[1] ) {
				return chr( hexdec( $m[1] ) );
			}
			if ( isset( $m[2] ) && '' !== $m[2] ) {
				return chr( octdec( $m[2] ) & 255 );
			}
			$known = array( 'n' => "\n", 't' => "\t", 'r' => "\r", 'a' => "\x07", 'v' => "\v", 'b' => "\x08", 'f' => "\f" );
			return $known[ $m[3] ?? '' ] ?? ( $m[3] ?? '' );
		},
		$string
	);
}
function levenshtein( $string1, $string2, $insertion_cost = 1, $replacement_cost = 1, $deletion_cost = 1 ) {
	$n   = strlen( $string2 );
	$row = array();
	for ( $j = 0; $j <= $n; $j++ ) {
		$row[] = $j * $insertion_cost;
	}
	for ( $i = 0, $m = strlen( $string1 ); $i < $m; $i++ ) {
		$next = array( $row[0] + $deletion_cost );
		for ( $j = 0; $j < $n; $j++ ) {
			$next[] = min( $row[ $j ] + ( $string1[ $i ] === $string2[ $j ] ? 0 : $replacement_cost ), $row[ $j + 1 ] + $deletion_cost, $next[ $j ] + $insertion_cost );
		}
		$row = $next;
	}
	return $row[ $n ];
}
function bp_similar( $a, $b ) {
	$m = strlen( $a );
	$n = strlen( $b );
	if ( ! $m || ! $n ) {
		return 0;
	}
	$most = 0;
	$x    = 0;
	$y    = 0;
	for ( $i = 0; $i < $m; $i++ ) {
		for ( $j = 0; $j < $n; $j++ ) {
			for ( $k = 0; $i + $k < $m && $j + $k < $n && $a[ $i + $k ] === $b[ $j + $k ]; $k++ );
			if ( $k > $most ) {
				$most = $k;
				$x    = $i;
				$y    = $j;
			}
		}
	}
	return $most ? $most + bp_similar( substr( $a, 0, $x ), substr( $b, 0, $y ) ) + bp_similar( substr( $a, $x + $most ), substr( $b, $y + $most ) ) : 0;
}
function similar_text( $string1, $string2, &$percent = null ) {
	$same    = bp_similar( $string1, $string2 );
	$all     = strlen( $string1 ) + strlen( $string2 );
	$percent = $all ? $same * 2.0 * 100.0 / $all : 0.0;
	return $same;
}
function soundex( $string ) {
	$codes = array( 'B' => 1, 'F' => 1, 'P' => 1, 'V' => 1, 'C' => 2, 'G' => 2, 'J' => 2, 'K' => 2, 'Q' => 2, 'S' => 2, 'X' => 2, 'Z' => 2, 'D' => 3, 'T' => 3, 'L' => 4, 'M' => 5, 'N' => 5, 'R' => 6 );
	$out   = '';
	$last  = -1;
	foreach ( str_split( strtoupper( $string ) ) as $c ) {
		if ( ! ctype_alpha( $c ) ) {
			continue;
		}
		$code = $codes[ $c ] ?? 0;
		if ( '' === $out ) {
			$out  = $c;
			$last = $code;
		} else {
			if ( $code && $code !== $last ) {
				$out .= $code;
			}
			// H and W do not separate two letters with the same code. Vowels do.
			if ( 'H' !== $c && 'W' !== $c ) {
				$last = $code;
			}
		}
	}
	return substr( str_pad( $out, 4, '0' ), 0, 4 );
}
function str_word_count( $string, $format = 0, $characters = '' ) {
	preg_match_all( "/[A-Za-z'" . preg_quote( (string) $characters, '/' ) . '-]+/', $string, $m, PREG_OFFSET_CAPTURE );
	$out = array();
	foreach ( $m[0] as list( $word, $at ) ) {
		$short = ltrim( $word, "-'" );
		$at   += strlen( $word ) - strlen( $short );
		$short = rtrim( $short, '-' );
		if ( '' !== $short ) {
			$out[ $at ] = $short;
		}
	}
	return 0 === $format ? count( $out ) : ( 1 === $format ? array_values( $out ) : $out );
}
function mb_strimwidth( $string, $start, $width, $trim_marker = '', $encoding = null ) {
	$string = mb_substr( $string, $start );
	if ( mb_strwidth( $string ) <= $width ) {
		return $string;
	}
	$left = $width - mb_strwidth( $trim_marker );
	$out  = '';
	foreach ( mb_str_split( $string ) as $c ) {
		$left -= mb_strwidth( $c );
		if ( $left < 0 ) {
			break;
		}
		$out .= $c;
	}
	return $out . $trim_marker;
}
function mb_detect_order( $encoding = null ) { return null === $encoding ? array( 'ASCII', 'UTF-8' ) : true; }
function mb_strstr( $haystack, $needle, $before_needle = false, $encoding = null ) { return strstr( $haystack, $needle, $before_needle ); }
function mb_decode_mimeheader( $string ) {
	$string = preg_replace( '/(\?=)\s+(=\?)/', '$1$2', $string );
	return preg_replace_callback(
		'/=\?([^?*]+)(?:\*[^?]*)?\?([bBqQ])\?([^?]*)\?=/',
		function ( $m ) {
			$text = 'b' === strtolower( $m[2] ) ? base64_decode( $m[3] ) : quoted_printable_decode( str_replace( '_', ' ', $m[3] ) );
			return mb_convert_encoding( $text, 'UTF-8', $m[1] );
		},
		$string
	);
}
function iconv_mime_decode( $string, $mode = 0, $encoding = null ) { return mb_decode_mimeheader( $string ); }
function iconv_strlen( $string, $encoding = null ) { return mb_strlen( $string ); }
function iconv_substr( $string, $offset, $length = null, $encoding = null ) { return mb_substr( $string, $offset, $length ); }
function iconv_strpos( $haystack, $needle, $offset = 0, $encoding = null ) { return mb_strpos( $haystack, $needle, $offset ); }
function quoted_printable_decode( $string ) {
	$string = preg_replace( '/=[ \t]*\r?\n/', '', $string );
	return preg_replace_callback( '/=([0-9A-Fa-f]{2})/', function ( $m ) { return chr( hexdec( $m[1] ) ); }, $string );
}
function quoted_printable_encode( $string ) {
	$out  = '';
	$line = 0;
	for ( $i = 0, $n = strlen( $string ); $i < $n; $i++ ) {
		$c = $string[ $i ];
		if ( "\r" === $c && "\n" === ( $string[ $i + 1 ] ?? '' ) ) {
			$out .= "\r\n";
			$line = 0;
			$i++;
			continue;
		}
		$is_plain = ( $c >= ' ' && $c <= '~' && '=' !== $c ) && ! ( ' ' === $c && "\r" === ( $string[ $i + 1 ] ?? '' ) );
		$piece    = $is_plain ? $c : sprintf( '=%02X', ord( $c ) );
		if ( $line + strlen( $piece ) > 75 ) {
			$out .= "=\r\n";
			$line = 0;
		}
		$out  .= $piece;
		$line += strlen( $piece );
	}
	return $out;
}
function escapeshellcmd( $command ) { return preg_replace( '/[#&;`|*?~<>^()\[\]{}$\\\\\x0A\xFF"\']/', '\\\\$0', $command ); }
function localeconv() {
	return array( 'decimal_point' => '.', 'thousands_sep' => '', 'int_curr_symbol' => '', 'currency_symbol' => '', 'mon_decimal_point' => '', 'mon_thousands_sep' => '', 'positive_sign' => '', 'negative_sign' => '', 'int_frac_digits' => 127, 'frac_digits' => 127, 'p_cs_precedes' => 127, 'p_sep_by_space' => 127, 'n_cs_precedes' => 127, 'n_sep_by_space' => 127, 'p_sign_posn' => 127, 'n_sign_posn' => 127, 'grouping' => array(), 'mon_grouping' => array() );
}
function fdiv( $num1, $num2 ) {
	if ( 0.0 !== (float) $num2 ) {
		return $num1 / $num2;
	}
	return 0.0 === (float) $num1 || is_nan( $num1 ) ? NAN : ( $num1 > 0 ? INF : -INF );
}
function strftime( $format, $timestamp = null ) {
	$map = array( 'a' => 'D', 'A' => 'l', 'd' => 'd', 'e' => 'j', 'j' => 'z', 'u' => 'N', 'w' => 'w', 'V' => 'W', 'b' => 'M', 'B' => 'F', 'h' => 'M', 'm' => 'm', 'G' => 'o', 'y' => 'y', 'Y' => 'Y', 'H' => 'H', 'k' => 'G', 'I' => 'h', 'l' => 'g', 'M' => 'i', 'p' => 'A', 'P' => 'a', 'r' => 'h:i:s A', 'R' => 'H:i', 'S' => 's', 'T' => 'H:i:s', 'z' => 'O', 'Z' => 'T', 'D' => 'm/d/y', 'F' => 'Y-m-d', 's' => 'U', 'c' => 'D M j H:i:s Y', 'x' => 'm/d/y', 'X' => 'H:i:s' );
	return preg_replace_callback(
		'/%(.)/',
		function ( $m ) use ( $map, $timestamp ) {
			$plain = array( 'n' => "\n", 't' => "\t", '%' => '%' );
			return $plain[ $m[1] ] ?? ( isset( $map[ $m[1] ] ) ? date( $map[ $m[1] ], $timestamp ) : $m[0] );
		},
		$format
	);
}
function gmstrftime( $format, $timestamp = null ) {
	$zone = date_default_timezone_get();
	date_default_timezone_set( 'UTC' );
	$out = strftime( $format, $timestamp );
	date_default_timezone_set( $zone );
	return $out;
}
/** Reads text by a format. The values come back as a list, or go into the variables given. */
function sscanf( $string, $format, &...$vars ) {
	$found = array();
	$at    = 0;
	$ended = false;
	$count = 0;
	preg_match_all( '/%(\*?)(\d*)([hlL]?)(\[\^?\]?[^\]]*\]|[a-zA-Z%])|\s+|./s', $format, $parts, PREG_SET_ORDER );
	foreach ( $parts as $part ) {
		if ( ! isset( $part[4] ) ) {
			if ( ctype_space( $part[0] ) ) {
				$at += strspn( $string, " \t\r\n\v\f", $at );
			} elseif ( ! $ended ) {
				if ( ( $string[ $at ] ?? null ) === $part[0] ) {
					$at++;
				} else {
					$ended = true;
				}
			}
			continue;
		}
		$width = '' === $part[2] ? '' : (int) $part[2];
		$most  = '' === $width ? '+' : '{1,' . $width . '}';
		$kinds = array( 'd' => '[-+]?\d' . $most, 'u' => '[-+]?\d' . $most, 'i' => '[-+]?\d' . $most, 'f' => '[-+]?[\d.]' . $most . '(?:[eE][-+]?\d+)?', 'e' => '[-+]?[\d.]' . $most, 's' => '\S' . $most, 'x' => '(?:0[xX])?[0-9a-fA-F]' . $most, 'X' => '[0-9a-fA-F]' . $most, 'o' => '[0-7]' . $most, 'c' => '.{' . ( '' === $width ? 1 : $width ) . '}' );
		$kind  = $part[4];
		$rule  = '[' === $kind[0] ? str_replace( '/', '\/', $kind ) . $most : ( $kinds[ $kind ] ?? '' );
		if ( ! $ended && 'c' !== $kind && '[' !== $kind[0] ) {
			$at += strspn( $string, " \t\r\n\v\f", $at );
		}
		if ( $ended || ! preg_match( '/\G' . $rule . '/s', $string, $m, 0, $at ) ) {
			$ended = true;
			if ( '' === $part[1] ) {
				$found[] = null;
			}
			continue;
		}
		$at += strlen( $m[0] );
		if ( '' !== $part[1] ) {
			continue;
		}
		$count++;
		$found[] = 'd' === $kind || 'u' === $kind || 'i' === $kind ? (int) $m[0] : ( 'x' === strtolower( $kind ) ? hexdec( $m[0] ) : ( 'o' === $kind ? octdec( $m[0] ) : ( 'f' === $kind || 'e' === $kind ? (float) $m[0] : $m[0] ) ) );
	}
	if ( ! $vars ) {
		return 0 === $count && '' === $string ? -1 : $found;
	}
	foreach ( $found as $i => $v ) {
		if ( null !== $v ) {
			$vars[ $i ] = $v;
		}
	}
	return $count;
}

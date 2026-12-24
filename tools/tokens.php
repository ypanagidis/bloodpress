<?php
// Prints PHP's own tokens in the format of `bloodpress tokens`, so the two can be diffed.
// usage: php -d short_open_tag=0 tokens.php FILE_LIST
ini_set( 'memory_limit', '-1' );

function letter( $id, $text ) {
	switch ( $id ) {
		case T_INLINE_HTML: return 'H';
		case T_OPEN_TAG: return 'O';
		case T_OPEN_TAG_WITH_ECHO: return 'E';
		case T_CLOSE_TAG: return 'C';
		case T_VARIABLE: return 'V';
		case T_LNUMBER:
		case T_DNUMBER: return 'D';
		case T_CONSTANT_ENCAPSED_STRING: return 'S';
		case T_INT_CAST:
		case T_DOUBLE_CAST:
		case T_STRING_CAST:
		case T_ARRAY_CAST:
		case T_OBJECT_CAST:
		case T_BOOL_CAST:
		case T_UNSET_CAST: return 'K';
	}
	return preg_match( '/^\\\\?[a-zA-Z_\x80-\xff]/', $text ) ? 'N' : 'P';
}

foreach ( file( $argv[1], FILE_IGNORE_NEW_LINES ) as $file ) {
	$out   = "== $file\n";
	$at    = 0;
	$open  = array(); // Closers of the interpolated strings and braces we are inside.
	$start = 0;
	foreach ( token_get_all( file_get_contents( $file ) ) as $token ) {
		$id   = is_array( $token ) ? $token[0] : null;
		$text = is_array( $token ) ? $token[1] : $token;
		$from = $at;
		$at  += strlen( $text );
		if ( $open ) {
			$top = end( $open );
			if ( $id === $top || ( null === $id && $text === $top ) ) {
				array_pop( $open );
				if ( ! $open ) {
					$out .= $start . ' ' . ( $at - $start ) . " T\n";
				}
			} elseif ( T_CURLY_OPEN === $id || T_DOLLAR_OPEN_CURLY_BRACES === $id || ( null === $id && '{' === $text ) ) {
				$open[] = '}';
			} elseif ( T_START_HEREDOC === $id ) {
				$open[] = T_END_HEREDOC;
			} elseif ( null === $id && '"' === $text ) {
				$open[] = '"';
			}
			continue;
		}
		if ( T_WHITESPACE === $id || T_COMMENT === $id || T_DOC_COMMENT === $id ) {
			continue;
		}
		if ( T_START_HEREDOC === $id || ( null === $id && ( '"' === $text || '`' === $text ) ) ) {
			$start  = $from;
			$open[] = T_START_HEREDOC === $id ? T_END_HEREDOC : $text;
			continue;
		}
		if ( T_YIELD_FROM === $id ) {
			$out .= "$from 5 N\n" . ( $at - 4 ) . " 4 N\n";
			continue;
		}
		$out .= $from . ' ' . strlen( $text ) . ' ' . letter( $id, $text ) . "\n";
	}
	echo $out;
}

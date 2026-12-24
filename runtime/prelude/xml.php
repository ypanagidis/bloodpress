<?php
// The XML parser extension: xml_parser_create() and its relatives. The text is kept until the last
// piece has come, and then the handlers run in document order.

final class XMLParser {
	public $spaces = false;
	public $between = ':';
	public $folds = true;
	public $skips_blank = false;
	/** Whether the handler for text hears that it came from a CDATA section. */
	public $marks_cdata = false;
	public $target = 'UTF-8';
	public $handlers = array();
	public $object = null;
	public $text = '';
	public $error = 0;
	public $at = 0;
}

function xml_parser_create( $encoding = null ) { return new XMLParser(); }
function xml_parser_create_ns( $encoding = null, $separator = ':' ) {
	$p          = new XMLParser();
	$p->spaces  = true;
	$p->between = $separator;
	return $p;
}
function xml_parser_free( $parser ) { return true; }
function xml_parser_set_option( $parser, $option, $value ) {
	switch ( $option ) {
		case XML_OPTION_CASE_FOLDING:
			$parser->folds = (bool) $value;
			break;
		case XML_OPTION_SKIP_WHITE:
			$parser->skips_blank = (bool) $value;
			break;
		case XML_OPTION_TARGET_ENCODING:
			$parser->target = strtoupper( $value );
			break;
	}
	return true;
}
function xml_parser_get_option( $parser, $option ) { return XML_OPTION_CASE_FOLDING === $option ? (int) $parser->folds : ( XML_OPTION_TARGET_ENCODING === $option ? $parser->target : 0 ); }
function xml_set_object( $parser, $object ) {
	$parser->object = $object;
	return true;
}
function bp_xml_handler( $parser, $name, $handler ) {
	$parser->handlers[ $name ] = $handler;
	return true;
}
function xml_set_element_handler( $parser, $start, $end ) {
	bp_xml_handler( $parser, 'start', $start );
	return bp_xml_handler( $parser, 'end', $end );
}
function xml_set_character_data_handler( $parser, $handler ) { return bp_xml_handler( $parser, 'data', $handler ); }
function xml_set_default_handler( $parser, $handler ) { return bp_xml_handler( $parser, 'default', $handler ); }
function xml_set_processing_instruction_handler( $parser, $handler ) { return bp_xml_handler( $parser, 'pi', $handler ); }
function xml_set_start_namespace_decl_handler( $parser, $handler ) { return bp_xml_handler( $parser, 'space', $handler ); }
function xml_set_end_namespace_decl_handler( $parser, $handler ) { return bp_xml_handler( $parser, 'space_end', $handler ); }
function xml_get_error_code( $parser ) { return $parser->error; }
function xml_get_current_byte_index( $parser ) { return $parser->at; }
function xml_get_current_line_number( $parser ) { return substr_count( substr( $parser->text, 0, $parser->at ), "\n" ) + 1; }
function xml_get_current_column_number( $parser ) {
	$line = strrpos( substr( $parser->text, 0, $parser->at ), "\n" );
	return $parser->at - ( false === $line ? 0 : $line + 1 ) + 1;
}
function xml_error_string( $code ) {
	$known = array( 0 => 'No error', 1 => 'No memory', 2 => 'Invalid document start', 3 => 'Empty document', 4 => 'Not well-formed (invalid token)', 5 => 'Invalid document end', 9 => 'Invalid character', 26 => 'Undeclared entity warning', 27 => 'Undeclared entity warning', 73 => "'>' required", 76 => 'Mismatched tag', 77 => 'Tag not finished' );
	return $known[ $code ] ?? 'Unknown';
}

function xml_parse( $parser, $data, $is_final = false ) {
	$parser->text .= $data;
	if ( ! $is_final ) {
		return 1;
	}
	$parser->error = bp_xml_run( $parser );
	return $parser->error ? 0 : 1;
}

function bp_xml_call( $p, $name, ...$args ) {
	$handler = $p->handlers[ $name ] ?? null;
	if ( ! $handler ) {
		return false;
	}
	if ( is_string( $handler ) && $p->object ) {
		$handler = array( $p->object, $handler );
	}
	call_user_func( $handler, $p, ...$args );
	return true;
}

/** The text with its entities replaced, or null when one is unknown. */
function bp_xml_text( $text, $entities ) {
	if ( false === strpos( $text, '&' ) ) {
		return $text;
	}
	$bad  = false;
	$text = preg_replace_callback(
		'/&(?:#x([0-9a-fA-F]+)|#([0-9]+)|([^;\s&]+));|&/',
		function ( $m ) use ( $entities, &$bad ) {
			if ( ! empty( $m[1] ) ) {
				return mb_chr( hexdec( $m[1] ) );
			}
			if ( isset( $m[2] ) && '' !== $m[2] ) {
				return mb_chr( (int) $m[2] );
			}
			if ( isset( $m[3], $entities[ $m[3] ] ) ) {
				return $entities[ $m[3] ];
			}
			$bad = true;
			return '';
		},
		$text
	);
	return $bad ? null : $text;
}

/** A name with its prefix replaced by the namespace it stands for. */
function bp_xml_name( $p, $name, $spaces, $is_attribute ) {
	if ( ! $p->spaces ) {
		return $name;
	}
	$colon = strpos( $name, ':' );
	if ( false === $colon ) {
		$uri = $is_attribute ? '' : ( $spaces[''] ?? '' );
		return '' === $uri ? $name : $uri . $p->between . $name;
	}
	$prefix = substr( $name, 0, $colon );
	return isset( $spaces[ $prefix ] ) ? $spaces[ $prefix ] . $p->between . substr( $name, $colon + 1 ) : $name;
}

function bp_xml_run( $p ) {
	$s = $p->text;
	if ( "\xef\xbb\xbf" === substr( $s, 0, 3 ) ) {
		$s = substr( $s, 3 );
	}
	if ( preg_match( '/^<\?xml[^>]*encoding=["\']([^"\']+)["\']/', $s, $m ) && 'UTF-8' !== strtoupper( $m[1] ) ) {
		$s = mb_convert_encoding( $s, 'UTF-8', $m[1] );
	}
	$s        = str_replace( array( "\r\n", "\r" ), "\n", $s );
	$p->text  = $s;
	$n        = strlen( $s );
	$i        = 0;
	$open     = array();
	$has_root = false;
	$spaces   = array( array( 'xml' => 'http://www.w3.org/XML/1998/namespace' ) );
	$entities = array( 'amp' => '&', 'lt' => '<', 'gt' => '>', 'quot' => '"', 'apos' => "'" );
	while ( $i < $n ) {
		$p->at = $i;
		$lt    = strpos( $s, '<', $i );
		if ( $lt !== $i ) {
			$text = false === $lt ? substr( $s, $i ) : substr( $s, $i, $lt - $i );
			$i   += strlen( $text );
			if ( ! $open ) {
				if ( '' !== trim( $text ) ) {
					return $has_root ? 5 : 4;
				}
				continue;
			}
			$text = bp_xml_text( $text, $entities );
			if ( null === $text ) {
				return 26;
			}
			bp_xml_call( $p, 'data', $text ) || bp_xml_call( $p, 'default', $text );
			continue;
		}
		$next = $s[ $i + 1 ] ?? '';
		if ( '!' === $next ) {
			if ( '<!--' === substr( $s, $i, 4 ) ) {
				$end = strpos( $s, '-->', $i + 4 );
				if ( false === $end ) {
					return 45;
				}
				bp_xml_call( $p, 'default', substr( $s, $i, $end + 3 - $i ) );
				$i = $end + 3;
			} elseif ( '<![CDATA[' === substr( $s, $i, 9 ) ) {
				$end = strpos( $s, ']]>', $i + 9 );
				if ( false === $end || ! $open ) {
					return 63;
				}
				$text = substr( $s, $i + 9, $end - $i - 9 );
				( $p->marks_cdata ? bp_xml_call( $p, 'data', $text, true ) : bp_xml_call( $p, 'data', $text ) ) || bp_xml_call( $p, 'default', $text );
				$i = $end + 3;
			} elseif ( preg_match( '/\G<!DOCTYPE[^\[>]*(?:\[((?:[^\]"\']|"[^"]*"|\'[^\']*\')*)\]\s*)?>/', $s, $m, 0, $i ) ) {
				preg_match_all( '/<!ENTITY\s+([^\s%]+)\s+(?:"([^"]*)"|\'([^\']*)\')\s*>/', $m[1] ?? '', $found, PREG_SET_ORDER );
				foreach ( $found as $entity ) {
					// Values that hold other entities are left out, so none can grow without end.
					$value = $entity[2] . ( $entity[3] ?? '' );
					if ( false === strpos( $value, '&' ) ) {
						$entities[ $entity[1] ] = $value;
					}
				}
				$i += strlen( $m[0] );
			} else {
				return 4;
			}
			continue;
		}
		if ( '?' === $next ) {
			$end = strpos( $s, '?>', $i );
			if ( false === $end ) {
				return 47;
			}
			if ( preg_match( '/\G<\?([^\s?]+)\s*/', $s, $m, 0, $i ) && 'xml' !== strtolower( $m[1] ) ) {
				bp_xml_call( $p, 'pi', $m[1], substr( $s, $i + strlen( $m[0] ), $end - $i - strlen( $m[0] ) ) );
			}
			$i = $end + 2;
			continue;
		}
		if ( '/' === $next ) {
			if ( ! preg_match( '/\G<\/([^\s>]+)\s*>/', $s, $m, 0, $i ) ) {
				return 73;
			}
			if ( ! $open || end( $open )[0] !== $m[1] ) {
				return 76;
			}
			list( , $title, $own ) = array_pop( $open );
			bp_xml_call( $p, 'end', $title );
			foreach ( array_reverse( $own ) as $prefix ) {
				bp_xml_call( $p, 'space_end', $prefix );
			}
			array_pop( $spaces );
			$i += strlen( $m[0] );
			continue;
		}
		if ( ! preg_match( '/\G<([^\s>\/=<"\']+)((?:\s+[^\s=>\/<"\']+\s*=\s*(?:"[^"<]*"|\'[^\'<]*\'))*+)\s*(\/?)>/', $s, $m, 0, $i ) ) {
			return false === strpos( $s, '>', $i ) ? 77 : 4;
		}
		if ( ! $open && $has_root ) {
			return 5;
		}
		$has_root = true;
		$here     = end( $spaces );
		$own      = array();
		$plain    = array();
		if ( '' !== $m[2] ) {
			preg_match_all( '/([^\s=]+)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/', $m[2], $found, PREG_SET_ORDER );
			foreach ( $found as $a ) {
				$value = bp_xml_text( strtr( $a[2] . ( $a[3] ?? '' ), "\n\t", '  ' ), $entities );
				if ( null === $value ) {
					return 26;
				}
				if ( $p->spaces && ( 'xmlns' === $a[1] || 0 === strpos( $a[1], 'xmlns:' ) ) ) {
					$prefix          = (string) substr( $a[1], 6 );
					$here[ $prefix ] = $value;
					$own[]           = $prefix;
					bp_xml_call( $p, 'space', '' === $prefix ? false : $prefix, $value );
				} else {
					$plain[ $a[1] ] = $value;
				}
			}
		}
		$attributes = array();
		foreach ( $plain as $name => $value ) {
			$name                = bp_xml_name( $p, $name, $here, true );
			$attributes[ $p->folds ? strtoupper( $name ) : $name ] = $value;
		}
		$title = bp_xml_name( $p, $m[1], $here, false );
		$title = $p->folds ? strtoupper( $title ) : $title;
		bp_xml_call( $p, 'start', $title, $attributes );
		if ( '' !== $m[3] ) {
			bp_xml_call( $p, 'end', $title );
			foreach ( array_reverse( $own ) as $prefix ) {
				bp_xml_call( $p, 'space_end', $prefix );
			}
		} else {
			$open[]   = array( $m[1], $title, $own );
			$spaces[] = $here;
		}
		$i += strlen( $m[0] );
	}
	$p->at = $n;
	return $open ? 77 : ( $has_root ? 0 : 3 );
}

function xml_parse_into_struct( $parser, $data, &$values, &$index = null ) {
	$values = array();
	$index  = array();
	$level  = 0;
	$last   = -1;
	$note   = function ( $entry ) use ( &$values, &$index ) {
		$index[ $entry['tag'] ][] = count( $values );
		$values[]                 = $entry;
	};
	$tags   = array();
	xml_set_element_handler(
		$parser,
		function ( $p, $tag, $attributes ) use ( &$level, &$last, &$values, &$tags, $note ) {
			$level++;
			$tags[] = $tag;
			$entry  = array( 'tag' => $tag, 'type' => 'open', 'level' => $level );
			if ( $attributes ) {
				$entry['attributes'] = $attributes;
			}
			$note( $entry );
			$last = count( $values ) - 1;
		},
		function ( $p, $tag ) use ( &$level, &$last, &$values, &$tags, $note ) {
			if ( $last >= 0 && $values[ $last ]['level'] === $level ) {
				$values[ $last ]['type'] = 'complete';
			} else {
				$note( array( 'tag' => $tag, 'type' => 'close', 'level' => $level ) );
			}
			$last = -1;
			$level--;
			array_pop( $tags );
		}
	);
	xml_set_character_data_handler(
		$parser,
		function ( $p, $text ) use ( &$level, &$last, &$values, &$tags, $note ) {
			if ( $p->skips_blank && '' === trim( $text ) ) {
				return;
			}
			if ( $last >= 0 ) {
				$values[ $last ]['value'] = ( $values[ $last ]['value'] ?? '' ) . $text;
				return;
			}
			$n = count( $values ) - 1;
			if ( $n >= 0 && 'cdata' === $values[ $n ]['type'] ) {
				$values[ $n ]['value'] .= $text;
				return;
			}
			$note( array( 'tag' => end( $tags ), 'value' => $text, 'type' => 'cdata', 'level' => $level ) );
		}
	);
	return xml_parse( $parser, $data, true );
}

function libxml_use_internal_errors( $use = null ) { return false; }
function libxml_clear_errors() {}
function libxml_get_errors() { return array(); }
function libxml_get_last_error() { return false; }
function libxml_disable_entity_loader( $disable = true ) { return true; }
function libxml_set_external_entity_loader( $resolver ) { return true; }

<?php
// The tokenizer extension.

/** Words and signs that are tokens of their own. */
function bp_token_ids() {
	static $ids = null;
	if ( null === $ids ) {
		$ids = array( 'include' => T_INCLUDE, 'include_once' => T_INCLUDE_ONCE, 'eval' => T_EVAL, 'require' => T_REQUIRE, 'require_once' => T_REQUIRE_ONCE, 'or' => T_LOGICAL_OR, 'xor' => T_LOGICAL_XOR, 'and' => T_LOGICAL_AND, 'print' => T_PRINT, 'yield' => T_YIELD, 'instanceof' => T_INSTANCEOF, 'new' => T_NEW, 'clone' => T_CLONE, 'exit' => T_EXIT, 'die' => T_EXIT, 'if' => T_IF, 'elseif' => T_ELSEIF, 'else' => T_ELSE, 'endif' => T_ENDIF, 'echo' => T_ECHO, 'do' => T_DO, 'while' => T_WHILE, 'endwhile' => T_ENDWHILE, 'for' => T_FOR, 'endfor' => T_ENDFOR, 'foreach' => T_FOREACH, 'endforeach' => T_ENDFOREACH, 'declare' => T_DECLARE, 'enddeclare' => T_ENDDECLARE, 'as' => T_AS, 'switch' => T_SWITCH, 'endswitch' => T_ENDSWITCH, 'case' => T_CASE, 'default' => T_DEFAULT, 'match' => T_MATCH, 'break' => T_BREAK, 'continue' => T_CONTINUE, 'goto' => T_GOTO, 'function' => T_FUNCTION, 'fn' => T_FN, 'const' => T_CONST, 'return' => T_RETURN, 'try' => T_TRY, 'catch' => T_CATCH, 'finally' => T_FINALLY, 'throw' => T_THROW, 'use' => T_USE, 'insteadof' => T_INSTEADOF, 'global' => T_GLOBAL, 'static' => T_STATIC, 'abstract' => T_ABSTRACT, 'final' => T_FINAL, 'private' => T_PRIVATE, 'protected' => T_PROTECTED, 'public' => T_PUBLIC, 'readonly' => T_READONLY, 'var' => T_VAR, 'unset' => T_UNSET, 'isset' => T_ISSET, 'empty' => T_EMPTY, '__halt_compiler' => T_HALT_COMPILER, 'class' => T_CLASS, 'trait' => T_TRAIT, 'interface' => T_INTERFACE, 'extends' => T_EXTENDS, 'implements' => T_IMPLEMENTS, 'namespace' => T_NAMESPACE, 'list' => T_LIST, 'array' => T_ARRAY, 'callable' => T_CALLABLE, '__line__' => T_LINE, '__file__' => T_FILE, '__dir__' => T_DIR, '__class__' => T_CLASS_C, '__trait__' => T_TRAIT_C, '__method__' => T_METHOD_C, '__function__' => T_FUNC_C, '__namespace__' => T_NS_C, '#[' => T_ATTRIBUTE, '+=' => T_PLUS_EQUAL, '-=' => T_MINUS_EQUAL, '*=' => T_MUL_EQUAL, '/=' => T_DIV_EQUAL, '.=' => T_CONCAT_EQUAL, '%=' => T_MOD_EQUAL, '&=' => T_AND_EQUAL, '|=' => T_OR_EQUAL, '^=' => T_XOR_EQUAL, '<<=' => T_SL_EQUAL, '>>=' => T_SR_EQUAL, '??=' => T_COALESCE_EQUAL, '||' => T_BOOLEAN_OR, '&&' => T_BOOLEAN_AND, '==' => T_IS_EQUAL, '!=' => T_IS_NOT_EQUAL, '<>' => T_IS_NOT_EQUAL, '===' => T_IS_IDENTICAL, '!==' => T_IS_NOT_IDENTICAL, '<=' => T_IS_SMALLER_OR_EQUAL, '>=' => T_IS_GREATER_OR_EQUAL, '<=>' => T_SPACESHIP, '<<' => T_SL, '>>' => T_SR, '++' => T_INC, '--' => T_DEC, '->' => T_OBJECT_OPERATOR, '?->' => T_NULLSAFE_OBJECT_OPERATOR, '=>' => T_DOUBLE_ARROW, '::' => T_DOUBLE_COLON, '\\' => T_NS_SEPARATOR, '...' => T_ELLIPSIS, '??' => T_COALESCE, '**' => T_POW, '**=' => T_POW_EQUAL );
	}
	return $ids;
}
/** The tokens of an interpolated text, up to where `$end` matches. */
function bp_template_tokens( $code, &$at, $end, &$out ) {
	$n = strlen( $code );
	while ( $at < $n && ! preg_match( $end, $code, $m, 0, $at ) ) {
		if ( preg_match( '/\G(?:[^\\\\${`"\n]|\\\\.|\$(?![a-zA-Z_\x80-\xff{])|\{(?!\$)|\n(?!\s*\w)|["`\n](?=.))/s', $code, $m, 0, $at ) ) {
			$text = '';
			while ( $at < $n && ! preg_match( $end, $code, $x, 0, $at ) && preg_match( '/\G(?:\\\\.|\$(?![a-zA-Z_\x80-\xff{])|\{(?!\$)|[^$\\\\{])/s', $code, $m, 0, $at ) ) {
				$text .= $m[0];
				$at   += strlen( $m[0] );
			}
			$out[] = array( T_ENCAPSED_AND_WHITESPACE, $text );
			continue;
		}
		if ( preg_match( '/\G\$\{/', $code, $m, 0, $at ) ) {
			$out[] = array( T_DOLLAR_OPEN_CURLY_BRACES, '${' );
			$at   += 2;
			if ( preg_match( '/\G[a-zA-Z_\x80-\xff][\w\x80-\xff]*(?=[\[}])/', $code, $m, 0, $at ) ) {
				$out[] = array( T_STRING_VARNAME, $m[0] );
				$at   += strlen( $m[0] );
			}
			bp_code_tokens( $code, $at, $out, true );
		} elseif ( '{' === $code[ $at ] ) {
			$out[] = array( T_CURLY_OPEN, '{' );
			$at++;
			bp_code_tokens( $code, $at, $out, true );
		} elseif ( preg_match( '/\G\$[a-zA-Z_\x80-\xff][\w\x80-\xff]*/', $code, $m, 0, $at ) ) {
			$out[] = array( T_VARIABLE, $m[0] );
			$at   += strlen( $m[0] );
			if ( preg_match( '/\G\[(-?)(?:(0|[1-9]\d*)|(\d\w*)|([a-zA-Z_\x80-\xff][\w\x80-\xff]*)|(\$[a-zA-Z_\x80-\xff][\w\x80-\xff]*))\]/', $code, $m, 0, $at ) ) {
				$out[] = '[';
				if ( '' !== $m[1] ) {
					$out[] = '-';
				}
				if ( isset( $m[5] ) ) {
					$out[] = array( T_VARIABLE, $m[5] );
				} elseif ( isset( $m[4] ) && '' !== $m[4] ) {
					$out[] = array( T_STRING, $m[4] );
				} else {
					$out[] = array( T_NUM_STRING, $m[2] . ( $m[3] ?? '' ) );
				}
				$out[] = ']';
				$at   += strlen( $m[0] );
			} elseif ( preg_match( '/\G(\??->)([a-zA-Z_\x80-\xff][\w\x80-\xff]*)/', $code, $m, 0, $at ) ) {
				$out[] = array( '->' === $m[1] ? T_OBJECT_OPERATOR : T_NULLSAFE_OBJECT_OPERATOR, $m[1] );
				$out[] = array( T_STRING, $m[2] );
				$at   += strlen( $m[0] );
			}
		} else {
			$out[] = array( T_ENCAPSED_AND_WHITESPACE, $code[ $at ] );
			$at++;
		}
	}
}
/** The tokens of PHP code, up to a closing tag, or to the brace that ends an interpolation. */
function bp_code_tokens( $code, &$at, &$out, $in_text = false ) {
	$ids   = bp_token_ids();
	$n     = strlen( $code );
	$depth = 0;
	$casts = array( 'int' => T_INT_CAST, 'integer' => T_INT_CAST, 'float' => T_DOUBLE_CAST, 'double' => T_DOUBLE_CAST, 'real' => T_DOUBLE_CAST, 'string' => T_STRING_CAST, 'binary' => T_STRING_CAST, 'array' => T_ARRAY_CAST, 'object' => T_OBJECT_CAST, 'bool' => T_BOOL_CAST, 'boolean' => T_BOOL_CAST, 'unset' => T_UNSET_CAST );
	$after = false; // Whether the last token was `->`, after which every word is a name.
	while ( $at < $n ) {
		$was   = $after;
		$after = false;
		if ( preg_match( '/\G[ \t\r\n]+/', $code, $m, 0, $at ) ) {
			$out[] = array( T_WHITESPACE, $m[0] );
			$after = $was;
		} elseif ( preg_match( '/\G\?>\n?|\G\?>\r\n/', $code, $m, 0, $at ) && ! $in_text ) {
			$out[] = array( T_CLOSE_TAG, $m[0] );
			$at   += strlen( $m[0] );
			return;
		} elseif ( preg_match( '/\G(?:#(?!\[)|\/\/)[^\r\n]*?(?=\?>|[\r\n]|\z)/', $code, $m, 0, $at ) ) {
			$out[] = array( T_COMMENT, $m[0] );
			$after = $was;
		} elseif ( preg_match( '/\G\/\*.*?(?:\*\/|\z)/s', $code, $m, 0, $at ) ) {
			$out[] = array( preg_match( '/^\/\*\*\s/', $m[0] ) ? T_DOC_COMMENT : T_COMMENT, $m[0] );
			$after = $was;
		} elseif ( preg_match( '/\G\$[a-zA-Z_\x80-\xff][\w\x80-\xff]*/', $code, $m, 0, $at ) ) {
			$out[] = array( T_VARIABLE, $m[0] );
		} elseif ( $was && preg_match( '/\G[a-zA-Z_\x80-\xff][\w\x80-\xff]*/', $code, $m, 0, $at ) ) {
			$out[] = array( T_STRING, $m[0] );
		} elseif ( preg_match( '/\Gyield\s+from(?![\w\x80-\xff\\\\])/i', $code, $m, 0, $at ) ) {
			$out[] = array( T_YIELD_FROM, $m[0] );
		} elseif ( preg_match( '/\G(?:\\\\?[a-zA-Z_\x80-\xff][\w\x80-\xff]*(?:\\\\[a-zA-Z_\x80-\xff][\w\x80-\xff]*)*)/', $code, $m, 0, $at ) ) {
			$low = strtolower( $m[0] );
			if ( false !== strpos( $low, '\\' ) ) {
				$id = '\\' === $low[0] ? T_NAME_FULLY_QUALIFIED : ( 0 === strpos( $low, 'namespace\\' ) ? T_NAME_RELATIVE : T_NAME_QUALIFIED );
			} elseif ( 'enum' === $low ) {
				$id = preg_match( '/\Genum\s+(?!(?:extends|implements)\b)[a-zA-Z_\x80-\xff]/i', $code, $x, 0, $at ) ? T_ENUM : T_STRING;
			} else {
				$id = $ids[ $low ] ?? T_STRING;
			}
			if ( isset( $m[0][1] ) || 1 === strlen( $m[0] ) ) {
				$out[] = array( $id, $m[0] );
			}
			if ( T_HALT_COMPILER === $id ) {
				$at   += strlen( $m[0] );
				if ( preg_match( '/\G(\s*)(\()(\s*)(\))(\s*)(;|\?>\n?)/', $code, $m, 0, $at ) ) {
					foreach ( array_slice( $m, 1 ) as $part ) {
						if ( '' !== $part ) {
							$out[] = '' === trim( $part ) ? array( T_WHITESPACE, $part ) : ( '?' === $part[0] ? array( T_CLOSE_TAG, $part ) : $part );
						}
					}
					$at += strlen( $m[0] );
				}
				if ( $at < $n ) {
					$out[] = array( T_INLINE_HTML, substr( $code, $at ) );
				}
				$at = $n;
				return;
			}
		} elseif ( preg_match( '/\G(?:0[xX][0-9a-fA-F]+(?:_[0-9a-fA-F]+)*|0[bB][01]+(?:_[01]+)*|0[oO][0-7]+(?:_[0-7]+)*|(?:\d+(?:_\d+)*)?\.\d+(?:_\d+)*(?:[eE][+-]?\d+(?:_\d+)*)?|\d+(?:_\d+)*\.?(?:[eE][+-]?\d+(?:_\d+)*)?)/', $code, $m, 0, $at ) ) {
			// `1...` is a number and an ellipsis.
			if ( '.' === substr( $m[0], -1 ) && '..' === substr( $code, $at + strlen( $m[0] ), 2 ) ) {
				$m[0] = substr( $m[0], 0, -1 );
			}
			$plain = str_replace( '_', '', $m[0] );
			$whole = preg_match( '/^0[xXbBoO]|^\d+$/', $plain );
			$big   = $whole && ! is_int( 0 === stripos( $plain, '0x' ) ? hexdec( $plain ) : ( 0 === stripos( $plain, '0b' ) ? bindec( $plain ) : ( '0' === $plain[0] && strlen( $plain ) > 1 ? octdec( $plain ) : $plain + 0 ) ) );
			$out[] = array( $whole && ! $big ? T_LNUMBER : T_DNUMBER, $m[0] );
		} elseif ( preg_match( "/\\G[bB]?'(?:[^'\\\\]++|\\\\.)*+(?:'|\\z)/s", $code, $m, 0, $at ) || preg_match( '/\G[bB]?"(?:[^"\\\\${]++|\\\\.|\$(?![a-zA-Z_\x80-\xff{])|\{(?!\$))*+"/s', $code, $m, 0, $at ) ) {
			$out[] = array( T_CONSTANT_ENCAPSED_STRING, $m[0] );
		} elseif ( preg_match( '/\G(?:[bB]?"|`)/', $code, $m, 0, $at ) ) {
			$quote = substr( $m[0], -1 );
			$out[] = $m[0];
			$at   += strlen( $m[0] );
			bp_template_tokens( $code, $at, "/\\G$quote/", $out );
			if ( $at < $n ) {
				$out[] = $quote;
				$at++;
			}
			continue;
		} elseif ( preg_match( '/\G[bB]?<<<[ \t]*(["\']?)([a-zA-Z_\x80-\xff][\w\x80-\xff]*)\1(?:\r\n|\n|\r)/', $code, $m, 0, $at ) ) {
			$out[] = array( T_START_HEREDOC, $m[0] );
			$at   += strlen( $m[0] );
			$stop  = '/(?:\G|(?<=\n))[ \t]*' . $m[2] . '(?![\w\x80-\xff])/';
			if ( "'" === $m[1] ) {
				if ( preg_match( $stop, $code, $x, PREG_OFFSET_CAPTURE, $at ) && $x[0][1] > $at ) {
					$out[] = array( T_ENCAPSED_AND_WHITESPACE, substr( $code, $at, $x[0][1] - $at ) );
					$at    = $x[0][1];
				}
			} else {
				bp_template_tokens( $code, $at, '/\G(?<=\n)[ \t]*' . $m[2] . '(?![\w\x80-\xff])/', $out );
			}
			if ( preg_match( '/\G[ \t]*' . $m[2] . '/', $code, $m, 0, $at ) ) {
				$out[] = array( T_END_HEREDOC, $m[0] );
				$at   += strlen( $m[0] );
			}
			continue;
		} elseif ( preg_match( '/\G\([ \t]*([a-zA-Z]+)[ \t]*\)/', $code, $m, 0, $at ) && isset( $casts[ strtolower( $m[1] ) ] ) ) {
			$out[] = array( $casts[ strtolower( $m[1] ) ], $m[0] );
		} elseif ( preg_match( '/\G(?:<<=|>>=|\*\*=|\.\.\.|<=>|===|!==|\?\?=|\?->|#\[|\+=|-=|\*=|\/=|\.=|%=|&=|\|=|\^=|\|\||&&|==|!=|<>|<=|>=|<<|>>|\+\+|--|->|=>|::|\?\?|\*\*|\\\\)/', $code, $m, 0, $at ) ) {
			$out[] = array( $ids[ $m[0] ], $m[0] );
			$after = '->' === $m[0] || '?->' === $m[0];
		} elseif ( '&' === $code[ $at ] ) {
			$m     = array( '&' );
			$out[] = array( preg_match( '/\G&(?:\s|\/\*.*?\*\/|(?:#|\/\/)[^\n]*\n)*(?:\$|\.\.\.)/s', $code, $x, 0, $at ) ? T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG : T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG, '&' );
		} else {
			$m     = array( $code[ $at ] );
			$out[] = $m[0];
			if ( $in_text ) {
				if ( '{' === $m[0] ) {
					$depth++;
				} elseif ( '}' === $m[0] && 0 === $depth-- ) {
					$at++;
					return;
				}
			}
		}
		$at += strlen( $m[0] );
	}
}
function token_get_all( $code, $flags = 0 ) {
	$all = array();
	$at  = 0;
	$n   = strlen( $code );
	while ( $at < $n ) {
		if ( ! preg_match( '/<\?(?:php(?:[ \t]|\r\n|\n|\r|\z)|=)/i', $code, $m, PREG_OFFSET_CAPTURE, $at ) ) {
			$all[] = array( T_INLINE_HTML, substr( $code, $at ) );
			break;
		}
		if ( $m[0][1] > $at ) {
			$all[] = array( T_INLINE_HTML, substr( $code, $at, $m[0][1] - $at ) );
		}
		$all[] = array( '<?=' === $m[0][0] ? T_OPEN_TAG_WITH_ECHO : T_OPEN_TAG, $m[0][0] );
		$at    = $m[0][1] + strlen( $m[0][0] );
		bp_code_tokens( $code, $at, $all );
	}
	$line = 1;
	foreach ( $all as $i => $token ) {
		if ( is_array( $token ) ) {
			$all[ $i ][] = $line;
			$line       += substr_count( $token[1], "\n" );
		} else {
			$line += substr_count( $token, "\n" );
		}
	}
	return $all;
}
function token_name( $id ) {
	foreach ( array( 'T_STRING', 'T_VARIABLE', 'T_INLINE_HTML', 'T_WHITESPACE', 'T_COMMENT', 'T_DOC_COMMENT', 'T_OPEN_TAG', 'T_OPEN_TAG_WITH_ECHO', 'T_CLOSE_TAG', 'T_LNUMBER', 'T_DNUMBER', 'T_CONSTANT_ENCAPSED_STRING', 'T_ENCAPSED_AND_WHITESPACE', 'T_START_HEREDOC', 'T_END_HEREDOC', 'T_CURLY_OPEN', 'T_DOLLAR_OPEN_CURLY_BRACES', 'T_NUM_STRING', 'T_STRING_VARNAME', 'T_NAME_QUALIFIED', 'T_NAME_FULLY_QUALIFIED', 'T_NAME_RELATIVE', 'T_YIELD_FROM', 'T_ENUM', 'T_ATTRIBUTE', 'T_PLUS_EQUAL', 'T_MINUS_EQUAL', 'T_MUL_EQUAL', 'T_DIV_EQUAL', 'T_CONCAT_EQUAL', 'T_MOD_EQUAL', 'T_AND_EQUAL', 'T_OR_EQUAL', 'T_XOR_EQUAL', 'T_SL_EQUAL', 'T_SR_EQUAL', 'T_COALESCE_EQUAL', 'T_BOOLEAN_OR', 'T_BOOLEAN_AND', 'T_IS_EQUAL', 'T_IS_NOT_EQUAL', 'T_IS_IDENTICAL', 'T_IS_NOT_IDENTICAL', 'T_IS_SMALLER_OR_EQUAL', 'T_IS_GREATER_OR_EQUAL', 'T_SPACESHIP', 'T_SL', 'T_SR', 'T_INC', 'T_DEC', 'T_INT_CAST', 'T_DOUBLE_CAST', 'T_STRING_CAST', 'T_ARRAY_CAST', 'T_OBJECT_CAST', 'T_BOOL_CAST', 'T_UNSET_CAST', 'T_OBJECT_OPERATOR', 'T_NULLSAFE_OBJECT_OPERATOR', 'T_DOUBLE_ARROW', 'T_DOUBLE_COLON', 'T_NS_SEPARATOR', 'T_ELLIPSIS', 'T_COALESCE', 'T_POW', 'T_POW_EQUAL', 'T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG', 'T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG', 'T_LOGICAL_OR', 'T_LOGICAL_XOR', 'T_LOGICAL_AND', 'T_EXIT', 'T_HALT_COMPILER', 'T_LINE', 'T_FILE', 'T_DIR', 'T_CLASS_C', 'T_TRAIT_C', 'T_METHOD_C', 'T_FUNC_C', 'T_NS_C' ) as $name ) {
		if ( constant( $name ) === $id ) {
			return $name;
		}
	}
	foreach ( bp_token_ids() as $text => $known ) {
		if ( $known === $id ) {
			return ctype_alpha( $text[0] ) ? 'T_' . strtoupper( $text ) : 'UNKNOWN';
		}
	}
	return 'UNKNOWN';
}

<?php
// Prints syntax trees from nikic/PHP-Parser in the format of `bloodpress tree`, so the two can be diffed.
// usage: php tree.php PHP_PARSER_DIR FILE_LIST
ini_set( 'memory_limit', '-1' );
spl_autoload_register( function ( $class ) use ( $argv ) {
	require $argv[1] . '/lib/' . strtr( $class, '\\', '/' ) . '.php';
} );

use PhpParser\Modifiers as M;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;

function items( array $nodes ) {
	return '[' . implode( ' ', array_map( 'show', $nodes ) ) . ']';
}

function form( $head, ...$children ) {
	return "($head" . implode( '', array_map( fn( $c ) => ' ' . show( $c ), $children ) ) . ')';
}

function flags( $bits, $ref = false, $variadic = false ) {
	$out = ( $ref ? '&' : '' ) . ( $variadic ? '*' : '' );
	foreach ( array( 's' => M::STATIC, 'a' => M::ABSTRACT, 'f' => M::FINAL, '+' => M::PUBLIC, '=' => M::PROTECTED, '-' => M::PRIVATE, 'r' => M::READONLY ) as $letter => $bit ) {
		$out .= $bits & $bit ? $letter : '';
	}
	return " #$out";
}

function statements( ?array $nodes ) {
	$out = '';
	foreach ( $nodes ?? array() as $n ) {
		if ( $n instanceof Stmt\Nop ) {
			continue;
		}
		$out .= "\n" . show( $n );
		// A namespace without braces holds the rest of the file here, and nothing in ours.
		if ( $n instanceof Stmt\Namespace_ && Stmt\Namespace_::KIND_SEMICOLON === $n->getAttribute( 'kind' ) ) {
			$out .= statements( $n->stmts );
		}
	}
	return $out;
}

function body( ?array $nodes ) {
	return '{' . statements( $nodes ) . '}';
}

function type_text( $t ) {
	if ( null === $t ) {
		return '_';
	}
	if ( $t instanceof Node\NullableType ) {
		return '?' . type_text( $t->type );
	}
	if ( $t instanceof Node\UnionType ) {
		return implode( '|', array_map( fn( $x ) => $x instanceof Node\IntersectionType ? '(' . type_text( $x ) . ')' : type_text( $x ), $t->types ) );
	}
	if ( $t instanceof Node\IntersectionType ) {
		return implode( '&', array_map( 'type_text', $t->types ) );
	}
	return strtolower( show( $t ) );
}

function func( $n, $name ) {
	$bits = $n instanceof Stmt\ClassMethod || $n instanceof Node\PropertyHook ? $n->flags : 0;
	if ( ( $n instanceof Expr\Closure || $n instanceof Expr\ArrowFunction ) && $n->static ) {
		$bits |= M::STATIC;
	}
	$uses = $n instanceof Expr\Closure ? $n->uses : array();
	if ( $n instanceof Expr\ArrowFunction ) {
		$inner = show( $n->expr );
	} elseif ( $n instanceof Node\PropertyHook ) {
		$inner = is_array( $n->body ) ? body( $n->body ) : show( $n->body );
	} else {
		$inner = null === $n->stmts ? '_' : body( $n->stmts );
	}
	return "(fn $name " . items( $n->params ) . ' ' . items( $uses ) . flags( $bits, $n->byRef ) . ' ' . type_text( $n->returnType ?? null ) . " $inner)";
}

function class_like( $kind, $n, $extends, $implements ) {
	$name = null === $n->name ? '_' : $n->name->name;
	return "($kind $name " . items( $extends ) . ' ' . items( $implements ) . flags( $n->flags ?? 0 ) . statements( $n->stmts ) . ')';
}

// `else if` and `elseif` both print as a nested if.
function if_chain( $cond, $stmts, array $elseifs, $else ) {
	if ( $elseifs ) {
		$next = array_shift( $elseifs );
		$rest = "{\n" . if_chain( $next->cond, $next->stmts, $elseifs, $else ) . '}';
	} else {
		$rest = $else ? body( $else->stmts ) : '_';
	}
	return '(if ' . show( $cond ) . ' ' . body( $stmts ) . " $rest)";
}

function static_member( $class, $name ) {
	return $name instanceof Expr\Variable ? form( '::', $class, $name ) : form( 'cc', $class, $name );
}

function call( $target, $n ) {
	return $n->isFirstClassCallable() ? "(fcc $target)" : "(call $target " . items( $n->args ) . ')';
}

function import( $item, $type, $prefix ) {
	$kind = array( Stmt\Use_::TYPE_NORMAL => 0, Stmt\Use_::TYPE_FUNCTION => 1, Stmt\Use_::TYPE_CONSTANT => 2 )[ $type ?: $item->type ];
	return "(import$kind " . show( $item->name ) . ' ' . show( $item->alias ) . ' ' . show( $prefix ) . ')';
}

function show( $n ) {
	if ( null === $n ) {
		return '_';
	}
	if ( $n instanceof Node\Name ) {
		return $n->toCodeString();
	}
	if ( $n instanceof Node\VarLikeIdentifier ) {
		return '$' . $n->name;
	}
	if ( $n instanceof Node\Identifier ) {
		return $n->name;
	}
	if ( $n instanceof Expr\BinaryOp ) {
		return form( $n->getOperatorSigil(), $n->left, $n->right );
	}
	if ( $n instanceof Scalar\MagicConst ) {
		return $n->getName();
	}
	if ( $n instanceof Expr\Cast ) {
		$name = strtolower( rtrim( substr( strrchr( get_class( $n ), '\\' ), 1 ), '_' ) );
		return form( 'cast ' . ( 'double' === $name ? 'float' : $name ), $n->expr );
	}
	if ( $n instanceof Expr\AssignOp ) {
		$signs = array( 'Plus' => '+', 'Minus' => '-', 'Mul' => '*', 'Div' => '/', 'Concat' => '.', 'Mod' => '%', 'BitwiseAnd' => '&', 'BitwiseOr' => '|', 'BitwiseXor' => '^', 'ShiftLeft' => '<<', 'ShiftRight' => '>>', 'Pow' => '**', 'Coalesce' => '??' );
		return form( $signs[ substr( strrchr( get_class( $n ), '\\' ), 1 ) ] . '=', $n->var, $n->expr );
	}
	switch ( get_class( $n ) ) {
		case Expr\Variable::class:
			return is_string( $n->name ) ? '$' . $n->name : form( 'vv', $n->name );
		case Expr\ConstFetch::class:
			return show( $n->name );
		case Scalar\Int_::class:
		case Scalar\Float_::class:
			return $n->getAttribute( 'rawValue' ) ?? (string) $n->value;
		case Scalar\String_::class:
			if ( in_array( $n->getAttribute( 'kind' ), array( Scalar\String_::KIND_HEREDOC, Scalar\String_::KIND_NOWDOC ), true ) ) {
				return '' === $n->value ? '(tpl [])' : '(tpl [T])';
			}
			return $n->getAttribute( 'rawValue' ) ?? $n->value;
		case Scalar\InterpolatedString::class:
			return '(tpl ' . items( $n->parts ) . ')';
		case Expr\ShellExec::class:
			return '(sh ' . items( $n->parts ) . ')';
		case Node\InterpolatedStringPart::class:
			return 'T';
		case Expr\Array_::class:
		case Expr\List_::class:
			// A trailing comma in list( $a, ) adds an empty slot that PHP never assigns.
			if ( $n->items && null === end( $n->items ) ) {
				array_pop( $n->items );
			}
			return '(arr [' . implode( ' ', array_map( fn( $i ) => null === $i ? '(it0 _ _)' : show( $i ), $n->items ) ) . '])';
		case Node\ArrayItem::class:
			return form( 'it' . ( $n->unpack ? 2 : ( $n->byRef ? 1 : 0 ) ), $n->key, $n->value );
		case Expr\ArrayDimFetch::class:
			return form( 'ix', $n->var, $n->dim );
		case Expr\PropertyFetch::class:
			return form( '->', $n->var, $n->name );
		case Expr\NullsafePropertyFetch::class:
			return form( '?->', $n->var, $n->name );
		case Expr\StaticPropertyFetch::class:
			return form( '::', $n->class, $n->name );
		case Expr\ClassConstFetch::class:
			return form( 'cc', $n->class, $n->name );
		case Expr\FuncCall::class:
			return call( show( $n->name ), $n );
		case Expr\MethodCall::class:
			return call( form( '->', $n->var, $n->name ), $n );
		case Expr\NullsafeMethodCall::class:
			return call( form( '?->', $n->var, $n->name ), $n );
		case Expr\StaticCall::class:
			return call( static_member( $n->class, $n->name ), $n );
		case Expr\New_::class:
			return '(new ' . show( $n->class ) . ' ' . items( $n->args ) . ')';
		case Node\Arg::class:
			return ( $n->unpack ? '...' : '' ) . ( $n->name ? $n->name->name . ':' : '' ) . show( $n->value );
		case Expr\BooleanNot::class:
			return form( '!', $n->expr );
		case Expr\BitwiseNot::class:
			return form( '~', $n->expr );
		case Expr\UnaryMinus::class:
			return form( '-', $n->expr );
		case Expr\UnaryPlus::class:
			return form( '+', $n->expr );
		case Expr\ErrorSuppress::class:
			return form( '@', $n->expr );
		case Expr\Assign::class:
			return form( '=', $n->var, $n->expr );
		case Expr\AssignRef::class:
			return form( '=&', $n->var, $n->expr );
		case Expr\PreInc::class:
			return form( 'pre++', $n->var );
		case Expr\PreDec::class:
			return form( 'pre--', $n->var );
		case Expr\PostInc::class:
			return form( 'post++', $n->var );
		case Expr\PostDec::class:
			return form( 'post--', $n->var );
		case Expr\Ternary::class:
			return form( '?', $n->cond, $n->if, $n->else );
		case Expr\Instanceof_::class:
			return form( 'instanceof', $n->expr, $n->class );
		case Expr\Isset_::class:
			return '(isset ' . items( $n->vars ) . ')';
		case Expr\Empty_::class:
			return form( 'empty', $n->expr );
		case Expr\Exit_::class:
			return form( 'exit', $n->expr );
		case Expr\Eval_::class:
			return '(call eval [' . show( $n->expr ) . '])';
		case Expr\Print_::class:
			return form( 'print', $n->expr );
		case Expr\Include_::class:
			return form( array( 1 => 'include', 2 => 'include_once', 3 => 'require', 4 => 'require_once' )[ $n->type ], $n->expr );
		case Expr\Clone_::class:
			return form( 'clone', $n->expr );
		case Expr\Throw_::class:
			return form( 'throw', $n->expr );
		case Expr\Yield_::class:
			return form( 'yield', $n->key, $n->value );
		case Expr\YieldFrom::class:
			return form( 'yieldfrom', $n->expr );
		case Expr\Match_::class:
			return '(match ' . show( $n->cond ) . ' ' . items( $n->arms ) . ')';
		case Node\MatchArm::class:
			return '(arm ' . ( null === $n->conds ? '_' : items( $n->conds ) ) . ' ' . show( $n->body ) . ')';
		case Expr\Closure::class:
		case Expr\ArrowFunction::class:
			return func( $n, '_' );
		case Stmt\Function_::class:
		case Stmt\ClassMethod::class:
		case Node\PropertyHook::class:
			return func( $n, $n->name->name );
		case Node\ClosureUse::class:
			return ( $n->byRef ? '&' : '' ) . show( $n->var );
		case Node\Param::class:
			return '(p ' . show( $n->var ) . ' ' . type_text( $n->type ) . ' ' . show( $n->default ) . flags( $n->flags, $n->byRef, $n->variadic ) . items( $n->hooks ) . ')';
		case Stmt\Block::class:
			return '(block' . statements( $n->stmts ) . ')';
		case Stmt\Expression::class:
			return form( 'e', $n->expr );
		case Stmt\Echo_::class:
			return '(echo ' . items( $n->exprs ) . ')';
		case Stmt\InlineHTML::class:
			return 'H';
		case Stmt\If_::class:
			return if_chain( $n->cond, $n->stmts, $n->elseifs, $n->else );
		case Stmt\While_::class:
			return '(while ' . show( $n->cond ) . body( $n->stmts ) . ')';
		case Stmt\Do_::class:
			return '(do ' . body( $n->stmts ) . show( $n->cond ) . ')';
		case Stmt\For_::class:
			return '(for ' . items( $n->init ) . items( $n->cond ) . items( $n->loop ) . body( $n->stmts ) . ')';
		case Stmt\Foreach_::class:
			return form( 'foreach' . (int) $n->byRef, $n->expr, $n->keyVar, $n->valueVar ) . body( $n->stmts );
		case Stmt\Switch_::class:
			return '(switch ' . show( $n->cond ) . items( $n->cases ) . ')';
		case Stmt\Case_::class:
			return '(case ' . show( $n->cond ) . statements( $n->stmts ) . ')';
		case Stmt\Break_::class:
			return form( 'break', $n->num );
		case Stmt\Continue_::class:
			return form( 'continue', $n->num );
		case Stmt\Return_::class:
			return form( 'return', $n->expr );
		case Stmt\Global_::class:
			return '(global ' . items( $n->vars ) . ')';
		case Stmt\Static_::class:
			return '(static ' . items( $n->vars ) . ')';
		case Node\StaticVar::class:
			return form( 'sv', $n->var, $n->default );
		case Stmt\Unset_::class:
			return '(unset ' . items( $n->vars ) . ')';
		case Stmt\TryCatch::class:
			return '(try ' . body( $n->stmts ) . items( $n->catches ) . ( $n->finally ? body( $n->finally->stmts ) : '_' ) . ')';
		case Stmt\Catch_::class:
			return '(catch ' . items( $n->types ) . show( $n->var ) . body( $n->stmts ) . ')';
		case Stmt\Class_::class:
			return class_like( 'class', $n, $n->extends ? array( $n->extends ) : array(), $n->implements );
		case Stmt\Interface_::class:
			return class_like( 'interface', $n, $n->extends, array() );
		case Stmt\Trait_::class:
			return class_like( 'trait', $n, array(), array() );
		case Stmt\Enum_::class:
			return class_like( 'enum', $n, array(), $n->implements );
		case Stmt\Const_::class:
			return '(const ' . items( $n->consts ) . flags( 0 ) . ' _)';
		case Stmt\ClassConst::class:
			return '(const ' . items( $n->consts ) . flags( $n->flags ) . ' ' . type_text( $n->type ) . ')';
		case Node\Const_::class:
			return form( 'ci', $n->name, $n->value );
		case Stmt\Property::class:
			$props = implode( ' ', array_map( fn( $p ) => form( 'pi', $p->name, $p->default ) . items( $n->hooks ), $n->props ) );
			return "(prop [$props]" . flags( $n->flags ?: M::PUBLIC ) . ' ' . type_text( $n->type ) . ')';
		case Stmt\TraitUse::class:
			return '(use ' . items( $n->traits ) . items( $n->adaptations ) . ')';
		case Stmt\TraitUseAdaptation\Alias::class:
			return '(rule ' . show( $n->trait ) . ' ' . $n->method->name . ' []' . show( $n->newName ) . flags( $n->newModifier ?? 0 ) . ')';
		case Stmt\TraitUseAdaptation\Precedence::class:
			return '(rule ' . show( $n->trait ) . ' ' . $n->method->name . ' ' . items( $n->insteadof ) . '_' . flags( 0 ) . ')';
		case Stmt\EnumCase::class:
			return form( 'ecase', $n->name, $n->expr );
		case Stmt\Namespace_::class:
			$braced = Stmt\Namespace_::KIND_BRACED === $n->getAttribute( 'kind' );
			return form( 'ns', $n->name ) . ( $braced ? body( $n->stmts ) : '' );
		case Stmt\Use_::class:
			return '(block' . implode( '', array_map( fn( $u ) => "\n" . import( $u, $n->type, null ), $n->uses ) ) . ')';
		case Stmt\GroupUse::class:
			return '(block' . implode( '', array_map( fn( $u ) => "\n" . import( $u, $n->type, $n->prefix ), $n->uses ) ) . ')';
		case Stmt\Declare_::class:
			return '(declare ' . items( $n->declares ) . ')';
		case Node\DeclareItem::class:
			return form( 'ci', $n->key, $n->value );
		case Stmt\Goto_::class:
			return form( 'goto', $n->name );
		case Stmt\Label::class:
			return form( 'label', $n->name );
	}
	return '<' . get_class( $n ) . '>';
}

$parser = ( new PhpParser\ParserFactory() )->createForVersion( PhpParser\PhpVersion::fromString( '8.4' ) );
foreach ( file( $argv[2], FILE_IGNORE_NEW_LINES ) as $file ) {
	echo "== $file", statements( $parser->parse( file_get_contents( $file ) ) ), "\n";
}

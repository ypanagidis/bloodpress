<?php
for ( $i = 0, $j = 10; $i < $j; $i += 3, $j-- ) { if ( 3 === $i ) { continue; } echo "$i-$j "; } echo "\n";
$n = 0; while ( true ) { if ( ++$n > 5 ) { break; } if ( $n % 2 ) { continue; } echo $n; } echo "\n";
do { echo $n--; } while ( $n > 3 ); echo "\n";
for ( $a = 0; $a < 4; $a++ ) { for ( $b = 0; $b < 4; $b++ ) { if ( 2 === $b ) { continue 2; } if ( 3 === $a ) { break 2; } echo $a, $b, ' '; } echo 'never'; } echo "\n";
foreach ( array( 1, 'two', 3.5, null, '3', 'x' ) as $v ) {
	switch ( $v ) {
		case 1: echo 'one '; break;
		case 'two': echo 'two+';
		case 'fell': echo 'fell '; break;
		default: echo 'default '; break;
		case 3: echo 'three '; continue 2;
	}
	echo '| ';
}
echo "\n";
for ( ;; ) { switch ( 1 ) { case 1: break 2; } }
function find( $needle, $list ) { foreach ( $list as $k => $v ) { foreach ( $v as $x ) { if ( $x === $needle ) { return $k; } } } return false; }
echo find( 3, array( 'a' => array( 1, 2 ), 'b' => array( 3 ) ) ), find( 9, array() ) === false ? ' none' : ' some', "\n";
if ( 0 ): echo 'no'; elseif ( '0' ): echo 'no'; else: echo 'alt'; endif; echo "\n";
echo match ( true ) { $n > 100 => 'big', $n > 2, $n < 0 => 'mid', default => 'small' }, ' ', 1 <=> 2, ' ', 5 ?: 'x', ' ', 0 ?: 'fallback', "\n";
try { echo match ( 5 ) { 1 => 'a' }; } catch ( \UnhandledMatchError $e ) { echo $e->getMessage(), "\n"; }
function fin( $how ) { try { echo 'try '; if ( 'return' === $how ) { return 'returned'; } if ( 'throw' === $how ) { throw new RuntimeException( 'boom', 7 ); } echo 'end '; } catch ( LogicException | RuntimeException $e ) { echo get_class_of( $e ), $e->getCode(), ' '; return 'caught'; } finally { echo 'finally '; } return 'after'; }
function get_class_of( $e ) { return $e instanceof LogicException ? 'Logic' : ( $e instanceof Exception ? 'Exception' : '?' ); }
echo fin( '' ), ' / ', fin( 'return' ), ' / ', fin( 'throw' ), "\n";
function rethrow() { try { try { throw new InvalidArgumentException( 'inner' ); } finally { echo 'cleanup '; } } catch ( RuntimeException $e ) { echo 'wrong'; } }
try { rethrow(); } catch ( Exception $e ) { echo $e->getMessage(), ' ', $e instanceof LogicException ? 'logic' : 'other', "\n"; }
try { intdiv_test(); } catch ( Error $e ) { echo $e->getMessage(), "\n"; }
function intdiv_test() { return 1 % 0; }
try { undefined_function_here( 1 ); } catch ( Error $e ) { echo $e->getMessage(), "\n"; }
function gen() { yield 1; yield 'k' => 2; foreach ( array( 3, 4 ) as $x ) { yield $x; } }
foreach ( gen() as $k => $v ) { echo "$k=>$v "; } echo "\n";
function counter() { static $n = 0, $list = array(); $list[] = ++$n; return count( $list ) . ':' . $n; }
echo counter(), counter(), counter(), "\n";
$total = 0; function add_total( $x ) { global $total; $total += $x; $GLOBALS['made_here'] = 'yes'; } add_total( 5 ); add_total( 6 ); echo $total, $made_here, "\n";
function defaults( $a, $b = 2, ...$rest ) { return "$a,$b," . count( $rest ); } echo defaults( 1 ), ' ', defaults( 1, 3, 4, 5 ), ' ', defaults( ...array( 7, 8, 9 ) ), "\n";
try { defaults(); } catch ( ArgumentCountError $e ) { echo "too few\n"; }
if ( ! function_exists_test() ) { function late() { return 'late'; } } function function_exists_test() { return false; } echo late(), "\n";
?>
inline <?= 'echo' ?> html
<?php if ( true ) : ?>
shown
<?php else : ?>
hidden
<?php endif;
echo 'done'; exit( " bye\n" ); echo 'never';

function both_ways( $x ) {
	if ( $x > 1 ) {
		if ( $x > 5 ) {
			return 'many';
		} else {
			return 'some';
		}
	} elseif ( $x === 1 ) {
		return 'one';
	} else {
		return 'none';
	}
	trigger_never();
	return strtoupper( 'never' );
}
echo both_ways( 9 ), both_ways( 3 ), both_ways( 1 ), both_ways( 0 ), "\n";

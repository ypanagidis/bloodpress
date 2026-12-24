<?php
namespace Second;

const LIMIT = 10;
function helper() { return 'helper' . LIMIT; }
function strange() { return 'strange' . \First\Part\OWN; }

namespace First\Part;

use function Second\helper;
use function Second\strange as odd;
use const Second\LIMIT;
use Second\Thing;
use Second as S;

const OWN = 'own';
const PHP_EOL = "|\n";
define( 'First\Part\MADE', 'made' );

function strlen( $x ) { return 'mine:' . \strlen( $x ); }
function show( &$x ) { $x .= '!'; return __FUNCTION__ . ' ' . __NAMESPACE__; }
class Here { const C = 1; public function name() { return __CLASS__ . ' ' . __METHOD__ . ' ' . static::class; } }
interface Marker {}

echo strlen( 'abc' ), ' ', \strlen( 'abc' ), ' ', strtoupper( 'x' ), PHP_EOL;
echo helper(), ' ', odd(), ' ', LIMIT, ' ', S\helper(), ' ', S\LIMIT, ' ', \Second\helper(), PHP_EOL;
echo OWN, ' ', namespace\OWN, ' ', \First\Part\OWN, ' ', MADE, ' ', E_ALL, ' ', \PHP_VERSION_ID > 80000 ? 'new' : 'old', PHP_EOL;
$v = 'v'; echo show( $v ), ' ', $v, ' ', namespace\show( $v ), $v, PHP_EOL;
echo ( new Here )->name(), ' ', Here::class, ' ', Thing::class, ' ', S\Thing::class, PHP_EOL;
echo implode( ',', array_map( 'First\Part\strlen', array( 'a', 'bb' ) ) ), ' ', call_user_func( '\Second\helper' ), ' ', call_user_func( __NAMESPACE__ . '\strlen', 'q' ), ' ', implode( ',', array_map( 'strlen', array( 'ccc' ) ) ), PHP_EOL;
foreach ( array( 'First\Part\strlen', 'first\part\STRLEN', 'strlen', 'First\Part\nope', 'second\helper' ) as $f ) { echo function_exists( $f ) ? 'y' : 'n'; }
echo defined( 'First\Part\OWN' ) ? 'y' : 'n', constant( 'Second\LIMIT' ), PHP_EOL;
echo implode( ',', array_map( strlen( ... ), array( 'z' ) ) ), PHP_EOL;
if ( ! function_exists( __NAMESPACE__ . '\late' ) ) { function late() { return __FUNCTION__; } }
echo late(), PHP_EOL;
try { \Second\nope(); } catch ( \Error $e ) { echo get_class( $e ), ' ', $e->getMessage(), PHP_EOL; }
try { echo NOPE; } catch ( \Error $e ) { echo $e->getMessage(), PHP_EOL; }

namespace Second;

class Thing extends \First\Part\Here implements \First\Part\Marker {}
echo ( new Thing )->name(), ' ', new Thing instanceof \First\Part\Marker ? 'y' : 'n', strange(), PHP_EOL;

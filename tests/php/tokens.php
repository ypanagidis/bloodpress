<?php
$code = <<<'CODE'
<html><?php
namespace A\B; use function \C\d; /** doc */ # note
final class X extends Y { const Z = 1_000; public function readonly( int &$a, ?X $b = null ) { return $this->class::$list["k"] ?? (int) $a <=> 0x1F; } }
$s = "a $b[0] $b[k] $b[$i] {$c->d['e']} ${f} $g->h \$i"; $h = <<<EOT
  Hello $name
  {$x[1]}
  EOT; $n = <<<'NOW'
raw $text
NOW;
echo 1.5e3, .5, 017, 1..'x', $a && $b & $c, fn( &...$r ) => yield from $r; `ls $x`; #[Attr] enum Suit: string { case H = 'h'; }
?>
tail <?= $x ?> end
CODE;
foreach ( token_get_all( $code ) as $t ) { echo is_array( $t ) ? token_name( $t[0] ) . ' ' . json_encode( $t[1] ) . ' ' . $t[2] : $t, "\n"; }

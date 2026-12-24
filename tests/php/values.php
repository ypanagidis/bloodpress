<?php
$a = 5; $b = '7 apples'; $c = 0.1 + 0.2;
echo $a + 1, ' ', $a . $a, ' ', $c, ' ', 10 / 4, ' ', 7 % 3, ' ', 2 ** 10, ' ', -7 % 3, "\n";
echo 'single $a \n', " double $a {$a}1 ${a} \x41\u{e9}\101 \$a\n";
$list = array( 'x' => array( 'y' => 'deep' ), 3 => 'three' );
echo "in text: $list[x] {$list['x']['y']} $list[3]\n" === '' ? '' : "keys: {$list['x']['y']} $list[3]\n";
echo <<<EOT
  heredoc {$list['x']['y']}
    kept indent \t tab
  EOT . "|\n";
echo <<<'RAW'
raw $a \n {$b}
RAW;
echo "\n", true, '|', false, '|', null, '|', 1.0, '|', 1e20, '|', -0.0, "\n";
var_dump_lite( '10' == '1e1', 'abc' == 0, null == false, array() == false, '1' === 1 );
function var_dump_lite( ...$vals ) { foreach ( $vals as $v ) { echo true === $v ? 'T' : ( false === $v ? 'F' : gettype( $v ) ); } echo "\n"; }
$x = null; echo $x ?? 'unset', ' ', $list['nope']['deeper'] ?? 'missing', ' ', isset( $list['x']['y'] ) ? 'set' : 'not', ' ', empty( $list['x'] ) ? 'empty' : 'full', "\n";
$n = 5; echo $n++ + ++$n, ' ', $n--, ' ', $n, "\n";
$s = 'a'; $s .= 'b' . 1; $s[0] = 'Z'; echo $s, ' ', $s[-1], ' ', strlen( $s ), "\n";
echo 0x1F, ' ', 017, ' ', 0b11, ' ', 1_000, "\n";
const NINE = 9;
echo NINE, ' ', (int) '12abc', ' ', (string) 1.50, ' ', (bool) '0' ? 'yes' : 'no', ' ', count( (array) 'x' ), "\n";

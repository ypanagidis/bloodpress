<?php
// Writes runtime/constants.blood: PHP's own constants, with the values PHP has for them.
// usage: php constants.php > constants.blood
$skip = array( 'PHP_BINARY', 'PHP_BINDIR', 'PHP_CONFIG_FILE_PATH', 'PHP_CONFIG_FILE_SCAN_DIR', 'PHP_DATADIR', 'PHP_EXTENSION_DIR', 'PHP_EXTRA_VERSION', 'PHP_LIBDIR', 'PHP_LOCALSTATEDIR', 'PHP_MANDIR', 'PHP_PREFIX', 'PHP_SBINDIR', 'PHP_SYSCONFDIR', 'PEAR_INSTALL_DIR', 'PEAR_EXTENSION_DIR', 'DEFAULT_INCLUDE_PATH', 'STDIN', 'STDOUT', 'STDERR', 'PHP_SAPI', 'PHP_CLI_PROCESS_TITLE' );
$all  = get_defined_constants( true );
$out  = array();
foreach ( array( 'Core', 'ctype', 'date', 'fileinfo', 'filter', 'hash', 'json', 'mbstring', 'curl', 'exif', 'gd', 'pcre', 'random', 'session', 'libxml', 'SPL', 'tokenizer', 'dom', 'standard', 'xml', 'zlib' ) as $module ) {
	foreach ( $all[ $module ] ?? array() as $name => $value ) {
		if ( ! in_array( $name, $skip, true ) && ( is_scalar( $value ) || null === $value ) ) {
			$out[ $name ] = $value;
		}
	}
}
// The server presents itself as a web one, and the database functions as mysqli.
$out += array( 'PHP_SAPI' => 'fpm-fcgi', 'PHP_EXTRA_VERSION' => '', 'PHP_BINARY' => '', 'MYSQLI_REPORT_OFF' => 0, 'MYSQLI_REPORT_ERROR' => 1, 'MYSQLI_REPORT_STRICT' => 2, 'MYSQLI_CLIENT_SSL' => 2048, 'MYSQLI_ASSOC' => 1, 'MYSQLI_NUM' => 2, 'MYSQLI_BOTH' => 3 );
ksort( $out );

function blood( $v ) {
	if ( null === $v ) {
		return '.Null';
	}
	if ( is_bool( $v ) ) {
		return $v ? '.Bool(true)' : '.Bool(false)';
	}
	if ( is_int( $v ) ) {
		return PHP_INT_MIN === $v ? '.Int(std.i64.MIN)' : ".Int($v)";
	}
	if ( is_float( $v ) ) {
		if ( is_nan( $v ) ) {
			return '.Float(huge() - huge())';
		}
		return is_infinite( $v ) ? '.Float(huge())' : '.Float(' . ( strpbrk( $s = var_export( $v, true ), 'eE' ) ? strtolower( $s ) : $s ) . ')';
	}
	return 'h.str("' . strtr( $v, array( '\\' => '\\\\', '"' => '\\"', '$' => '$$', "\n" => '\\n', "\r" => '\\r' ) ) . '")';
}

echo "namespace php\n\n// Written by tools/constants.php. Do not edit.\n\nfn huge() -> f64 {\n    let x: f64 = 1e308\n    x * 10.0\n}\n\n";
$groups = array_chunk( $out, 200, true );
foreach ( $groups as $i => $group ) {
	echo "fn constants_$i(mut h: Heap, name: str) -> Val {\n    match name {\n";
	foreach ( $group as $name => $value ) {
		echo "        \"", addslashes( $name ), "\" => ", blood( $value ), "\n";
	}
	echo "        _ => .Undef\n    }\n}\n\n";
}
echo "/// The value of one of PHP's own constants, or Undef.\npub fn Heap.own_constant(mut h: Heap, name: str) -> Val {\n    let v: Val = .Undef\n";
foreach ( $groups as $i => $group ) {
	echo "    if v is .Undef { v = constants_$i(mut h, name) }\n";
}
echo "    v\n}\n";

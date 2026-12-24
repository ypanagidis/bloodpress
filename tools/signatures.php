<?php
// Writes converter/signatures.blood: the parameters of PHP's functions, for calls with named arguments.
// usage: docker run --rm -v "$PWD":/w:ro --entrypoint php wordpress:php8.4-apache /w/tools/signatures.php > converter/signatures.blood
preg_match_all( '/^    "(\w+)",?$/m', file_get_contents( __DIR__ . '/../runtime/builtin_table.blood' ), $found );
$rows = '';
foreach ( $found[1] as $name ) {
	if ( ! function_exists( $name ) ) {
		continue;
	}
	$parts = array();
	foreach ( ( new ReflectionFunction( $name ) )->getParameters() as $p ) {
		$text = $p->getName();
		if ( $p->isDefaultValueAvailable() ) {
			$v = $p->getDefaultValue();
			// One letter for the type, then the value.
			$text .= '=' . match ( true ) {
				is_int( $v ) => "i$v",
				is_bool( $v ) => $v ? 't' : 'f',
				is_float( $v ) => "d$v",
				is_string( $v ) => "s$v",
				is_array( $v ) => 'a',
				default => 'n',
			};
		}
		$parts[] = $text;
	}
	if ( $parts ) {
		$rows .= "        \"$name\" => " . preg_replace( '/\\\\u([0-9a-f]{4})/', '\\\\u{$1}', str_replace( array( '$', '\f' ), array( '$$', '\u000c' ), json_encode( implode( "\x1f", $parts ), JSON_UNESCAPED_SLASHES ) ) ) . "\n";
	}
}
echo "namespace bloodpress.emit\n\n// Written by tools/signatures.php. Do not edit.\n\n/// The parameters of a built-in, with U+001F between them. A default follows `=`: a letter for its\n/// type, then its value.\npub fn signature(name: str) -> str {\n    match name {\n$rows        _ => \"\"\n    }\n}\n";

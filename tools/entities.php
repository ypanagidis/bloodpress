<?php
// Writes runtime/entities.blood: the names HTML 4 gives to characters, as PHP knows them.
$table = get_html_translation_table( HTML_ENTITIES, ENT_NOQUOTES | ENT_HTML401 );
unset( $table['&'], $table['<'], $table['>'] );
echo "namespace php\n\n// Written by tools/entities.php. Do not edit.\n\npub const ENTITIES: [(str, u32); ", count( $table ), "] = [\n";
$rows = array();
foreach ( $table as $char => $entity ) {
	$rows[] = array( trim( $entity, '&;' ), mb_ord( $char, 'UTF-8' ) );
}
echo implode( ",\n", array_map( fn( $r ) => "    (\"$r[0]\", $r[1])", $rows ) ), "\n]\n\n";
echo "pub fn entity_code(name: str) -> u32 {\n    match name {\n", implode( "\n", array_map( fn( $r ) => "        \"$r[0]\" => $r[1]", $rows ) ), "\n        _ => 0\n    }\n}\n\n";
echo "pub fn entity_name(code: u32) -> str {\n    match code {\n", implode( "\n", array_map( fn( $r ) => "        $r[1] => \"$r[0]\"", $rows ) ), "\n        _ => \"\"\n    }\n}\n";

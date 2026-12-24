<?php
$c    = new Collator( 'en_US' );
$list = array( 'São Tomé', 'Samoa', 'San Marino', 'Saudi Arabia', 'Åland Islands', 'Albania', 'Afghanistan', "Côte d'Ivoire", 'Costa Rica', 'Curaçao', 'Cuba', 'Zürich', 'zebra', 'apple', 'Apple', 'éclair', 'Eclair', 'eclair', 'Guinea-Bissau', 'Guinea', 'Réunion', 'Romania', 'a b', 'ab', 'a-b', 'item 10', 'item 9', 'Œuvre', 'Ostrich', 'Straße', 'Strasse', '3 lions', '', 'Türkiye', 'Tuvalu', 'Łódź', 'Lodz', 'Lz' );
$c->sort( $list );
echo implode( '|', $list ), "\n";
$map = array( 'ST' => 'São Tomé', 'SA' => 'Saudi Arabia', 'WS' => 'Samoa', 'AX' => 'Åland', 'AL' => 'Albania' );
$c->asort( $map, Collator::SORT_STRING );
echo json_encode( array_keys( $map ) ), "\n";
var_dump( $c->compare( 'a', 'B' ), $c->compare( 'résumé', 'resume' ), $c->compare( 'x', 'x' ) );
$c->setStrength( Collator::PRIMARY );
var_dump( $c->compare( 'Résumé', 'resume' ) );
$n = new Collator( 'en_US' );
$n->setAttribute( Collator::NUMERIC_COLLATION, Collator::ON );
$items = array( 'item 10', 'item 9', 'item 100', 'item 1', 'Item 2' );
$n->sort( $items );
echo implode( '|', $items ), "\n";
$mixed = array( 10, 9, 1.5, 'b', 'a' );
( new Collator( 'de_DE' ) )->sort( $mixed, Collator::SORT_STRING );
echo json_encode( $mixed ), "\n";

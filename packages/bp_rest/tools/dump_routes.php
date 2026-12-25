<?php
// Prints every REST route of a running WordPress with its arguments and schema, plus the callbacks
// that validate and sanitize each argument. Read-only.
//   docker exec -i bloodpress-reference-web php < dump_routes.php > routes.json
define( 'DISABLE_WP_CRON', true );
$_SERVER['HTTP_HOST'] = '127.0.0.1:8472';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
require '/var/www/html/wp-load.php';
wp_set_current_user( 1 );
add_filter( 'wp_client_side_media_processing_enabled', '__return_true' );

function bp_callback_name( $c ) {
	if ( null === $c ) { return 'null'; }
	if ( is_string( $c ) ) { return $c; }
	if ( is_array( $c ) ) { return $c[1]; }
	return 'closure';
}

$server = rest_get_server();
$out = array();
foreach ( $server->get_routes() as $route => $handlers ) {
	$data = $server->get_data_for_route( $route, $handlers, 'help' );
	foreach ( $handlers as $i => $h ) {
		$cb = array();
		foreach ( $h['args'] as $name => $opts ) {
			$cb[ $name ] = array(
				array_key_exists( 'validate_callback', $opts ) ? bp_callback_name( $opts['validate_callback'] ) : '-',
				array_key_exists( 'sanitize_callback', $opts ) ? bp_callback_name( $opts['sanitize_callback'] ) : '-',
			);
		}
		$data['endpoints'][ $i ]['callbacks'] = (object) $cb;
	}
	$out[ $route ] = $data;
}

// Definitions WordPress keeps in code: post types, taxonomies, widgets and editor configuration.
function bp_get( $path, $query = array() ) {
	$r = new WP_REST_Request( 'GET', $path );
	$r->set_query_params( $query );
	return rest_get_server()->response_to_data( rest_do_request( $r ), false );
}
$extra = array(
	'types'      => bp_get( '/wp/v2/types', array( 'context' => 'edit' ) ),
	'taxonomies' => bp_get( '/wp/v2/taxonomies', array( 'context' => 'edit' ) ),
	'widgets'    => bp_get( '/wp/v2/widget-types' ),
	'theme'      => bp_get( '/wp/v2/themes', array( 'status' => 'active' ) ),
	'abilities'  => bp_get( '/wp-abilities/v1/abilities' ),
	'ability_categories' => bp_get( '/wp-abilities/v1/categories' ),
	'pattern_categories' => bp_get( '/wp/v2/block-patterns/categories' ),
);
$entities = array( 'root/comment', 'taxonomy/category' );
foreach ( array_keys( $extra['types'] ) as $t ) { $entities[] = 'postType/' . $t; }
foreach ( array( 'view-config', 'entity-actions', 'entity-fields' ) as $what ) {
	foreach ( $entities as $e ) {
		list( $kind, $name ) = explode( '/', $e );
		$extra[ $what ][ $e ] = bp_get( '/wp/v2/' . $what, array( 'kind' => $kind, 'name' => $name ) );
	}
}
echo json_encode( array( 'routes' => $out, 'extra' => $extra ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

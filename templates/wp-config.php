<?php
/**
 * WordPress settings, read from the environment, because a converted site has no PHP files to edit.
 */
define( 'DB_NAME', getenv( 'DB_NAME' ) ?: 'wordpress' );
define( 'DB_USER', getenv( 'DB_USER' ) ?: 'wordpress' );
define( 'DB_PASSWORD', (string) getenv( 'DB_PASSWORD' ) );
define( 'DB_HOST', ( getenv( 'DB_HOST' ) ?: 'localhost' ) . ':' . ( getenv( 'DB_PORT' ) ?: 5432 ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $key ) {
	// Without these, WordPress makes its own and keeps them in the database.
	define( $key, getenv( $key ) ?: 'put your unique phrase here' );
}

$table_prefix = getenv( 'DB_PREFIX' ) ?: 'wp_';

define( 'WP_DEBUG', (bool) getenv( 'WP_DEBUG' ) );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once ABSPATH . 'wp-settings.php';

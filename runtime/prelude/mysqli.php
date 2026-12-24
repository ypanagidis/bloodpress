<?php
// The classes of the mysqli extension. runtime/database.blood has its functions.

class mysqli_sql_exception extends RuntimeException {}
class mysqli {
	public $affected_rows = 0;
	public $client_info   = 'mysqlnd 8.4';
	public $connect_errno = 0;
	public $connect_error = null;
	public $errno         = 0;
	public $error         = '';
	public $field_count   = 0;
	public $host_info     = 'BloodPress';
	public $insert_id     = 0;
	public $server_info   = '8.0.0-bloodpress';
	public $server_version = 80000;

	public function __construct( $host = null, $user = null, $password = null, $database = null, $port = null, $socket = null ) {
		if ( null !== $host ) {
			mysqli_real_connect( $this, $host, $user, $password, $database, $port, $socket );
		}
	}
	public function real_connect( $host = null, $user = null, $password = null, $database = null, $port = null, $socket = null ) { return mysqli_real_connect( $this, $host, $user, $password, $database, $port, $socket ); }
	public function select_db( $name ) { return mysqli_select_db( $this, $name ); }
	public function query( $sql ) { return mysqli_query( $this, $sql ); }
	public function real_query( $sql ) { return mysqli_real_query( $this, $sql ); }
	public function real_escape_string( $text ) { return mysqli_real_escape_string( $this, $text ); }
	public function escape_string( $text ) { return mysqli_real_escape_string( $this, $text ); }
	public function set_charset( $charset ) { return true; }
	public function character_set_name() { return 'utf8mb4'; }
	public function get_server_info() { return $this->server_info; }
	public function more_results() { return false; }
	public function next_result() { return false; }
	public function options( $option, $value ) { return true; }
	public function ping() { return true; }
	public function begin_transaction() { return mysqli_real_query( $this, 'START TRANSACTION' ); }
	public function commit() { return mysqli_real_query( $this, 'COMMIT' ); }
	public function rollback() { return mysqli_real_query( $this, 'ROLLBACK' ); }
	public function close() { return true; }
}
class mysqli_result implements IteratorAggregate {
	public $field_count = 0;
	public $num_rows    = 0;

	public function fetch_array( $mode = MYSQLI_BOTH ) { return mysqli_fetch_array( $this, $mode ); }
	public function fetch_assoc() { return mysqli_fetch_assoc( $this ); }
	public function fetch_row() { return mysqli_fetch_row( $this ); }
	public function fetch_all( $mode = MYSQLI_NUM ) { return mysqli_fetch_all( $this, $mode ); }
	public function fetch_object( $class = 'stdClass' ) { return mysqli_fetch_object( $this, $class ); }
	public function fetch_field() { return mysqli_fetch_field( $this ); }
	public function fetch_fields() { return mysqli_fetch_fields( $this ); }
	public function data_seek( $row ) { return mysqli_data_seek( $this, $row ); }
	public function free() { mysqli_free_result( $this ); }
	public function free_result() { mysqli_free_result( $this ); }
	public function close() { mysqli_free_result( $this ); }
	public function getIterator(): Iterator { return new ArrayIterator( mysqli_fetch_all( $this, MYSQLI_ASSOC ) ); }
}

<?php
// The curl extension, over bp_fetch(), which the server provides.

final class CurlHandle {
	public $options = array();
	public $info = array();
	public $errno = 0;
	public $error = '';
	public $page = '';
}
final class CurlMultiHandle {
	public $waiting = array();
	public $done = array();
}
final class CURLFile {
	public function __construct( public $name, public $mime = '', public $postname = '' ) {}
	public function getFilename() { return $this->name; }
}

function curl_version() {
	return array( 'version_number' => 0x080b00, 'age' => 10, 'features' => CURL_VERSION_SSL | CURL_VERSION_IPV6, 'ssl_version_number' => 0, 'version' => '8.11.0', 'host' => 'x86_64-linux', 'ssl_version' => 'Blood', 'libz_version' => '1.3', 'protocols' => array( 'http', 'https' ) );
}
function curl_init( $url = null ) {
	$handle = new CurlHandle();
	if ( null !== $url ) {
		$handle->options[ CURLOPT_URL ] = $url;
	}
	return $handle;
}
function curl_setopt( $handle, $option, $value ) {
	$handle->options[ $option ] = $value;
	return true;
}
function curl_setopt_array( $handle, $options ) {
	foreach ( $options as $option => $value ) {
		$handle->options[ $option ] = $value;
	}
	return true;
}
function curl_reset( $handle ) { $handle->options = array(); }
function curl_copy_handle( $handle ) { return clone $handle; }
function curl_close( $handle ) {}
function curl_errno( $handle ) { return $handle->errno; }
function curl_error( $handle ) { return $handle->error; }
function curl_escape( $handle, $string ) { return rawurlencode( $string ); }
function curl_unescape( $handle, $string ) { return rawurldecode( $string ); }
function curl_strerror( $code ) {
	$known = array( 0 => 'No error', 3 => 'URL using bad/illegal format or missing URL', 6 => "Couldn't resolve host name", 7 => "Couldn't connect to server", 23 => 'Failed writing received data to disk/application', 28 => 'Timeout was reached', 47 => 'Number of redirects hit maximum amount', 56 => 'Failure when receiving data from the peer', 60 => 'SSL peer certificate or SSH remote key was not OK' );
	return $known[ $code ] ?? 'Unknown error';
}
function curl_getinfo( $handle, $option = null ) {
	$names = array( CURLINFO_EFFECTIVE_URL => 'url', CURLINFO_HTTP_CODE => 'http_code', CURLINFO_CONTENT_TYPE => 'content_type', CURLINFO_REDIRECT_COUNT => 'redirect_count', CURLINFO_TOTAL_TIME => 'total_time', CURLINFO_HEADER_SIZE => 'header_size', CURLINFO_SIZE_DOWNLOAD => 'size_download' );
	return null === $option ? $handle->info : ( $handle->info[ $names[ $option ] ?? '' ] ?? false );
}

function bp_curl_fail( $handle, $code, $text ) {
	$handle->errno = $code;
	$handle->error = $text;
	return false;
}

/** The body of a request, and its type when curl would choose one. */
function bp_curl_body( $fields ) {
	if ( ! is_array( $fields ) ) {
		return array( (string) $fields, 'application/x-www-form-urlencoded' );
	}
	$boundary = '------------------------' . bin2hex( random_bytes( 11 ) );
	$out      = '';
	foreach ( $fields as $name => $value ) {
		$out .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"";
		if ( $value instanceof CURLFile ) {
			$out  .= '; filename="' . ( $value->postname ? $value->postname : basename( $value->name ) ) . "\"\r\nContent-Type: " . ( $value->mime ? $value->mime : 'application/octet-stream' );
			$value = file_get_contents( $value->name );
		}
		$out .= "\r\n\r\n$value\r\n";
	}
	return array( "$out--$boundary--\r\n", "multipart/form-data; boundary=$boundary" );
}

function curl_exec( $handle ) {
	$o             = $handle->options;
	$handle->errno = 0;
	$handle->error = '';
	$handle->page  = '';
	$url           = (string) ( $o[ CURLOPT_URL ] ?? '' );
	$body          = '';
	$method        = empty( $o[ CURLOPT_NOBODY ] ) ? 'GET' : 'HEAD';
	$headers       = array();
	$known         = array();
	foreach ( $o[ CURLOPT_HTTPHEADER ] ?? array() as $line ) {
		$parts = explode( ':', $line, 2 );
		if ( isset( $parts[1] ) && '' !== trim( $parts[1] ) ) {
			$headers[] = array( trim( $parts[0] ), trim( $parts[1] ) );
		}
		$known[ strtolower( trim( $parts[0] ) ) ] = true;
	}
	if ( ! empty( $o[ CURLOPT_POST ] ) || isset( $o[ CURLOPT_POSTFIELDS ] ) ) {
		$method              = 'POST';
		list( $body, $type ) = bp_curl_body( $o[ CURLOPT_POSTFIELDS ] ?? '' );
		if ( ! isset( $known['content-type'] ) ) {
			$headers[] = array( 'Content-Type', $type );
		}
	}
	foreach ( array( 'User-Agent' => CURLOPT_USERAGENT, 'Referer' => CURLOPT_REFERER, 'Cookie' => CURLOPT_COOKIE ) as $name => $option ) {
		if ( ! empty( $o[ $option ] ) && ! isset( $known[ strtolower( $name ) ] ) ) {
			$headers[] = array( $name, $o[ $option ] );
		}
	}
	if ( ! empty( $o[ CURLOPT_USERPWD ] ) ) {
		$headers[] = array( 'Authorization', 'Basic ' . base64_encode( $o[ CURLOPT_USERPWD ] ) );
	}
	$method  = strtoupper( $o[ CURLOPT_CUSTOMREQUEST ] ?? $method );
	$total   = (int) ( $o[ CURLOPT_TIMEOUT_MS ] ?? 1000 * ( $o[ CURLOPT_TIMEOUT ] ?? 0 ) );
	$connect = (int) ( $o[ CURLOPT_CONNECTTIMEOUT_MS ] ?? 1000 * ( $o[ CURLOPT_CONNECTTIMEOUT ] ?? 0 ) );
	$start   = microtime( true );
	$hops    = 0;
	while ( true ) {
		if ( ! preg_match( '#^https?://[^/?\#]#i', $url ) ) {
			return bp_curl_fail( $handle, 3, '<url> malformed' );
		}
		list( $code, $error, $status, $lines, $page ) = bp_fetch( $method, $url, $headers, $body, $total, $connect );
		if ( $code ) {
			$handle->info = array( 'url' => $url, 'http_code' => 0, 'redirect_count' => $hops, 'total_time' => microtime( true ) - $start );
			return bp_curl_fail( $handle, $code, $error );
		}
		$head = "HTTP/1.1 $status " . bp_status_text( $status ) . "\r\n";
		$to   = '';
		$type = null;
		foreach ( $lines as list( $name, $value ) ) {
			$head .= "$name: $value\r\n";
			if ( 'location' === strtolower( $name ) ) {
				$to = $value;
			}
			if ( 'content-type' === strtolower( $name ) ) {
				$type = $value;
			}
		}
		$head .= "\r\n";
		if ( ! empty( $o[ CURLOPT_HEADERFUNCTION ] ) ) {
			foreach ( explode( "\n", substr( $head, 0, -1 ) ) as $line ) {
				call_user_func( $o[ CURLOPT_HEADERFUNCTION ], $handle, "$line\n" );
			}
		}
		if ( empty( $o[ CURLOPT_FOLLOWLOCATION ] ) || '' === $to || $status < 300 || $status > 399 ) {
			break;
		}
		if ( ++$hops > ( $o[ CURLOPT_MAXREDIRS ] ?? 30 ) ) {
			return bp_curl_fail( $handle, 47, 'Maximum (' . ( $o[ CURLOPT_MAXREDIRS ] ?? 30 ) . ') redirects followed' );
		}
		if ( ! preg_match( '#^https?://#i', $to ) ) {
			$u  = parse_url( $url );
			$to = $u['scheme'] . '://' . $u['host'] . ( isset( $u['port'] ) ? ':' . $u['port'] : '' ) . ( '/' === $to[0] ? '' : rtrim( dirname( ( $u['path'] ?? '/' ) . 'x' ), '/' ) . '/' ) . $to;
		}
		$url = $to;
		if ( 303 === $status || ( $status < 303 && 'POST' === $method ) ) {
			$method = 'GET';
			$body   = '';
		}
	}
	$handle->info = array( 'url' => $url, 'content_type' => $type, 'http_code' => $status, 'header_size' => strlen( $head ), 'redirect_count' => $hops, 'total_time' => microtime( true ) - $start, 'size_download' => strlen( $page ), 'redirect_url' => $to );
	$page         = empty( $o[ CURLOPT_HEADER ] ) ? $page : $head . $page;
	if ( ! empty( $o[ CURLOPT_WRITEFUNCTION ] ) ) {
		$size = max( 1, (int) ( $o[ CURLOPT_BUFFERSIZE ] ?? 16384 ) );
		for ( $at = 0; $at < strlen( $page ); $at += $size ) {
			$piece = substr( $page, $at, $size );
			if ( call_user_func( $o[ CURLOPT_WRITEFUNCTION ], $handle, $piece ) !== strlen( $piece ) ) {
				return bp_curl_fail( $handle, 23, 'Failure writing output to destination' );
			}
		}
		return true;
	}
	if ( ! empty( $o[ CURLOPT_FILE ] ) ) {
		fwrite( $o[ CURLOPT_FILE ], $page );
		return true;
	}
	if ( ! empty( $o[ CURLOPT_RETURNTRANSFER ] ) ) {
		$handle->page = $page;
		return $page;
	}
	echo $page;
	return true;
}
function bp_status_text( $status ) {
	$known = array( 200 => 'OK', 201 => 'Created', 202 => 'Accepted', 204 => 'No Content', 206 => 'Partial Content', 301 => 'Moved Permanently', 302 => 'Found', 303 => 'See Other', 304 => 'Not Modified', 307 => 'Temporary Redirect', 308 => 'Permanent Redirect', 400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed', 410 => 'Gone', 429 => 'Too Many Requests', 500 => 'Internal Server Error', 502 => 'Bad Gateway', 503 => 'Service Unavailable', 504 => 'Gateway Timeout' );
	return $known[ $status ] ?? '';
}

function curl_multi_init() { return new CurlMultiHandle(); }
function curl_multi_add_handle( $multi, $handle ) {
	$multi->waiting[] = $handle;
	return 0;
}
function curl_multi_remove_handle( $multi, $handle ) { return 0; }
function curl_multi_setopt( $multi, $option, $value ) { return true; }
function curl_multi_select( $multi, $timeout = 1.0 ) { return 1; }
/** One after another. Nothing here can run two requests at once yet. */
function curl_multi_exec( $multi, &$still_running ) {
	foreach ( $multi->waiting as $handle ) {
		curl_exec( $handle );
		$multi->done[] = array( 'msg' => CURLMSG_DONE, 'result' => $handle->errno, 'handle' => $handle );
	}
	$multi->waiting = array();
	$still_running  = 0;
	return 0;
}
function curl_multi_info_read( $multi, &$queued_messages = null ) {
	$next            = array_shift( $multi->done );
	$queued_messages = count( $multi->done );
	return $next ?? false;
}
function curl_multi_getcontent( $handle ) { return $handle->page; }
function curl_multi_close( $multi ) {}
function curl_multi_errno( $multi ) { return 0; }

// Sockets are not there. Code that falls back to them learns so in the usual way.
function fsockopen( $hostname, $port = -1, &$error_code = null, &$error_message = null, $timeout = null ) {
	$error_code    = 111;
	$error_message = 'Connection refused';
	return false;
}
function stream_socket_client( $address, &$error_code = null, &$error_message = null, $timeout = null, $flags = 4, $context = null ) {
	$error_code    = 111;
	$error_message = 'Connection refused';
	return false;
}
function stream_context_create( $options = null, $params = null ) { return fopen( 'php://memory', 'r+' ); }
function stream_context_set_option( $context, $wrapper, $option = null, $value = null ) { return true; }
function stream_context_set_options( $context, $options ) { return true; }
function stream_context_get_options( $context ) { return array(); }
function stream_get_wrappers() { return array( 'file', 'php' ); }
function stream_set_timeout( $stream, $seconds, $microseconds = 0 ) { return true; }
function stream_set_blocking( $stream, $enable ) { return true; }
function getallheaders() {
	$out = array();
	foreach ( $_SERVER as $name => $value ) {
		if ( 0 === strpos( $name, 'HTTP_' ) ) {
			$out[ str_replace( ' ', '-', ucwords( strtolower( str_replace( '_', ' ', substr( $name, 5 ) ) ) ) ) ] = $value;
		}
	}
	foreach ( array( 'CONTENT_TYPE' => 'Content-Type', 'CONTENT_LENGTH' => 'Content-Length' ) as $name => $title ) {
		if ( isset( $_SERVER[ $name ] ) ) {
			$out[ $title ] = $_SERVER[ $name ];
		}
	}
	return $out;
}
function apache_request_headers() { return getallheaders(); }

/** There is no mail program. An SMTP plugin, or the pre_wp_mail filter, has to send mail. */
function mail( $to, $subject, $message, $additional_headers = array(), $additional_params = '' ) {
	error_log( "Mail to $to was not sent: this server has no mail program. Subject: $subject" );
	return false;
}

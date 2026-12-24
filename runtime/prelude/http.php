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

/** Opens a connection. A name such as `ssl://mail.example.com` starts with how. */
function fsockopen( $hostname, $port = -1, &$error_code = null, &$error_message = null, $timeout = null ) {
	$parts  = explode( '://', $hostname, 2 );
	$scheme = isset( $parts[1] ) ? strtolower( $parts[0] ) : 'tcp';
	$host   = trim( $parts[1] ?? $parts[0], '[]' );
	if ( ! in_array( $scheme, array( 'tcp', 'ssl', 'tls', 'tlsv1.2', 'tlsv1.3' ), true ) ) {
		$error_code    = 0;
		$error_message = "Unable to find the socket transport \"$scheme\"";
		return false;
	}
	$made = bp_socket_open( $host, (int) $port, 'tcp' !== $scheme, (int) ( 1000 * (float) ( $timeout ?? ini_get( 'default_socket_timeout' ) ?: 60 ) ) );
	if ( is_string( $made ) ) {
		$error_code    = 111;
		$error_message = $made;
		return false;
	}
	$error_code    = 0;
	$error_message = '';
	return $made;
}
function pfsockopen( $hostname, $port = -1, &$error_code = null, &$error_message = null, $timeout = null ) {
	return fsockopen( $hostname, $port, $error_code, $error_message, $timeout );
}
function stream_socket_client( $address, &$error_code = null, &$error_message = null, $timeout = null, $flags = 4, $context = null ) {
	$at   = strrpos( $address, ':' );
	$name = false === $at ? $address : substr( $address, 0, $at );
	return fsockopen( $name, false === $at ? -1 : (int) substr( $address, $at + 1 ), $error_code, $error_message, $timeout );
}
/** Reading waits by itself, so everything counts as ready. */
function stream_select( &$read, &$write, &$except, $seconds, $microseconds = null ) {
	$except = array();
	return count( (array) $read ) + count( (array) $write );
}
function stream_context_create( $options = null, $params = null ) { return fopen( 'php://memory', 'r+' ); }
function stream_context_set_option( $context, $wrapper, $option = null, $value = null ) { return true; }
function stream_context_set_options( $context, $options ) { return true; }
function stream_context_get_options( $context ) { return array(); }
function stream_get_wrappers() { return array( 'file', 'php' ); }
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

/** One mail over SMTP. Any step that fails throws. */
final class BloodPress_Mailer {
	private $line;
	private $offers = '';

	private function hear( array $wanted ) {
		$all = '';
		do {
			$row = fgets( $this->line, 1000 );
			if ( false === $row ) {
				throw new RuntimeException( 'the mail server stopped answering' );
			}
			$all .= $row;
		} while ( isset( $row[3] ) && '-' === $row[3] );
		if ( ! in_array( (int) $row, $wanted, true ) ) {
			throw new RuntimeException( 'the mail server said ' . trim( $all ) );
		}
		return $all;
	}
	private function say( string $text, array $wanted ) {
		if ( false === fwrite( $this->line, $text . "\r\n" ) ) {
			throw new RuntimeException( 'the mail server hung up' );
		}
		return $this->hear( $wanted );
	}
	private function greet() {
		$this->offers = $this->say( 'EHLO ' . ( gethostname() ?: 'localhost' ), array( 250 ) );
	}
	public function send( string $from, array $to, string $message ) {
		$host   = getenv( 'SMTP_HOST' );
		$port   = (int) ( getenv( 'SMTP_PORT' ) ?: 587 );
		$secure = strtolower( getenv( 'SMTP_SECURE' ) ?: ( 465 === $port ? 'ssl' : 'auto' ) );
		$user   = (string) getenv( 'SMTP_USER' );
		$why    = '';
		$code   = 0;
		$this->line = fsockopen( ( 'ssl' === $secure ? 'ssl://' : '' ) . $host, $port, $code, $why, 15 );
		if ( ! $this->line ) {
			throw new RuntimeException( $why );
		}
		stream_set_timeout( $this->line, 30 );
		$this->hear( array( 220 ) );
		$this->greet();
		$has_tls = 'ssl' === $secure;
		if ( 'tls' === $secure || ( 'auto' === $secure && preg_match( '/^250[ -]STARTTLS/mi', $this->offers ) ) ) {
			$this->say( 'STARTTLS', array( 220 ) );
			if ( ! stream_socket_enable_crypto( $this->line, true ) ) {
				throw new RuntimeException( "no TLS with $host" );
			}
			$has_tls = true;
			$this->greet();
		}
		if ( '' !== $user ) {
			if ( ! $has_tls && 'none' !== $secure ) {
				throw new RuntimeException( 'the password is not sent without encryption. SMTP_SECURE=none allows it' );
			}
			$this->say( 'AUTH PLAIN ' . base64_encode( "\0" . $user . "\0" . getenv( 'SMTP_PASSWORD' ) ), array( 235 ) );
		}
		$this->say( "MAIL FROM:<$from>", array( 250 ) );
		foreach ( $to as $address ) {
			$this->say( "RCPT TO:<$address>", array( 250, 251 ) );
		}
		$this->say( 'DATA', array( 354 ) );
		$message = preg_replace( '/\r\n|\r|\n/', "\r\n", $message );
		$this->say( preg_replace( '/^\./m', '..', $message ) . "\r\n.", array( 250 ) );
		fwrite( $this->line, "QUIT\r\n" );
		fclose( $this->line );
	}
	/** The addresses in a list such as `Ada <ada@example.com>, bo@example.com` */
	public static function addresses( string $list ) {
		$out = array();
		foreach ( preg_split( '/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $list ) as $one ) {
			$one = trim( preg_match( '/<([^<>]+)>\s*$/', $one, $m ) ? $m[1] : $one );
			// Nothing that could start a new line of the conversation
			if ( '' !== $one && ! preg_match( '/[\s<>]/', $one ) ) {
				$out[] = $one;
			}
		}
		return $out;
	}
}

/** Sends through the server in SMTP_HOST. Without one, an SMTP plugin has to send mail. */
function mail( $to, $subject, $message, $additional_headers = array(), $additional_params = '' ) {
	if ( ! getenv( 'SMTP_HOST' ) ) {
		error_log( "Mail to $to was not sent: SMTP_HOST is not set. Subject: $subject" );
		return false;
	}
	if ( is_array( $additional_headers ) ) {
		$lines = array();
		foreach ( $additional_headers as $name => $value ) {
			foreach ( (array) $value as $one ) {
				$lines[] = "$name: $one";
			}
		}
		$additional_headers = implode( "\r\n", $lines );
	}
	$headers = preg_split( '/\r\n(?![ \t])|\n(?![ \t])/', trim( (string) $additional_headers ) );
	$from    = getenv( 'MAIL_FROM' ) ?: '';
	$all     = BloodPress_Mailer::addresses( (string) $to );
	$kept    = array();
	$known   = array();
	foreach ( array_filter( $headers, 'strlen' ) as $line ) {
		$parts = explode( ':', $line, 2 );
		$name  = strtolower( trim( $parts[0] ) );
		$value = preg_replace( '/\s+/', ' ', $parts[1] ?? '' );
		if ( 'cc' === $name || 'bcc' === $name ) {
			$all = array_merge( $all, BloodPress_Mailer::addresses( $value ) );
		}
		if ( 'from' === $name && '' === $from ) {
			$from = BloodPress_Mailer::addresses( $value )[0] ?? '';
		}
		$known[ $name ] = true;
		if ( 'bcc' !== $name ) {
			$kept[] = $line;
		}
	}
	if ( '' === $from && preg_match( '/-f\s*(\S+)/', (string) $additional_params, $m ) ) {
		$from = trim( $m[1], '\'"' );
	}
	$top = array( "To: $to", "Subject: $subject" );
	if ( ! isset( $known['date'] ) ) {
		$top[] = 'Date: ' . date( 'r' );
	}
	if ( ! isset( $known['from'] ) ) {
		$top[] = "From: $from";
	}
	try {
		( new BloodPress_Mailer() )->send( $from, array_values( array_unique( $all ) ), implode( "\r\n", array_merge( $top, $kept ) ) . "\r\n\r\n" . $message );
		return true;
	} catch ( RuntimeException $e ) {
		error_log( "Mail to $to was not sent: " . $e->getMessage() );
		return false;
	}
}

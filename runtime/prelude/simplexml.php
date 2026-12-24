<?php
// SimpleXML, over the XML parser. An element is a view of one node or of a list of nodes.

/** One element of a document. A child is another node, or text. */
final class BP_XmlNode {
	public $attributes = array();
	public $children = array();
	public $parent = null;
	public function __construct( public $name ) {}
	public function text() {
		$out = '';
		foreach ( $this->children as $child ) {
			$out .= is_string( $child ) ? $child : '';
		}
		return $out;
	}
	/** What a prefix stands for here. */
	public function space( $prefix ) {
		$key = '' === $prefix ? 'xmlns' : "xmlns:$prefix";
		for ( $node = $this; $node; $node = $node->parent ) {
			if ( isset( $node->attributes[ $key ] ) ) {
				return $node->attributes[ $key ];
			}
		}
		return '';
	}
	public function write() {
		$out = '<' . $this->name;
		foreach ( $this->attributes as $name => $value ) {
			$out .= " $name=\"" . str_replace( array( '&', '<', '>', '"', "\n", "\t" ), array( '&amp;', '&lt;', '&gt;', '&quot;', '&#10;', '&#9;' ), $value ) . '"';
		}
		if ( ! $this->children ) {
			return "$out/>";
		}
		$out .= '>';
		foreach ( $this->children as $child ) {
			$out .= is_string( $child ) ? str_replace( array( '&', '<', '>', "\r" ), array( '&amp;', '&lt;', '&gt;', '&#13;' ), $child ) : $child->write();
		}
		return "$out</{$this->name}>";
	}
}

/** The root node of some XML and what stands before it, or null. */
function bp_xml_tree( $text ) {
	$top    = new BP_XmlNode( '' );
	$at     = $top;
	$before = '';
	$parser = xml_parser_create();
	xml_parser_set_option( $parser, XML_OPTION_CASE_FOLDING, 0 );
	xml_set_element_handler(
		$parser,
		function ( $p, $name, $attributes ) use ( &$at, $top ) {
			$node             = new BP_XmlNode( $name );
			$node->attributes = $attributes;
			$node->parent     = $at === $top ? null : $at;
			$at->children[]   = $node;
			$at               = $node;
		},
		function ( $p, $name ) use ( &$at, $top ) { $at = $at->parent ? $at->parent : $top; }
	);
	xml_set_character_data_handler( $parser, function ( $p, $data ) use ( &$at ) { $at->children[] = $data; } );
	xml_set_processing_instruction_handler(
		$parser,
		function ( $p, $target, $data ) use ( &$at, $top, &$before ) {
			if ( $at === $top && ! $top->children ) {
				$before .= "<?$target $data?>\n";
			}
		}
	);
	if ( ! xml_parse( $parser, $text, true ) ) {
		return null;
	}
	return array( $top->children[0], $before );
}

class SimpleXMLElement implements ArrayAccess, Countable, IteratorAggregate, Stringable {
	private $bp_nodes = array();
	private $bp_kind = 'one';
	private $bp_before = '';
	private $bp_from = null;
	private $bp_name = '';

	final public function __construct( $data, $options = 0, $dataIsURL = false, $namespaceOrPrefix = '', $isPrefix = false ) {
		$tree = bp_xml_tree( $dataIsURL ? file_get_contents( $data ) : $data );
		if ( ! $tree ) {
			throw new Exception( 'String could not be parsed as XML' );
		}
		$this->bp_nodes  = array( $tree[0] );
		$this->bp_before = ( preg_match( '/^\s*<\?xml[^>]*encoding=/', $data ) ? '<?xml version="1.0" encoding="UTF-8"?>' : '<?xml version="1.0"?>' ) . "\n" . $tree[1];
	}
	/** `$kind` is one node, a list of nodes, or attributes as name => value. */
	private function bp_view( $nodes, $kind, $from = null, $name = '' ) {
		static $blank = null;
		if ( ! $blank ) {
			$blank = new SimpleXMLElement( '<x/>' );
		}
		$view           = clone $blank;
		$view->bp_nodes = $nodes;
		$view->bp_kind  = $kind;
		$view->bp_from  = $from;
		$view->bp_name  = $name;
		return $view;
	}
	private function bp_node() { return 'attributes' === $this->bp_kind ? null : ( $this->bp_nodes[0] ?? null ); }
	private function bp_children( $uri = null, $name = null ) {
		$out  = array();
		$node = $this->bp_node();
		foreach ( $node ? $node->children : array() as $child ) {
			if ( is_string( $child ) ) {
				continue;
			}
			$colon  = strpos( $child->name, ':' );
			$prefix = false === $colon ? '' : substr( $child->name, 0, $colon );
			$own    = false === $colon ? $child->name : substr( $child->name, $colon + 1 );
			$fits   = null === $uri ? '' === $prefix : ( $child->space( $prefix ) === $uri || $prefix === $uri );
			if ( $fits && ( null === $name || $own === $name ) ) {
				$out[] = $child;
			}
		}
		return $out;
	}
	public function __get( $name ) {
		$node = $this->bp_node();
		return $this->bp_view( $this->bp_children( 'children' === $this->bp_kind ? $this->bp_name : null, $name ), 'list', $node, $name );
	}
	public function __isset( $name ) { return (bool) $this->bp_children( 'children' === $this->bp_kind ? $this->bp_name : null, $name ); }
	public function __set( $name, $value ) {
		$found = $this->bp_children( null, $name );
		if ( $found ) {
			$found[0]->children = array( (string) $value );
		} elseif ( $this->bp_node() ) {
			$this->addChild( $name )->bp_nodes[0]->children = array( (string) $value );
		}
	}
	public function __unset( $name ) {
		$node = $this->bp_node();
		$gone = $this->bp_children( null, $name );
		if ( $node ) {
			$node->children = array_values( array_filter( $node->children, function ( $child ) use ( $gone ) { return ! in_array( $child, $gone, true ); } ) );
		}
	}
	public function __toString(): string {
		if ( 'attributes' === $this->bp_kind ) {
			return (string) reset( $this->bp_nodes );
		}
		$node = $this->bp_node();
		return $node ? $node->text() : '';
	}
	public function offsetExists( $key ): bool {
		if ( 'attributes' === $this->bp_kind ) {
			return isset( $this->bp_nodes[ $key ] );
		}
		$node = $this->bp_node();
		return is_int( $key ) ? isset( $this->bp_nodes[ $key ] ) : ( $node && isset( $node->attributes[ $key ] ) );
	}
	public function offsetGet( $key ): mixed {
		if ( 'attributes' === $this->bp_kind ) {
			return isset( $this->bp_nodes[ $key ] ) ? $this->bp_view( array( $key => $this->bp_nodes[ $key ] ), 'attributes' ) : null;
		}
		if ( is_int( $key ) ) {
			return isset( $this->bp_nodes[ $key ] ) ? $this->bp_view( array( $this->bp_nodes[ $key ] ), 'one' ) : null;
		}
		$node = $this->bp_node();
		return $node && isset( $node->attributes[ $key ] ) ? $this->bp_view( array( $key => $node->attributes[ $key ] ), 'attributes' ) : null;
	}
	public function offsetSet( $key, $value ): void {
		$node = $this->bp_node();
		if ( is_int( $key ) && isset( $this->bp_nodes[ $key ] ) ) {
			$this->bp_nodes[ $key ]->children = array( (string) $value );
		} elseif ( null === $key && $this->bp_from ) {
			$child                      = new BP_XmlNode( $this->bp_name );
			$child->parent              = $this->bp_from;
			$child->children            = array( (string) $value );
			$this->bp_from->children[] = $child;
		} elseif ( $node ) {
			$node->attributes[ $key ] = (string) $value;
		}
	}
	public function offsetUnset( $key ): void {
		$node = $this->bp_node();
		if ( $node ) {
			unset( $node->attributes[ $key ] );
		}
	}
	public function count(): int { return 'one' === $this->bp_kind || 'children' === $this->bp_kind ? count( $this->bp_children( 'children' === $this->bp_kind ? $this->bp_name : null ) ) : count( $this->bp_nodes ); }
	public function getIterator(): Iterator {
		if ( 'attributes' === $this->bp_kind ) {
			foreach ( $this->bp_nodes as $name => $value ) {
				yield $name => $this->bp_view( array( $name => $value ), 'attributes' );
			}
			return;
		}
		foreach ( 'list' === $this->bp_kind ? $this->bp_nodes : $this->bp_children( 'children' === $this->bp_kind ? $this->bp_name : null ) as $node ) {
			$colon = strpos( $node->name, ':' );
			yield false === $colon ? $node->name : substr( $node->name, $colon + 1 ) => $this->bp_view( array( $node ), 'one' );
		}
	}
	public function children( $namespaceOrPrefix = null, $isPrefix = false ) { return $this->bp_view( $this->bp_node() ? array( $this->bp_node() ) : array(), 'children', null, $namespaceOrPrefix ); }
	public function attributes( $namespaceOrPrefix = null, $isPrefix = false ) {
		$out  = array();
		$node = $this->bp_node();
		foreach ( $node ? $node->attributes : array() as $name => $value ) {
			$parts = explode( ':', $name, 2 );
			if ( 'xmlns' === $parts[0] ) {
				continue;
			}
			if ( null === $namespaceOrPrefix ? ! isset( $parts[1] ) : ( isset( $parts[1] ) && ( $parts[0] === $namespaceOrPrefix || $node->space( $parts[0] ) === $namespaceOrPrefix ) ) ) {
				$out[ $parts[1] ?? $parts[0] ] = $value;
			}
		}
		return $this->bp_view( $out, 'attributes' );
	}
	public function addChild( $qualifiedName, $value = null, $namespace = null ) {
		$node  = $this->bp_node();
		$child = new BP_XmlNode( $qualifiedName );
		if ( null !== $namespace ) {
			$colon  = strpos( $qualifiedName, ':' );
			$prefix = false === $colon ? '' : substr( $qualifiedName, 0, $colon );
			if ( $node->space( $prefix ) !== $namespace ) {
				$child->attributes[ '' === $prefix ? 'xmlns' : "xmlns:$prefix" ] = $namespace;
			}
		}
		if ( null !== $value && '' !== (string) $value ) {
			// The value may hold entities already.
			$child->children[] = bp_xml_text( (string) $value, array( 'amp' => '&', 'lt' => '<', 'gt' => '>', 'quot' => '"', 'apos' => "'" ) ) ?? '';
		}
		$child->parent    = $node;
		$node->children[] = $child;
		return $this->bp_view( array( $child ), 'one' );
	}
	public function addAttribute( $qualifiedName, $value, $namespace = null ) {
		$node   = $this->bp_node();
		$colon  = strpos( $qualifiedName, ':' );
		$prefix = false === $colon ? '' : substr( $qualifiedName, 0, $colon );
		if ( null !== $namespace && '' !== $prefix && $node->space( $prefix ) !== $namespace ) {
			$node->attributes[ "xmlns:$prefix" ] = $namespace;
		}
		$node->attributes[ $qualifiedName ] = (string) $value;
	}
	public function getName() {
		if ( 'attributes' === $this->bp_kind ) {
			return (string) key( $this->bp_nodes );
		}
		$node = $this->bp_node();
		return $node ? preg_replace( '/^.*:/', '', $node->name ) : '';
	}
	public function getDocNamespaces( $recursive = false, $fromRoot = true ) {
		$out  = array();
		$node = $this->bp_node();
		foreach ( $node ? $node->attributes : array() as $name => $value ) {
			if ( 'xmlns' === $name || 0 === strpos( $name, 'xmlns:' ) ) {
				$out[ (string) substr( $name, 6 ) ] = $value;
			}
		}
		return $out;
	}
	public function getNamespaces( $recursive = false ) { return $this->getDocNamespaces( $recursive ); }
	public function asXML( $filename = null ) {
		$node = $this->bp_node();
		$out  = $node ? ( $node->parent ? $node->write() : $this->bp_before . $node->write() . "\n" ) : '';
		return null === $filename ? $out : false !== file_put_contents( $filename, $out );
	}
	public function saveXML( $filename = null ) { return $this->asXML( $filename ); }
}
function simplexml_load_string( $data, $class_name = 'SimpleXMLElement', $options = 0, $namespace_or_prefix = '', $is_prefix = false ) {
	try {
		return new SimpleXMLElement( $data, $options );
	} catch ( Exception $e ) {
		return false;
	}
}
function simplexml_load_file( $filename, $class_name = 'SimpleXMLElement', $options = 0, $namespace_or_prefix = '', $is_prefix = false ) { return is_file( $filename ) ? simplexml_load_string( file_get_contents( $filename ) ) : false; }

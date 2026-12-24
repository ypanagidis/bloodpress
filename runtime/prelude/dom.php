<?php
// The DOM extension. It follows libxml2, whose HTML parser knows HTML 4 and has habits of its own.

class DOMException extends Exception {}

class DOMNode {
	public $nodeName = '';
	public $nodeType = 0;
	public $parentNode = null;
	public $ownerDocument = null;
	public $namespaceURI = null;
	public $prefix = '';
	public $localName = null;
	/** Children in order, and the text of a node that holds text. */
	public $bp_kids = array();
	public $bp_data = null;

	public function __get( $name ) {
		switch ( $name ) {
			case 'childNodes':
				return new DOMNodeList( $this, null );
			case 'firstChild':
				return $this->bp_kids[0] ?? null;
			case 'lastChild':
				return $this->bp_kids ? $this->bp_kids[ count( $this->bp_kids ) - 1 ] : null;
			case 'nextSibling':
				return $this->bp_beside( 1 );
			case 'previousSibling':
				return $this->bp_beside( -1 );
			case 'nodeValue':
				return $this instanceof DOMElement ? $this->bp_text() : $this->bp_data;
			case 'textContent':
				return $this->bp_text();
			case 'attributes':
				return $this instanceof DOMElement ? new DOMNamedNodeMap( $this ) : null;
			case 'parentElement':
				return $this->parentNode instanceof DOMElement ? $this->parentNode : null;
			case 'isConnected':
				return (bool) $this->bp_root_is_document();
			case 'baseURI':
				return null;
		}
		return $this->bp_more( $name );
	}
	public function __isset( $name ) { return null !== $this->__get( $name ); }
	public function __set( $name, $value ) {
		if ( 'nodeValue' === $name || 'textContent' === $name || 'data' === $name || 'value' === $name ) {
			if ( null !== $this->bp_data || ! ( $this instanceof DOMElement || $this instanceof DOMDocumentFragment ) ) {
				$this->bp_data = (string) $value;
				$this->bp_changed();
				return;
			}
			foreach ( $this->bp_kids as $kid ) {
				$kid->parentNode = null;
			}
			$this->bp_kids = array();
			if ( '' !== (string) $value ) {
				$this->appendChild( $this->bp_document()->createTextNode( (string) $value ) );
			}
			return;
		}
		$this->$name = $value;
	}
	protected function bp_more( $name ) { return null; }
	protected function bp_changed() {}
	public function bp_document() { return $this instanceof DOMDocument ? $this : $this->ownerDocument; }
	private function bp_root_is_document() {
		for ( $node = $this; $node->parentNode; $node = $node->parentNode );
		return $node instanceof DOMDocument;
	}
	public function bp_place() { return $this->parentNode ? array_search( $this, $this->parentNode->bp_kids, true ) : false; }
	private function bp_beside( $step ) {
		$at = $this->bp_place();
		return false === $at ? null : ( $this->parentNode->bp_kids[ $at + $step ] ?? null );
	}
	public function bp_text() {
		if ( null !== $this->bp_data ) {
			return $this->bp_data;
		}
		$out = '';
		foreach ( $this->bp_kids as $kid ) {
			if ( ! $kid instanceof DOMComment && ! $kid instanceof DOMProcessingInstruction ) {
				$out .= $kid->bp_text();
			}
		}
		return $out;
	}
	public function hasChildNodes() { return (bool) $this->bp_kids; }
	public function hasAttributes() { return false; }
	private function bp_check( $node ) {
		for ( $up = $this; $up; $up = $up->parentNode ) {
			if ( $up === $node ) {
				throw new DOMException( 'Hierarchy Request Error', 3 );
			}
		}
		if ( $node->bp_document() !== $this->bp_document() && $node->bp_document() ) {
			throw new DOMException( 'Wrong Document Error', 4 );
		}
	}
	/** Puts a node, or everything in a fragment, before position `$at`. */
	private function bp_insert( $node, $at ) {
		$this->bp_check( $node );
		if ( $node instanceof DOMDocumentFragment ) {
			$all           = $node->bp_kids;
			$node->bp_kids = array();
		} else {
			$all = array( $node );
			if ( $node->parentNode ) {
				$old = $node->bp_place();
				if ( $node->parentNode === $this && $old < $at ) {
					$at--;
				}
				array_splice( $node->parentNode->bp_kids, $old, 1 );
			}
		}
		foreach ( $all as $one ) {
			$one->parentNode = $this;
		}
		array_splice( $this->bp_kids, $at, 0, $all );
		return $node;
	}
	public function appendChild( $node ) {
		if ( $node instanceof DOMAttr ) {
			$this->setAttributeNode( $node );
			return $node;
		}
		return $this->bp_insert( $node, count( $this->bp_kids ) );
	}
	public function insertBefore( $node, $child = null ) {
		if ( ! $child ) {
			return $this->appendChild( $node );
		}
		if ( $child->parentNode !== $this ) {
			throw new DOMException( 'Not Found Error', 8 );
		}
		return $this->bp_insert( $node, $child->bp_place() );
	}
	public function removeChild( $child ) {
		if ( $child->parentNode !== $this ) {
			throw new DOMException( 'Not Found Error', 8 );
		}
		array_splice( $this->bp_kids, $child->bp_place(), 1 );
		$child->parentNode = null;
		return $child;
	}
	public function replaceChild( $node, $child ) {
		$this->insertBefore( $node, $child );
		return $this->removeChild( $child );
	}
	public function remove() {
		if ( $this->parentNode ) {
			$this->parentNode->removeChild( $this );
		}
	}
	private function bp_nodes( $nodes ) {
		return array_map( function ( $node ) { return is_string( $node ) ? $this->bp_document()->createTextNode( $node ) : $node; }, $nodes );
	}
	public function append( ...$nodes ) {
		foreach ( $this->bp_nodes( $nodes ) as $node ) {
			$this->appendChild( $node );
		}
	}
	public function prepend( ...$nodes ) {
		$first = $this->bp_kids[0] ?? null;
		foreach ( $this->bp_nodes( $nodes ) as $node ) {
			$this->insertBefore( $node, $first );
		}
	}
	public function before( ...$nodes ) {
		foreach ( $this->bp_nodes( $nodes ) as $node ) {
			$this->parentNode->insertBefore( $node, $this );
		}
	}
	public function after( ...$nodes ) {
		$next = $this->nextSibling;
		foreach ( $this->bp_nodes( $nodes ) as $node ) {
			$this->parentNode->insertBefore( $node, $next );
		}
	}
	public function replaceWith( ...$nodes ) {
		$this->before( ...$nodes );
		$this->remove();
	}
	public function cloneNode( $deep = false ) {
		$copy             = clone $this;
		$copy->parentNode = null;
		$copy->bp_kids    = array();
		if ( $deep ) {
			foreach ( $this->bp_kids as $kid ) {
				$new             = $kid->cloneNode( true );
				$new->parentNode = $copy;
				$copy->bp_kids[] = $new;
			}
		}
		return $copy;
	}
	public function isSameNode( $node ) { return $this === $node; }
	public function contains( $other ) {
		for ( ; $other; $other = $other->parentNode ) {
			if ( $other === $this ) {
				return true;
			}
		}
		return false;
	}
	public function getRootNode( $options = null ) {
		for ( $node = $this; $node->parentNode; $node = $node->parentNode );
		return $node;
	}
	public function normalize() {
		$out = array();
		foreach ( $this->bp_kids as $kid ) {
			$last = $out ? $out[ count( $out ) - 1 ] : null;
			if ( XML_TEXT_NODE === $kid->nodeType && $last && XML_TEXT_NODE === $last->nodeType ) {
				$last->bp_data .= $kid->bp_data;
				continue;
			}
			$kid->normalize();
			$out[] = $kid;
		}
		$this->bp_kids = $out;
	}
	public function getLineNo() { return 0; }
	public function getNodePath() {
		if ( ! $this->parentNode || $this instanceof DOMDocument ) {
			return '/';
		}
		$up   = $this->parentNode instanceof DOMDocument ? '' : $this->parentNode->getNodePath();
		$name = XML_TEXT_NODE === $this->nodeType ? 'text()' : $this->nodeName;
		$same = array_values( array_filter( $this->parentNode->bp_kids, function ( $kid ) { return $kid->nodeName === $this->nodeName; } ) );
		return "$up/$name" . ( count( $same ) > 1 ? '[' . ( array_search( $this, $same, true ) + 1 ) . ']' : '' );
	}
	public function lookupNamespaceURI( $prefix ) {
		for ( $node = $this; $node instanceof DOMElement; $node = $node->parentNode ) {
			$name = $prefix ? "xmlns:$prefix" : 'xmlns';
			if ( isset( $node->bp_attributes[ $name ] ) ) {
				return $node->bp_attributes[ $name ];
			}
		}
		return null;
	}
	/** Every element under this one, in document order. */
	public function bp_elements( $name, &$out = array() ) {
		foreach ( $this->bp_kids as $kid ) {
			if ( $kid instanceof DOMElement ) {
				if ( '*' === $name || $kid->nodeName === $name || $kid->localName === $name ) {
					$out[] = $kid;
				}
				$kid->bp_elements( $name, $out );
			}
		}
		return $out;
	}
}

class DOMCharacterData extends DOMNode {
	public $bp_data = '';
	public function __construct( $data = '' ) { $this->bp_data = (string) $data; }
	protected function bp_more( $name ) {
		if ( 'data' === $name || 'wholeText' === $name ) {
			return $this->bp_data;
		}
		return 'length' === $name ? mb_strlen( $this->bp_data ) : null;
	}
	public function appendData( $data ) {
		$this->bp_data .= $data;
		return true;
	}
	public function substringData( $offset, $count ) { return mb_substr( $this->bp_data, $offset, $count ); }
	public function insertData( $offset, $data ) { $this->replaceData( $offset, 0, $data ); }
	public function deleteData( $offset, $count ) { $this->replaceData( $offset, $count, '' ); }
	public function replaceData( $offset, $count, $data ) { $this->bp_data = mb_substr( $this->bp_data, 0, $offset ) . $data . mb_substr( $this->bp_data, $offset + $count ); }
}
class DOMText extends DOMCharacterData {
	public $nodeName = '#text';
	public $nodeType = XML_TEXT_NODE;
	public function isWhitespaceInElementContent() { return '' === trim( $this->bp_data ); }
	public function splitText( $offset ) {
		$new           = $this->ownerDocument->createTextNode( mb_substr( $this->bp_data, $offset ) );
		$this->bp_data = mb_substr( $this->bp_data, 0, $offset );
		if ( $this->parentNode ) {
			$this->parentNode->insertBefore( $new, $this->nextSibling );
		}
		return $new;
	}
}
class DOMCdataSection extends DOMText {
	public $nodeName = '#cdata-section';
	public $nodeType = XML_CDATA_SECTION_NODE;
}
class DOMComment extends DOMCharacterData {
	public $nodeName = '#comment';
	public $nodeType = XML_COMMENT_NODE;
}
class DOMProcessingInstruction extends DOMNode {
	public $nodeType = XML_PI_NODE;
	public $target;
	public function __construct( $name, $value = '' ) {
		$this->nodeName = $name;
		$this->target   = $name;
		$this->bp_data  = $value;
	}
	protected function bp_more( $name ) { return 'data' === $name ? $this->bp_data : null; }
}
class DOMDocumentType extends DOMNode {
	public $nodeType = XML_DOCUMENT_TYPE_NODE;
	public $name = '';
	public $publicId = '';
	public $systemId = '';
	public $internalSubset = null;
}
class DOMEntityReference extends DOMNode {
	public $nodeType = XML_ENTITY_REF_NODE;
	public function __construct( $name ) { $this->nodeName = $name; }
}
class DOMDocumentFragment extends DOMNode {
	public $nodeName = '#document-fragment';
	public $nodeType = XML_DOCUMENT_FRAG_NODE;
	public function appendXML( $data ) {
		$other = new DOMDocument();
		if ( ! $other->loadXML( "<bp-root>$data</bp-root>" ) ) {
			return false;
		}
		foreach ( $other->documentElement->bp_kids as $kid ) {
			$this->appendChild( $this->ownerDocument->importNode( $kid, true ) );
		}
		return true;
	}
}
class DOMAttr extends DOMNode {
	public $nodeType = XML_ATTRIBUTE_NODE;
	public $name = '';
	public $ownerElement = null;
	public $specified = true;
	public $bp_data = '';
	public function __construct( $name, $value = '' ) {
		$this->nodeName = $name;
		$this->name     = $name;
		$colon          = strpos( $name, ':' );
		$this->prefix   = false === $colon ? '' : substr( $name, 0, $colon );
		$this->localName = false === $colon ? $name : substr( $name, $colon + 1 );
		$this->bp_data  = (string) $value;
	}
	protected function bp_more( $name ) { return 'value' === $name ? $this->bp_data : null; }
	protected function bp_changed() {
		if ( $this->ownerElement ) {
			$this->ownerElement->bp_attributes[ $this->name ] = $this->bp_data;
		}
	}
	public function isId() { return 'id' === $this->name; }
}

class DOMElement extends DOMNode {
	public $nodeType = XML_ELEMENT_NODE;
	public $tagName = '';
	public $bp_attributes = array();
	public function __construct( $qualifiedName, $value = null, $namespace = '' ) {
		$this->nodeName  = $qualifiedName;
		$this->tagName   = $qualifiedName;
		$colon           = strpos( $qualifiedName, ':' );
		$this->prefix    = false === $colon ? '' : substr( $qualifiedName, 0, $colon );
		$this->localName = false === $colon ? $qualifiedName : substr( $qualifiedName, $colon + 1 );
		if ( '' !== $namespace ) {
			$this->namespaceURI = $namespace;
		}
		if ( null !== $value && '' !== (string) $value ) {
			$text             = new DOMText( $value );
			$text->parentNode = $this;
			$this->bp_kids[]  = $text;
		}
	}
	protected function bp_more( $name ) {
		$elements = function () { return array_values( array_filter( $this->bp_kids, function ( $kid ) { return $kid instanceof DOMElement; } ) ); };
		switch ( $name ) {
			case 'id':
				return $this->bp_attributes['id'] ?? '';
			case 'className':
				return $this->bp_attributes['class'] ?? '';
			case 'firstElementChild':
				return $elements()[0] ?? null;
			case 'lastElementChild':
				$all = $elements();
				return $all ? $all[ count( $all ) - 1 ] : null;
			case 'childElementCount':
				return count( $elements() );
			case 'nextElementSibling':
				for ( $node = $this->nextSibling; $node && ! $node instanceof DOMElement; $node = $node->nextSibling );
				return $node;
			case 'previousElementSibling':
				for ( $node = $this->previousSibling; $node && ! $node instanceof DOMElement; $node = $node->previousSibling );
				return $node;
		}
		return null;
	}
	public function hasAttributes() { return (bool) $this->bp_attributes; }
	public function hasAttribute( $name ) { return isset( $this->bp_attributes[ $name ] ); }
	public function getAttribute( $name ) { return $this->bp_attributes[ $name ] ?? ''; }
	public function setAttribute( $name, $value ) {
		if ( '' === $name ) {
			throw new ValueError( 'DOMElement::setAttribute(): Argument #1 ($qualifiedName) must not be empty' );
		}
		$this->bp_attributes[ $name ] = (string) $value;
		return $this->getAttributeNode( $name );
	}
	public function removeAttribute( $name ) {
		$had = isset( $this->bp_attributes[ $name ] );
		unset( $this->bp_attributes[ $name ] );
		return $had;
	}
	public function toggleAttribute( $name, $force = null ) {
		$has = isset( $this->bp_attributes[ $name ] );
		if ( $has && true !== $force ) {
			unset( $this->bp_attributes[ $name ] );
			return false;
		}
		if ( ! $has && false !== $force ) {
			$this->bp_attributes[ $name ] = '';
			return true;
		}
		return $has;
	}
	public function getAttributeNames() { return array_keys( $this->bp_attributes ); }
	public function getAttributeNode( $name ) {
		if ( ! isset( $this->bp_attributes[ $name ] ) ) {
			return false;
		}
		$attr                = new DOMAttr( $name, $this->bp_attributes[ $name ] );
		$attr->ownerElement  = $this;
		$attr->parentNode    = $this;
		$attr->ownerDocument = $this->ownerDocument;
		return $attr;
	}
	public function setAttributeNode( $attr ) {
		$old                                = $this->getAttributeNode( $attr->name );
		$this->bp_attributes[ $attr->name ] = $attr->bp_data;
		$attr->ownerElement                 = $this;
		return $old ? $old : null;
	}
	public function removeAttributeNode( $attr ) {
		unset( $this->bp_attributes[ $attr->name ] );
		return $attr;
	}
	public function setIdAttribute( $name, $is_id ) {}
	private function bp_name_in( $namespace, $local ) {
		foreach ( $this->bp_attributes as $name => $value ) {
			$parts = explode( ':', $name, 2 );
			if ( isset( $parts[1] ) ? $parts[1] === $local && $this->lookupNamespaceURI( $parts[0] ) === $namespace : ( $name === $local && ! $namespace ) ) {
				return $name;
			}
		}
		return null;
	}
	public function getAttributeNS( $namespace, $localName ) { return $this->bp_attributes[ $this->bp_name_in( $namespace, $localName ) ?? '' ] ?? ''; }
	public function hasAttributeNS( $namespace, $localName ) { return null !== $this->bp_name_in( $namespace, $localName ); }
	public function setAttributeNS( $namespace, $qualifiedName, $value ) {
		$this->bp_attributes[ $qualifiedName ] = (string) $value;
		$prefix                                = strstr( $qualifiedName, ':', true );
		if ( $prefix && 'xmlns' !== $prefix && 'xml' !== $prefix && $this->lookupNamespaceURI( $prefix ) !== $namespace ) {
			$this->bp_attributes = array( "xmlns:$prefix" => $namespace ) + $this->bp_attributes;
		}
	}
	public function removeAttributeNS( $namespace, $localName ) { unset( $this->bp_attributes[ $this->bp_name_in( $namespace, $localName ) ?? '' ] ); }
	public function getElementsByTagName( $qualifiedName ) { return new DOMNodeList( $this, $qualifiedName ); }
	public function getElementsByTagNameNS( $namespace, $localName ) { return new DOMNodeList( $this, $localName ); }
}

class DOMNodeList implements IteratorAggregate, Countable, ArrayAccess {
	private $bp_owner;
	private $bp_name;
	private $bp_fixed = null;
	/** The children of a node when `$name` is null, or the elements with that name under it. */
	public function __construct( $owner = null, $name = null, $fixed = null ) {
		$this->bp_owner = $owner;
		$this->bp_name  = $name;
		$this->bp_fixed = $fixed;
	}
	private function bp_all() {
		if ( null !== $this->bp_fixed ) {
			return $this->bp_fixed;
		}
		if ( ! $this->bp_owner ) {
			return array();
		}
		return null === $this->bp_name ? $this->bp_owner->bp_kids : $this->bp_owner->bp_elements( $this->bp_name );
	}
	public function __get( $name ) { return 'length' === $name ? count( $this->bp_all() ) : null; }
	public function __isset( $name ) { return 'length' === $name; }
	public function count(): int { return count( $this->bp_all() ); }
	public function item( $index ) { return $this->bp_all()[ $index ] ?? null; }
	public function offsetExists( $index ): bool { return isset( $this->bp_all()[ $index ] ); }
	public function offsetGet( $index ): mixed { return $this->item( $index ); }
	public function offsetSet( $index, $value ): void { throw new Error( 'Cannot modify DOMNodeList' ); }
	public function offsetUnset( $index ): void { throw new Error( 'Cannot modify DOMNodeList' ); }
	public function getIterator(): Iterator { return new ArrayIterator( $this->bp_all() ); }
}
class DOMNamedNodeMap implements IteratorAggregate, Countable, ArrayAccess {
	private $bp_owner;
	public function __construct( $owner = null ) { $this->bp_owner = $owner; }
	public function __get( $name ) { return 'length' === $name ? count( $this->bp_owner->bp_attributes ) : null; }
	public function __isset( $name ) { return 'length' === $name; }
	public function count(): int { return count( $this->bp_owner->bp_attributes ); }
	public function getNamedItem( $name ) {
		$attr = $this->bp_owner->getAttributeNode( $name );
		return $attr ? $attr : null;
	}
	public function getNamedItemNS( $namespace, $name ) { return $this->getNamedItem( $name ); }
	public function item( $index ) {
		$names = array_keys( $this->bp_owner->bp_attributes );
		return isset( $names[ $index ] ) ? $this->getNamedItem( $names[ $index ] ) : null;
	}
	public function offsetExists( $key ): bool { return null !== $this->offsetGet( $key ); }
	public function offsetGet( $key ): mixed { return is_int( $key ) ? $this->item( $key ) : $this->getNamedItem( $key ); }
	public function offsetSet( $key, $value ): void { throw new Error( 'Cannot modify DOMNamedNodeMap' ); }
	public function offsetUnset( $key ): void { throw new Error( 'Cannot modify DOMNamedNodeMap' ); }
	public function getIterator(): Iterator {
		$out = array();
		foreach ( $this->bp_owner->bp_attributes as $name => $value ) {
			$out[ $name ] = $this->bp_owner->getAttributeNode( $name );
		}
		return new ArrayIterator( $out );
	}
}

class DOMImplementation {
	public function hasFeature( $feature, $version ) { return true; }
	public function createDocumentType( $qualifiedName, $publicId = '', $systemId = '' ) {
		$type           = new DOMDocumentType();
		$type->nodeName = $qualifiedName;
		$type->name     = $qualifiedName;
		$type->publicId = $publicId;
		$type->systemId = $systemId;
		return $type;
	}
	public function createDocument( $namespace = null, $qualifiedName = '', $doctype = null ) {
		$doc = new DOMDocument();
		if ( $doctype ) {
			$doctype->ownerDocument = $doc;
			$doc->appendChild( $doctype );
		}
		if ( '' !== $qualifiedName ) {
			$doc->appendChild( $doc->createElementNS( $namespace, $qualifiedName ) );
		}
		return $doc;
	}
}

class DOMDocument extends DOMNode {
	public $nodeName = '#document';
	public $nodeType = XML_DOCUMENT_NODE;
	public $version;
	public $encoding;
	public $formatOutput = false;
	public $preserveWhiteSpace = true;
	public $recover = false;
	public $resolveExternals = false;
	public $substituteEntities = false;
	public $strictErrorChecking = true;
	public $validateOnParse = false;
	public $standalone = false;
	public $documentURI = null;
	public $bp_is_html = false;
	/** Whether the document says how it is written in a way that saveHTML() follows. */
	public $bp_writes = false;
	private $bp_raw = false;

	public function __construct( $version = '1.0', $encoding = '' ) {
		$this->version  = $version;
		$this->encoding = '' === $encoding ? null : $encoding;
	}
	protected function bp_more( $name ) {
		switch ( $name ) {
			case 'documentElement':
			case 'firstElementChild':
			case 'lastElementChild':
				foreach ( $this->bp_kids as $kid ) {
					if ( $kid instanceof DOMElement ) {
						return $kid;
					}
				}
				return null;
			case 'doctype':
				foreach ( $this->bp_kids as $kid ) {
					if ( $kid instanceof DOMDocumentType ) {
						return $kid;
					}
				}
				return null;
			case 'xmlVersion':
				return $this->version;
			case 'xmlEncoding':
			case 'actualEncoding':
				return $this->encoding;
			case 'implementation':
				return new DOMImplementation();
			case 'childElementCount':
				return $this->documentElement ? 1 : 0;
		}
		return null;
	}
	private function bp_own( $node ) {
		$node->ownerDocument = $this;
		foreach ( $node->bp_kids as $kid ) {
			$this->bp_own( $kid );
		}
		return $node;
	}
	private function bp_name( $name ) {
		if ( ! preg_match( '/^[a-zA-Z_:\x80-\xff][\w:.\-\x80-\xff]*$/', $name ) ) {
			throw new DOMException( 'Invalid Character Error', 5 );
		}
		return $name;
	}
	public function createElement( $localName, $value = '' ) {
		$node = new DOMElement( $this->bp_name( $localName ) );
		if ( '' !== (string) $value ) {
			// The value is markup here, so entities in it count.
			$text = html_entity_decode( (string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8' );
			$node->bp_kids[] = new DOMText( $text );
			$node->bp_kids[0]->parentNode = $node;
		}
		return $this->bp_own( $node );
	}
	public function createElementNS( $namespace, $qualifiedName, $value = '' ) {
		$node               = $this->createElement( $qualifiedName, $value );
		$node->namespaceURI = $namespace;
		if ( $namespace ) {
			$node->bp_attributes[ '' === $node->prefix ? 'xmlns' : 'xmlns:' . $node->prefix ] = $namespace;
		}
		return $node;
	}
	public function createTextNode( $data ) { return $this->bp_own( new DOMText( $data ) ); }
	public function createComment( $data ) { return $this->bp_own( new DOMComment( $data ) ); }
	public function createCDATASection( $data ) { return $this->bp_own( new DOMCdataSection( $data ) ); }
	public function createProcessingInstruction( $target, $data = '' ) { return $this->bp_own( new DOMProcessingInstruction( $target, $data ) ); }
	public function createEntityReference( $name ) { return $this->bp_own( new DOMEntityReference( $name ) ); }
	public function createDocumentFragment() { return $this->bp_own( new DOMDocumentFragment() ); }
	public function createAttribute( $localName ) { return $this->bp_own( new DOMAttr( $this->bp_name( $localName ) ) ); }
	public function createAttributeNS( $namespace, $qualifiedName ) { return $this->createAttribute( $qualifiedName ); }
	public function importNode( $node, $deep = false ) { return $this->bp_own( $node->cloneNode( $deep ) ); }
	public function adoptNode( $node ) {
		$node->remove();
		return $this->bp_own( $node );
	}
	public function getElementById( $elementId ) {
		foreach ( $this->bp_elements( '*' ) as $node ) {
			if ( ( $node->bp_attributes['id'] ?? null ) === (string) $elementId ) {
				return $node;
			}
		}
		return null;
	}
	public function getElementsByTagName( $qualifiedName ) { return new DOMNodeList( $this, $qualifiedName ); }
	public function getElementsByTagNameNS( $namespace, $localName ) { return new DOMNodeList( $this, $localName ); }
	public function normalizeDocument() { $this->normalize(); }
	public function registerNodeClass( $baseClass, $extendedClass ) { return true; }
	public function xinclude( $options = 0 ) { return false; }
	public function validate() { return true; }

	// Reading

	public function load( $filename, $options = 0 ) { return is_file( $filename ) && $this->loadXML( file_get_contents( $filename ), $options ); }
	public function loadHTMLFile( $filename, $options = 0 ) { return is_file( $filename ) && $this->loadHTML( file_get_contents( $filename ), $options ); }
	public function loadXML( $source, $options = 0 ) {
		if ( '' === $source ) {
			throw new ValueError( 'DOMDocument::loadXML(): Argument #1 ($source) must not be empty' );
		}
		$this->bp_kids    = array();
		$this->bp_is_html = false;
		$this->encoding   = preg_match( '/^\s*<\?xml[^>]*encoding=["\']([^"\']+)/', $source, $m ) ? $m[1] : null;
		$at               = $this;
		$text             = '';
		$drops            = ! $this->preserveWhiteSpace || ( $options & LIBXML_NOBLANKS );
		$flush            = function () use ( &$at, &$text, $drops ) {
			if ( '' !== $text && $at !== $this && ! ( $drops && '' === trim( $text ) ) ) {
				$this->bp_add( $at, new DOMText( $text ) );
			}
			$text = '';
		};
		$parser              = xml_parser_create();
		$parser->marks_cdata = true;
		xml_parser_set_option( $parser, XML_OPTION_CASE_FOLDING, 0 );
		xml_set_element_handler(
			$parser,
			function ( $p, $name, $attributes ) use ( &$at, $flush ) {
				$flush();
				$node                = new DOMElement( $name );
				$node->bp_attributes = $attributes;
				$at                  = $this->bp_add( $at, $node );
				$node->namespaceURI  = $node->lookupNamespaceURI( $node->prefix );
			},
			function ( $p, $name ) use ( &$at, $flush ) {
				$flush();
				$at = $at->parentNode;
			}
		);
		xml_set_character_data_handler(
			$parser,
			function ( $p, $data, $is_cdata = false ) use ( &$at, &$text, $flush, $options ) {
				if ( $is_cdata && ! ( $options & LIBXML_NOCDATA ) ) {
					$flush();
					$this->bp_add( $at, new DOMCdataSection( $data ) );
				} else {
					$text .= $data;
				}
			}
		);
		xml_set_processing_instruction_handler(
			$parser,
			function ( $p, $target, $data ) use ( &$at, $flush ) {
				$flush();
				$this->bp_add( $at, new DOMProcessingInstruction( $target, $data ) );
			}
		);
		xml_set_default_handler(
			$parser,
			function ( $p, $data ) use ( &$at, $flush ) {
				if ( '<!--' === substr( $data, 0, 4 ) ) {
					$flush();
					$this->bp_add( $at, new DOMComment( substr( $data, 4, -3 ) ) );
				} elseif ( preg_match( '/^<!DOCTYPE\s+(\S+?)(?:\s+PUBLIC\s+["\']([^"\']*)["\']\s*["\']([^"\']*)["\']|\s+SYSTEM\s+["\']([^"\']*)["\'])?\s*(?:\[|>)/i', $data, $m ) ) {
					$type           = new DOMDocumentType();
					$type->nodeName = $m[1];
					$type->name     = $m[1];
					$type->publicId = $m[2] ?? '';
					$type->systemId = ( $m[3] ?? '' ) . ( $m[4] ?? '' );
					$this->bp_add( $this, $type );
				}
			}
		);
		if ( xml_parse( $parser, $source, true ) ) {
			return true;
		}
		if ( ! $this->recover ) {
			$this->bp_kids = array();
		}
		return false;
	}
	private function bp_add( $to, $node ) {
		$node->ownerDocument = $this;
		$node->parentNode    = $to;
		$to->bp_kids[]       = $node;
		return $node;
	}
	public function loadHTML( $source, $options = 0 ) {
		if ( '' === $source ) {
			throw new ValueError( 'DOMDocument::loadHTML(): Argument #1 ($source) must not be empty' );
		}
		$this->bp_kids    = array();
		$this->bp_is_html = true;
		$this->encoding   = null;
		$this->bp_writes  = false;
		$charset          = null;
		if ( preg_match( '/<meta\s[^>]*?charset=["\']?\s*([\w-]+)/i', $source, $m ) ) {
			$charset         = $m[1];
			$this->encoding  = $charset;
			$this->bp_writes = (bool) preg_match( '/http-equiv/i', $m[0] );
		} elseif ( preg_match( '/<\?xml[^>]*encoding=["\']?([\w-]+)/i', substr( $source, 0, 200 ), $m ) ) {
			$charset = $m[1];
		}
		if ( 'UTF-8' !== strtoupper( (string) $charset ) ) {
			// Without a word about it, libxml takes the text for Latin-1.
			$source = mb_convert_encoding( $source, 'UTF-8', $charset ? $charset : 'ISO-8859-1' );
		}
		( new BP_HtmlReader( $this, $options ) )->read( str_replace( array( "\r\n", "\r" ), "\n", $source ) );
		return true;
	}

	// Writing

	public function save( $filename, $options = 0 ) { return file_put_contents( $filename, $this->saveXML( null, $options ) ); }
	public function saveHTMLFile( $filename ) { return file_put_contents( $filename, $this->saveHTML() ); }
	public function saveXML( $node = null, $options = 0 ) {
		$this->bp_raw = $node && ! $node instanceof DOMDocument;
		if ( $this->bp_raw ) {
			return $this->bp_xml( $node, $options, $this->formatOutput ? 0 : -1 );
		}
		$out = $options & LIBXML_NOXMLDECL ? '' : '<?xml version="' . $this->version . '"' . ( $this->encoding ? ' encoding="' . $this->encoding . '"' : '' ) . ( $this->standalone ? ' standalone="yes"' : '' ) . "?>\n";
		foreach ( $this->bp_kids as $kid ) {
			$out .= $this->bp_xml( $kid, $options, $this->formatOutput ? 0 : -1 ) . "\n";
		}
		return $out;
	}
	/** Characters beyond ASCII become numbers when the document names no encoding. */
	private function bp_plain( $text ) {
		if ( $this->bp_raw || $this->encoding || $this->bp_is_html ) {
			return $text;
		}
		return preg_replace_callback( '/[\x80-\x{10ffff}]/u', function ( $m ) { return '&#x' . strtoupper( dechex( mb_ord( $m[0] ) ) ) . ';'; }, $text );
	}
	private function bp_xml( $node, $options, $depth ) {
		switch ( $node->nodeType ) {
			case XML_TEXT_NODE:
				return $this->bp_plain( str_replace( array( '&', '<', '>', "\r" ), array( '&amp;', '&lt;', '&gt;', '&#13;' ), $node->bp_data ) );
			case XML_CDATA_SECTION_NODE:
				return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', $node->bp_data ) . ']]>';
			case XML_COMMENT_NODE:
				return '<!--' . $node->bp_data . '-->';
			case XML_PI_NODE:
				return '<?' . $node->nodeName . ( '' === (string) $node->bp_data ? '' : ' ' . $node->bp_data ) . '?>';
			case XML_ENTITY_REF_NODE:
				return '&' . $node->nodeName . ';';
			case XML_ATTRIBUTE_NODE:
				return ' ' . $node->name . '="' . htmlspecialchars( $node->bp_data, ENT_COMPAT, 'UTF-8' ) . '"';
			case XML_DOCUMENT_TYPE_NODE:
				return $this->bp_doctype( $node );
			case XML_DOCUMENT_FRAG_NODE:
				return implode( '', array_map( function ( $kid ) use ( $options, $depth ) { return $this->bp_xml( $kid, $options, $depth ); }, $node->bp_kids ) );
		}
		$out = '<' . $node->nodeName;
		foreach ( $node->bp_attributes as $name => $value ) {
			$out .= " $name=\"" . $this->bp_plain( str_replace( array( '&', '<', '>', '"', "\n", "\t", "\r" ), array( '&amp;', '&lt;', '&gt;', '&quot;', '&#10;', '&#9;', '&#13;' ), $value ) ) . '"';
		}
		if ( ! $node->bp_kids ) {
			return $options & LIBXML_NOEMPTYTAG ? "$out></{$node->nodeName}>" : "$out/>";
		}
		$out .= '>';
		// Text among the children means that no space may be added.
		$splits = $depth >= 0;
		foreach ( $node->bp_kids as $kid ) {
			if ( $kid instanceof DOMText || $kid instanceof DOMEntityReference ) {
				$splits = false;
			}
		}
		foreach ( $node->bp_kids as $kid ) {
			$out .= ( $splits ? "\n" . str_repeat( '  ', $depth + 1 ) : '' ) . $this->bp_xml( $kid, $options, $splits ? $depth + 1 : -1 );
		}
		return $out . ( $splits ? "\n" . str_repeat( '  ', $depth ) : '' ) . "</{$node->nodeName}>";
	}
	private function bp_doctype( $node ) {
		if ( '' !== $node->publicId ) {
			return "<!DOCTYPE {$node->name} PUBLIC \"{$node->publicId}\" \"{$node->systemId}\">";
		}
		return "<!DOCTYPE {$node->name}" . ( '' !== $node->systemId ? " SYSTEM \"{$node->systemId}\"" : '' ) . '>';
	}
	public function saveHTML( $node = null ) {
		$is_part      = $node && ! $node instanceof DOMDocument;
		$this->bp_raw = $is_part || $this->bp_writes;
		if ( $is_part ) {
			return $this->bp_html( $node );
		}
		$out = '';
		foreach ( $this->bp_kids as $kid ) {
			$out .= $this->bp_html( $kid ) . ( $kid instanceof DOMDocumentType || $kid === $this->bp_kids[ count( $this->bp_kids ) - 1 ] ? "\n" : '' );
		}
		return '' === $out ? "\n" : $out;
	}
	private function bp_entities( $text, $quote ) {
		$text = str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text );
		if ( ! $this->bp_is_html && ! $this->encoding ) {
			$this->bp_raw = false;
			$text         = $this->bp_plain( $text );
		}
		if ( $quote ) {
			// A value with only double quotes in it stands between single ones.
			$mark = false !== strpos( $text, '"' ) && false === strpos( $text, "'" ) ? "'" : '"';
			$text = $mark . ( '"' === $mark ? str_replace( '"', '&quot;', $text ) : $text ) . $mark;
		}
		if ( $this->bp_raw ) {
			return $text;
		}
		return preg_replace_callback(
			'/[\x80-\x{10ffff}]/u',
			function ( $m ) {
				$named = htmlentities( $m[0], ENT_NOQUOTES | ENT_HTML401, 'UTF-8' );
				return $named !== $m[0] ? $named : '&#' . mb_ord( $m[0] ) . ';';
			},
			$text
		);
	}
	private function bp_html( $node ) {
		switch ( $node->nodeType ) {
			case XML_TEXT_NODE:
				$in = $node->parentNode ? strtolower( $node->parentNode->nodeName ) : '';
				return 'script' === $in || 'style' === $in ? $node->bp_data : $this->bp_entities( $node->bp_data, false );
			case XML_CDATA_SECTION_NODE:
				return $node->bp_data;
			case XML_COMMENT_NODE:
				return '<!--' . $node->bp_data . '-->';
			case XML_PI_NODE:
				return '<?' . $node->nodeName . ( '' === (string) $node->bp_data ? '' : ' ' . $node->bp_data ) . '>';
			case XML_DOCUMENT_TYPE_NODE:
				return $this->bp_doctype( $node );
			case XML_ENTITY_REF_NODE:
				return '&' . $node->nodeName . ';';
			case XML_ATTRIBUTE_NODE:
				return ' ' . $node->name . '=' . $this->bp_entities( $node->bp_data, true );
			case XML_DOCUMENT_FRAG_NODE:
				return implode( '', array_map( function ( $kid ) { return $this->bp_html( $kid ); }, $node->bp_kids ) );
		}
		$name  = $node->nodeName;
		$out   = "<$name";
		$flags = array( 'checked', 'compact', 'declare', 'defer', 'disabled', 'ismap', 'multiple', 'nohref', 'noresize', 'noshade', 'nowrap', 'readonly', 'selected' );
		foreach ( $node->bp_attributes as $key => $value ) {
			if ( isset( $node->bp_bare[ $key ] ) || ( in_array( $key, $flags, true ) && ( '' === $value || $key === $value ) ) ) {
				$out .= " $key";
				continue;
			}
			if ( in_array( $key, array( 'href', 'action', 'src' ), true ) || ( 'name' === $key && 'a' === $name ) ) {
				// Addresses are written with their odd characters escaped.
				$value = preg_replace_callback( '/[^\x21\x23-\x3b\x3d\x3f-\x5b\x5d\x5f\x61-\x7a\x7e]/', function ( $m ) { return sprintf( '%%%02X', ord( $m[0] ) ); }, ltrim( $value ) );
			}
			$out .= " $key=" . $this->bp_entities( $value, true );
		}
		$out .= '>';
		if ( in_array( strtolower( $name ), BP_HtmlReader::EMPTY_ONES, true ) ) {
			return $out;
		}
		foreach ( $node->bp_kids as $kid ) {
			$out .= $this->bp_html( $kid );
		}
		return "$out</$name>";
	}
}

/** Reads HTML the way libxml2 does. */
final class BP_HtmlReader {
	const EMPTY_ONES = array( 'area', 'base', 'basefont', 'br', 'col', 'frame', 'hr', 'img', 'input', 'isindex', 'link', 'meta', 'param', 'embed' );
	const HEAD_ONES  = array( 'script', 'style', 'meta', 'link', 'title', 'base' );
	/** What the start of a tag closes. */
	const CLOSES = array(
		'a'          => array( 'a' ),
		'address'    => array( 'p', 'ul' ),
		'blockquote' => array( 'p' ),
		'body'       => array( 'head', 'link', 'p', 'style', 'title' ),
		'caption'    => array( 'p' ),
		'center'     => array( 'b', 'font', 'i', 'p' ),
		'col'        => array( 'caption', 'col', 'p' ),
		'colgroup'   => array( 'caption', 'col', 'colgroup', 'p' ),
		'dd'         => array( 'address', 'dir', 'dt', 'menu', 'p', 'pre' ),
		'dir'        => array( 'p' ),
		'div'        => array( 'p' ),
		'dl'         => array( 'address', 'dir', 'dt', 'menu', 'p', 'pre' ),
		'dt'         => array( 'address', 'dd', 'dir', 'menu', 'p', 'pre' ),
		'fieldset'   => array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'legend', 'p', 'pre' ),
		'form'       => array( 'address', 'dir', 'dl', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'menu', 'ol', 'p', 'pre', 'ul' ),
		'h1'         => array( 'p' ),
		'h2'         => array( 'p' ),
		'h3'         => array( 'p' ),
		'h4'         => array( 'p' ),
		'h5'         => array( 'p' ),
		'h6'         => array( 'p' ),
		'head'       => array( 'p' ),
		'hr'         => array( 'p' ),
		'li'         => array( 'address', 'dl', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'li', 'p', 'pre' ),
		'menu'       => array( 'p', 'ul' ),
		'noscript'   => array( 'script' ),
		'ol'         => array( 'p', 'ul' ),
		'optgroup'   => array( 'option' ),
		'option'     => array( 'option' ),
		'p'          => array( 'b', 'big', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 's', 'small', 'strike', 'tt', 'u' ),
		'pre'        => array( 'p', 'ul' ),
		'table'      => array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'pre' ),
		'tbody'      => array( 'caption', 'col', 'colgroup', 'p', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr' ),
		'td'         => array( 'a', 'b', 'font', 'p', 'span', 'td', 'th', 'u' ),
		'tfoot'      => array( 'caption', 'col', 'colgroup', 'p', 'tbody', 'td', 'th', 'thead', 'tr' ),
		'th'         => array( 'a', 'b', 'font', 'p', 'span', 'td', 'th', 'u' ),
		'thead'      => array( 'caption', 'col', 'colgroup' ),
		'title'      => array( 'p' ),
		'tr'         => array( 'caption', 'col', 'colgroup', 'p', 'td', 'th', 'tr' ),
		'ul'         => array( 'address', 'dir', 'menu', 'p', 'pre' ),
	);
	/** Elements that end by themselves when one around them does, with their weight. */
	const WEIGHT = array( 'div' => 150, 'td' => 160, 'th' => 160, 'tr' => 170, 'thead' => 180, 'tbody' => 180, 'tfoot' => 180, 'table' => 190, 'head' => 200, 'body' => 200, 'html' => 220 );

	private $doc;
	private $options;
	private $open = array();
	private $implies;
	private $ended = false;

	public function __construct( $doc, $options ) {
		$this->doc     = $doc;
		$this->options = $options;
		$this->implies = ! ( $options & LIBXML_HTML_NOIMPLIED );
	}
	private function add( $node ) {
		$to = $this->open ? $this->open[ count( $this->open ) - 1 ] : $this->doc;
		if ( $to === $this->doc && $node instanceof DOMElement && $this->doc->documentElement ) {
			// A document has one root, so what follows it goes inside.
			$to = $this->doc->documentElement;
		}
		if ( $node instanceof DOMText && $to->bp_kids ) {
			$last = $to->bp_kids[ count( $to->bp_kids ) - 1 ];
			if ( XML_TEXT_NODE === $last->nodeType ) {
				$last->bp_data .= $node->bp_data;
				return $last;
			}
		}
		$node->ownerDocument = $this->doc;
		$node->parentNode    = $to;
		$to->bp_kids[]       = $node;
		return $node;
	}
	private function has( $name ) {
		foreach ( $this->open as $node ) {
			if ( $node->nodeName === $name ) {
				return true;
			}
		}
		return false;
	}
	private function top() { return $this->open ? $this->open[ count( $this->open ) - 1 ]->nodeName : ''; }
	private function start( $name, $attributes = array() ) {
		$node                = new DOMElement( $name );
		$node->bp_attributes = $attributes;
		$this->add( $node );
		if ( ! in_array( $name, self::EMPTY_ONES, true ) ) {
			$this->open[] = $node;
		}
		return $node;
	}
	/** Opens html, head and body where the text leaves them out. */
	private function imply( $name ) {
		if ( ! $this->implies || 'html' === $name ) {
			return;
		}
		if ( ! $this->open ) {
			$root = $this->doc->documentElement;
			if ( $root ) {
				$this->open[] = $root;
			} else {
				$this->start( 'html' );
			}
		}
		if ( 'head' === $name || 'body' === $name || count( $this->open ) > 1 ) {
			return;
		}
		$body = null;
		foreach ( $this->open[0]->bp_kids as $kid ) {
			if ( 'body' === $kid->nodeName ) {
				$body = $kid;
			}
		}
		if ( $body ) {
			$this->open[] = $body;
		} elseif ( in_array( $name, self::HEAD_ONES, true ) ) {
			foreach ( $this->open[0]->bp_kids as $kid ) {
				if ( 'head' === $kid->nodeName ) {
					return;
				}
			}
			$this->start( 'head' );
		} elseif ( 'noframes' !== $name && 'frame' !== $name && 'frameset' !== $name ) {
			$this->start( 'body' );
		}
	}
	private function end( $name ) {
		if ( ! $this->has( $name ) ) {
			return;
		}
		$weight = self::WEIGHT[ $name ] ?? 100;
		for ( $i = count( $this->open ) - 1; $i >= 0; $i-- ) {
			if ( $this->open[ $i ]->nodeName === $name ) {
				break;
			}
			// The end of something lighter does not close what is heavier.
			if ( ( self::WEIGHT[ $this->open[ $i ]->nodeName ] ?? 100 ) > $weight ) {
				return;
			}
		}
		$this->open = array_slice( $this->open, 0, $i );
	}
	private function text( $text ) {
		$top      = $this->top();
		$is_loose = '' === $top || 'html' === $top || 'head' === $top;
		if ( '' === trim( $text, " \t\n" ) ) {
			// Space counts inside the body, and in a head that something is in already.
			if ( ! $is_loose || ( $this->implies && $this->open && $this->open[0]->bp_kids ) ) {
				$this->add( new DOMText( $text ) );
			}
			return;
		}
		if ( $is_loose ) {
			// Text that stands in nothing gets a paragraph.
			if ( 'head' === $top ) {
				array_pop( $this->open );
			}
			$this->imply( 'p' );
			$this->start( 'p' );
		}
		$this->add( new DOMText( $text ) );
	}

	public function read( $s ) {
		$n = strlen( $s );
		$i = 0;
		while ( $i < $n ) {
			$lt = strpos( $s, '<', $i );
			if ( $lt !== $i ) {
				$text = false === $lt ? substr( $s, $i ) : substr( $s, $i, $lt - $i );
				$i   += strlen( $text );
				$this->text( $this->decode( $text ) );
				continue;
			}
			if ( '<!--' === substr( $s, $i, 4 ) ) {
				$end  = strpos( $s, '-->', $i + 4 );
				$end  = false === $end ? $n : $end;
				$node = new DOMComment( substr( $s, $i + 4, $end - $i - 4 ) );
				$this->add( $node );
				$i = $end + 3;
				continue;
			}
			if ( preg_match( '/\G<!DOCTYPE\s+(\w+)(?:\s+PUBLIC\s+["\']([^"\']*)["\'](?:\s*["\']([^"\']*)["\'])?|\s+SYSTEM\s+["\']([^"\']*)["\'])?[^>]*>/i', $s, $m, 0, $i ) ) {
				$type           = new DOMDocumentType();
				$type->name     = $m[1];
				$type->nodeName = $m[1];
				$type->publicId = $m[2] ?? '';
				$type->systemId = ( $m[3] ?? '' ) . ( $m[4] ?? '' );
				$this->add( $type );
				$i += strlen( $m[0] );
				continue;
			}
			if ( preg_match( '/\G<\?([^\s>]*)\s*([^>]*)>/', $s, $m, 0, $i ) ) {
				$this->add( new DOMProcessingInstruction( $m[1], $m[2] ) );
				$i += strlen( $m[0] );
				continue;
			}
			if ( preg_match( '/\G<\/([a-zA-Z][^\s>\/]*)[^>]*>/', $s, $m, 0, $i ) ) {
				$name = strtolower( $m[1] );
				if ( 'body' !== $name && 'html' !== $name ) {
					$this->end( $name );
				}
				$i += strlen( $m[0] );
				continue;
			}
			if ( ! preg_match( '/\G<([a-zA-Z][^\s>\/]*)((?:[^>"\']|"[^"]*"|\'[^\']*\')*+)>/', $s, $m, 0, $i ) ) {
				$this->text( '<' );
				$i++;
				continue;
			}
			$i   += strlen( $m[0] );
			$name = strtolower( $m[1] );
			$this->tag( $name, $m[2] );
			if ( 'script' === $name || 'style' === $name ) {
				$end  = preg_match( "/<\\/$name/i", $s, $x, PREG_OFFSET_CAPTURE, $i ) ? $x[0][1] : $n;
				// The end of any other tag is dropped from a script.
				$body = preg_replace( '/<\/[a-zA-Z]+>?/', '', substr( $s, $i, $end - $i ) );
				if ( '' !== $body ) {
					$this->add( new DOMCdataSection( $body ) );
				}
				$i = $end;
			}
		}
		if ( $this->implies && $this->doc->bp_kids && ! $this->doc->doctype && ! ( $this->options & LIBXML_HTML_NODEFDTD ) ) {
			$this->default_doctype();
		} elseif ( ! $this->implies && ! $this->doc->doctype && ! ( $this->options & LIBXML_HTML_NODEFDTD ) ) {
			$this->default_doctype();
		}
	}
	private function default_doctype() {
		$type                = new DOMDocumentType();
		$type->name          = 'html';
		$type->nodeName      = 'html';
		$type->publicId      = '-//W3C//DTD HTML 4.0 Transitional//EN';
		$type->systemId      = 'http://www.w3.org/TR/REC-html40/loose.dtd';
		$type->ownerDocument = $this->doc;
		$type->parentNode    = $this->doc;
		array_unshift( $this->doc->bp_kids, $type );
	}
	private function decode( $text ) { return false === strpos( $text, '&' ) ? $text : html_entity_decode( $text, ENT_QUOTES | ENT_HTML401, 'UTF-8' ); }
	private function tag( $name, $rest ) {
		$attributes = array();
		$bare       = array();
		preg_match_all( '/([^\s=\/>"\'][^\s=\/>]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]*)))?/', $rest, $found, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL );
		foreach ( $found as $a ) {
			$key = strtolower( $a[1] );
			if ( isset( $attributes[ $key ] ) ) {
				continue;
			}
			$value              = $a[2] ?? $a[3] ?? $a[4] ?? null;
			$attributes[ $key ] = null === $value ? '' : $this->decode( $value );
			if ( null === $value ) {
				$bare[ $key ] = true;
			}
		}
		// A second html or body tag only adds its attributes.
		if ( 'html' === $name && $this->doc->documentElement && $this->implies ) {
			$this->doc->documentElement->bp_attributes += $attributes;
			return;
		}
		if ( 'body' === $name ) {
			foreach ( $this->open as $node ) {
				if ( 'body' === $node->nodeName ) {
					$node->bp_attributes += $attributes;
					return;
				}
			}
		}
		// A head only counts right inside html.
		if ( 'head' === $name && ! $this->implies && 1 !== count( $this->open ) ) {
			return;
		}
		$closes = self::CLOSES[ $name ] ?? array();
		while ( $this->open && in_array( $this->top(), $closes, true ) ) {
			array_pop( $this->open );
		}
		if ( 'head' === $this->top() && ! in_array( $name, array_merge( self::HEAD_ONES, array( 'noscript', 'object', 'template' ) ), true ) ) {
			array_pop( $this->open );
		}
		$this->imply( $name );
		$node = $this->start( $name, $attributes );
		if ( '/' === substr( $rest, -1 ) && end( $this->open ) === $node ) {
			array_pop( $this->open );
		}
		if ( $bare ) {
			$node->bp_bare = $bare;
		}
	}
}

/** XPath 1.0, as far as code for web pages uses it. */
class DOMXPath {
	public $document;
	private $spaces = array( 'xml' => 'http://www.w3.org/XML/1998/namespace' );
	private $tokens;
	private $at;
	private static $known = array();

	public function __construct( $document, $registerNodeNS = true ) { $this->document = $document; }
	public function registerNamespace( $prefix, $namespace ) {
		$this->spaces[ $prefix ] = $namespace;
		return true;
	}
	public function registerPhpFunctions( $restrict = null ) {}
	public function query( $expression, $contextNode = null, $registerNodeNS = true ) {
		$got = $this->evaluate( $expression, $contextNode );
		return is_object( $got ) || false === $got ? $got : new DOMNodeList( null, null, array() );
	}
	public function evaluate( $expression, $contextNode = null, $registerNodeNS = true ) {
		if ( ! isset( self::$known[ $expression ] ) ) {
			preg_match_all( '/\s*("[^"]*"|\'[^\']*\'|\d+(?:\.\d+)?|\.\d+|::|\/\/|\.\.|!=|<=|>=|[A-Za-z_\x80-\xff][\w.\-\x80-\xff]*(?::(?!:)(?:[A-Za-z_\x80-\xff][\w.\-\x80-\xff]*|\*))?|[\/|@()\[\],.*=<>+\-$])/', $expression, $m );
			$this->tokens = $m[1];
			$this->at     = 0;
			try {
				$tree = $this->parse_or();
			} catch ( DOMException $e ) {
				return false;
			}
			if ( $this->at < count( $this->tokens ) ) {
				return false;
			}
			self::$known[ $expression ] = $tree;
		}
		$got = $this->value( self::$known[ $expression ], $contextNode ?? $this->document, 1, 1 );
		return is_array( $got ) ? new DOMNodeList( null, null, $got ) : $got;
	}

	// Parsing. A tree is an array whose first item says what it is.

	private function is( $token, $ahead = 0 ) { return ( $this->tokens[ $this->at + $ahead ] ?? null ) === $token; }
	private function accept( $token ) {
		if ( $this->is( $token ) ) {
			$this->at++;
			return true;
		}
		return false;
	}
	private function expect( $token ) {
		if ( ! $this->accept( $token ) ) {
			throw new DOMException( 'Invalid expression' );
		}
	}
	private function parse_binary( $signs, $next ) {
		$left = $this->$next();
		while ( isset( $this->tokens[ $this->at ] ) && in_array( $this->tokens[ $this->at ], $signs, true ) ) {
			$sign = $this->tokens[ $this->at++ ];
			$left = array( 'binary', $sign, $left, $this->$next() );
		}
		return $left;
	}
	private function parse_or() { return $this->parse_binary( array( 'or' ), 'parse_and' ); }
	private function parse_and() { return $this->parse_binary( array( 'and' ), 'parse_equal' ); }
	private function parse_equal() { return $this->parse_binary( array( '=', '!=' ), 'parse_order' ); }
	private function parse_order() { return $this->parse_binary( array( '<', '>', '<=', '>=' ), 'parse_sum' ); }
	private function parse_sum() { return $this->parse_binary( array( '+', '-' ), 'parse_product' ); }
	private function parse_product() { return $this->parse_binary( array( '*', 'div', 'mod' ), 'parse_minus' ); }
	private function parse_minus() { return $this->accept( '-' ) ? array( 'minus', $this->parse_minus() ) : $this->parse_union(); }
	private function parse_union() { return $this->parse_binary( array( '|' ), 'parse_path' ); }
	private function parse_path() {
		$token = $this->tokens[ $this->at ] ?? null;
		if ( null === $token ) {
			throw new DOMException( 'Invalid expression' );
		}
		$first = null;
		if ( '"' === $token[0] || "'" === $token[0] ) {
			$this->at++;
			$first = array( 'text', substr( $token, 1, -1 ) );
		} elseif ( preg_match( '/^[\d.]*\d/', $token ) ) {
			$this->at++;
			$first = array( 'number', (float) $token );
		} elseif ( $this->accept( '(' ) ) {
			$first = $this->parse_or();
			$this->expect( ')' );
		} elseif ( $this->is( '(', 1 ) && ! in_array( $token, array( 'text', 'comment', 'node', 'processing-instruction' ), true ) ) {
			$this->at += 2;
			$args      = array();
			while ( ! $this->accept( ')' ) ) {
				$args[] = $this->parse_or();
				if ( ! $this->is( ')' ) ) {
					$this->expect( ',' );
				}
			}
			$first = array( 'call', $token, $args );
		}
		$steps = array();
		if ( $first ) {
			$tests = $this->parse_tests();
			if ( $tests ) {
				$first = array( 'filter', $first, $tests );
			}
			if ( ! $this->is( '/' ) && ! $this->is( '//' ) ) {
				return $first;
			}
		} elseif ( $this->is( '/' ) || $this->is( '//' ) ) {
			$first = array( 'root' );
			if ( $this->is( '/' ) && ( ! isset( $this->tokens[ $this->at + 1 ] ) || in_array( $this->tokens[ $this->at + 1 ], array( '|', ')', ']', ',', '=', 'and', 'or' ), true ) ) ) {
				$this->at++;
				return array( 'path', $first, array() );
			}
		} else {
			$first   = array( 'here' );
			$steps[] = $this->parse_step();
		}
		while ( true ) {
			if ( $this->accept( '//' ) ) {
				$steps[] = array( 'descendant-or-self', 'node()', array() );
			} elseif ( ! $this->accept( '/' ) ) {
				break;
			}
			$steps[] = $this->parse_step();
		}
		return array( 'path', $first, $steps );
	}
	private function parse_tests() {
		$out = array();
		while ( $this->accept( '[' ) ) {
			$out[] = $this->parse_or();
			$this->expect( ']' );
		}
		return $out;
	}
	private function parse_step() {
		if ( $this->accept( '.' ) ) {
			return array( 'self', 'node()', $this->parse_tests() );
		}
		if ( $this->accept( '..' ) ) {
			return array( 'parent', 'node()', $this->parse_tests() );
		}
		$axis = 'child';
		if ( $this->accept( '@' ) ) {
			$axis = 'attribute';
		} elseif ( $this->is( '::', 1 ) ) {
			$axis      = $this->tokens[ $this->at ];
			$this->at += 2;
		}
		$name = $this->tokens[ $this->at++ ] ?? null;
		if ( null === $name || ! preg_match( '/^(?:\*|[A-Za-z_\x80-\xff])/', $name ) ) {
			throw new DOMException( 'Invalid expression' );
		}
		if ( $this->accept( '(' ) ) {
			while ( ! $this->accept( ')' ) ) {
				$this->at++;
				if ( $this->at > count( $this->tokens ) ) {
					throw new DOMException( 'Invalid expression' );
				}
			}
			$name .= '()';
		}
		return array( $axis, $name, $this->parse_tests() );
	}

	// Working out

	private function value( $tree, $node, $place, $count ) {
		switch ( $tree[0] ) {
			case 'text':
			case 'number':
				return $tree[1];
			case 'here':
				return array( $node );
			case 'root':
				return array( $node->bp_document() );
			case 'minus':
				return -$this->number( $this->value( $tree[1], $node, $place, $count ) );
			case 'filter':
				return $this->kept( $this->value( $tree[1], $node, $place, $count ), $tree[2] );
			case 'path':
				$nodes = $this->value( $tree[1], $node, $place, $count );
				foreach ( $tree[2] as $step ) {
					$next = array();
					$seen = array();
					foreach ( $nodes as $one ) {
						foreach ( $this->kept( $this->step( $one, $step[0], $step[1] ), $step[2] ) as $found ) {
							$id = $found instanceof DOMAttr ? spl_object_id( $found->ownerElement ) . '@' . $found->name : spl_object_id( $found );
							if ( ! isset( $seen[ $id ] ) ) {
								$seen[ $id ] = true;
								$next[]      = $found;
							}
						}
					}
					$nodes = $next;
				}
				return count( $tree[2] ) > 1 ? $this->sorted( $nodes ) : $nodes;
			case 'call':
				return $this->call( $tree[1], $tree[2], $node, $place, $count );
		}
		$sign = $tree[1];
		$a    = $this->value( $tree[2], $node, $place, $count );
		if ( 'or' === $sign || 'and' === $sign ) {
			$x = $this->truth( $a );
			return ( 'or' === $sign ) === $x ? $x : $this->truth( $this->value( $tree[3], $node, $place, $count ) );
		}
		$b = $this->value( $tree[3], $node, $place, $count );
		switch ( $sign ) {
			case '|':
				$out = $a;
				foreach ( $b as $one ) {
					if ( ! in_array( $one, $out, true ) ) {
						$out[] = $one;
					}
				}
				return $this->sorted( $out );
			case '+':
				return $this->number( $a ) + $this->number( $b );
			case '-':
				return $this->number( $a ) - $this->number( $b );
			case '*':
				return $this->number( $a ) * $this->number( $b );
			case 'div':
				return fdiv( $this->number( $a ), $this->number( $b ) );
			case 'mod':
				return fmod( $this->number( $a ), $this->number( $b ) );
		}
		return $this->compare( $sign, $a, $b );
	}
	private function compare( $sign, $a, $b ) {
		if ( is_array( $a ) || is_array( $b ) ) {
			if ( is_bool( $a ) || is_bool( $b ) ) {
				return $this->compare( $sign, $this->truth( $a ), $this->truth( $b ) );
			}
			// One pair that fits is enough.
			foreach ( is_array( $a ) ? $a : array( $a ) as $x ) {
				foreach ( is_array( $b ) ? $b : array( $b ) as $y ) {
					if ( $this->compare( $sign, is_object( $x ) ? $x->bp_text() : $x, is_object( $y ) ? $y->bp_text() : $y ) ) {
						return true;
					}
				}
			}
			return false;
		}
		if ( '=' === $sign || '!=' === $sign ) {
			$same = is_bool( $a ) || is_bool( $b ) ? $this->truth( $a ) === $this->truth( $b ) : ( is_float( $a ) || is_float( $b ) ? $this->number( $a ) === $this->number( $b ) : $a === $b );
			return '=' === $sign ? $same : ! $same;
		}
		$x = $this->number( $a );
		$y = $this->number( $b );
		return '<' === $sign ? $x < $y : ( '>' === $sign ? $x > $y : ( '<=' === $sign ? $x <= $y : $x >= $y ) );
	}
	private function kept( $nodes, $tests ) {
		foreach ( $tests as $test ) {
			$out   = array();
			$count = count( $nodes );
			foreach ( $nodes as $i => $node ) {
				$got = $this->value( $test, $node, $i + 1, $count );
				if ( is_float( $got ) ? (float) ( $i + 1 ) === $got : $this->truth( $got ) ) {
					$out[] = $node;
				}
			}
			$nodes = $out;
		}
		return $nodes;
	}
	private function below( $node, &$out ) {
		foreach ( $node->bp_kids as $kid ) {
			if ( ! $kid instanceof DOMDocumentType ) {
				$out[] = $kid;
				$this->below( $kid, $out );
			}
		}
	}
	private function step( $node, $axis, $name ) {
		$all = array();
		switch ( $axis ) {
			case 'child':
				$all = $node->bp_kids;
				break;
			case 'self':
				$all = array( $node );
				break;
			case 'parent':
				$all = $node->parentNode ? array( $node->parentNode ) : array();
				break;
			case 'attribute':
				if ( $node instanceof DOMElement ) {
					foreach ( $node->bp_attributes as $key => $value ) {
						$plain = '*' === $name ? 0 !== strpos( $key, 'xmlns' ) : $key === $name;
						if ( $plain || 'node()' === $name || 'attribute()' === $name ) {
							$all[] = $node->getAttributeNode( $key );
						}
					}
				}
				return $all;
			case 'descendant-or-self':
				$all[] = $node;
				// Then the rest, as for:
			case 'descendant':
				$this->below( $node, $all );
				break;
			case 'ancestor-or-self':
				$all[] = $node;
				// Then the rest, as for:
			case 'ancestor':
				for ( $up = $node->parentNode; $up; $up = $up->parentNode ) {
					$all[] = $up;
				}
				break;
			case 'following-sibling':
			case 'preceding-sibling':
				$at = $node->bp_place();
				if ( false !== $at ) {
					$all = 'following-sibling' === $axis ? array_slice( $node->parentNode->bp_kids, $at + 1 ) : array_reverse( array_slice( $node->parentNode->bp_kids, 0, $at ) );
				}
				break;
			case 'following':
				for ( $up = $node; $up && $up->parentNode; $up = $up->parentNode ) {
					foreach ( array_slice( $up->parentNode->bp_kids, $up->bp_place() + 1 ) as $kid ) {
						$all[] = $kid;
						$this->below( $kid, $all );
					}
				}
				break;
			case 'preceding':
				for ( $up = $node; $up && $up->parentNode; $up = $up->parentNode ) {
					foreach ( array_reverse( array_slice( $up->parentNode->bp_kids, 0, $up->bp_place() ) ) as $kid ) {
						$under = array( $kid );
						$this->below( $kid, $under );
						$all = array_merge( $all, array_reverse( $under ) );
					}
				}
				break;
		}
		if ( 'node()' === $name ) {
			return $all;
		}
		$colon = strpos( $name, ':' );
		$uri   = false === $colon ? null : ( $this->spaces[ substr( $name, 0, $colon ) ] ?? $this->prefix_in_document( substr( $name, 0, $colon ) ) );
		$local = false === $colon ? $name : substr( $name, $colon + 1 );
		$out   = array();
		foreach ( $all as $one ) {
			if ( 'text()' === $name ) {
				$fits = $one instanceof DOMText;
			} elseif ( 'comment()' === $name ) {
				$fits = $one instanceof DOMComment;
			} elseif ( 'processing-instruction()' === $name ) {
				$fits = $one instanceof DOMProcessingInstruction;
			} elseif ( ! $one instanceof DOMElement ) {
				$fits = false;
			} elseif ( null !== $uri ) {
				$fits = $one->namespaceURI === $uri && ( '*' === $local || $one->localName === $local );
			} else {
				$fits = '*' === $name || ( $one->nodeName === $name && ( ! $one->namespaceURI || $this->document->bp_is_html ) );
			}
			if ( $fits ) {
				$out[] = $one;
			}
		}
		return $out;
	}
	private function prefix_in_document( $prefix ) { return $this->document->documentElement ? (string) $this->document->documentElement->lookupNamespaceURI( $prefix ) : ''; }
	/** Nodes in document order. */
	private function sorted( $nodes ) {
		if ( count( $nodes ) < 2 ) {
			return $nodes;
		}
		$places = array();
		foreach ( $nodes as $i => $node ) {
			$path = array();
			if ( $node instanceof DOMAttr ) {
				$path[] = array_search( $node->name, array_keys( $node->ownerElement->bp_attributes ), true ) - 100000;
			}
			for ( $up = $node instanceof DOMAttr ? $node->ownerElement : $node; $up->parentNode; $up = $up->parentNode ) {
				$path[] = $up->bp_place();
			}
			$places[ $i ] = array_reverse( $path );
		}
		uksort(
			$nodes,
			function ( $a, $b ) use ( $places ) {
				foreach ( $places[ $a ] as $k => $x ) {
					if ( ! isset( $places[ $b ][ $k ] ) ) {
						return 1;
					}
					if ( $x !== $places[ $b ][ $k ] ) {
						return $x <=> $places[ $b ][ $k ];
					}
				}
				return count( $places[ $a ] ) <=> count( $places[ $b ] );
			}
		);
		return array_values( $nodes );
	}
	private function truth( $v ) { return is_float( $v ) ? 0.0 !== $v && ! is_nan( $v ) : ( is_string( $v ) ? '' !== $v : (bool) $v ); }
	private function text( $v ) {
		if ( is_array( $v ) ) {
			return $v ? $v[0]->bp_text() : '';
		}
		if ( is_bool( $v ) ) {
			return $v ? 'true' : 'false';
		}
		return is_float( $v ) && is_nan( $v ) ? 'NaN' : (string) $v;
	}
	private function number( $v ) {
		if ( is_float( $v ) || is_bool( $v ) ) {
			return (float) $v;
		}
		$text = trim( $this->text( $v ) );
		return is_numeric( $text ) ? (float) $text : NAN;
	}
	private function call( $name, $args, $node, $place, $count ) {
		$v = array();
		foreach ( $args as $arg ) {
			$v[] = $this->value( $arg, $node, $place, $count );
		}
		switch ( $name ) {
			case 'position':
				return (float) $place;
			case 'last':
				return (float) $count;
			case 'count':
				return (float) count( $v[0] );
			case 'not':
				return ! $this->truth( $v[0] );
			case 'true':
				return true;
			case 'false':
				return false;
			case 'boolean':
				return $this->truth( $v[0] );
			case 'string':
				return $this->text( $v[0] ?? array( $node ) );
			case 'number':
				return $this->number( $v[0] ?? array( $node ) );
			case 'concat':
				return implode( '', array_map( function ( $x ) { return $this->text( $x ); }, $v ) );
			case 'contains':
				return '' === $this->text( $v[1] ) || false !== strpos( $this->text( $v[0] ), $this->text( $v[1] ) );
			case 'starts-with':
				return 0 === strncmp( $this->text( $v[0] ), $this->text( $v[1] ), strlen( $this->text( $v[1] ) ) );
			case 'substring-before':
				return (string) strstr( $this->text( $v[0] ), $this->text( $v[1] ), true );
			case 'substring-after':
				$at = strpos( $this->text( $v[0] ), $this->text( $v[1] ) );
				return false === $at ? '' : substr( $this->text( $v[0] ), $at + strlen( $this->text( $v[1] ) ) );
			case 'substring':
				$from = round( $this->number( $v[1] ) );
				$to   = isset( $v[2] ) ? $from + round( $this->number( $v[2] ) ) : INF;
				$out  = '';
				foreach ( mb_str_split( $this->text( $v[0] ) ) as $i => $c ) {
					if ( $i + 1 >= $from && $i + 1 < $to ) {
						$out .= $c;
					}
				}
				return $out;
			case 'string-length':
				return (float) mb_strlen( $this->text( $v[0] ?? array( $node ) ) );
			case 'normalize-space':
				return trim( preg_replace( '/[ \t\r\n]+/', ' ', $this->text( $v[0] ?? array( $node ) ) ) );
			case 'translate':
				$to  = mb_str_split( $this->text( $v[2] ) );
				$map = array();
				foreach ( mb_str_split( $this->text( $v[1] ) ) as $i => $c ) {
					$map += array( $c => $to[ $i ] ?? '' );
				}
				return $map ? strtr( $this->text( $v[0] ), $map ) : $this->text( $v[0] );
			case 'name':
				return ( $v[0][0] ?? $node )->nodeName;
			case 'local-name':
				return (string) ( $v[0][0] ?? $node )->localName;
			case 'namespace-uri':
				return (string) ( $v[0][0] ?? $node )->namespaceURI;
			case 'sum':
				return (float) array_sum( array_map( function ( $x ) { return $this->number( $x->bp_text() ); }, $v[0] ) );
			case 'floor':
				return floor( $this->number( $v[0] ) );
			case 'ceiling':
				return ceil( $this->number( $v[0] ) );
			case 'round':
				return floor( $this->number( $v[0] ) + 0.5 );
			case 'id':
				$found = $this->document->getElementById( $this->text( $v[0] ) );
				return $found ? array( $found ) : array();
		}
		return false;
	}
}

function dom_import_simplexml( $node ) {
	$doc = new DOMDocument();
	$doc->loadXML( $node->asXML() );
	return $doc->documentElement;
}
function simplexml_import_dom( $node, $class_name = 'SimpleXMLElement' ) {
	$node = $node instanceof DOMDocument ? $node->documentElement : $node;
	return $node ? simplexml_load_string( $node->ownerDocument->saveXML( $node ) ) : null;
}

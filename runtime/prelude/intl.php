<?php
// The parts of PHP's intl extension that plugins use, for Latin text.

class IntlException extends Exception {}

/** Sorts text the way people expect: accents and case only decide between words that are equal otherwise. */
class Collator {
	const DEFAULT_VALUE        = -1;
	const PRIMARY              = 0;
	const SECONDARY            = 1;
	const TERTIARY             = 2;
	const DEFAULT_STRENGTH     = 2;
	const QUATERNARY           = 3;
	const IDENTICAL            = 15;
	const OFF                  = 16;
	const ON                   = 17;
	const FRENCH_COLLATION     = 0;
	const ALTERNATE_HANDLING   = 1;
	const CASE_FIRST           = 2;
	const CASE_LEVEL           = 3;
	const NORMALIZATION_MODE   = 4;
	const STRENGTH             = 5;
	const NUMERIC_COLLATION    = 7;
	const SORT_REGULAR         = 0;
	const SORT_STRING          = 1;
	const SORT_NUMERIC         = 2;

	private $locale;
	private $attributes = array( self::STRENGTH => self::TERTIARY );
	private $known      = array();

	private static $bases = null;
	private static $ranks = array();

	public function __construct( string $locale ) {
		$this->locale = $locale;
		if ( null === self::$bases ) {
			self::prepare();
		}
	}
	public static function create( string $locale ) {
		return new self( $locale );
	}
	private static function prepare() {
		self::$bases = array();
		$letters     = array(
			'a' => 'àáâãäåāăąǎ', 'ae' => 'æ', 'c' => 'çćĉċč', 'd' => 'ďđð', 'e' => 'èéêëēĕėęě', 'g' => 'ĝğġģ', 'h' => 'ĥħ',
			'i' => 'ìíîïĩīĭįı', 'j' => 'ĵ', 'k' => 'ķ', 'l' => 'ĺļľŀł', 'n' => 'ñńņňŋ', 'o' => 'òóôõöøōŏőơ', 'oe' => 'œ', 'r' => 'ŕŗř',
			's' => 'śŝşšș', 'ss' => 'ß', 't' => 'ţťŧț', 'th' => 'þ', 'u' => 'ùúûüũūŭůűųư', 'w' => 'ŵ', 'y' => 'ýÿŷ', 'z' => 'źżž',
		);
		foreach ( $letters as $base => $forms ) {
			foreach ( preg_split( '//u', $forms, -1, PREG_SPLIT_NO_EMPTY ) as $i => $form ) {
				self::$bases[ $form ] = array( (string) $base, $i + 1 );
			}
		}
		foreach ( str_split( " \t\n_-,;:!?.'\"()[]{}@*/\\&#%`^+<=>|~\$0123456789abcdefghijklmnopqrstuvwxyz" ) as $i => $c ) {
			self::$ranks[ $c ] = chr( $i + 1 );
		}
	}
	/** Three texts to compare one after another: letters, accents and case. */
	private function key( string $text ) {
		if ( isset( $this->known[ $text ] ) ) {
			return $this->known[ $text ];
		}
		$first  = '';
		$second = '';
		$third  = '';
		$parts  = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		foreach ( false === $parts ? str_split( $text ) : $parts as $c ) {
			$low    = mb_strtolower( $c, 'UTF-8' );
			$accent = 0;
			$base   = $low;
			if ( isset( self::$bases[ $low ] ) ) {
				list( $base, $accent ) = self::$bases[ $low ];
			}
			if ( isset( self::$ranks[ $base[0] ] ) ) {
				foreach ( str_split( $base ) as $b ) {
					$first .= self::$ranks[ $b ];
				}
			} else {
				$first .= "\xff" . $base;
			}
			$second .= chr( $accent + 1 );
			$third  .= $c === $low ? 'a' : 'b';
		}
		if ( self::ON === ( $this->attributes[ self::NUMERIC_COLLATION ] ?? self::OFF ) ) {
			// The digits have the ranks 0x24 to 0x2d. A number sorts by its length first.
			$first = preg_replace_callback(
				'/[\x24-\x2d]+/',
				function ( $m ) {
					$digits = ltrim( $m[0], "\x24" );
					return "\x24" . chr( min( 200, strlen( $digits ) + 1 ) ) . $digits;
				},
				$first
			);
		}
		return $this->known[ $text ] = array( $first, $second, $third );
	}
	public function compare( $a, $b ) {
		$x = $this->key( (string) $a );
		$y = $this->key( (string) $b );
		for ( $i = 0, $last = min( 2, $this->attributes[ self::STRENGTH ] ); $i <= $last; $i++ ) {
			$c = strcmp( $x[ $i ], $y[ $i ] );
			if ( 0 !== $c ) {
				return $c < 0 ? -1 : 1;
			}
		}
		return 0;
	}
	private function order( $flags ) {
		return function ( $a, $b ) use ( $flags ) {
			if ( self::SORT_NUMERIC === $flags || ( self::SORT_REGULAR === $flags && is_numeric( $a ) && is_numeric( $b ) ) ) {
				return $a <=> $b;
			}
			return $this->compare( $a, $b );
		};
	}
	public function sort( array &$array, int $flags = self::SORT_REGULAR ) {
		return usort( $array, $this->order( $flags ) );
	}
	public function asort( array &$array, int $flags = self::SORT_REGULAR ) {
		return uasort( $array, $this->order( $flags ) );
	}
	public function getSortKey( string $string ) {
		return implode( "\x01", $this->key( $string ) );
	}
	public function setStrength( int $strength ) {
		$this->attributes[ self::STRENGTH ] = $strength;
		return true;
	}
	public function getStrength() {
		return $this->attributes[ self::STRENGTH ];
	}
	public function setAttribute( int $attribute, int $value ) {
		$this->attributes[ $attribute ] = $value;
		$this->known                    = array();
		return true;
	}
	public function getAttribute( int $attribute ) {
		return $this->attributes[ $attribute ] ?? self::OFF;
	}
	public function getLocale( int $type ) {
		return $this->locale;
	}
	public function getErrorCode() {
		return 0;
	}
	public function getErrorMessage() {
		return 'U_ZERO_ERROR';
	}
}

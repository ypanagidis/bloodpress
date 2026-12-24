<?php
enum Suit: string {
	case Hearts = 'H';
	case Spades = 'S';
	const Wild = self::Spades;
	const PREFIX = 'suit ';
	public static function standard(): self {
		return self::Hearts;
	}
	public function label(): string {
		return self::PREFIX . ucfirst( strtolower( $this->name ) );
	}
	public function color(): string {
		return match ( $this ) {
			self::Hearts => 'Red',
			self::Spades => 'Black',
		};
	}
}
interface HasArea {
	public function area(): int;
}
trait Doubles {
	public function twice(): int {
		return 2 * $this->area();
	}
}
enum Size implements HasArea {
	use Doubles;
	case Small;
	case Large;
	public function area(): int {
		return $this === self::Small ? 1 : 100;
	}
}
enum Level: int {
	case Low = 1 << 0;
	case High = 1 << 3;
}
echo Suit::Hearts->label(), ' ', Suit::Wild->color(), ' ', Suit::standard()->value, "\n";
foreach ( Suit::cases() as $i => $case ) {
	echo $i, ' ', $case->name, ' ', $case->value, "\n";
}
var_dump( Suit::from( 'S' ) === Suit::Spades, Suit::tryFrom( 'X' ), Level::from( '8' ), Level::tryFrom( 2 ) );
var_dump( Suit::Hearts, Size::Large, array( 'a' => Suit::Spades ) );
var_dump( Suit::Hearts == Suit::Spades, Suit::Hearts instanceof Suit, Suit::Hearts instanceof UnitEnum, Size::Small instanceof BackedEnum, Size::Small instanceof HasArea );
print_r( Suit::Hearts );
print_r( array( Size::Small, Level::High ) );
var_export( array( Suit::Hearts, Size::Small ) );
echo "\n", json_encode( array( 'suit' => Suit::Hearts, 'level' => Level::High ) ), "\n";
echo $s = serialize( array( Suit::Hearts, Suit::Hearts, Size::Large ) ), "\n";
var_dump( unserialize( $s ) === array( Suit::Hearts, Suit::Hearts, Size::Large ) );
echo Size::Large->twice(), ' ', count( Size::cases() ), ' ', gettype( Size::Small ), ' ', get_class( Size::Small ), "\n";
function show( Suit $suit = Suit::Spades ) {
	return $suit->name;
}
echo show(), ' ', show( Suit::Hearts ), "\n";
foreach ( array( fn() => Suit::from( 'nope' ), fn() => Level::from( 77 ), fn() => clone Suit::Hearts, fn() => new Suit(), fn() => Suit::Clubs ) as $try ) {
	try {
		$try();
	} catch ( Throwable $e ) {
		echo get_class( $e ), ': ', $e->getMessage(), "\n";
	}
}
$name = 'Hearts';
echo constant( 'Suit::Hearts' )->value, ' ', constant( "Suit::$name" )->value, ' ', defined( 'Suit::Nope' ) ? 'yes' : 'no', "\n";
echo implode( ',', array_map( fn( $s ) => $s->value, Suit::cases() ) ), ' ', implode( ',', array_column( Suit::cases(), 'value', 'name' ) ), "\n";
$map = new SplObjectStorage();
$map[ Suit::Hearts ] = 'love';
echo $map[ Suit::standard() ], "\n";

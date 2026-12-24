<?php
// A switch with many cases, in a function heavy enough to be written in parts.
function many( $keys ) {
	$o = ''; $sum = 0;
	foreach ( $keys as $v => $k ) {
		switch ( $k ) {
			case 'k0': $o .= 'c0 ' . ( $v * 0 + strlen( 'x0' ) ) . ' '; $sum += $v + 0 * 2 - ( $v % 3 ); break;
			case 'k1': $o .= 'c1 ' . ( $v * 1 + strlen( 'x1' ) ) . ' '; $sum += $v + 1 * 2 - ( $v % 3 ); 
			case 'k2': $o .= 'c2 ' . ( $v * 2 + strlen( 'x2' ) ) . ' '; $sum += $v + 2 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k3': $o .= 'c3 ' . ( $v * 3 + strlen( 'x3' ) ) . ' '; $sum += $v + 3 * 2 - ( $v % 3 ); continue 2;
			case 'k4': $o .= 'c4 ' . ( $v * 4 + strlen( 'x4' ) ) . ' '; $sum += $v + 4 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k5': $o .= 'c5 ' . ( $v * 5 + strlen( 'x5' ) ) . ' '; $sum += $v + 5 * 2 - ( $v % 3 ); break;
			case 'k6': $o .= 'c6 ' . ( $v * 6 + strlen( 'x6' ) ) . ' '; $sum += $v + 6 * 2 - ( $v % 3 ); 
			case 'k7': $o .= 'c7 ' . ( $v * 7 + strlen( 'x7' ) ) . ' '; $sum += $v + 7 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k8': $o .= 'c8 ' . ( $v * 8 + strlen( 'x8' ) ) . ' '; $sum += $v + 8 * 2 - ( $v % 3 ); continue 2;
			case 'k9': $o .= 'c9 ' . ( $v * 9 + strlen( 'x9' ) ) . ' '; $sum += $v + 9 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k10': $o .= 'c10 ' . ( $v * 10 + strlen( 'x10' ) ) . ' '; $sum += $v + 10 * 2 - ( $v % 3 ); break;
			case 'k11': $o .= 'c11 ' . ( $v * 11 + strlen( 'x11' ) ) . ' '; $sum += $v + 11 * 2 - ( $v % 3 ); 
			case 'k12': $o .= 'c12 ' . ( $v * 12 + strlen( 'x12' ) ) . ' '; $sum += $v + 12 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k13': $o .= 'c13 ' . ( $v * 13 + strlen( 'x13' ) ) . ' '; $sum += $v + 13 * 2 - ( $v % 3 ); continue 2;
			case 'k14': $o .= 'c14 ' . ( $v * 14 + strlen( 'x14' ) ) . ' '; $sum += $v + 14 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k15': $o .= 'c15 ' . ( $v * 15 + strlen( 'x15' ) ) . ' '; $sum += $v + 15 * 2 - ( $v % 3 ); break;
			case 'k16': $o .= 'c16 ' . ( $v * 16 + strlen( 'x16' ) ) . ' '; $sum += $v + 16 * 2 - ( $v % 3 ); 
			case 'k17': $o .= 'c17 ' . ( $v * 17 + strlen( 'x17' ) ) . ' '; $sum += $v + 17 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k18': $o .= 'c18 ' . ( $v * 18 + strlen( 'x18' ) ) . ' '; $sum += $v + 18 * 2 - ( $v % 3 ); continue 2;
			case 'k19': $o .= 'c19 ' . ( $v * 19 + strlen( 'x19' ) ) . ' '; $sum += $v + 19 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k20': $o .= 'c20 ' . ( $v * 20 + strlen( 'x20' ) ) . ' '; $sum += $v + 20 * 2 - ( $v % 3 ); break;
			case 'k21': $o .= 'c21 ' . ( $v * 21 + strlen( 'x21' ) ) . ' '; $sum += $v + 21 * 2 - ( $v % 3 ); 
			case 'k22': $o .= 'c22 ' . ( $v * 22 + strlen( 'x22' ) ) . ' '; $sum += $v + 22 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k23': $o .= 'c23 ' . ( $v * 23 + strlen( 'x23' ) ) . ' '; $sum += $v + 23 * 2 - ( $v % 3 ); continue 2;
			case 'k24': $o .= 'c24 ' . ( $v * 24 + strlen( 'x24' ) ) . ' '; $sum += $v + 24 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k25': $o .= 'c25 ' . ( $v * 25 + strlen( 'x25' ) ) . ' '; $sum += $v + 25 * 2 - ( $v % 3 ); break;
			case 'k26': $o .= 'c26 ' . ( $v * 26 + strlen( 'x26' ) ) . ' '; $sum += $v + 26 * 2 - ( $v % 3 ); 
			case 'k27': $o .= 'c27 ' . ( $v * 27 + strlen( 'x27' ) ) . ' '; $sum += $v + 27 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k28': $o .= 'c28 ' . ( $v * 28 + strlen( 'x28' ) ) . ' '; $sum += $v + 28 * 2 - ( $v % 3 ); continue 2;
			case 'k29': $o .= 'c29 ' . ( $v * 29 + strlen( 'x29' ) ) . ' '; $sum += $v + 29 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k30': $o .= 'c30 ' . ( $v * 30 + strlen( 'x30' ) ) . ' '; $sum += $v + 30 * 2 - ( $v % 3 ); break;
			case 'k31': $o .= 'c31 ' . ( $v * 31 + strlen( 'x31' ) ) . ' '; $sum += $v + 31 * 2 - ( $v % 3 ); 
			case 'k32': $o .= 'c32 ' . ( $v * 32 + strlen( 'x32' ) ) . ' '; $sum += $v + 32 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k33': $o .= 'c33 ' . ( $v * 33 + strlen( 'x33' ) ) . ' '; $sum += $v + 33 * 2 - ( $v % 3 ); continue 2;
			case 'k34': $o .= 'c34 ' . ( $v * 34 + strlen( 'x34' ) ) . ' '; $sum += $v + 34 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k35': $o .= 'c35 ' . ( $v * 35 + strlen( 'x35' ) ) . ' '; $sum += $v + 35 * 2 - ( $v % 3 ); break;
			case 'k36': $o .= 'c36 ' . ( $v * 36 + strlen( 'x36' ) ) . ' '; $sum += $v + 36 * 2 - ( $v % 3 ); 
			case 'k37': $o .= 'c37 ' . ( $v * 37 + strlen( 'x37' ) ) . ' '; $sum += $v + 37 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k38': $o .= 'c38 ' . ( $v * 38 + strlen( 'x38' ) ) . ' '; $sum += $v + 38 * 2 - ( $v % 3 ); continue 2;
			case 'k39': $o .= 'c39 ' . ( $v * 39 + strlen( 'x39' ) ) . ' '; $sum += $v + 39 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k40': $o .= 'c40 ' . ( $v * 40 + strlen( 'x40' ) ) . ' '; $sum += $v + 40 * 2 - ( $v % 3 ); break;
			case 'k41': $o .= 'c41 ' . ( $v * 41 + strlen( 'x41' ) ) . ' '; $sum += $v + 41 * 2 - ( $v % 3 ); 
			case 'k42': $o .= 'c42 ' . ( $v * 42 + strlen( 'x42' ) ) . ' '; $sum += $v + 42 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k43': $o .= 'c43 ' . ( $v * 43 + strlen( 'x43' ) ) . ' '; $sum += $v + 43 * 2 - ( $v % 3 ); continue 2;
			case 'k44': $o .= 'c44 ' . ( $v * 44 + strlen( 'x44' ) ) . ' '; $sum += $v + 44 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k45': $o .= 'c45 ' . ( $v * 45 + strlen( 'x45' ) ) . ' '; $sum += $v + 45 * 2 - ( $v % 3 ); break;
			case 'k46': $o .= 'c46 ' . ( $v * 46 + strlen( 'x46' ) ) . ' '; $sum += $v + 46 * 2 - ( $v % 3 ); 
			case 'k47': $o .= 'c47 ' . ( $v * 47 + strlen( 'x47' ) ) . ' '; $sum += $v + 47 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k48': $o .= 'c48 ' . ( $v * 48 + strlen( 'x48' ) ) . ' '; $sum += $v + 48 * 2 - ( $v % 3 ); continue 2;
			case 'k49': $o .= 'c49 ' . ( $v * 49 + strlen( 'x49' ) ) . ' '; $sum += $v + 49 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k50': $o .= 'c50 ' . ( $v * 50 + strlen( 'x50' ) ) . ' '; $sum += $v + 50 * 2 - ( $v % 3 ); break;
			case 'k51': $o .= 'c51 ' . ( $v * 51 + strlen( 'x51' ) ) . ' '; $sum += $v + 51 * 2 - ( $v % 3 ); 
			case 'k52': $o .= 'c52 ' . ( $v * 52 + strlen( 'x52' ) ) . ' '; $sum += $v + 52 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k53': $o .= 'c53 ' . ( $v * 53 + strlen( 'x53' ) ) . ' '; $sum += $v + 53 * 2 - ( $v % 3 ); continue 2;
			case 'k54': $o .= 'c54 ' . ( $v * 54 + strlen( 'x54' ) ) . ' '; $sum += $v + 54 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 'k55': $o .= 'c55 ' . ( $v * 55 + strlen( 'x55' ) ) . ' '; $sum += $v + 55 * 2 - ( $v % 3 ); break;
			case 'k56': $o .= 'c56 ' . ( $v * 56 + strlen( 'x56' ) ) . ' '; $sum += $v + 56 * 2 - ( $v % 3 ); 
			case 'k57': $o .= 'c57 ' . ( $v * 57 + strlen( 'x57' ) ) . ' '; $sum += $v + 57 * 2 - ( $v % 3 ); return $o . 'ret';
			case 'k58': $o .= 'c58 ' . ( $v * 58 + strlen( 'x58' ) ) . ' '; $sum += $v + 58 * 2 - ( $v % 3 ); continue 2;
			case 'k59': $o .= 'c59 ' . ( $v * 59 + strlen( 'x59' ) ) . ' '; $sum += $v + 59 * 2 - ( $v % 3 ); if ( $v > 1000 ) { break; } $o .= 'after '; break;
			case 7: $o .= 'seven '; break;
			default: $o .= 'none '; break;
		}
		$o .= 'end ';
	}
	return $o . $sum;
}
foreach ( array( array( 'k0', 'k1', 'k5' ), array( 'k3', 'k4', 'zzz', '7' ), array( 'k59', 'k56', 'k57', 'k0' ), array( 7, null, 'k21', 'k23' ) ) as $keys ) { echo many( $keys ), "\n"; }

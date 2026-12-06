<?php
/**
 * A QR code of byte data with an ECI designator, error correction level M, in a version the caller sets.
 *
 * Ported from the QR Code generator library of Project Nayuki (MIT License,
 * https://www.nayuki.io/page/qr-code-generator-library) and cut down to what a UPN QR needs.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class QrCode {

	// Error correction level M, by version: codewords of error correction in a block, and the number of blocks.
	private const ECC_PER_BLOCK = array( -1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28 );

	private const BLOCKS = array( -1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49 );

	// The two bits of level M in the format information.
	private const FORMAT_M = 0;

	private int $version;

	private int $size;

	/** @var array<int, array<int, bool>> */
	private array $modules;

	/** @var array<int, array<int, bool>> */
	private array $function;

	/**
	 * The modules of the code, row by row, true for dark. Without the white border.
	 *
	 * @param string $bytes   Data, already in the character set the ECI designator names.
	 * @param int    $eci     ECI assignment number, below 128.
	 * @param int    $version Version, 1 to 40.
	 * @return array<int, array<int, bool>>
	 */
	public static function matrix( string $bytes, int $eci, int $version ): array {
		$code = new self( $version );
		$code->draw_function_patterns();
		$code->draw_codewords( self::interleave( self::codewords( $bytes, $eci, $version ), $version ) );

		$best   = 0;
		$lowest = PHP_INT_MAX;

		for ( $mask = 0; $mask < 8; $mask++ ) {
			$code->apply_mask( $mask );
			$code->draw_format_bits( $mask );
			$penalty = $code->penalty();

			if ( $penalty < $lowest ) {
				$best   = $mask;
				$lowest = $penalty;
			}

			$code->apply_mask( $mask );
		}

		$code->apply_mask( $best );
		$code->draw_format_bits( $best );

		return $code->modules;
	}

	/**
	 * The code as SVG, with the white border of four modules the standard asks for.
	 *
	 * @param array<int, array<int, bool>> $matrix Modules from matrix().
	 * @param string                       $label  What a screen reader says.
	 * @param string                       $css    Class of the element.
	 */
	public static function svg( array $matrix, string $label, string $css ): string {
		$size = count( $matrix );
		$box  = $size + 8;
		$path = '';

		foreach ( $matrix as $y => $row ) {
			for ( $x = 0; $x < $size; $x++ ) {
				if ( ! $row[ $x ] ) {
					continue;
				}

				$start = $x;

				while ( $x + 1 < $size && $row[ $x + 1 ] ) {
					++$x;
				}

				$width = $x - $start + 1;
				$path .= sprintf( 'M%d %dh%dv1h-%dz', $start + 4, $y + 4, $width, $width );
			}
		}

		return sprintf(
			'<svg class="%1$s" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %2$d %2$d" role="img" aria-label="%3$s" shape-rendering="crispEdges"><rect width="%2$d" height="%2$d" fill="#fff"/><path fill="#000" d="%4$s"/></svg>',
			esc_attr( $css ),
			$box,
			esc_attr( $label ),
			$path
		);
	}

	/**
	 * The code as a PNG of one bit per pixel, with the white border of four modules, for an e-mail: mail programs
	 * show no SVG. Empty when PHP has no zlib to compress it with.
	 *
	 * @param array<int, array<int, bool>> $matrix Modules from matrix().
	 * @param int                          $scale  Pixels per module.
	 */
	public static function png( array $matrix, int $scale ): string {
		if ( ! function_exists( 'gzcompress' ) || $scale < 1 ) {
			return '';
		}

		$size  = count( $matrix );
		$side  = ( $size + 8 ) * $scale;
		$bytes = intdiv( $side + 7, 8 );
		$white = "\0" . str_repeat( "\xFF", $bytes );
		$raw   = '';

		for ( $y = -4; $y < $size + 4; $y++ ) {
			if ( $y < 0 || $y >= $size ) {
				$raw .= str_repeat( $white, $scale );
				continue;
			}

			// A bit of 1 is white, of 0 black. Each line starts with filter type 0, the bytes as they are.
			$bits = '';

			for ( $x = -4; $x < $size + 4; $x++ ) {
				$bits .= str_repeat( $x >= 0 && $x < $size && $matrix[ $y ][ $x ] ? '0' : '1', $scale );
			}

			$line = "\0";

			foreach ( str_split( str_pad( $bits, $bytes * 8, '1' ), 8 ) as $byte ) {
				$line .= chr( (int) bindec( $byte ) );
			}

			$raw .= str_repeat( $line, $scale );
		}

		// Width, height, one bit per pixel, greyscale, deflate, filters of type 0 to 4, not interlaced.
		return "\x89PNG\r\n\x1a\n"
			. self::chunk( 'IHDR', pack( 'NNCCCCC', $side, $side, 1, 0, 0, 0, 0 ) )
			. self::chunk( 'IDAT', (string) gzcompress( $raw, 9 ) )
			. self::chunk( 'IEND', '' );
	}

	private static function chunk( string $type, string $data ): string {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}

	private function __construct( int $version ) {
		if ( $version < 1 || $version > 40 ) {
			throw new \InvalidArgumentException( 'A QR version is 1 to 40.' );
		}

		$this->version  = $version;
		$this->size     = $version * 4 + 17;
		$row            = array_fill( 0, $this->size, false );
		$this->modules  = array_fill( 0, $this->size, $row );
		$this->function = array_fill( 0, $this->size, $row );
	}

	private static function raw_modules( int $version ): int {
		$result = ( 16 * $version + 128 ) * $version + 64;

		if ( $version >= 2 ) {
			$align   = intdiv( $version, 7 ) + 2;
			$result -= ( 25 * $align - 10 ) * $align - 55;

			if ( $version >= 7 ) {
				$result -= 36;
			}
		}

		return $result;
	}

	private static function data_codewords( int $version ): int {
		return intdiv( self::raw_modules( $version ), 8 ) - self::ECC_PER_BLOCK[ $version ] * self::BLOCKS[ $version ];
	}

	/**
	 * The ECI segment, the byte segment, the terminator and the padding, as codewords.
	 *
	 * @return array<int, int>
	 */
	private static function codewords( string $bytes, int $eci, int $version ): array {
		$bits = array();
		$add  = static function ( int $value, int $length ) use ( &$bits ): void {
			for ( $i = $length - 1; $i >= 0; $i-- ) {
				$bits[] = ( $value >> $i ) & 1;
			}
		};

		$add( 0x7, 4 );
		$add( $eci, 8 );
		$add( 0x4, 4 );
		$add( strlen( $bytes ), $version < 10 ? 8 : 16 );

		foreach ( '' === $bytes ? array() : (array) unpack( 'C*', $bytes ) as $byte ) {
			$add( (int) $byte, 8 );
		}

		$capacity = self::data_codewords( $version ) * 8;

		if ( count( $bits ) > $capacity ) {
			throw new \LengthException( 'The data does not fit the version.' );
		}

		$add( 0, min( 4, $capacity - count( $bits ) ) );
		$add( 0, ( 8 - count( $bits ) % 8 ) % 8 );

		for ( $pad = 0xEC; count( $bits ) < $capacity; $pad ^= 0xEC ^ 0x11 ) {
			$add( $pad, 8 );
		}

		$codewords = array_fill( 0, intdiv( count( $bits ), 8 ), 0 );

		foreach ( $bits as $i => $bit ) {
			$codewords[ $i >> 3 ] |= $bit << ( 7 - ( $i & 7 ) );
		}

		return $codewords;
	}

	/**
	 * Splits the data into blocks, adds the error correction of each and interleaves them.
	 *
	 * @param array<int, int> $data Codewords of data.
	 * @return array<int, int>
	 */
	private static function interleave( array $data, int $version ): array {
		$count     = self::BLOCKS[ $version ];
		$ecc       = self::ECC_PER_BLOCK[ $version ];
		$raw       = intdiv( self::raw_modules( $version ), 8 );
		$short     = $count - $raw % $count;
		$short_len = intdiv( $raw, $count );
		$divisor   = self::divisor( $ecc );
		$blocks    = array();
		$k         = 0;

		for ( $i = 0; $i < $count; $i++ ) {
			$length = $short_len - $ecc + ( $i < $short ? 0 : 1 );
			$block  = array_slice( $data, $k, $length );
			$k     += $length;
			$check  = self::remainder( $block, $divisor );

			if ( $i < $short ) {
				$block[] = 0;
			}

			$blocks[] = array_merge( $block, $check );
		}

		$result = array();
		$length = count( $blocks[0] );

		for ( $i = 0; $i < $length; $i++ ) {
			foreach ( $blocks as $j => $block ) {
				if ( $i !== $short_len - $ecc || $j >= $short ) {
					$result[] = $block[ $i ];
				}
			}
		}

		return $result;
	}

	/**
	 * @return array<int, int>
	 */
	private static function divisor( int $degree ): array {
		$result   = array_fill( 0, $degree - 1, 0 );
		$result[] = 1;
		$root     = 1;

		for ( $i = 0; $i < $degree; $i++ ) {
			for ( $j = 0; $j < $degree; $j++ ) {
				$result[ $j ] = self::multiply( $result[ $j ], $root );

				if ( $j + 1 < $degree ) {
					$result[ $j ] ^= $result[ $j + 1 ];
				}
			}

			$root = self::multiply( $root, 0x02 );
		}

		return $result;
	}

	/**
	 * @param array<int, int> $data    Codewords of one block.
	 * @param array<int, int> $divisor From divisor().
	 * @return array<int, int>
	 */
	private static function remainder( array $data, array $divisor ): array {
		$result = array_fill( 0, count( $divisor ), 0 );

		foreach ( $data as $byte ) {
			$factor   = $byte ^ array_shift( $result );
			$result[] = 0;

			foreach ( $divisor as $i => $coefficient ) {
				$result[ $i ] ^= self::multiply( $coefficient, $factor );
			}
		}

		return $result;
	}

	// Multiplication in GF(2^8) modulo x^8 + x^4 + x^3 + x^2 + 1.
	private static function multiply( int $x, int $y ): int {
		$z = 0;

		for ( $i = 7; $i >= 0; $i-- ) {
			$z  = ( $z << 1 ) ^ ( ( $z >> 7 ) * 0x11D );
			$z ^= ( ( $y >> $i ) & 1 ) * $x;
		}

		return $z;
	}

	private static function bit( int $value, int $i ): bool {
		return 0 !== ( ( $value >> $i ) & 1 );
	}

	private function set_function( int $x, int $y, bool $dark ): void {
		$this->modules[ $y ][ $x ]  = $dark;
		$this->function[ $y ][ $x ] = true;
	}

	private function draw_function_patterns(): void {
		for ( $i = 0; $i < $this->size; $i++ ) {
			$this->set_function( 6, $i, 0 === $i % 2 );
			$this->set_function( $i, 6, 0 === $i % 2 );
		}

		$this->draw_finder( 3, 3 );
		$this->draw_finder( $this->size - 4, 3 );
		$this->draw_finder( 3, $this->size - 4 );

		$positions = $this->alignment_positions();
		$last      = count( $positions ) - 1;

		foreach ( $positions as $i => $x ) {
			foreach ( $positions as $j => $y ) {
				// Not where a finder pattern is.
				if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $last === $j ) || ( $last === $i && 0 === $j ) ) {
					continue;
				}

				$this->draw_alignment( $x, $y );
			}
		}

		$this->draw_format_bits( 0 );
		$this->draw_version();
	}

	private function draw_finder( int $x, int $y ): void {
		for ( $dy = -4; $dy <= 4; $dy++ ) {
			for ( $dx = -4; $dx <= 4; $dx++ ) {
				$xx = $x + $dx;
				$yy = $y + $dy;

				if ( $xx >= 0 && $xx < $this->size && $yy >= 0 && $yy < $this->size ) {
					$distance = max( abs( $dx ), abs( $dy ) );
					$this->set_function( $xx, $yy, 2 !== $distance && 4 !== $distance );
				}
			}
		}
	}

	private function draw_alignment( int $x, int $y ): void {
		for ( $dy = -2; $dy <= 2; $dy++ ) {
			for ( $dx = -2; $dx <= 2; $dx++ ) {
				$this->set_function( $x + $dx, $y + $dy, 1 !== max( abs( $dx ), abs( $dy ) ) );
			}
		}
	}

	/**
	 * @return array<int, int>
	 */
	private function alignment_positions(): array {
		if ( 1 === $this->version ) {
			return array();
		}

		$count  = intdiv( $this->version, 7 ) + 2;
		$step   = intdiv( $this->version * 8 + $count * 3 + 5, $count * 4 - 4 ) * 2;
		$result = array( 6 );

		for ( $position = $this->size - 7; count( $result ) < $count; $position -= $step ) {
			array_splice( $result, 1, 0, array( $position ) );
		}

		return $result;
	}

	private function draw_format_bits( int $mask ): void {
		$data = self::FORMAT_M << 3 | $mask;
		$rem  = $data;

		for ( $i = 0; $i < 10; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( $rem >> 9 ) * 0x537 );
		}

		$bits = ( $data << 10 | $rem ) ^ 0x5412;

		for ( $i = 0; $i <= 5; $i++ ) {
			$this->set_function( 8, $i, self::bit( $bits, $i ) );
		}

		$this->set_function( 8, 7, self::bit( $bits, 6 ) );
		$this->set_function( 8, 8, self::bit( $bits, 7 ) );
		$this->set_function( 7, 8, self::bit( $bits, 8 ) );

		for ( $i = 9; $i < 15; $i++ ) {
			$this->set_function( 14 - $i, 8, self::bit( $bits, $i ) );
		}

		for ( $i = 0; $i < 8; $i++ ) {
			$this->set_function( $this->size - 1 - $i, 8, self::bit( $bits, $i ) );
		}

		for ( $i = 8; $i < 15; $i++ ) {
			$this->set_function( 8, $this->size - 15 + $i, self::bit( $bits, $i ) );
		}

		$this->set_function( 8, $this->size - 8, true );
	}

	private function draw_version(): void {
		if ( $this->version < 7 ) {
			return;
		}

		$rem = $this->version;

		for ( $i = 0; $i < 12; $i++ ) {
			$rem = ( $rem << 1 ) ^ ( ( $rem >> 11 ) * 0x1F25 );
		}

		$bits = $this->version << 12 | $rem;

		for ( $i = 0; $i < 18; $i++ ) {
			$a = $this->size - 11 + $i % 3;
			$b = intdiv( $i, 3 );
			$this->set_function( $a, $b, self::bit( $bits, $i ) );
			$this->set_function( $b, $a, self::bit( $bits, $i ) );
		}
	}

	/**
	 * @param array<int, int> $codewords Interleaved codewords.
	 */
	private function draw_codewords( array $codewords ): void {
		$i     = 0;
		$total = count( $codewords ) * 8;

		for ( $right = $this->size - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				$right = 5;
			}

			$upward = 0 === ( ( $right + 1 ) & 2 );

			for ( $vert = 0; $vert < $this->size; $vert++ ) {
				for ( $j = 0; $j < 2; $j++ ) {
					$x = $right - $j;
					$y = $upward ? $this->size - 1 - $vert : $vert;

					if ( ! $this->function[ $y ][ $x ] && $i < $total ) {
						$this->modules[ $y ][ $x ] = self::bit( $codewords[ $i >> 3 ], 7 - ( $i & 7 ) );
						++$i;
					}
				}
			}
		}
	}

	private function apply_mask( int $mask ): void {
		for ( $y = 0; $y < $this->size; $y++ ) {
			for ( $x = 0; $x < $this->size; $x++ ) {
				if ( $this->function[ $y ][ $x ] ) {
					continue;
				}

				$invert = match ( $mask ) {
					0 => 0 === ( $x + $y ) % 2,
					1 => 0 === $y % 2,
					2 => 0 === $x % 3,
					3 => 0 === ( $x + $y ) % 3,
					4 => 0 === ( intdiv( $x, 3 ) + intdiv( $y, 2 ) ) % 2,
					5 => 0 === ( $x * $y ) % 2 + ( $x * $y ) % 3,
					6 => 0 === ( ( $x * $y ) % 2 + ( $x * $y ) % 3 ) % 2,
					default => 0 === ( ( $x + $y ) % 2 + ( $x * $y ) % 3 ) % 2,
				};

				if ( $invert ) {
					$this->modules[ $y ][ $x ] = ! $this->modules[ $y ][ $x ];
				}
			}
		}
	}

	private function penalty(): int {
		$result = 0;
		$size   = $this->size;

		// Runs of one colour and patterns like a finder, in the rows and then in the columns.
		for ( $pass = 0; $pass < 2; $pass++ ) {
			for ( $a = 0; $a < $size; $a++ ) {
				$color   = false;
				$run     = 0;
				$history = array_fill( 0, 7, 0 );

				for ( $b = 0; $b < $size; $b++ ) {
					$module = 0 === $pass ? $this->modules[ $a ][ $b ] : $this->modules[ $b ][ $a ];

					if ( $module === $color ) {
						++$run;

						if ( 5 === $run ) {
							$result += 3;
						} elseif ( $run > 5 ) {
							++$result;
						}
					} else {
						$this->add_history( $run, $history );

						if ( ! $color ) {
							$result += $this->finder_like( $history ) * 40;
						}

						$color = $module;
						$run   = 1;
					}
				}

				if ( $color ) {
					$this->add_history( $run, $history );
					$run = 0;
				}

				$this->add_history( $run + $size, $history );
				$result += $this->finder_like( $history ) * 40;
			}
		}

		$dark = 0;

		for ( $y = 0; $y < $size; $y++ ) {
			for ( $x = 0; $x < $size; $x++ ) {
				$dark += $this->modules[ $y ][ $x ] ? 1 : 0;

				if ( $x < $size - 1 && $y < $size - 1 ) {
					$same = $this->modules[ $y ][ $x ];

					if ( $same === $this->modules[ $y ][ $x + 1 ] && $same === $this->modules[ $y + 1 ][ $x ] && $same === $this->modules[ $y + 1 ][ $x + 1 ] ) {
						$result += 3;
					}
				}
			}
		}

		$total = $size * $size;

		return $result + ( intdiv( abs( $dark * 20 - $total * 10 ) + $total - 1, $total ) - 1 ) * 10;
	}

	/**
	 * @param array<int, int> $history Last seven runs, the newest first.
	 */
	private function add_history( int $run, array &$history ): void {
		if ( 0 === $history[0] ) {
			$run += $this->size;
		}

		array_unshift( $history, $run );
		array_pop( $history );
	}

	/**
	 * @param array<int, int> $history Last seven runs, the newest first.
	 */
	private function finder_like( array $history ): int {
		$n    = $history[1];
		$core = $n > 0 && $history[2] === $n && $history[3] === $n * 3 && $history[4] === $n && $history[5] === $n;

		return ( $core && $history[0] >= $n * 4 && $history[6] >= $n ? 1 : 0 ) + ( $core && $history[6] >= $n * 4 && $history[0] >= $n ? 1 : 0 );
	}
}

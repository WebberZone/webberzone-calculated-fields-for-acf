<?php
/**
 * Text functions.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\Engine;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Text functions.
 *
 * @since 1.0.0
 */
class Functions_Text {

	/**
	 * Run a text function.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Name.
	 * @param array  $args Scalar arguments.
	 * @return mixed
	 * @throws Formula_Error On any error.
	 * @throws Unavailable When there is no result.
	 */
	public static function call( string $name, array $args ) {
		$text = Value::to_string( $args[0] );
		$b    = isset( $args[1] ) ? Value::to_string( $args[1] ) : '';
		$n    = isset( $args[1] ) ? (int) Value::to_number( $args[1] ) : 0;

		switch ( $name ) {
			case 'upper':
				return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text, 'UTF-8' ) : strtoupper( $text );
			case 'lower':
				return self::lower( $text );
			case 'proper':
				return (string) preg_replace_callback(
					'/(?<![\p{L}\p{N}\'])\p{L}/u',
					static function ( $m ) {
						return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $m[0], 'UTF-8' ) : strtoupper( $m[0] );
					},
					self::lower( $text )
				);
			case 'trim':
				return trim( $text, " \n\r\t\f\v\x00" );
			case 'left':
				return mb_substr( $text, 0, isset( $args[1] ) ? max( 0, $n ) : 1, 'UTF-8' );
			case 'right':
				$n     = isset( $args[1] ) ? max( 0, $n ) : 1;
				$start = max( 0, mb_strlen( $text, 'UTF-8' ) - $n );
				return mb_substr( $text, $start, null, 'UTF-8' );
			case 'mid':
				$length = isset( $args[2] ) ? max( 0, (int) Value::to_number( $args[2] ) ) : null;
				return mb_substr( $text, max( 0, $n - 1 ), $length, 'UTF-8' );
			case 'len':
				return (float) mb_strlen( $text, 'UTF-8' );
			case 'replace':
				$start = max( 0, $n - 1 );
				$skip  = max( 0, (int) Value::to_number( $args[2] ) );
				return Functions::limit( mb_substr( $text, 0, $start, 'UTF-8' ) . Value::to_string( $args[3] ) . mb_substr( $text, $start + $skip, null, 'UTF-8' ) );
			case 'substitute':
				return self::substitute( $text, $b, Value::to_string( $args[2] ), isset( $args[3] ) ? (int) Value::to_number( $args[3] ) : 0 );
			case 'contains':
				return '' === $b || false !== strpos( self::lower( $text ), self::lower( $b ) );
			case 'startswith':
				return 0 === strncmp( self::lower( $text ), self::lower( $b ), strlen( self::lower( $b ) ) );
			case 'endswith':
				$needle = self::lower( $b );
				return '' === $needle || substr( self::lower( $text ), -strlen( $needle ) ) === $needle;
			case 'find':
				$haystack = $b;
				$start    = isset( $args[2] ) ? max( 1, (int) Value::to_number( $args[2] ) ) : 1;
				if ( '' === $text || $start > mb_strlen( $haystack, 'UTF-8' ) ) {
					return 0.0;
				}
				$at = strpos( $haystack, $text, strlen( mb_substr( $haystack, 0, $start - 1, 'UTF-8' ) ) );
				return false === $at ? 0.0 : (float) ( mb_strlen( substr( $haystack, 0, $at ), 'UTF-8' ) + 1 );
			case 'repeat':
				if ( $n > 0 && strlen( $text ) * $n > Functions::MAX_TEXT ) {
					throw new Unavailable( 'Text is too long.' );
				}
				return str_repeat( $text, max( 0, $n ) );
			case 'pad_left':
			case 'pad_right':
				$pad  = isset( $args[2] ) ? Value::to_string( $args[2] ) : ' ';
				$need = $n - mb_strlen( $text, 'UTF-8' );
				if ( $n > 10000 ) {
					throw new Unavailable( 'Text is too long.' );
				}
				if ( $need <= 0 || '' === $pad ) {
					return $text;
				}
				$fill = mb_substr( str_repeat( $pad, (int) ceil( $need / mb_strlen( $pad, 'UTF-8' ) ) ), 0, $need, 'UTF-8' );
				return Functions::limit( 'pad_left' === $name ? $fill . $text : $text . $fill );
			case 'text':
				return self::pattern( Value::to_number( $args[0] ), $b );
			case 'number_format':
				return self::number_format(
					Value::to_number( $args[0] ),
					isset( $args[1] ) ? max( 0, min( 15, $n ) ) : 2,
					isset( $args[2] ) ? Value::to_string( $args[2] ) : '.',
					isset( $args[3] ) ? Value::to_string( $args[3] ) : ','
				);
			case 'value':
				$clean   = (string) preg_replace( '/[^0-9.\-%]/', '', $text );
				$percent = false !== strpos( $clean, '%' );
				$clean   = str_replace( '%', '', $clean );
				$number  = Value::is_numeric( $clean ) ? (float) $clean : 0.0;
				return $percent ? $number / 100 : $number;
			case 'words':
				list( $negative, $whole, $cents ) = self::split( Value::to_number( $args[0] ) );
				$words                            = self::words( $whole );
				if ( $cents ) {
					$words .= ' and ' . str_pad( (string) $cents, 2, '0', STR_PAD_LEFT ) . '/100';
				}
				return $negative ? 'minus ' . $words : $words;
			case 'spell_currency':
				list( $negative, $whole, $cents ) = self::split( Value::to_number( $args[0] ) );
				$minor                            = Value::to_string( $args[2] );
				$majors                           = isset( $args[3] ) ? Value::to_string( $args[3] ) : $b . 's';
				$minors                           = isset( $args[4] ) ? Value::to_string( $args[4] ) : $minor . 's';
				$words                            = self::words( $whole ) . ' ' . ( 1.0 === $whole ? $b : $majors );
				if ( $cents ) {
					$words .= ' and ' . self::words( (float) $cents ) . ' ' . ( 1 === $cents ? $minor : $minors );
				}
				return $negative ? 'minus ' . $words : $words;
		}

		throw new Formula_Error( 'Unknown function.' );
	}

	/**
	 * Lower case.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function lower( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Replace all matches, or only one of them.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text     Text.
	 * @param string $old      Search.
	 * @param string $replacement Replacement.
	 * @param int    $instance Match to replace, 0 for all.
	 * @return string
	 * @throws Unavailable When there is no result.
	 */
	private static function substitute( string $text, string $old, string $replacement, int $instance ): string {
		if ( '' === $old ) {
			return $text;
		}
		$parts = explode( $old, $text );
		if ( strlen( $text ) + ( count( $parts ) - 1 ) * strlen( $replacement ) > Functions::MAX_TEXT ) {
			throw new Unavailable( 'Text is too long.' );
		}
		if ( $instance < 1 ) {
			return implode( $replacement, $parts );
		}
		$out = $parts[0];
		$max = count( $parts );
		for ( $i = 1; $i < $max; $i++ ) {
			$out .= ( $i === $instance ? $replacement : $old ) . $parts[ $i ];
		}

		return $out;
	}

	/**
	 * Group digits and set separators.
	 *
	 * @since 1.0.0
	 *
	 * @param float  $number    Number.
	 * @param int    $decimals  Places.
	 * @param string $point     Decimal point.
	 * @param string $thousands Thousands separator.
	 * @return string
	 */
	private static function number_format( float $number, int $decimals, string $point, string $thousands ): string {
		$rounded = Value::round( $number, $decimals );
		$plain   = sprintf( '%.' . $decimals . 'F', abs( $rounded ) );
		$parts   = explode( '.', $plain );
		$out     = str_replace( '_', $thousands, (string) preg_replace( '/\B(?=(?:\d{3})+$)/', '_', $parts[0] ) );
		if ( isset( $parts[1] ) ) {
			$out .= $point . $parts[1];
		}

		return ( $rounded < 0 ? '-' : '' ) . $out;
	}

	/**
	 * Apply a spreadsheet-like number pattern.
	 *
	 * @since 1.0.0
	 *
	 * @param float  $number  Number.
	 * @param string $pattern Pattern.
	 * @return string
	 */
	private static function pattern( float $number, string $pattern ): string {
		if ( ! preg_match( '/[#0][#0,]*(\.[#0]+)?|\.[#0]+/', $pattern, $m, PREG_OFFSET_CAPTURE ) ) {
			return $pattern;
		}
		$core   = $m[0][0];
		$prefix = substr( $pattern, 0, (int) $m[0][1] );
		$suffix = substr( $pattern, (int) $m[0][1] + strlen( $core ) );
		if ( false !== strpos( $pattern, '%' ) ) {
			$number *= 100;
		}
		$point    = strpos( $core, '.' );
		$integer  = false === $point ? $core : substr( $core, 0, $point );
		$fraction = false === $point ? '' : substr( $core, $point + 1 );
		$places   = min( 15, strlen( $fraction ) );
		$required = min( $places, substr_count( $fraction, '0' ) );

		$rounded = Value::round( $number, $places );
		$parts   = explode( '.', sprintf( '%.' . $places . 'F', abs( $rounded ) ) );
		$whole   = $parts[0];
		$decimal = $parts[1] ?? '';
		$decimal = str_pad( rtrim( $decimal, '0' ), $required, '0' );
		$zeros   = min( 100, substr_count( $integer, '0' ) );
		if ( 0 === $zeros && '0' === $whole ) {
			$whole = '';
		}
		$whole = str_pad( $whole, $zeros, '0', STR_PAD_LEFT );
		if ( false !== strpos( $integer, ',' ) ) {
			$whole = (string) preg_replace( '/\B(?=(?:\d{3})+$)/', ',', $whole );
		}

		return ( $rounded < 0 ? '-' : '' ) . $prefix . $whole . ( '' !== $decimal ? '.' . $decimal : '' ) . $suffix;
	}

	/**
	 * Split an amount into sign, whole units and hundredths.
	 *
	 * @since 1.0.0
	 *
	 * @param float $number Amount.
	 * @return array{0: bool, 1: float, 2: int}
	 * @throws Unavailable When there is no result.
	 */
	private static function split( float $number ): array {
		$rounded = Value::round( $number, 2 );
		$abs     = abs( $rounded );
		if ( ! ( $abs < 1e15 ) ) {
			throw new Unavailable( 'Number is too large to write in words.' );
		}
		$whole = floor( $abs );

		return array( $rounded < 0, $whole, (int) Value::round( ( $abs - $whole ) * 100 ) );
	}

	/**
	 * A whole number in English.
	 *
	 * @since 1.0.0
	 *
	 * @param float $number Whole number.
	 * @return string
	 */
	private static function words( float $number ): string {
		if ( $number < 1 ) {
			return 'zero';
		}
		$ones = array( '', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen' );
		$tens = array( '', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety' );
		$out  = array();
		foreach ( array(
			'trillion' => 1e12,
			'billion'  => 1e9,
			'million'  => 1e6,
			'thousand' => 1e3,
			''         => 1,
		) as $label => $size ) {
			$group  = (int) floor( $number / $size );
			$number = fmod( $number, $size );
			if ( ! $group ) {
				continue;
			}
			$part = array();
			if ( $group >= 100 ) {
				$part[] = $ones[ intdiv( $group, 100 ) ] . ' hundred';
				$group %= 100;
			}
			if ( $group >= 20 ) {
				$part[] = $tens[ intdiv( $group, 10 ) ] . ( $group % 10 ? '-' . $ones[ $group % 10 ] : '' );
			} elseif ( $group ) {
				$part[] = $ones[ $group ];
			}
			if ( '' !== $label ) {
				$part[] = $label;
			}
			$out[] = implode( ' ', $part );
		}

		return implode( ' ', $out );
	}
}

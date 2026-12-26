<?php
/**
 * Math and money functions.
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
 * Single-value numeric functions.
 *
 * @since 1.0.0
 */
class Functions_Math {

	/**
	 * Math functions.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Name.
	 * @param array  $args Scalar arguments.
	 * @return float
	 * @throws Formula_Error On any error.
	 */
	public static function call( string $name, array $args ): float {
		if ( 'pi' === $name ) {
			return M_PI;
		}
		if ( 'e' === $name ) {
			return M_E;
		}

		$x = Value::to_number( $args[0] );
		$y = isset( $args[1] ) ? Value::to_number( $args[1] ) : null;

		switch ( $name ) {
			case 'abs':
				return abs( $x );
			case 'sign':
				return (float) ( $x <=> 0.0 );
			case 'sqrt':
				return sqrt( $x );
			case 'cbrt':
				$root  = pow( abs( $x ), 1 / 3 );
				$whole = round( $root );
				$root  = abs( $x ) === $whole * $whole * $whole ? $whole : $root;
				return $x < 0 ? -$root : $root;
			case 'exp':
				return exp( $x );
			case 'ln':
				return log( $x );
			case 'log':
				if ( null === $y ) {
					return log( $x );
				}
				return log( $x ) / self::nonzero( log( $y ) );
			case 'log10':
				return log10( $x );
			case 'log2':
				return log( $x ) / M_LN2;
			case 'pow':
				return (float) pow( $x, (float) $y );
			case 'mod':
				return $x - self::nonzero( (float) $y ) * floor( $x / $y );
			case 'int':
				return floor( $x );
			case 'trunc':
				return Value::round( $x, (int) $y, 'down' );
			case 'round':
				return Value::round( $x, (int) $y );
			case 'roundup':
				return Value::round( $x, (int) $y, 'up' );
			case 'rounddown':
				return Value::round( $x, (int) $y, 'down' );
			case 'ceil':
				if ( null === $y ) {
					return ceil( $x );
				}
				return 0.0 === $y ? 0.0 : ceil( Value::snap( $x / $y ) ) * $y;
			case 'floor':
				if ( null === $y ) {
					return floor( $x );
				}
				return 0.0 === $y ? 0.0 : floor( Value::snap( $x / $y ) ) * $y;
			case 'mround':
				return 0.0 === $y ? 0.0 : Value::round( $x / $y ) * $y;
			case 'clamp':
				return min( max( $x, $y ), Value::to_number( $args[2] ) );
			case 'fact':
				if ( $x < 0 || $x > 170 ) {
					throw new Formula_Error( 'Result is not a number.' );
				}
				$result = 1.0;
				for ( $i = 2; $i <= $x; $i++ ) {
					$result *= $i;
				}
				return $result;
			case 'hypot':
				return sqrt( $x * $x + $y * $y );
			case 'degrees':
				return $x * 180 / M_PI;
			case 'radians':
				return $x * M_PI / 180;
			case 'sin':
				return sin( $x );
			case 'cos':
				return cos( $x );
			case 'tan':
				return tan( $x );
			case 'cot':
				return 1 / self::nonzero( tan( $x ) );
			case 'sec':
				return 1 / self::nonzero( cos( $x ) );
			case 'csc':
				return 1 / self::nonzero( sin( $x ) );
			case 'asin':
				return asin( $x );
			case 'acos':
				return acos( $x );
			case 'atan':
				return atan( $x );
			case 'atan2':
				return atan2( $x, (float) $y );
			case 'acot':
				return M_PI / 2 - atan( $x );
			case 'asec':
				return acos( 1 / self::nonzero( $x ) );
			case 'acsc':
				return asin( 1 / self::nonzero( $x ) );
			case 'sinh':
				return sinh( $x );
			case 'cosh':
				return cosh( $x );
			case 'tanh':
				return tanh( $x );
			case 'asinh':
				return asinh( $x );
			case 'acosh':
				return acosh( $x );
			case 'atanh':
				return atanh( $x );
		}

		throw new Formula_Error( 'Unknown function.' );
	}

	/**
	 * Money and business functions. Loan functions follow spreadsheet sign conventions.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Name.
	 * @param array  $args Scalar arguments.
	 * @return float
	 * @throws Formula_Error On any error.
	 */
	public static function money( string $name, array $args ): float {
		$a = Value::to_number( $args[0] );
		$b = Value::to_number( $args[1] );

		switch ( $name ) {
			case 'percent':
				return $a * $b / 100;
			case 'percent_of':
				return $a / self::nonzero( $b ) * 100;
			case 'percent_change':
				return ( $b - $a ) / self::nonzero( abs( $a ) ) * 100;
			case 'margin':
				return ( $a - $b ) / self::nonzero( $a ) * 100;
			case 'markup':
				return ( $a - $b ) / self::nonzero( $b ) * 100;
			case 'add_tax':
				return $a * ( 1 + $b / 100 );
			case 'remove_tax':
				return $a / self::nonzero( 1 + $b / 100 );
			case 'discount':
				return $a * ( 1 - $b / 100 );
		}

		$c    = Value::to_number( $args[2] );
		$d    = isset( $args[3] ) ? Value::to_number( $args[3] ) : 0.0;
		$type = isset( $args[4] ) && Value::to_bool( $args[4] ) ? 1 : 0;
		$grow = pow( 1 + $a, $b );
		$due  = 1 + $a * $type;

		switch ( $name ) {
			case 'pmt':
				if ( 0.0 === $a ) {
					return -( $c + $d ) / self::nonzero( $b );
				}
				return -$a * ( $c * $grow + $d ) / self::nonzero( $due * ( $grow - 1 ) );
			case 'fv':
				if ( 0.0 === $a ) {
					return -( $d + $c * $b );
				}
				return -( $d * $grow + $c * $due * ( $grow - 1 ) / $a );
			case 'pv':
				if ( 0.0 === $a ) {
					return -( $d + $c * $b );
				}
				return -( $d + $c * $due * ( $grow - 1 ) / $a ) / self::nonzero( $grow );
		}

		throw new Formula_Error( 'Unknown function.' );
	}

	/**
	 * Guard a divisor.
	 *
	 * @since 1.0.0
	 *
	 * @param float $value Divisor.
	 * @return float
	 * @throws Formula_Error When zero.
	 */
	private static function nonzero( float $value ): float {
		if ( 0.0 === $value ) {
			throw new Formula_Error( 'Division by zero.' );
		}

		return $value;
	}
}

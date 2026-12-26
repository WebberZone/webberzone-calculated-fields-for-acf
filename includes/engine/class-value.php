<?php
/**
 * Value conversion.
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
 * Conversions between formula value types. The JavaScript engine mirrors these.
 *
 * @since 1.0.0
 */
class Value {

	/**
	 * Is this a sequential list?
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_list( $value ): bool {
		if ( ! is_array( $value ) ) {
			return false;
		}
		$i = 0;
		foreach ( $value as $key => $unused ) {
			if ( $key !== $i++ ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Reduce a one-item list to its item.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 * @throws Formula_Error When a list or group is used as a single value.
	 */
	public static function single( $value ) {
		while ( is_array( $value ) ) {
			if ( array() === $value ) {
				return null;
			}
			if ( 1 !== count( $value ) || ! isset( $value[0] ) ) {
				throw new Formula_Error( 'A list cannot be used as a single value.' );
			}
			$value = $value[0];
		}

		return $value;
	}

	/**
	 * Flatten nested lists.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return array
	 */
	public static function flatten( $value ): array {
		if ( ! self::is_list( $value ) ) {
			return array( $value );
		}
		$out = array();
		foreach ( $value as $item ) {
			if ( self::is_list( $item ) ) {
				foreach ( self::flatten( $item ) as $leaf ) {
					$out[] = $leaf;
				}
			} else {
				$out[] = $item;
			}
		}

		return $out;
	}

	/**
	 * Does the value look like a number?
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_numeric( $value ): bool {
		if ( is_int( $value ) || is_float( $value ) || is_bool( $value ) ) {
			return true;
		}

		return is_string( $value ) && 1 === preg_match( '/^\s*[-+]?(\d+(\.\d*)?|\.\d+)([eE][-+]?\d+)?\s*$/', $value );
	}

	/**
	 * Is the value blank?
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_blank( $value ): bool {
		return null === $value || '' === $value || array() === $value;
	}

	/**
	 * Numeric context: blank and non-numeric values are 0.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return float
	 */
	public static function to_number( $value ): float {
		$value = self::single( $value );
		if ( $value instanceof Date_Value ) {
			return $value->ts / 86400;
		}

		return self::is_numeric( $value ) ? (float) $value : 0.0;
	}

	/**
	 * Text context.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function to_string( $value ): string {
		$value = self::single( $value );
		if ( is_float( $value ) ) {
			return self::format_number( $value );
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}

		return null === $value ? '' : (string) $value;
	}

	/**
	 * Boolean context.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function to_bool( $value ): bool {
		$value = self::single( $value );
		if ( $value instanceof Date_Value ) {
			return true;
		}
		if ( self::is_numeric( $value ) ) {
			return 0.0 !== (float) $value;
		}

		return ! self::is_blank( $value ) && 'false' !== strtolower( (string) $value );
	}

	/**
	 * Native float formatting at 14 significant digits.
	 *
	 * @since 1.0.0
	 *
	 * @param float $number Number.
	 * @return string
	 */
	public static function format_number( float $number ): string {
		return (string) self::storable( $number );
	}

	/**
	 * Number as it is handed to WordPress.
	 *
	 * @since 1.0.0
	 *
	 * @param float $number Number.
	 * @return int|float
	 */
	public static function storable( float $number ) {
		if ( ! is_finite( $number ) ) {
			return 0;
		}
		if ( floor( $number ) === $number && abs( $number ) <= 9007199254740992.0 && PHP_INT_SIZE >= 8 ) {
			return (int) $number;
		}

		return $number;
	}

	/**
	 * Compare two values.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $a Left.
	 * @param mixed $b Right.
	 * @return int -1, 0 or 1.
	 */
	public static function compare( $a, $b ): int {
		$a = self::single( $a );
		$b = self::single( $b );

		if ( $a instanceof Date_Value || $b instanceof Date_Value ) {
			return Date_Value::parse( $a )->ts <=> Date_Value::parse( $b )->ts;
		}

		$text_a = ! self::is_blank( $a ) && ! self::is_numeric( $a );
		$text_b = ! self::is_blank( $b ) && ! self::is_numeric( $b );
		if ( $text_a || $text_b ) {
			return strcmp( self::to_string( $a ), self::to_string( $b ) ) <=> 0;
		}

		return self::to_number( $a ) <=> self::to_number( $b );
	}

	/**
	 * Round with a choice of direction, independent of the PHP version's round().
	 *
	 * @since 1.0.0
	 *
	 * @param float  $x      Number.
	 * @param int    $places Decimal places, negative for tens and above.
	 * @param string $mode   half (away from zero), up (away from zero) or down (towards zero).
	 * @return float
	 */
	public static function round( float $x, int $places = 0, string $mode = 'half' ): float {
		if ( ! is_finite( $x ) ) {
			return $x;
		}
		$places = max( -15, min( 15, $places ) );
		$factor = 10.0 ** abs( $places );
		$scaled = self::snap( $places >= 0 ? $x * $factor : $x / $factor );
		$abs    = abs( $scaled );

		if ( 'up' === $mode ) {
			$abs = ceil( $abs );
		} elseif ( 'down' === $mode ) {
			$abs = floor( $abs );
		} else {
			$abs = floor( $abs + 0.5 );
		}
		$result = $scaled < 0 ? -$abs : $abs;
		$result = $places >= 0 ? $result / $factor : $result * $factor;

		return 0.0 === $result ? 0.0 : $result;
	}

	/**
	 * Remove binary noise by keeping 15 significant digits.
	 *
	 * @since 1.0.0
	 *
	 * @param float $x Number.
	 * @return float
	 */
	public static function snap( float $x ): float {
		return is_finite( $x ) ? (float) sprintf( '%.14e', $x ) : $x;
	}

	/**
	 * Convert a formula result into the value stored for a field type.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed    $value    Result.
	 * @param string   $type     ACF field type.
	 * @param int|null $decimals Fixed decimal places for numbers.
	 * @return int|float|string
	 */
	public static function coerce( $value, string $type, ?int $decimals = null ) {
		$formats = array(
			'date_picker'      => 'Ymd',
			'date_time_picker' => 'Y-m-d H:i:s',
			'time_picker'      => 'H:i:s',
		);

		try {
			$value = self::single( $value );

			if ( isset( $formats[ $type ] ) ) {
				return self::is_blank( $value ) ? '' : gmdate( $formats[ $type ], Date_Value::parse( $value )->ts );
			}
			if ( 'true_false' === $type ) {
				return self::to_bool( $value ) ? 1 : 0;
			}

			$numeric_type = 'number' === $type || 'range' === $type;
			if ( $numeric_type || is_float( $value ) || is_int( $value ) || is_bool( $value ) ) {
				$number = self::to_number( $value );
				if ( ! is_finite( $number ) ) {
					$number = 0.0;
				}
				if ( null !== $decimals ) {
					return number_format( self::round( $number, $decimals ), max( 0, min( 15, $decimals ) ), '.', '' );
				}
				return self::storable( $number );
			}

			return self::to_string( $value );
		} catch ( Formula_Error $e ) {
			return isset( $formats[ $type ] ) ? '' : 0;
		}
	}
}

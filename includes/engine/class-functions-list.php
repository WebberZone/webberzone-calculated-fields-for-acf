<?php
/**
 * List and aggregate functions.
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
 * Functions that take any mix of single values and lists.
 *
 * @since 1.0.0
 */
class Functions_List {

	/**
	 * Aggregates.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Name.
	 * @param array  $args Evaluated arguments.
	 * @return mixed
	 * @throws Formula_Error On any error.
	 */
	public static function call( string $name, array $args ) {
		switch ( $name ) {
			case 'countif':
				return (float) count( array_filter( Value::flatten( $args ), array( Value::class, 'to_bool' ) ) );
			case 'sumif':
				return (float) array_sum( self::numbers( self::matching( $args ) ) );
			case 'averageif':
				return self::average( self::numbers( self::matching( $args ) ) );
			case 'minif':
			case 'maxif':
				$numbers = self::numbers( self::matching( $args ) );
				if ( ! $numbers ) {
					return 0.0;
				}
				return 'minif' === $name ? min( $numbers ) : max( $numbers );
			case 'large':
			case 'small':
				$numbers = self::numbers( Value::flatten( $args[0] ) );
				sort( $numbers );
				if ( 'large' === $name ) {
					$numbers = array_reverse( $numbers );
				}
				return self::at( $numbers, $args[1] );
			case 'nth':
				return self::at( Value::flatten( $args[0] ), $args[1] );
			case 'join':
				$separator = isset( $args[1] ) ? Value::to_string( $args[1] ) : ', ';
				return Functions::limit( implode( $separator, array_map( array( Value::class, 'to_string' ), Value::flatten( $args[0] ) ) ) );
			case 'sumproduct':
				return (float) array_sum( self::products( $args ) );
			case 'weighted_average':
				$weights = array_sum( self::numbers( Value::flatten( $args[1] ) ) );
				return 0.0 === (float) $weights ? 0.0 : array_sum( self::products( $args ) ) / $weights;
		}

		$items = Value::flatten( $args );
		switch ( $name ) {
			case 'sum':
				return (float) array_sum( self::numbers( $items ) );
			case 'product':
				return $items ? (float) array_product( self::numbers( $items ) ) : 0.0;
			case 'average':
			case 'avg':
				return self::average( self::numbers( $items ) );
			case 'median':
				$numbers = self::numbers( $items );
				sort( $numbers );
				$count = count( $numbers );
				if ( ! $count ) {
					return 0.0;
				}
				return ( $numbers[ intdiv( $count - 1, 2 ) ] + $numbers[ intdiv( $count, 2 ) ] ) / 2;
			case 'mode':
				$counts = array();
				$first  = array();
				foreach ( self::numbers( $items ) as $number ) {
					$key            = 'n' . Value::format_number( $number );
					$counts[ $key ] = ( $counts[ $key ] ?? 0 ) + 1;
					$first[ $key ]  = $first[ $key ] ?? $number;
				}
				return $counts ? $first[ array_search( max( $counts ), $counts, true ) ] : 0.0;
			case 'min':
				return $items ? min( self::numbers( $items ) ) : 0.0;
			case 'max':
				return $items ? max( self::numbers( $items ) ) : 0.0;
			case 'count':
				return (float) count( $items );
			case 'counta':
			case 'countblank':
				$blank = count( array_filter( $items, array( Value::class, 'is_blank' ) ) );
				return (float) ( 'counta' === $name ? count( $items ) - $blank : $blank );
			case 'stdev':
				return sqrt( self::variance( self::numbers( $items ), 1 ) );
			case 'stdevp':
				return sqrt( self::variance( self::numbers( $items ), 0 ) );
			case 'var':
				return self::variance( self::numbers( $items ), 1 );
			case 'varp':
				return self::variance( self::numbers( $items ), 0 );
			case 'first':
				return $items ? $items[0] : '';
			case 'last':
				return $items ? $items[ count( $items ) - 1 ] : '';
			case 'unique':
				$out = array();
				foreach ( $items as $item ) {
					$out[ 'k' . Value::to_string( $item ) ] = $item;
				}
				return array_values( $out );
		}

		throw new Formula_Error( 'Unknown function.' );
	}

	/**
	 * And, or, xor and in.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Name.
	 * @param array  $args Arguments.
	 * @return bool
	 */
	public static function logic( string $name, array $args ): bool {
		if ( 'in' === $name ) {
			$needle = array_shift( $args );
			foreach ( Value::flatten( $args ) as $item ) {
				if ( 0 === Value::compare( $needle, $item ) ) {
					return true;
				}
			}
			return false;
		}

		$items = Value::flatten( $args );
		$true  = count( array_filter( $items, array( Value::class, 'to_bool' ) ) );
		if ( 'and' === $name ) {
			return $items && count( $items ) === $true;
		}

		return 'or' === $name ? $true > 0 : 1 === $true % 2;
	}

	/**
	 * Greatest common divisor and least common multiple.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Name.
	 * @param array  $args Arguments.
	 * @return float
	 * @throws Formula_Error When too large.
	 */
	public static function integers( string $name, array $args ): float {
		$result = null;
		foreach ( self::numbers( Value::flatten( $args ) ) as $number ) {
			$number = abs( Value::round( $number, 0, 'down' ) );
			if ( null === $result ) {
				$result = $number;
				continue;
			}
			$a = $result;
			$b = $number;
			while ( $b > 0 ) {
				list( $a, $b ) = array( $b, fmod( $a, $b ) );
			}
			if ( 'gcd' === $name ) {
				$result = $a;
			} else {
				$result = 0.0 === (float) $a ? 0.0 : $result / $a * $number;
			}
			if ( $result > 9007199254740992.0 ) {
				throw new Formula_Error( 'Result is not a number.' );
			}
		}

		return (float) $result;
	}

	/**
	 * Net present value.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Rate then cash flows.
	 * @return float
	 * @throws Formula_Error When the rate is -100%.
	 */
	public static function npv( array $args ): float {
		$rate = Value::to_number( array_shift( $args ) );
		if ( -1.0 === $rate ) {
			throw new Formula_Error( 'Division by zero.' );
		}
		$total = 0.0;
		foreach ( self::numbers( Value::flatten( $args ) ) as $i => $flow ) {
			$total += $flow / pow( 1 + $rate, $i + 1 );
		}

		return $total;
	}

	/**
	 * Join values without a separator.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Arguments.
	 * @return string
	 */
	public static function concat( array $args ): string {
		$out = '';
		foreach ( Value::flatten( $args ) as $item ) {
			$out = Functions::limit( $out . Value::to_string( $item ) );
		}

		return $out;
	}

	/**
	 * Numeric values of a flat list.
	 *
	 * @since 1.0.0
	 *
	 * @param array $items Items.
	 * @return float[]
	 */
	private static function numbers( array $items ): array {
		return array_map( array( Value::class, 'to_number' ), $items );
	}

	/**
	 * Values whose condition is true.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Values and conditions.
	 * @return array
	 */
	private static function matching( array $args ): array {
		$values     = Value::flatten( $args[0] );
		$conditions = Value::flatten( $args[1] );
		$out        = array();
		foreach ( $values as $i => $value ) {
			if ( Value::to_bool( $conditions[ $i ] ?? null ) ) {
				$out[] = $value;
			}
		}

		return $out;
	}

	/**
	 * Item by item products.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Lists.
	 * @return float[]
	 */
	private static function products( array $args ): array {
		$out = array();
		foreach ( $args as $n => $arg ) {
			$items = self::numbers( Value::flatten( $arg ) );
			if ( 0 === $n ) {
				$out = $items;
				continue;
			}
			foreach ( $out as $i => $value ) {
				$out[ $i ] = $value * ( $items[ $i ] ?? 0.0 );
			}
		}

		return $out;
	}

	/**
	 * Mean, 0 when empty.
	 *
	 * @since 1.0.0
	 *
	 * @param float[] $numbers Numbers.
	 * @return float
	 */
	private static function average( array $numbers ): float {
		return $numbers ? array_sum( $numbers ) / count( $numbers ) : 0.0;
	}

	/**
	 * Variance, 0 when there are too few values.
	 *
	 * @since 1.0.0
	 *
	 * @param float[] $numbers Numbers.
	 * @param int     $sample  1 for a sample, 0 for a population.
	 * @return float
	 */
	private static function variance( array $numbers, int $sample ): float {
		$count = count( $numbers );
		if ( $count <= $sample ) {
			return 0.0;
		}
		$mean  = self::average( $numbers );
		$total = 0.0;
		foreach ( $numbers as $number ) {
			$total += ( $number - $mean ) * ( $number - $mean );
		}

		return $total / ( $count - $sample );
	}

	/**
	 * Item at a 1-based position.
	 *
	 * @since 1.0.0
	 *
	 * @param array $items    Items.
	 * @param mixed $position Position.
	 * @return mixed
	 * @throws Formula_Error When out of range.
	 */
	private static function at( array $items, $position ) {
		$index = (int) Value::to_number( $position ) - 1;
		if ( ! isset( $items[ $index ] ) ) {
			throw new Formula_Error( 'Position out of range.' );
		}

		return $items[ $index ];
	}
}

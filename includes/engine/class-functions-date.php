<?php
/**
 * Date functions.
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
 * Date functions. All dates are wall-clock values in the site timezone.
 *
 * @since 1.0.0
 */
class Functions_Date {

	/**
	 * Most days stepped through by working-day functions.
	 *
	 * @since 1.0.0
	 */
	private const MAX_DAYS = 100000;

	/**
	 * Run a date function.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Name.
	 * @param array  $args Arguments.
	 * @param string $now  Current site time.
	 * @return mixed
	 * @throws Formula_Error On any error.
	 */
	public static function call( string $name, array $args, string $now ) {
		switch ( $name ) {
			case 'today':
				return Date_Value::parse( substr( $now, 0, 10 ) );
			case 'now':
				return Date_Value::parse( $now );
			case 'date':
				return Date_Value::from_parts( (int) Value::to_number( $args[0] ), (int) Value::to_number( $args[1] ), (int) Value::to_number( $args[2] ) );
			case 'networkdays':
				return self::network_days( $args );
			case 'workday':
				return self::work_day( $args );
		}

		$date = Date_Value::parse( $args[0] );
		$n    = isset( $args[1] ) ? (int) Value::to_number( $args[1] ) : 0;

		switch ( $name ) {
			case 'year':
				return (float) gmdate( 'Y', $date->ts );
			case 'month':
				return (float) gmdate( 'n', $date->ts );
			case 'day':
				return (float) gmdate( 'j', $date->ts );
			case 'hour':
				return (float) gmdate( 'G', $date->ts );
			case 'minute':
				return (float) gmdate( 'i', $date->ts );
			case 'second':
				return (float) gmdate( 's', $date->ts );
			case 'weekday':
				return (float) gmdate( 'N', $date->ts );
			case 'weeknum':
				return (float) gmdate( 'W', $date->ts );
			case 'quarter':
				return (float) intdiv( (int) gmdate( 'n', $date->ts ) + 2, 3 );
			case 'dayofyear':
				return (float) gmdate( 'z', $date->ts ) + 1;
			case 'is_weekend':
				return (int) gmdate( 'N', $date->ts ) > 5;
			case 'date_format':
				return $date->format( Value::to_string( $args[1] ) );
			case 'date_add':
				return self::add( $date, Value::to_number( $args[1] ), isset( $args[2] ) ? Value::to_string( $args[2] ) : 'days' );
			case 'date_diff':
				return self::diff( $date, Date_Value::parse( $args[1] ), isset( $args[2] ) ? Value::to_string( $args[2] ) : 'days' );
			case 'days':
				return (float) ( self::day_number( $date ) - self::day_number( Date_Value::parse( $args[1] ) ) );
			case 'age':
				$on = Date_Value::parse( isset( $args[1] ) && ! Value::is_blank( $args[1] ) ? $args[1] : substr( $now, 0, 10 ) );
				return self::diff( $date, $on, 'years' );
			case 'eomonth':
			case 'start_of_month':
				$year  = (int) gmdate( 'Y', $date->ts );
				$month = (int) gmdate( 'n', $date->ts ) + $n;
				return 'eomonth' === $name
					? Date_Value::from_parts( $year, $month + 1, 0 )
					: Date_Value::from_parts( $year, $month, 1 );
		}

		throw new Formula_Error( 'Unknown function.' );
	}

	/**
	 * Days since 1970-01-01.
	 *
	 * @since 1.0.0
	 *
	 * @param Date_Value $date Date.
	 * @return int
	 */
	private static function day_number( Date_Value $date ): int {
		return (int) floor( $date->ts / 86400 );
	}

	/**
	 * Normalise a unit name.
	 *
	 * @since 1.0.0
	 *
	 * @param string $unit Unit.
	 * @return string
	 * @throws Formula_Error On an unknown unit.
	 */
	private static function unit( string $unit ): string {
		$unit  = rtrim( strtolower( trim( $unit, " \n\r\t\f\v\x00" ) ), 's' );
		$units = array(
			'd'      => 'day',
			'day'    => 'day',
			'w'      => 'week',
			'week'   => 'week',
			'm'      => 'month',
			'month'  => 'month',
			'y'      => 'year',
			'year'   => 'year',
			'h'      => 'hour',
			'hour'   => 'hour',
			'minute' => 'minute',
			'second' => 'second',
		);
		if ( ! isset( $units[ $unit ] ) ) {
			throw new Formula_Error( 'Unknown date unit.' );
		}

		return $units[ $unit ];
	}

	/**
	 * Add to a date. Months and years keep to the end of a shorter month.
	 *
	 * @since 1.0.0
	 *
	 * @param Date_Value $date   Date.
	 * @param float      $amount Amount.
	 * @param string     $unit   Unit.
	 * @return Date_Value
	 * @throws Formula_Error When out of range.
	 */
	private static function add( Date_Value $date, float $amount, string $unit ): Date_Value {
		$unit = self::unit( $unit );
		if ( abs( $amount ) > 1000000000 ) {
			throw new Formula_Error( 'Date out of range.' );
		}
		$amount  = (int) $amount;
		$seconds = array(
			'week'   => 604800,
			'day'    => 86400,
			'hour'   => 3600,
			'minute' => 60,
			'second' => 1,
		);
		if ( isset( $seconds[ $unit ] ) ) {
			$kind = 'date' === $date->kind && $seconds[ $unit ] < 86400 ? 'datetime' : $date->kind;
			return new Date_Value( $date->ts + $amount * $seconds[ $unit ], $kind );
		}

		$months = 'year' === $unit ? $amount * 12 : $amount;
		$year   = (int) gmdate( 'Y', $date->ts );
		$month  = (int) gmdate( 'n', $date->ts ) + $months;
		$last   = (int) gmdate( 'j', Date_Value::from_parts( $year, $month + 1, 0 )->ts );

		return Date_Value::from_parts( $year, $month, min( $last, (int) gmdate( 'j', $date->ts ) ), (int) gmdate( 'G', $date->ts ), (int) gmdate( 'i', $date->ts ), (int) gmdate( 's', $date->ts ), $date->kind );
	}

	/**
	 * Whole units from one date to another.
	 *
	 * @since 1.0.0
	 *
	 * @param Date_Value $from From.
	 * @param Date_Value $to   To.
	 * @param string     $unit Unit.
	 * @return float
	 */
	private static function diff( Date_Value $from, Date_Value $to, string $unit ): float {
		$unit    = self::unit( $unit );
		$seconds = array(
			'week'   => 604800,
			'day'    => 86400,
			'hour'   => 3600,
			'minute' => 60,
			'second' => 1,
		);
		if ( isset( $seconds[ $unit ] ) ) {
			return (float) intdiv( $to->ts - $from->ts, $seconds[ $unit ] );
		}

		$sign = 1;
		if ( $to->ts < $from->ts ) {
			list( $from, $to ) = array( $to, $from );
			$sign              = -1;
		}
		$months = ( (int) gmdate( 'Y', $to->ts ) - (int) gmdate( 'Y', $from->ts ) ) * 12 + (int) gmdate( 'n', $to->ts ) - (int) gmdate( 'n', $from->ts );
		if ( gmdate( 'dHis', $to->ts ) < gmdate( 'dHis', $from->ts ) ) {
			--$months;
		}

		return (float) ( $sign * ( 'year' === $unit ? intdiv( $months, 12 ) : $months ) );
	}

	/**
	 * Holiday day numbers.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Holiday values.
	 * @return array<int, bool>
	 */
	private static function holidays( array $args ): array {
		$out = array();
		foreach ( Value::flatten( $args ) as $value ) {
			if ( ! Value::is_blank( $value ) ) {
				$out[ self::day_number( Date_Value::parse( $value ) ) ] = true;
			}
		}

		return $out;
	}

	/**
	 * Is a day number a working day?
	 *
	 * @since 1.0.0
	 *
	 * @param int   $day      Day number.
	 * @param array $holidays Holidays.
	 * @return bool
	 */
	private static function is_working( int $day, array $holidays ): bool {
		return (int) gmdate( 'N', $day * 86400 ) < 6 && ! isset( $holidays[ $day ] );
	}

	/**
	 * Working days between two dates, inclusive.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Start, end, holidays.
	 * @return float
	 * @throws Formula_Error When the range is too long.
	 */
	private static function network_days( array $args ): float {
		$start    = self::day_number( Date_Value::parse( $args[0] ) );
		$end      = self::day_number( Date_Value::parse( $args[1] ) );
		$holidays = self::holidays( array_slice( $args, 2 ) );
		if ( abs( $end - $start ) > self::MAX_DAYS ) {
			throw new Formula_Error( 'Date out of range.' );
		}
		$count = 0;
		$high  = max( $start, $end );
		for ( $day = min( $start, $end ); $day <= $high; $day++ ) {
			$count += self::is_working( $day, $holidays ) ? 1 : 0;
		}

		return (float) ( $end < $start ? -$count : $count );
	}

	/**
	 * The date a number of working days away.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args Start, days, holidays.
	 * @return Date_Value
	 * @throws Formula_Error When the range is too long.
	 */
	private static function work_day( array $args ): Date_Value {
		$day      = self::day_number( Date_Value::parse( $args[0] ) );
		$left     = (int) Value::to_number( $args[1] );
		$holidays = self::holidays( array_slice( $args, 2 ) );
		if ( abs( $left ) > self::MAX_DAYS ) {
			throw new Formula_Error( 'Date out of range.' );
		}
		$step = $left < 0 ? -1 : 1;
		$left = abs( $left );
		for ( $guard = 0; $left > 0 && $guard < 2 * self::MAX_DAYS; $guard++ ) {
			$day  += $step;
			$left -= self::is_working( $day, $holidays ) ? 1 : 0;
		}
		if ( $left > 0 ) {
			throw new Formula_Error( 'Date out of range.' );
		}

		return new Date_Value( $day * 86400 );
	}
}

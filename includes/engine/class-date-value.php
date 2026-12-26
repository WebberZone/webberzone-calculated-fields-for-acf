<?php
/**
 * Date value.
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
 * A wall-clock date and/or time in the site timezone, held as if it were UTC.
 *
 * @since 1.0.0
 */
class Date_Value {

	/**
	 * Seconds since 1970-01-01.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public int $ts;

	/**
	 * One of date, datetime or time.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public string $kind;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $ts   Timestamp.
	 * @param string $kind Kind.
	 * @throws Formula_Error When outside years 0001 to 9999.
	 */
	public function __construct( int $ts, string $kind = 'date' ) {
		if ( $ts < -62135596800 || $ts > 253402300799 ) {
			throw new Formula_Error( 'Date out of range.' );
		}
		$this->ts   = $ts;
		$this->kind = $kind;
	}

	/**
	 * Parse an ACF or ISO date, time or date-time.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return self
	 * @throws Formula_Error When the value is not a date.
	 */
	public static function parse( $value ): self {
		if ( $value instanceof self ) {
			return $value;
		}

		$text = Value::to_string( $value );

		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})$/', $text, $m ) || preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{1,2}):(\d{2})(?::(\d{2}))?)?$/', $text, $m ) ) {
			if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
				throw new Formula_Error( 'Invalid date.' );
			}
			return self::from_parts( (int) $m[1], (int) $m[2], (int) $m[3], (int) ( $m[4] ?? 0 ), (int) ( $m[5] ?? 0 ), (int) ( $m[6] ?? 0 ), isset( $m[4] ) ? 'datetime' : 'date' );
		}
		if ( preg_match( '/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $text, $m ) ) {
			return self::from_parts( 1970, 1, 1, (int) $m[1], (int) $m[2], (int) ( $m[3] ?? 0 ), 'time' );
		}

		throw new Formula_Error( 'Not a date.' );
	}

	/**
	 * Build from calendar parts; out-of-range parts roll over.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $year   Year.
	 * @param int    $month  Month.
	 * @param int    $day    Day.
	 * @param int    $hour   Hour.
	 * @param int    $minute Minute.
	 * @param int    $second Second.
	 * @param string $kind   Kind.
	 * @return self
	 * @throws Formula_Error When a part is out of range.
	 */
	public static function from_parts( int $year, int $month, int $day, int $hour = 0, int $minute = 0, int $second = 0, string $kind = 'date' ): self {
		foreach ( array( $year, $month, $day, $hour, $minute, $second ) as $part ) {
			if ( abs( $part ) > 1000000 ) {
				throw new Formula_Error( 'Date out of range.' );
			}
		}
		$date = ( new \DateTimeImmutable( '1970-01-01 00:00:00', new \DateTimeZone( 'UTC' ) ) )
			->setDate( $year, $month, $day )
			->setTime( $hour, $minute, $second );

		return new self( $date->getTimestamp(), $kind );
	}

	/**
	 * Format with a subset of PHP date characters.
	 *
	 * @since 1.0.0
	 *
	 * @param string $format Format.
	 * @return string
	 */
	public function format( string $format ): string {
		$allowed = 'dDjlNwzWFmMntLYyaAgGhHis';
		$out     = '';
		$length  = strlen( $format );
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $format[ $i ];
			if ( '\\' === $char && $i + 1 < $length ) {
				$out .= $format[ ++$i ];
			} else {
				$out .= false !== strpos( $allowed, $char ) ? gmdate( $char, $this->ts ) : $char;
			}
		}

		return $out;
	}

	/**
	 * ISO style text.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public function __toString(): string {
		$formats = array(
			'date'     => 'Y-m-d',
			'datetime' => 'Y-m-d H:i:s',
			'time'     => 'H:i:s',
		);

		return gmdate( $formats[ $this->kind ], $this->ts );
	}
}

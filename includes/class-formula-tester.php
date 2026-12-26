<?php
/**
 * Formula tester.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

use WebberZone\Calculated_Fields\ACF\Calculator;
use WebberZone\Calculated_Fields\Engine\Date_Value;
use WebberZone\Calculated_Fields\Engine\Evaluator;
use WebberZone\Calculated_Fields\Engine\Formula_Error;

/**
 * Tries a formula against typed sample values. Reads and stores nothing.
 *
 * @since 1.0.0
 */
class Formula_Tester {

	/**
	 * Evaluate a formula.
	 *
	 * @since 1.0.0
	 *
	 * @param string $formula Formula.
	 * @param string $values  A JSON object, or one "name = value" per line.
	 * @return array{valid: bool, result: string, message: string, position: int}
	 */
	public function run( string $formula, string $values ): array {
		$data = $this->values( $values );
		if ( null === $data ) {
			return $this->failure( __( 'The sample values could not be read.', 'webberzone-calculated-fields-for-acf' ), 0 );
		}
		try {
			$evaluator = new Evaluator( Calculator::functions(), null, current_time( 'mysql' ) );
			$result    = $evaluator->evaluate( $formula, $data );
		} catch ( Formula_Error $e ) {
			return $this->failure( Messages::translate( $e ), $e->position );
		} catch ( \Throwable $e ) {
			return $this->failure( $e->getMessage(), 0 );
		}

		return array(
			'valid'    => true,
			'result'   => $this->text( $result ),
			'message'  => '',
			'position' => 0,
		);
	}

	/**
	 * Read the sample values.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Text.
	 * @return array|null Null when unreadable.
	 */
	private function values( string $text ): ?array {
		$text = trim( $text, " \n\r\t\f\v\x00" );
		if ( '' === $text ) {
			return array();
		}
		if ( strlen( $text ) > 20000 ) {
			return null;
		}
		if ( '{' === $text[0] ) {
			$data = json_decode( $text, true, 20 );
			return is_array( $data ) ? $data : null;
		}
		$data = array();
		foreach ( (array) preg_split( '/\R/u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $line ) {
			$parts = explode( '=', (string) $line, 2 );
			if ( 2 !== count( $parts ) ) {
				return null;
			}
			$data[ trim( $parts[0], " \n\r\t\f\v\x00" ) ] = trim( $parts[1], " \n\r\t\f\v\x00" );
		}

		return $data;
	}

	/**
	 * Show a result.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $result Result.
	 * @return string
	 */
	private function text( $result ): string {
		if ( $result instanceof Date_Value ) {
			return (string) $result;
		}
		if ( is_array( $result ) ) {
			return implode( ', ', array_map( array( $this, 'text' ), $result ) );
		}
		if ( is_bool( $result ) ) {
			return $result ? '1' : '0';
		}

		return is_scalar( $result ) ? (string) $result : '';
	}

	/**
	 * An error result.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message  Message.
	 * @param int    $position Character position, 0 when unknown.
	 * @return array{valid: bool, result: string, message: string, position: int}
	 */
	private function failure( string $message, int $position ): array {
		return array(
			'valid'    => false,
			'result'   => '',
			'message'  => $message,
			'position' => $position,
		);
	}
}

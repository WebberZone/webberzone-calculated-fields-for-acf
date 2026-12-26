<?php
/**
 * Translated engine messages.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

use WebberZone\Calculated_Fields\Engine\Formula_Error;

/**
 * Translates the errors the engine raises, which itself has no WordPress calls.
 *
 * @since 1.0.0
 */
class Messages {

	/**
	 * Translated text of an error.
	 *
	 * @since 1.0.0
	 *
	 * @param Formula_Error $error Error.
	 * @return string
	 */
	public static function translate( Formula_Error $error ): string {
		$messages = array(
			'Formula is too long.'                     => __( 'Formula is too long.', 'webberzone-calculated-fields-for-acf' ),
			'Formula is empty.'                        => __( 'Formula is empty.', 'webberzone-calculated-fields-for-acf' ),
			'Formula is nested too deeply.'            => __( 'Formula is nested too deeply.', 'webberzone-calculated-fields-for-acf' ),
			'Formula ends unexpectedly.'               => __( 'Formula ends unexpectedly.', 'webberzone-calculated-fields-for-acf' ),
			'Unexpected character.'                    => __( 'Unexpected character.', 'webberzone-calculated-fields-for-acf' ),
			'Unexpected input.'                        => __( 'Unexpected input.', 'webberzone-calculated-fields-for-acf' ),
			/* translators: %s: Text found in the formula. */
			"Unexpected '%s'."                         => __( "Unexpected '%s'.", 'webberzone-calculated-fields-for-acf' ),
			"Expected ')'."                            => __( "Expected ')'.", 'webberzone-calculated-fields-for-acf' ),
			'Expected a field name.'                   => __( 'Expected a field name.', 'webberzone-calculated-fields-for-acf' ),
			/* translators: %s: Function name. */
			'Wrong number of arguments for %s().'      => __( 'Wrong number of arguments for %s().', 'webberzone-calculated-fields-for-acf' ),
			'A list cannot be used as a single value.' => __( 'A list cannot be used as a single value.', 'webberzone-calculated-fields-for-acf' ),
			'Choose index out of range.'               => __( 'Choose index out of range.', 'webberzone-calculated-fields-for-acf' ),
			'Date out of range.'                       => __( 'Date out of range.', 'webberzone-calculated-fields-for-acf' ),
			'Division by zero.'                        => __( 'Division by zero.', 'webberzone-calculated-fields-for-acf' ),
			'Formula takes too long to calculate.'     => __( 'Formula takes too long to calculate.', 'webberzone-calculated-fields-for-acf' ),
			'Invalid date.'                            => __( 'Invalid date.', 'webberzone-calculated-fields-for-acf' ),
			'Invalid formula.'                         => __( 'Invalid formula.', 'webberzone-calculated-fields-for-acf' ),
			'Not a date.'                              => __( 'Not a date.', 'webberzone-calculated-fields-for-acf' ),
			'Number is too large to write in words.'   => __( 'Number is too large to write in words.', 'webberzone-calculated-fields-for-acf' ),
			'Position out of range.'                   => __( 'Position out of range.', 'webberzone-calculated-fields-for-acf' ),
			'Result is not a number.'                  => __( 'Result is not a number.', 'webberzone-calculated-fields-for-acf' ),
			'Text is too long.'                        => __( 'Text is too long.', 'webberzone-calculated-fields-for-acf' ),
			'This only works inside a repeater row.'   => __( 'This only works inside a repeater row.', 'webberzone-calculated-fields-for-acf' ),
			'Too many dependent formulas.'             => __( 'Too many dependent formulas.', 'webberzone-calculated-fields-for-acf' ),
			'Unknown date unit.'                       => __( 'Unknown date unit.', 'webberzone-calculated-fields-for-acf' ),
			'Unknown function.'                        => __( 'Unknown function.', 'webberzone-calculated-fields-for-acf' ),
			'Unknown operator.'                        => __( 'Unknown operator.', 'webberzone-calculated-fields-for-acf' ),
			'label() needs a field name.'              => __( 'label() needs a field name.', 'webberzone-calculated-fields-for-acf' ),
		);
		$template = $messages[ $error->template ] ?? $error->template;

		return $error->values ? vsprintf( $template, $error->values ) : $template;
	}
}

<?php
/**
 * Formula error.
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
 * Error raised while parsing or evaluating a formula.
 *
 * @since 1.0.0
 */
class Formula_Error extends \Exception {

	/**
	 * Character position in the formula, starting at 1. Zero when unknown.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	public int $position;

	/**
	 * Untranslated message with %s placeholders.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public string $template;

	/**
	 * Placeholder values.
	 *
	 * @since 1.0.0
	 *
	 * @var string[]
	 */
	public array $values;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param string $template Message with %s placeholders.
	 * @param int    $position Position in the formula.
	 * @param string ...$values Placeholder values.
	 */
	public function __construct( string $template, int $position = 0, string ...$values ) {
		parent::__construct( $values ? vsprintf( $template, $values ) : $template );
		$this->template = $template;
		$this->values   = $values;
		$this->position = $position;
	}
}

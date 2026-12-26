<?php
/**
 * Formula cell.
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
 * One formula field instance inside a data tree.
 *
 * @since 1.0.0
 */
class Cell {

	/**
	 * Formula text.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public string $formula;

	/**
	 * ACF field type the result is converted to.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public string $type;

	/**
	 * Fixed decimal places.
	 *
	 * @since 1.0.0
	 *
	 * @var int|null
	 */
	public ?int $decimals;

	/**
	 * Full meta name of the value.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public string $name;

	/**
	 * Field definition, used by the adapter when writing.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	public array $field;

	/**
	 * Scope chain set by the evaluator.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	public array $chain = array();

	/**
	 * Whether the value has been calculated.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	public bool $done = false;

	/**
	 * Calculated value.
	 *
	 * @since 1.0.0
	 *
	 * @var mixed
	 */
	public $value = null;

	/**
	 * Error message from the last calculation, empty when none.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public string $error = '';

	/**
	 * Set when there is no result and the stored value must be kept.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	public bool $unavailable = false;

	/**
	 * The submitted or stored value, used when every input is blank.
	 *
	 * @since 1.0.0
	 *
	 * @var mixed
	 */
	public $current = '';

	/**
	 * Set when every input was blank, so the current value stands and nothing is written.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	public bool $kept = false;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param string   $formula  Formula.
	 * @param string   $type     Field type.
	 * @param int|null $decimals Decimal places.
	 * @param string   $name     Meta name.
	 * @param array    $field    Field definition.
	 */
	public function __construct( string $formula, string $type = 'number', ?int $decimals = null, string $name = '', array $field = array() ) {
		$this->formula  = $formula;
		$this->type     = $type;
		$this->decimals = $decimals;
		$this->name     = $name;
		$this->field    = $field;
	}
}

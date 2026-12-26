<?php
/**
 * Unavailable input.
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
 * An input or resource is unavailable, so there is no result: the stored value must be kept.
 *
 * @since 1.0.0
 */
class Unavailable extends Formula_Error {
}

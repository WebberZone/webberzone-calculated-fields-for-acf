<?php
/**
 * Resolver for data outside the current record.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data, escaped where it is shown.

namespace WebberZone\Calculated_Fields\Engine;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Supplies cross-post, option, current-post and choice label values. The base class knows none.
 *
 * @since 1.0.0
 */
class Resolver {

	/**
	 * Follow related posts.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $ids    Post ID or list of post IDs.
	 * @param string $member Field name or post property.
	 * @return mixed
	 * @throws Formula_Error When unsupported.
	 */
	public function follow( $ids, string $member ) {
		unset( $ids );
		throw new Formula_Error( "Cannot follow '%s' here.", 0, $member );
	}

	/**
	 * A property of the current post.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Property.
	 * @return mixed
	 * @throws Formula_Error When unsupported.
	 */
	public function post( string $name ) {
		throw new Formula_Error( "Unknown name '%s'.", 0, 'post.' . $name );
	}

	/**
	 * An ACF options page value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Field name.
	 * @return mixed
	 * @throws Formula_Error When unsupported.
	 */
	public function option( string $name ) {
		throw new Formula_Error( "Unknown name '%s'.", 0, 'option.' . $name );
	}

	/**
	 * Label of a choice field value.
	 *
	 * @since 1.0.0
	 *
	 * @param string $field Field name.
	 * @param mixed  $value Value.
	 * @return string
	 */
	public function label( string $field, $value ): string {
		unset( $field );
		return Value::to_string( $value );
	}
}

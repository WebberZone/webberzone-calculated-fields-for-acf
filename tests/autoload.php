<?php
/**
 * Load the engine without WordPress.
 *
 * @package WebberZone_Calculated_Fields
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'WebberZone\\Calculated_Fields\\Engine\\';
		if ( 0 === strpos( $class_name, $prefix ) ) {
			require dirname( __DIR__ ) . '/includes/engine/class-' . strtolower( str_replace( '_', '-', substr( $class_name, strlen( $prefix ) ) ) ) . '.php';
		}
	}
);

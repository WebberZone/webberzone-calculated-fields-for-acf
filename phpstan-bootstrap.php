<?php
/**
 * PHPStan bootstrap: constants, and the parts of ACF this plugin calls.
 *
 * @package WebberZone_Calculated_Fields
 */

// phpcs:disable

class WP_CLI {
	public static function add_command( $name, $callable, $args = array() ) {
	}
	public static function log( $message ) {
	}
	public static function warning( $message ) {
	}
	public static function success( $message ) {
	}
	/** @return never */
	public static function error( $message ) {
		exit( 1 );
	}
	/** @return never */
	public static function halt( $code ) {
		exit( $code );
	}
}

defined( 'WZCF_VERSION' ) || define( 'WZCF_VERSION', '0.0.0' );
defined( 'WZCF_PLUGIN_FILE' ) || define( 'WZCF_PLUGIN_FILE', '' );
defined( 'WZCF_PLUGIN_DIR' ) || define( 'WZCF_PLUGIN_DIR', '' );
defined( 'WZCF_PLUGIN_URL' ) || define( 'WZCF_PLUGIN_URL', '' );

function acf_get_field( $id = 0 ) {
	return array();
}
function acf_get_fields( $parent ) {
	return array();
}
function acf_get_field_group( $id = 0 ) {
	return array();
}
function acf_get_field_groups( $filter = array() ) {
	return array();
}
function acf_get_options_pages() {
	return array();
}
function acf_decode_post_id( $post_id = 0 ) {
	return array( 'type' => 'post', 'id' => 0 );
}
function acf_get_metadata_by_field( $post_id = 0, $field = array(), bool $hidden = false ) {
	return null;
}
function acf_update_value( $value, $post_id, $field ) {
	return true;
}
function acf_flush_value_cache( $post_id = 0, $field_name = '' ) {
}
function acf_get_setting( $name, $value = null ) {
	return 'manage_options';
}
function acf_get_store( $name = '' ) {
	return new class() {
		public function reset() {
		}
	};
}
function acf_render_field_setting( $field, $setting, $global_setting = false ) {
}

if ( ! function_exists( 'WP_CLI\\Utils\\wp_clear_object_cache' ) ) {
	require __DIR__ . '/tests/phpstan-wp-cli-utils.php';
}

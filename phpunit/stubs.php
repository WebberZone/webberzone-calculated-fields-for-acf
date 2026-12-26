<?php
/**
 * The parts of WordPress and ACF the adapters call, following ACF 6.8's write order.
 *
 * @package WebberZone_Calculated_Fields
 */

define( 'WZCF_PLUGIN_DIR', dirname( __DIR__ ) . '/' );

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'WebberZone\\Calculated_Fields\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$parts = explode( '\\', strtolower( str_replace( '_', '-', substr( $class_name, strlen( $prefix ) ) ) ) );
		$file  = 'class-' . array_pop( $parts ) . '.php';
		$path  = WZCF_PLUGIN_DIR . 'includes/' . ( $parts ? implode( '/', $parts ) . '/' : '' ) . $file;
		if ( is_readable( $path ) ) {
			require $path;
		}
	}
);

class WP_Post {
	public $ID;
	public $post_password = '';
	public function __construct( $id ) {
		$this->ID = $id;
	}
}

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
	$GLOBALS['wz_hooks'][ $hook ][ $priority ][] = array( $callback, $args );
	ksort( $GLOBALS['wz_hooks'][ $hook ] );
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
	add_filter( $hook, $callback, $priority, $args );
}
function apply_filters( $hook, $value, ...$rest ) {
	foreach ( $GLOBALS['wz_hooks'][ $hook ] ?? array() as $list ) {
		foreach ( $list as list( $callback, $args ) ) {
			$value = $callback( ...array_slice( array_merge( array( $value ), $rest ), 0, $args ) );
		}
	}
	return $value;
}
function do_action( $hook, ...$values ) {
	foreach ( $GLOBALS['wz_hooks'][ $hook ] ?? array() as $list ) {
		foreach ( $list as list( $callback, $args ) ) {
			$callback( ...array_slice( $values, 0, $args ) );
		}
	}
}
function current_time() {
	return '2026-12-25 10:00:00';
}
function get_current_blog_id() {
	return 1;
}
function is_multisite() {
	return false;
}
function wp_slash( $value ) {
	return is_string( $value ) ? addslashes( $value ) : ( is_array( $value ) ? array_map( 'wp_slash', $value ) : $value );
}
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : ( is_array( $value ) ? array_map( 'wp_unslash', $value ) : $value );
}
function wp_is_post_revision() {
	return false;
}
function get_post( $id ) {
	return new WP_Post( $id );
}
function is_post_publicly_viewable( $post ) {
	return ! in_array( $post->ID, $GLOBALS['wz_private'] ?? array(), true );
}
function current_user_can( $capability = '' ) {
	return in_array( $capability, $GLOBALS['wz_caps'] ?? array(), true );
}
function __( $text ) {
	return $text;
}
function acf_get_setting() {
	return 'manage_options';
}

function acf_get_field_groups() {
	return array(
		array(
			'key'    => 'group_1',
			'title'  => 'G',
			'active' => true,
		),
	);
}
function acf_get_fields() {
	return $GLOBALS['wz_fields'];
}
function acf_get_field( $key ) {
	foreach ( $GLOBALS['wz_fields'] as $field ) {
		if ( $field['key'] === $key ) {
			return $field;
		}
	}
	return false;
}
function acf_get_field_group() {
	return false;
}
function acf_decode_post_id( $post_id ) {
	return array(
		'type' => 'post',
		'id'   => (int) $post_id,
	);
}
function get_metadata( $type, $id ) {
	$out = array();
	foreach ( $GLOBALS['wz_meta'][ $id ] ?? array() as $name => $value ) {
		$out[ $name ] = array( $value );
	}
	return $out;
}
function acf_get_metadata_by_field( $post_id, $field, $hidden = false ) {
	return $GLOBALS['wz_meta'][ $post_id ][ ( $hidden ? '_' : '' ) . $field['name'] ] ?? null;
}
function acf_update_metadata_by_field( $post_id, $field, $value, $hidden = false ) {
	apply_filters( 'acf/pre_update_metadata', null, $post_id, $field['name'], $value, $hidden );
	if ( $hidden ) {
		$GLOBALS['wz_meta'][ $post_id ][ '_' . $field['name'] ] = $field['key'];
		return;
	}
	$value = wp_unslash( $value );
	$GLOBALS['wz_meta'][ $post_id ][ $field['name'] ] = is_scalar( $value ) ? (string) $value : $value;
	$GLOBALS['wz_writes'][]                           = $field['name'];
}
function acf_update_value( $value, $post_id, $field ) {
	$value = apply_filters( 'acf/update_value', $value, $post_id, $field );
	if ( null === $value ) {
		do_action( 'acf/delete_value', $post_id, $field['name'], $field );
		foreach ( array( false, true ) as $hidden ) {
			apply_filters( 'acf/pre_delete_metadata', null, $post_id, $field['name'], $hidden );
			unset( $GLOBALS['wz_meta'][ $post_id ][ ( $hidden ? '_' : '' ) . $field['name'] ] );
		}
		return;
	}
	acf_update_metadata_by_field( $post_id, $field, $value );
	acf_update_metadata_by_field( $post_id, $field, $field['key'], true );
}
function acf_flush_value_cache() {
}

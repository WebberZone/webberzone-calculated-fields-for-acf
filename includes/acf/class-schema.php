<?php
/**
 * Field definitions.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\ACF;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Finds the field definitions that apply to a post, term, user or options page.
 *
 * @since 1.0.0
 */
class Schema {

	/**
	 * Whether any formula exists, per site.
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, bool>
	 */
	private static array $has_formulas = array();

	/**
	 * The formula on a field.
	 *
	 * @since 1.0.0
	 *
	 * @param array $field Field.
	 * @return string
	 */
	public static function formula( array $field ): string {
		return isset( $field['formula'] ) && is_string( $field['formula'] ) ? trim( $field['formula'], " \n\r\t\f\v\x00" ) : '';
	}

	/**
	 * Does any active field group use a formula?
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function has_formulas(): bool {
		$blog = get_current_blog_id();
		if ( ! isset( self::$has_formulas[ $blog ] ) ) {
			$found = false;
			foreach ( acf_get_field_groups() as $group ) {
				if ( ! empty( $group['active'] ) && self::contains_formula( (array) acf_get_fields( $group ) ) ) {
					$found = true;
					break;
				}
			}
			self::$has_formulas[ $blog ] = $found;
		}

		return self::$has_formulas[ $blog ];
	}

	/**
	 * Does a set of fields, at any depth, use a formula?
	 *
	 * @since 1.0.0
	 *
	 * @param array $fields Fields.
	 * @return bool
	 */
	public static function contains_formula( array $fields ): bool {
		foreach ( $fields as $field ) {
			if ( '' !== self::formula( $field ) ) {
				return true;
			}
			if ( ! empty( $field['sub_fields'] ) && self::contains_formula( $field['sub_fields'] ) ) {
				return true;
			}
			foreach ( $field['layouts'] ?? array() as $layout ) {
				if ( self::contains_formula( $layout['sub_fields'] ?? array() ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Top-level fields for an object, one per name.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id   ACF post ID.
	 * @param string[]   $submitted     Submitted top-level field keys.
	 * @param bool       $location_only Ignore submitted and stored keys.
	 * @return array[]
	 */
	public static function fields_for( $post_id, array $submitted = array(), bool $location_only = false ): array {
		$groups = array();
		foreach ( self::location_groups( $post_id ) as $group ) {
			$groups[ $group['key'] ] = $group;
		}
		foreach ( $location_only ? array() : $submitted as $key ) {
			$field = acf_get_field( $key );
			$group = $field ? acf_get_field_group( $field['parent'] ) : false;
			if ( $group && ! empty( $group['active'] ) ) {
				$groups[ $group['key'] ] = $group;
			}
		}

		// A cloned field is stored under its original key; its source group does not apply here.
		$supplied = array();
		foreach ( $groups as $group ) {
			self::keys( (array) acf_get_fields( $group ), $supplied );
		}
		foreach ( $location_only ? array() : self::stored_keys( $post_id ) as $key ) {
			if ( isset( $supplied[ $key ] ) ) {
				continue;
			}
			$field = acf_get_field( $key );
			$group = $field ? acf_get_field_group( $field['parent'] ) : false;
			if ( $group && ! empty( $group['active'] ) ) {
				$groups[ $group['key'] ] = $group;
			}
		}

		$fields = array();
		foreach ( $groups as $group ) {
			foreach ( (array) acf_get_fields( $group ) as $field ) {
				if ( '' !== (string) $field['name'] && ! isset( $fields[ $field['name'] ] ) ) {
					$fields[ $field['name'] ] = $field;
				}
			}
		}

		return array_values( $fields );
	}

	/**
	 * Collect keys, original and cloned, at every depth.
	 *
	 * @since 1.0.0
	 *
	 * @param array $fields Fields.
	 * @param array $keys   Keys as array keys.
	 */
	private static function keys( array $fields, array &$keys ): void {
		foreach ( $fields as $field ) {
			$keys[ $field['key'] ] = true;
			if ( ! empty( $field['__key'] ) ) {
				$keys[ $field['__key'] ] = true;
			}
			self::keys( $field['sub_fields'] ?? array(), $keys );
			foreach ( $field['layouts'] ?? array() as $layout ) {
				self::keys( $layout['sub_fields'] ?? array(), $keys );
			}
		}
	}

	/**
	 * Field groups whose location rules match.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 * @return array[]
	 */
	private static function location_groups( $post_id ): array {
		$decoded = acf_decode_post_id( $post_id );

		if ( 'post' === $decoded['type'] ) {
			return acf_get_field_groups( array( 'post_id' => $decoded['id'] ) );
		}
		if ( 'term' === $decoded['type'] ) {
			$term = get_term( (int) $decoded['id'] );
			return $term instanceof \WP_Term ? acf_get_field_groups( array( 'taxonomy' => $term->taxonomy ) ) : array();
		}
		if ( 'user' === $decoded['type'] ) {
			return acf_get_field_groups(
				array(
					'user_id'   => $decoded['id'],
					'user_form' => 'edit',
				)
			);
		}

		$groups = array();
		if ( 'option' === $decoded['type'] && function_exists( 'acf_get_options_pages' ) ) {
			foreach ( (array) acf_get_options_pages() as $page ) {
				if ( (string) $page['post_id'] === (string) $post_id ) {
					$groups = array_merge( $groups, acf_get_field_groups( array( 'options_page' => $page['menu_slug'] ) ) );
				}
			}
		}

		return $groups;
	}

	/**
	 * Field keys referenced by stored values.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 * @return string[]
	 */
	private static function stored_keys( $post_id ): array {
		$decoded = acf_decode_post_id( $post_id );
		if ( ! in_array( $decoded['type'], array( 'post', 'term', 'user' ), true ) || ! $decoded['id'] ) {
			return array();
		}

		$keys = array();
		foreach ( (array) get_metadata( $decoded['type'], (int) $decoded['id'] ) as $name => $values ) {
			$value = is_array( $values ) ? reset( $values ) : '';
			if ( '_' === substr( (string) $name, 0, 1 ) && is_string( $value ) && 0 === strpos( $value, 'field_' ) ) {
				$keys[ $value ] = $value;
			}
		}

		return array_values( $keys );
	}
}

<?php
/**
 * Field settings in the field group editor.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\Admin;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Adds the Formula, Read only and Decimals settings to every field type.
 *
 * @since 1.0.0
 */
class Field_Settings {

	/**
	 * Register hooks.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'acf/render_field_settings', array( $this, 'render' ) );
		add_action( 'acf/field_group/admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Output the settings.
	 *
	 * @since 1.0.0
	 *
	 * @param array $field Field.
	 */
	public function render( $field ): void {
		acf_render_field_setting(
			$field,
			array(
				'label'        => __( 'Formula', 'webberzone-calculated-fields-for-acf' ),
				'instructions' => __( 'Refer to other fields by their field name, for example: quantity * price', 'webberzone-calculated-fields-for-acf' )
					. ' <a href="' . esc_url( Admin_Page::url( 'wzcf-reference' ) ) . '" target="_blank">' . esc_html__( 'Functions and operators', 'webberzone-calculated-fields-for-acf' ) . '</a>',
				'name'         => 'formula',
				'type'         => 'textarea',
				'rows'         => 2,
			),
			true
		);
		acf_render_field_setting(
			$field,
			array(
				'label'        => __( 'Read only', 'webberzone-calculated-fields-for-acf' ),
				'instructions' => __( 'Make this field read only', 'webberzone-calculated-fields-for-acf' ),
				'name'         => 'readonly',
				'type'         => 'true_false',
				'ui'           => 1,
			),
			true
		);
		acf_render_field_setting(
			$field,
			array(
				'label'        => __( 'Decimals', 'webberzone-calculated-fields-for-acf' ),
				'instructions' => __( 'Round the formula result to this many places. Leave empty for no rounding.', 'webberzone-calculated-fields-for-acf' ),
				'name'         => 'formula_decimals',
				'type'         => 'number',
				'min'          => 0,
				'max'          => 15,
				'step'         => 1,
			),
			true
		);
	}

	/**
	 * Live validation in the field group editor.
	 *
	 * @since 1.0.0
	 */
	public function enqueue(): void {
		wp_enqueue_script( 'wzcf-admin', WZCF_PLUGIN_URL . 'assets/js/admin.js', array( 'wp-api-fetch' ), WZCF_VERSION, true );
		wp_enqueue_style( 'wzcf', WZCF_PLUGIN_URL . 'assets/css/wzcf.css', array(), WZCF_VERSION );
	}
}

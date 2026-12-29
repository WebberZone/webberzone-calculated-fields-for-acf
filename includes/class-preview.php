<?php
/**
 * Instant previews in forms.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

use WebberZone\Calculated_Fields\ACF\Calculator;
use WebberZone\Calculated_Fields\ACF\Schema;
use WebberZone\Calculated_Fields\Engine\Formula_Error;
use WebberZone\Calculated_Fields\Engine\Parser;

/**
 * Sends the syntax trees of rendered formula fields to the browser and applies read only.
 *
 * @since 1.0.0
 */
class Preview {

	/**
	 * Register hooks.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_filter( 'acf/prepare_field', array( $this, 'prepare_field' ), 20 );
		add_action( 'acf/input/admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Annotate a field about to be rendered.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $field Field, false when hidden.
	 * @return mixed
	 */
	public function prepare_field( $field ) {
		if ( ! is_array( $field ) ) {
			return $field;
		}
		$classes = array();

		if ( 'clone' === $field['type'] ) {
			$bare = array();
			foreach ( $field['sub_fields'] ?? array() as $sub_field ) {
				if ( (string) ( $sub_field['_name'] ?? '' ) === (string) $sub_field['name'] ) {
					$bare[] = $sub_field['name'];
				}
			}
			if ( $bare ) {
				$field['wrapper']['data-wzcf-bare'] = (string) wp_json_encode( $bare );
			}
		}

		if ( ! empty( $field['readonly'] ) ) {
			$classes[]         = 'wzcf-readonly';
			$field['readonly'] = 1;
		}

		$formula = Schema::formula( $field );
		if ( '' !== $formula ) {
			try {
				$ast = ( new Parser( Calculator::functions() ) )->parse( $formula );
			} catch ( Formula_Error $e ) {
				$ast = null;
			}
			$field['wrapper']['data-wzcf'] = (string) wp_json_encode(
				array(
					'ast'      => $ast,
					'type'     => $field['type'],
					'decimals' => isset( $field['formula_decimals'] ) && is_numeric( $field['formula_decimals'] ) ? (int) $field['formula_decimals'] : null,
				)
			);
		}

		if ( $classes ) {
			$field['wrapper']['class'] = implode( ' ', array_filter( array_merge( array( $field['wrapper']['class'] ?? '' ), $classes ) ) );
		}

		return $field;
	}

	/**
	 * Load the preview scripts wherever ACF loads its inputs.
	 *
	 * @since 1.0.0
	 */
	public function enqueue(): void {
		wp_enqueue_script( 'wzcf-engine', WZCF_PLUGIN_URL . 'assets/js/engine.js', array(), WZCF_VERSION, true );
		wp_enqueue_script( 'wzcf-preview', WZCF_PLUGIN_URL . 'assets/js/editor-preview.js', array( 'wzcf-engine', 'jquery', 'acf-input' ), WZCF_VERSION, true );
		wp_enqueue_style( 'wzcf', WZCF_PLUGIN_URL . 'assets/css/wzcf.css', array(), WZCF_VERSION );
		wp_localize_script(
			'wzcf-preview',
			'wzcfPreview',
			array(
				'offset'  => (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ),
				'url'     => is_user_logged_in() ? esc_url_raw( rest_url( 'wzcf/v1/preview' ) ) : '',
				'nonce'   => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
				'pending' => __( 'Calculated on save', 'webberzone-calculated-fields-for-acf' ),
			)
		);
	}
}

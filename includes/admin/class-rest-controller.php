<?php
/**
 * REST routes.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\Admin;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

use WebberZone\Calculated_Fields\ACF\Calculator;
use WebberZone\Calculated_Fields\Engine\Formula_Error;
use WebberZone\Calculated_Fields\Engine\Parser;
use WebberZone\Calculated_Fields\Messages;

/**
 * Formula validation and server-side previews. Neither writes anything.
 *
 * @since 1.0.0
 */
class Rest_Controller {

	/**
	 * Register hooks.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @since 1.0.0
	 */
	public function routes(): void {
		register_rest_route(
			'wzcf/v1',
			'/validate',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'validate' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'formula' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			'wzcf/v1',
			'/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => array( $this, 'can_preview' ),
				'args'                => array(
					'post_id' => array(
						'type'     => array( 'string', 'integer' ),
						'required' => true,
					),
					'acf'     => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * May the user manage field groups?
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( acf_get_setting( 'capability' ) );
	}

	/**
	 * May the user edit the object being previewed?
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	public function can_preview( $request ): bool {
		$post_id = (string) $request['post_id'];
		if ( ! preg_match( '/^(?:\d+|(?:user|term)_\d+|options(?:_[\w-]+)?)$/', $post_id ) ) {
			return false;
		}
		$decoded = acf_decode_post_id( $post_id );

		switch ( $decoded['type'] ) {
			case 'post':
				return current_user_can( 'edit_post', (int) $decoded['id'] );
			case 'user':
				return current_user_can( 'edit_user', (int) $decoded['id'] );
			case 'term':
				return current_user_can( 'edit_term', (int) $decoded['id'] );
			case 'option':
				return current_user_can( 'manage_options' );
		}

		return false;
	}

	/**
	 * Check a formula's syntax.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function validate( $request ): array {
		try {
			( new Parser( Calculator::functions() ) )->parse( (string) $request['formula'] );
		} catch ( Formula_Error $e ) {
			$message = Messages::translate( $e );
			if ( $e->position ) {
				/* translators: 1: Error message, 2: Character position. */
				$message = sprintf( __( '%1$s (at character %2$d)', 'webberzone-calculated-fields-for-acf' ), $message, $e->position );
			}
			return array(
				'valid'    => false,
				'message'  => $message,
				'position' => $e->position,
			);
		}

		return array(
			'valid'    => true,
			'message'  => '',
			'position' => 0,
		);
	}

	/**
	 * Calculate submitted values without storing them.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function preview( $request ): array {
		$post_id = (string) $request['post_id'];
		$post_id = ctype_digit( $post_id ) ? (int) $post_id : $post_id;
		$values  = array();
		$inputs  = array();
		foreach ( Calculator::calculate( $post_id, (array) $request['acf'], true, true ) as $cell ) {
			if ( $cell->unavailable ) {
				continue;
			}
			$values[ $cell->name ] = $cell->value;
			if ( ! empty( $cell->field['wzcf_input'] ) ) {
				$inputs[ $cell->field['wzcf_input'] ] = $cell->value;
			}
		}

		return array(
			'values' => (object) $values,
			'inputs' => (object) $inputs,
		);
	}
}

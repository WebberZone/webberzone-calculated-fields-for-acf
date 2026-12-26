<?php
/**
 * REST routes of the admin screen.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\Admin;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

use WebberZone\Calculated_Fields\Formula_Tester;
use WebberZone\Calculated_Fields\Site_Check;

/**
 * The formula tester and site check. Both only read, and both work while the old plugin is active.
 *
 * @since 1.0.0
 */
class Tools_Controller {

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
		$text = array(
			'type'     => 'string',
			'required' => true,
		);
		$this->route(
			'test',
			'test',
			array(
				'formula' => $text,
				'values'  => $text,
			)
		);
		$this->route( 'check/lint', 'lint', array() );
		$this->route(
			'check/batch',
			'batch',
			array(
				'offset' => array(
					'type'    => 'integer',
					'default' => 0,
					'minimum' => 0,
				),
			)
		);
	}

	/**
	 * Register one route.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path   Path.
	 * @param string $method Method of this class.
	 * @param array  $args   Arguments.
	 */
	private function route( string $path, string $method, array $args ): void {
		register_rest_route(
			'wzcf/v1',
			'/' . $path,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, $method ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => $args,
			)
		);
	}

	/**
	 * May the user manage field groups? The REST API checks the nonce.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( acf_get_setting( 'capability' ) );
	}

	/**
	 * Try a formula.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function test( $request ): array {
		return ( new Formula_Tester() )->run( (string) $request['formula'], (string) $request['values'] );
	}

	/**
	 * Check every formula.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function lint(): array {
		return ( new Site_Check() )->lint();
	}

	/**
	 * Compare the next objects.
	 *
	 * @since 1.0.0
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array
	 */
	public function batch( $request ): array {
		$check = new Site_Check();

		return $check->batch( $check->object_ids( '' ), (int) $request['offset'] );
	}
}

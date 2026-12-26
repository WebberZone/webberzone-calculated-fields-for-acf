<?php
/**
 * Admin screen and plugin row links.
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

/**
 * The "Calculated Fields" screen under the ACF menu.
 *
 * @since 1.0.0
 */
class Admin_Page {

	/**
	 * Page slug.
	 *
	 * @since 1.0.0
	 */
	public const SLUG = 'wzcf';

	/**
	 * Address of the screen.
	 *
	 * @since 1.0.0
	 *
	 * @param string $anchor Section.
	 * @return string
	 */
	public static function url( string $anchor = '' ): string {
		return admin_url( 'edit.php?post_type=acf-field-group&page=' . self::SLUG ) . ( $anchor ? '#' . $anchor : '' );
	}

	/**
	 * Register hooks.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_filter( 'plugin_action_links_' . plugin_basename( WZCF_PLUGIN_FILE ), array( $this, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'row_meta' ), 11, 2 );
	}

	/**
	 * Add the screen.
	 *
	 * @since 1.0.0
	 */
	public function menu(): void {
		$hook = add_submenu_page(
			'edit.php?post_type=acf-field-group',
			__( 'Calculated Fields', 'webberzone-calculated-fields-for-acf' ),
			__( 'Calculated Fields', 'webberzone-calculated-fields-for-acf' ),
			acf_get_setting( 'capability' ),
			self::SLUG,
			array( $this, 'render' )
		);
		if ( $hook ) {
			add_action( 'load-' . $hook, array( $this, 'load' ) );
		}
	}

	/**
	 * Load assets on the screen only.
	 *
	 * @since 1.0.0
	 */
	public function load(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue assets.
	 *
	 * @since 1.0.0
	 */
	public function enqueue(): void {
		wp_enqueue_style( 'wzcf', WZCF_PLUGIN_URL . 'assets/css/wzcf.css', array(), WZCF_VERSION );
		wp_enqueue_script( 'wzcf-tools', WZCF_PLUGIN_URL . 'assets/js/tools.js', array( 'wp-api-fetch' ), WZCF_VERSION, true );
		wp_localize_script(
			'wzcf-tools',
			'wzcfTools',
			array(
				'result'      => __( 'Result:', 'webberzone-calculated-fields-for-acf' ),
				/* translators: %s: Character position. */
				'position'    => __( 'at character %s', 'webberzone-calculated-fields-for-acf' ),
				'failed'      => __( 'The request failed. Reload the page and try again.', 'webberzone-calculated-fields-for-acf' ),
				/* translators: 1: Formula fields, 2: Problems. */
				'lint'        => __( '%1$s formula field(s), %2$s problem(s).', 'webberzone-calculated-fields-for-acf' ),
				/* translators: 1: Objects compared, 2: Total objects, 3: Differences. */
				'progress'    => __( '%1$s of %2$s compared, %3$s value(s) differ.', 'webberzone-calculated-fields-for-acf' ),
				'done'        => __( 'Check complete. Nothing was changed.', 'webberzone-calculated-fields-for-acf' ),
				'noise'       => __( '(float precision only)', 'webberzone-calculated-fields-for-acf' ),
				'unavailable' => __( 'Could not be calculated:', 'webberzone-calculated-fields-for-acf' ),
			)
		);
	}

	/**
	 * Output the screen.
	 *
	 * @since 1.0.0
	 */
	public function render(): void {
		if ( ! current_user_can( acf_get_setting( 'capability' ) ) ) {
			return;
		}
		$strings   = require WZCF_PLUGIN_DIR . 'includes/admin/reference-strings.php';
		$functions = Calculator::functions();
		require WZCF_PLUGIN_DIR . 'includes/admin/views/page.php';
	}

	/**
	 * Link to the screen from the plugins list.
	 *
	 * @since 1.0.0
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ): array {
		return array_merge(
			array( 'wzcf' => '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Formulas', 'webberzone-calculated-fields-for-acf' ) . '</a>' ),
			(array) $links
		);
	}

	/**
	 * Documentation and support links.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $links Links.
	 * @param string $file  Plugin file.
	 * @return array
	 */
	public function row_meta( $links, $file ): array {
		if ( plugin_basename( WZCF_PLUGIN_FILE ) !== $file ) {
			return (array) $links;
		}

		return array_merge(
			(array) $links,
			array(
				'wzcf-docs'    => '<a href="https://webberzone.github.io/webberzone-calculated-fields-for-acf/">' . esc_html__( 'Documentation', 'webberzone-calculated-fields-for-acf' ) . '</a>',
				'wzcf-support' => '<a href="https://webberzone.com/support/">' . esc_html__( 'Support', 'webberzone-calculated-fields-for-acf' ) . '</a>',
			)
		);
	}
}

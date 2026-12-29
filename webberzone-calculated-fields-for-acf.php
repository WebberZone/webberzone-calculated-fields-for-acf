<?php
/**
 * WebberZone Calculated Fields for ACF.
 *
 * Calculated fields for Advanced Custom Fields.
 *
 * @package   WebberZone_Calculated_Fields
 * @author    WebberZone
 * @license   GPL-2.0+
 * @link      https://webberzone.com
 * @copyright 2026 WebberZone
 *
 * @wordpress-plugin
 * Plugin Name: WebberZone Calculated Fields for ACF
 * Plugin URI:  https://github.com/WebberZone/webberzone-calculated-fields-for-acf
 * Description: Calculate Advanced Custom Fields values with formulas: maths, logic, text, dates, repeaters and related posts.
 * Version:     1.0.1
 * Author:      WebberZone
 * Author URI:  https://webberzone.com
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain: webberzone-calculated-fields-for-acf
 * Domain Path: /languages
 * Requires PHP: 7.4
 * Requires at least: 6.6
 * GitHub Plugin URI: https://github.com/WebberZone/webberzone-calculated-fields-for-acf/
 * Update URI:        https://github.com/WebberZone/webberzone-calculated-fields-for-acf
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Plugin version.
 *
 * @since 1.0.0
 */
if ( ! defined( 'WZCF_VERSION' ) ) {
	define( 'WZCF_VERSION', '1.0.1' );
}

/**
 * Plugin directory path, with trailing slash.
 *
 * @since 1.0.0
 */
if ( ! defined( 'WZCF_PLUGIN_DIR' ) ) {
	define( 'WZCF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

/**
 * Plugin URL, with trailing slash.
 *
 * @since 1.0.0
 */
if ( ! defined( 'WZCF_PLUGIN_URL' ) ) {
	define( 'WZCF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

/**
 * Main plugin file.
 *
 * @since 1.0.0
 */
if ( ! defined( 'WZCF_PLUGIN_FILE' ) ) {
	define( 'WZCF_PLUGIN_FILE', __FILE__ );
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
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

if ( is_readable( WZCF_PLUGIN_DIR . 'includes/class-updater.php' ) ) {
	require_once WZCF_PLUGIN_DIR . 'includes/class-updater.php';
	Updater::init();
}

/**
 * Start the plugin once all plugins are loaded.
 *
 * @since 1.0.0
 */
function bootstrap(): void {
	if ( defined( 'WP_CLI' ) && WP_CLI ) {
		\WP_CLI::add_command( 'wzcf', CLI\CLI::class );
	}

	$has_acf = function_exists( 'acf_get_metadata_by_field' );

	// The screen only reads, so it is there while the old plugin is still active.
	if ( $has_acf ) {
		( new Admin\Admin_Page() )->register();
		( new Admin\Tools_Controller() )->register();
	}
	if ( ! $has_acf || function_exists( 'calculated_fields_update_value' ) ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\dependency_notice' );
		return;
	}

	( new ACF\Save_Handler() )->register();
	( new ACF\Blocks() )->register();
	( new Admin\Field_Settings() )->register();
	( new Admin\Rest_Controller() )->register();
	( new Preview() )->register();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\bootstrap', 20 );

/**
 * Explain why formulas are not running.
 *
 * @since 1.0.0
 */
function dependency_notice(): void {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	$link = '';
	if ( function_exists( 'acf_get_metadata_by_field' ) ) {
		$message = __( 'WebberZone Calculated Fields for ACF is standing by while the older Calculated Fields for ACF plugin is active. Run "Check my site", then deactivate the older plugin.', 'webberzone-calculated-fields-for-acf' );
		$link    = sprintf( ' <a href="%s">%s</a>', esc_url( Admin\Admin_Page::url( 'wzcf-check' ) ), esc_html__( 'Check my site', 'webberzone-calculated-fields-for-acf' ) );
	} else {
		$message = __( 'WebberZone Calculated Fields for ACF requires Advanced Custom Fields (or ACF PRO) 6.4 or newer to be installed and active.', 'webberzone-calculated-fields-for-acf' );
	}

	echo '<div class="notice notice-warning"><p>' . esc_html( $message ) . wp_kses( $link, array( 'a' => array( 'href' => array() ) ) ) . '</p></div>';
}

<?php
/**
 * WP-CLI commands.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\CLI;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

use WebberZone\Calculated_Fields\ACF\Calculator;
use WebberZone\Calculated_Fields\Site_Check;

/**
 * Check and recalculate formulas in ACF fields.
 *
 * @since 1.0.0
 */
class CLI {

	/**
	 * Lint every formula, then compare stored values with recalculated ones. Changes nothing.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post_type>]
	 * : Only compare posts of this type.
	 *
	 * [--post_id=<post_id>]
	 * : Only compare one ACF post ID, for example 12, user_3, term_5 or options.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 */
	public function check( $args, $assoc_args ): void {
		unset( $args );
		$this->require_acf();

		$checker = new Site_Check();
		$lint    = $checker->lint();
		/* translators: %d: Number of fields. */
		\WP_CLI::log( sprintf( __( '%d formula field(s) found.', 'webberzone-calculated-fields-for-acf' ), $lint['count'] ) );
		$problems = $lint['problems'];
		foreach ( $problems as $problem ) {
			\WP_CLI::warning( $problem );
		}
		/* translators: %d: Number of problems. */
		\WP_CLI::log( sprintf( __( '%d formula problem(s).', 'webberzone-calculated-fields-for-acf' ), count( $problems ) ) );

		list( $checked, $differences ) = $this->process( $assoc_args, true );
		/* translators: 1: Number of objects, 2: Number of values. */
		\WP_CLI::log( sprintf( __( '%1$d object(s) compared, %2$d value(s) differ.', 'webberzone-calculated-fields-for-acf' ), $checked, $differences ) );

		if ( $problems ) {
			\WP_CLI::halt( 1 );
		}
		\WP_CLI::success( __( 'Check complete. Nothing was changed.', 'webberzone-calculated-fields-for-acf' ) );
	}

	/**
	 * Recalculate and store formula values.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type=<post_type>]
	 * : Only recalculate posts of this type.
	 *
	 * [--post_id=<post_id>]
	 * : Only recalculate one ACF post ID.
	 *
	 * [--dry-run]
	 * : Report changes without storing them.
	 *
	 * @since 1.0.0
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Options.
	 */
	public function recalculate( $args, $assoc_args ): void {
		unset( $args );
		$this->require_acf();
		$dry = ! empty( $assoc_args['dry-run'] );

		if ( ! $dry && function_exists( 'calculated_fields_update_value' ) ) {
			\WP_CLI::error( __( 'Deactivate Calculated Fields for ACF first; it overwrites values while active. Use --dry-run or "wp wzcf check" until then.', 'webberzone-calculated-fields-for-acf' ) );
		}

		list( $checked, $differences ) = $this->process( $assoc_args, $dry );
		if ( $dry ) {
			/* translators: 1: Number of objects, 2: Number of values. */
			$message = __( '%1$d object(s) checked, %2$d value(s) would change.', 'webberzone-calculated-fields-for-acf' );
		} else {
			/* translators: 1: Number of objects, 2: Number of values. */
			$message = __( '%1$d object(s) checked, %2$d value(s) changed.', 'webberzone-calculated-fields-for-acf' );
		}
		\WP_CLI::success( sprintf( $message, $checked, $differences ) );
	}

	/**
	 * Stop when ACF is missing.
	 *
	 * @since 1.0.0
	 */
	private function require_acf(): void {
		if ( ! function_exists( 'acf_get_metadata_by_field' ) ) {
			\WP_CLI::error( __( 'Advanced Custom Fields 6.4 or newer is not active.', 'webberzone-calculated-fields-for-acf' ) );
		}
	}

	/**
	 * Calculate each object and report differences.
	 *
	 * @since 1.0.0
	 *
	 * @param array $assoc_args Options.
	 * @param bool  $dry        Do not store.
	 * @return array{0: int, 1: int} Objects and differing values.
	 */
	private function process( array $assoc_args, bool $dry ): array {
		if ( isset( $assoc_args['post_id'] ) ) {
			$id  = (string) $assoc_args['post_id'];
			$ids = array( ctype_digit( $id ) ? (int) $id : $id );
		} else {
			$ids = ( new Site_Check() )->object_ids( (string) ( $assoc_args['post_type'] ?? '' ) );
		}

		$differences = 0;
		foreach ( $ids as $n => $post_id ) {
			if ( $dry ) {
				$result  = ( new Site_Check() )->compare( $post_id );
				$changes = array_column( $result['differences'], null, 'field' );
				foreach ( $result['unavailable'] as $item ) {
					\WP_CLI::warning( "{$post_id} {$item['field']}: {$item['reason']}" );
				}
			} else {
				$changes = Calculator::recalculate( $post_id );
			}
			foreach ( $changes as $name => $change ) {
				++$differences;
				$line = sprintf( '%s %s: %s -> %s', $post_id, $name, wp_json_encode( $change['old'] ), wp_json_encode( $change['new'] ) );
				if ( $change['noise'] ) {
					$line .= ' ' . __( '(float precision only)', 'webberzone-calculated-fields-for-acf' );
				}
				\WP_CLI::log( $line );
			}
			if ( 99 === $n % 100 ) {
				\WP_CLI\Utils\wp_clear_object_cache();
				acf_get_store( 'values' )->reset();
			}
		}

		return array( count( $ids ), $differences );
	}
}

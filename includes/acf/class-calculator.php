<?php
/**
 * Calculation and storage.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\ACF;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

use WebberZone\Calculated_Fields\Engine\Cell;
use WebberZone\Calculated_Fields\Engine\Evaluator;
use WebberZone\Calculated_Fields\Engine\Functions;

/**
 * Calculates the formulas of an object and stores changed results.
 *
 * @since 1.0.0
 */
class Calculator {

	/**
	 * Set while this plugin is writing values.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	private static bool $writing = false;

	/**
	 * Is a write in progress?
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_writing(): bool {
		return self::$writing;
	}

	/**
	 * The function registry, including custom functions.
	 *
	 * @since 1.0.0
	 *
	 * @return Functions
	 */
	public static function functions(): Functions {
		/**
		 * Filters custom formula functions.
		 *
		 * @since 1.0.0
		 *
		 * @param array $functions name => array( 'callback' => callable, 'min' => int, 'max' => int|null ).
		 */
		return new Functions( (array) apply_filters( 'wzcf_functions', array() ) );
	}

	/**
	 * Calculate the formulas of an object without storing them.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string  $post_id   ACF post ID.
	 * @param array|null  $submitted Unslashed submitted values keyed by field key.
	 * @param bool        $paged         Paginated repeaters were submitted a page at a time.
	 * @param bool        $location_only Only field groups whose location rules apply.
	 * @param string|null $now          Time formulas see, the current time by default.
	 * @return Cell[]
	 */
	public static function calculate( $post_id, ?array $submitted = null, bool $paged = false, bool $location_only = false, ?string $now = null ): array {
		$fields = Schema::fields_for( $post_id, $submitted ? array_map( 'strval', array_keys( $submitted ) ) : array(), $location_only );
		if ( ! Schema::contains_formula( $fields ) ) {
			return array();
		}

		$tree             = Tree::for_post( $post_id, true, $paged );
		$data             = $tree->record( $fields, $submitted );
		$resolver         = new WP_Resolver( $post_id );
		$resolver->labels = $tree->labels;
		$evaluator        = new Evaluator( self::functions(), $resolver, $now ?? current_time( 'mysql' ) );

		return $evaluator->calculate( $data );
	}

	/**
	 * Calculate and store.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string  $post_id ACF post ID.
	 * @param bool        $dry_run Report changes without storing them.
	 * @param array|null  $before  Results from before a change; unaffected formulas are left alone.
	 * @param string[]    $always  Meta names to store whether or not their result changed.
	 * @param string|null $now    Time formulas see.
	 * @return array<string, array{old: mixed, new: mixed, noise: bool}> Changes by meta name.
	 */
	public static function recalculate( $post_id, bool $dry_run = false, ?array $before = null, array $always = array(), ?string $now = null ): array {
		$changes = array();
		foreach ( self::calculate( $post_id, null, false, false, $now ) as $cell ) {
			if ( $cell->unavailable ) {
				self::log( $post_id, $cell );
				continue;
			}
			if ( null !== $before && ! in_array( $cell->name, $always, true ) && array_key_exists( $cell->name, $before ) && $before[ $cell->name ] === $cell->value ) {
				continue;
			}
			$change = self::change( $post_id, $cell );
			if ( null === $change ) {
				continue;
			}
			$changes[ $cell->name ] = $change;
			if ( ! $dry_run ) {
				self::write( $post_id, $cell );
			}
		}

		return $changes;
	}

	/**
	 * What storing a result would change.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 * @param Cell       $cell    Cell.
	 * @return array{old: mixed, new: mixed, noise: bool}|null Null when the stored value is already right.
	 */
	public static function change( $post_id, Cell $cell ): ?array {
		if ( $cell->kept ) {
			return null;
		}
		$old = acf_get_metadata_by_field( $post_id, array( 'name' => $cell->name ) );
		if ( self::same( $old, $cell->value ) ) {
			return null;
		}

		return array(
			'old'   => $old,
			'new'   => $cell->value,
			'noise' => self::is_noise( $old, $cell->value ),
		);
	}

	/**
	 * Is the stored value exactly what would be written?
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $old        Stored.
	 * @param mixed $calculated Calculated.
	 * @return bool
	 */
	public static function same( $old, $calculated ): bool {
		return is_scalar( $old ) && (string) $old === (string) $calculated;
	}

	/**
	 * Do two numbers differ only in the last digits of their float representation?
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $old        Stored.
	 * @param mixed $calculated Calculated.
	 * @return bool
	 */
	public static function is_noise( $old, $calculated ): bool {
		if ( ! is_string( $old ) || ! ( is_int( $calculated ) || is_float( $calculated ) ) || (string) (float) $old !== $old ) {
			return false;
		}
		$difference = abs( (float) $old - $calculated );

		return $difference > 0 && $difference <= 1e-9 * max( 1.0, abs( (float) $calculated ) );
	}

	/**
	 * Record that a stored value was kept because no result was available.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 * @param Cell       $cell    Cell.
	 */
	public static function log( $post_id, Cell $cell ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The only trace of a value deliberately left unchanged.
		error_log( "WebberZone Calculated Fields for ACF: kept the stored value of {$cell->name} on {$post_id}. {$cell->error}" );
	}

	/**
	 * Store one result.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 * @param Cell       $cell    Cell.
	 */
	public static function write( $post_id, Cell $cell ): void {
		$field         = $cell->field;
		$field['key']  = $field['__key'] ?? $field['key'];
		$field['name'] = $cell->name;
		$parents       = $field['wzcf_parents'] ?? array();
		unset( $field['wzcf_posted'], $field['wzcf_parents'], $field['wzcf_input'], $field['wzcf_from'] );

		$was           = self::$writing;
		self::$writing = true;
		try {
			acf_update_value( wp_slash( $cell->value ), $post_id, $field );
			foreach ( $parents as $parent ) {
				acf_flush_value_cache( $post_id, $parent );
			}
		} finally {
			self::$writing = $was;
		}
	}
}

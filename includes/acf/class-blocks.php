<?php
/**
 * ACF block support.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\ACF;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

use WebberZone\Calculated_Fields\Engine\Evaluator;

/**
 * Calculates formulas in blocks that keep their values in post content.
 *
 * @since 1.0.0
 */
class Blocks {

	/**
	 * Register hooks.
	 *
	 * @since 1.0.0
	 */
	public function register(): void {
		add_filter( 'acf/pre_save_block', array( $this, 'calculate' ) );
	}

	/**
	 * Calculate the formulas in a block being saved.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $attributes Block attributes, with data in meta format.
	 * @return mixed
	 */
	public function calculate( $attributes ) {
		if ( empty( $attributes['name'] ) || empty( $attributes['data'] ) || ! is_array( $attributes['data'] ) ) {
			return $attributes;
		}

		$fields = array();
		foreach ( acf_get_field_groups( array( 'block' => $attributes['name'] ) ) as $group ) {
			$fields = array_merge( $fields, (array) acf_get_fields( $group ) );
		}
		if ( ! Schema::contains_formula( $fields ) ) {
			return $attributes;
		}

		$data      = $attributes['data'];
		$post_id   = (int) get_the_ID();
		$tree      = new Tree(
			static function ( string $name ) use ( $data ) {
				return $data[ $name ] ?? null;
			}
		);
		$record    = $tree->record( $fields );
		$resolver  = new WP_Resolver( $post_id );
		$evaluator = new Evaluator( Calculator::functions(), $resolver, current_time( 'mysql' ) );

		$resolver->labels = $tree->labels;
		foreach ( $evaluator->calculate( $record ) as $cell ) {
			if ( $cell->unavailable ) {
				Calculator::log( $post_id, $cell );
				continue;
			}
			$attributes['data'][ $cell->name ]       = $cell->value;
			$attributes['data'][ '_' . $cell->name ] = $cell->field['__key'] ?? $cell->field['key'];
		}

		return $attributes;
	}
}

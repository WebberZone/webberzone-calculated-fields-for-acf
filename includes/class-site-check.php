<?php
/**
 * Read-only check of a site.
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
use WebberZone\Calculated_Fields\Engine\Cell;
use WebberZone\Calculated_Fields\Engine\Evaluator;
use WebberZone\Calculated_Fields\Engine\Formula_Error;
use WebberZone\Calculated_Fields\Engine\Linter;

/**
 * Lints formulas and compares stored values with recalculated ones, for WP-CLI and the admin screen.
 *
 * @since 1.0.0
 */
class Site_Check {

	/**
	 * Compare one object's stored values with recalculated ones. Writes nothing.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id ACF post ID.
	 * @return array{differences: array[], unavailable: array[]}
	 */
	public function compare( $post_id ): array {
		$out = array(
			'differences' => array(),
			'unavailable' => array(),
		);
		try {
			foreach ( Calculator::calculate( $post_id ) as $cell ) {
				if ( $cell->unavailable ) {
					$out['unavailable'][] = array(
						'object' => (string) $post_id,
						'field'  => $cell->name,
						'reason' => $cell->error,
					);
					continue;
				}
				$change = Calculator::change( $post_id, $cell );
				if ( null !== $change ) {
					$out['differences'][] = array(
						'object' => (string) $post_id,
						'field'  => $cell->name,
					) + $change;
				}
			}
		} catch ( \Throwable $e ) {
			$out['unavailable'][] = array(
				'object' => (string) $post_id,
				'field'  => '',
				'reason' => $e->getMessage(),
			);
		}

		return $out;
	}

	/**
	 * Compare as many objects as fit in one request.
	 *
	 * @since 1.0.0
	 *
	 * @param array<int, int|string> $ids     Every object to compare.
	 * @param int                    $offset  Where to start.
	 * @param int                    $limit   Most objects to compare.
	 * @param float                  $seconds Stop after this long.
	 * @return array{total: int, next: int|null, differences: array[], unavailable: array[]}
	 */
	public function batch( array $ids, int $offset, int $limit = 50, float $seconds = 10.0 ): array {
		$total       = count( $ids );
		$start       = microtime( true );
		$next        = max( 0, $offset );
		$differences = array();
		$unavailable = array();

		foreach ( array_slice( $ids, $next, $limit ) as $post_id ) {
			$result      = $this->compare( $post_id );
			$differences = array_merge( $differences, $result['differences'] );
			$unavailable = array_merge( $unavailable, $result['unavailable'] );
			++$next;
			if ( microtime( true ) - $start >= $seconds ) {
				break;
			}
		}

		return array(
			'total'       => $total,
			'next'        => $next < $total ? $next : null,
			'differences' => $differences,
			'unavailable' => $unavailable,
		);
	}

	/**
	 * Top-level field groups with their fields.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array{0: array, 1: array}>
	 */
	private function groups(): array {
		$out = array();
		foreach ( acf_get_field_groups() as $group ) {
			if ( ! empty( $group['active'] ) ) {
				$out[] = array( $group, (array) acf_get_fields( $group ) );
			}
		}

		return $out;
	}

	/**
	 * Every object holding values of a group that has formulas.
	 *
	 * @since 1.0.0
	 *
	 * @param string $post_type Limit to a post type.
	 * @return array<int, int|string>
	 */
	public function object_ids( string $post_type ): array {
		global $wpdb;

		$keys = array();
		foreach ( $this->groups() as list( , $fields ) ) {
			if ( Schema::contains_formula( $fields ) ) {
				$this->keys( $fields, $keys );
			}
		}
		if ( ! $keys ) {
			return array();
		}
		$keys = array_keys( $keys );
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery -- Placeholders only; a one-off command that needs current data.
		$sql = "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE p.post_type <> 'revision' AND p.post_status NOT IN ('trash','auto-draft') AND m.meta_value IN ($in)";
		if ( '' !== $post_type ) {
			return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql . ' AND p.post_type = %s ORDER BY p.ID', array_merge( $keys, array( $post_type ) ) ) ) );
		}
		$ids = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( $sql . ' ORDER BY p.ID', $keys ) ) );

		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_value IN ($in) ORDER BY term_id", $keys ) ) as $id ) {
			if ( get_term( (int) $id ) instanceof \WP_Term ) {
				$ids[] = 'term_' . $id;
			}
		}
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_value IN ($in) ORDER BY user_id", $keys ) ) as $id ) {
			if ( ! is_multisite() || is_user_member_of_blog( (int) $id ) ) {
				$ids[] = 'user_' . $id;
			}
		}
		// phpcs:enable
		if ( function_exists( 'acf_get_options_pages' ) ) {
			$pages = array_unique( array_column( (array) acf_get_options_pages(), 'post_id' ) );
			$ids   = array_merge( $ids, $pages );
		}

		return $ids;
	}

	/**
	 * Collect field keys at every depth.
	 *
	 * @since 1.0.0
	 *
	 * @param array $fields Fields.
	 * @param array $keys   Keys as array keys.
	 */
	private function keys( array $fields, array &$keys ): void {
		foreach ( $fields as $field ) {
			$keys[ $field['key'] ] = true;
			if ( ! empty( $field['__key'] ) ) {
				$keys[ $field['__key'] ] = true;
			}
			$this->keys( $field['sub_fields'] ?? array(), $keys );
			foreach ( $field['layouts'] ?? array() as $layout ) {
				$this->keys( $layout['sub_fields'] ?? array(), $keys );
			}
		}
	}

	/**
	 * A data tree shaped like the fields, with one row per repeater.
	 *
	 * @since 1.0.0
	 *
	 * @param array $fields Fields.
	 * @return array
	 */
	private function skeleton( array $fields ): array {
		$record = array();
		foreach ( $fields as $field ) {
			$name = (string) ( $field['_name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			if ( 'group' === $field['type'] || 'clone' === $field['type'] ) {
				$record[ $name ] = $this->skeleton( $field['sub_fields'] ?? array() );
				foreach ( 'clone' === $field['type'] ? ( $field['sub_fields'] ?? array() ) : array() as $sub_field ) {
					$bare = (string) ( $sub_field['_name'] ?? '' );
					if ( $bare === (string) $sub_field['name'] && isset( $record[ $name ][ $bare ] ) && ! isset( $record[ $bare ] ) ) {
						$record[ $bare ] = $record[ $name ][ $bare ];
					}
				}
			} elseif ( 'repeater' === $field['type'] ) {
				$record[ $name ] = array( $this->skeleton( $field['sub_fields'] ?? array() ) );
			} elseif ( 'flexible_content' === $field['type'] ) {
				$row = array();
				foreach ( $field['layouts'] ?? array() as $layout ) {
					$row += $this->skeleton( $layout['sub_fields'] ?? array() );
				}
				$record[ $name ] = array( $row );
			} else {
				$formula         = Schema::formula( $field );
				$record[ $name ] = '' === $formula ? '' : new Cell( $formula, (string) $field['type'], null, $name );
			}
		}

		return $record;
	}

	/**
	 * Problems in every formula.
	 *
	 * @since 1.0.0
	 *
	 * @return array{count: int, problems: string[]}
	 */
	public function lint(): array {
		$functions = Calculator::functions();
		$evaluator = new Evaluator( $functions );
		$linter    = new Linter( $functions );
		$groups    = $this->groups();
		$trees     = array();
		$all       = array();
		foreach ( $groups as list( $group, $fields ) ) {
			$tree    = $this->skeleton( $fields );
			$trees[] = array( (string) $group['title'], $tree );
			$all    += $tree;
		}

		$problems = array();
		$labels   = array();
		$count    = 0;
		foreach ( $trees as list( $title, $tree ) ) {
			$root = $tree + $all;
			$this->walk( $tree, array( $root ), $evaluator, $linter, $title, $problems, $count, $labels );
		}
		foreach ( $trees as list( , $tree ) ) {
			foreach ( $evaluator->calculate( $tree + $all ) as $cell ) {
				if ( 'Circular reference.' === $cell->error && isset( $labels[ spl_object_id( $cell ) ] ) ) {
					/* translators: %s: Field. */
					$problems[] = sprintf( __( '%s: circular reference.', 'webberzone-calculated-fields-for-acf' ), $labels[ spl_object_id( $cell ) ] );
				}
			}
		}
		return array(
			'count'    => $count,
			'problems' => array_values( array_unique( $problems ) ),
		);
	}

	/**
	 * Check the formulas in one record and below.
	 *
	 * @since 1.0.0
	 *
	 * @param array     $record    Record.
	 * @param array     $chain     Records from the root.
	 * @param Evaluator $evaluator Evaluator, for parsing.
	 * @param Linter    $linter    Linter.
	 * @param string    $where     Location for messages.
	 * @param string[]  $problems  Collected problems.
	 * @param int       $count     Formulas seen.
	 * @param string[]  $labels    Location by cell object ID.
	 */
	private function walk( array $record, array $chain, Evaluator $evaluator, Linter $linter, string $where, array &$problems, int &$count, array &$labels ): void {
		// Formulas first, so an aliased clone field is checked in the outer record that holds it.
		uasort(
			$record,
			static function ( $a, $b ): int {
				return (int) is_array( $a ) - (int) is_array( $b );
			}
		);
		foreach ( $record as $name => $value ) {
			$label = $where . ' > ' . $name;
			if ( $value instanceof Cell ) {
				// An unprefixed clone's field appears twice; report it once.
				if ( isset( $labels[ spl_object_id( $value ) ] ) ) {
					continue;
				}
				$labels[ spl_object_id( $value ) ] = $label;
				++$count;
				try {
					foreach ( $linter->unknown_names( $evaluator->parse( $value->formula ), $chain ) as $unknown ) {
						/* translators: 1: Field, 2: Name, 3: Formula. */
						$problems[] = sprintf( __( '%1$s: unknown name "%2$s" in: %3$s', 'webberzone-calculated-fields-for-acf' ), $label, $unknown, $value->formula );
					}
				} catch ( Formula_Error $e ) {
					/* translators: 1: Field, 2: Error, 3: Character position, 4: Formula. */
					$problems[] = sprintf( __( '%1$s: %2$s (at character %3$d) in: %4$s', 'webberzone-calculated-fields-for-acf' ), $label, Messages::translate( $e ), $e->position, $value->formula );
				}
			} elseif ( is_array( $value ) && $value ) {
				$next = isset( $value[0] ) ? $value[0] : $value;
				$this->walk( $next, array_merge( $chain, array( $next ) ), $evaluator, $linter, $label, $problems, $count, $labels );
			}
		}
	}
}

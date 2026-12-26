<?php
/**
 * Static formula checks.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

namespace WebberZone\Calculated_Fields\Engine;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Finds names that no field provides, without evaluating the formula.
 *
 * @since 1.0.0
 */
class Linter {

	/**
	 * Function registry.
	 *
	 * @since 1.0.0
	 *
	 * @var Functions
	 */
	private Functions $functions;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Functions $functions Function registry.
	 */
	public function __construct( Functions $functions ) {
		$this->functions = $functions;
	}

	/**
	 * Unknown names in a syntax tree.
	 *
	 * @since 1.0.0
	 *
	 * @param array $node  Syntax tree.
	 * @param array $chain Records from the root to the one holding the formula. Every repeater needs one row.
	 * @return string[]
	 */
	public function unknown_names( array $node, array $chain ): array {
		$unknown = array();
		$this->walk( $node, $chain, array(), $unknown );

		return array_values( array_unique( $unknown ) );
	}

	/**
	 * Walk the tree.
	 *
	 * @since 1.0.0
	 *
	 * @param array $node    Node.
	 * @param array $chain   Scope records.
	 * @param array $rows    Records added by list functions.
	 * @param array $unknown Collected names.
	 */
	private function walk( array $node, array $chain, array $rows, array &$unknown ): void {
		switch ( $node[0] ) {
			case 'r':
				if ( ! $this->resolves( $node[1], $chain, $rows ) ) {
					$unknown[] = implode( '.', $node[1] );
				}
				break;
			case 'u':
				$this->walk( $node[2], $chain, $rows, $unknown );
				break;
			case 'b':
				$this->walk( $node[2], $chain, $rows, $unknown );
				$this->walk( $node[3], $chain, $rows, $unknown );
				break;
			case 'a':
			case 'm':
				$this->walk( $node[1], $chain, $rows, $unknown );
				break;
			case 'c':
				$list = $this->functions->get( $node[1] )['list'] || 'running_total' === $node[1];
				foreach ( $node[2] as $arg ) {
					$inner = $rows;
					if ( $list ) {
						$this->row_records( $arg, $chain, $inner );
					}
					$this->walk( $arg, $chain, $inner, $unknown );
				}
				break;
		}
	}

	/**
	 * Add the records of every repeater an argument reads from.
	 *
	 * @since 1.0.0
	 *
	 * @param array $node  Node.
	 * @param array $chain Scope records.
	 * @param array $rows  Row records, added to.
	 */
	private function row_records( array $node, array $chain, array &$rows ): void {
		if ( 'r' === $node[0] ) {
			$item = $chain[ count( $chain ) - 1 ];
			$path = $node[1];
			while ( isset( $path[1], $chain[1] ) && 'parent' === $path[0] ) {
				array_shift( $path );
				array_pop( $chain );
				$item = $chain[ count( $chain ) - 1 ];
			}
			foreach ( array_slice( $path, 0, -1 ) as $segment ) {
				if ( ! is_array( $item[ $segment ] ?? null ) ) {
					return;
				}
				$item = $item[ $segment ];
				if ( Value::is_list( $item ) ) {
					if ( ! is_array( $item[0] ?? null ) ) {
						return;
					}
					$item   = $item[0];
					$rows[] = $item;
				}
			}
			return;
		}
		foreach ( $node as $child ) {
			if ( is_array( $child ) ) {
				foreach ( isset( $child[0] ) && is_string( $child[0] ) ? array( $child ) : $child as $part ) {
					if ( is_array( $part ) && isset( $part[0] ) ) {
						$this->row_records( $part, $chain, $rows );
					}
				}
			}
		}
	}

	/**
	 * Does a path lead to something?
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $path  Path.
	 * @param array    $chain Scope records.
	 * @param array    $rows  Row records.
	 * @return bool
	 */
	private function resolves( array $path, array $chain, array $rows ): bool {
		$head   = $path[0];
		$record = $chain[ count( $chain ) - 1 ];

		foreach ( array_merge( array( $record ), $rows ) as $candidate ) {
			if ( array_key_exists( $head, $candidate ) ) {
				return $this->follow( $candidate[ $head ], array_slice( $path, 1 ) );
			}
		}
		if ( count( $chain ) > 1 ) {
			if ( 'parent' === $head && count( $path ) > 1 ) {
				return $this->resolves( array_slice( $path, 1 ), array_slice( $chain, 0, -1 ), array() );
			}
			if ( 0 === strpos( $head, 'parent_' ) ) {
				$path[0] = substr( $head, 7 );
				return $this->resolves( $path, array_slice( $chain, 0, -1 ), array() );
			}
		}
		for ( $at = strpos( $head, '_' ); false !== $at; $at = strpos( $head, '_', $at + 1 ) ) {
			$group = $record[ substr( $head, 0, $at ) ] ?? null;
			if ( is_array( $group ) && ! Value::is_list( $group ) && array_key_exists( substr( $head, $at + 1 ), $group ) ) {
				return true;
			}
		}
		if ( 'post' === $head ) {
			return 2 === count( $path ) && in_array( $path[1], array( 'id', 'title', 'date', 'author' ), true );
		}
		if ( 'option' === $head ) {
			return count( $path ) > 1;
		}

		return 1 === count( $path ) && in_array( $head, array( 'pi', 'e', 'true', 'false' ), true );
	}

	/**
	 * Follow the remaining segments.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed    $item Item.
	 * @param string[] $path Segments.
	 * @return bool
	 */
	private function follow( $item, array $path ): bool {
		foreach ( $path as $segment ) {
			if ( is_array( $item ) && Value::is_list( $item ) ) {
				$item = $item[0] ?? null;
			}
			if ( ! is_array( $item ) || ! array_key_exists( $segment, $item ) ) {
				return false;
			}
			$item = $item[ $segment ];
		}

		return true;
	}
}

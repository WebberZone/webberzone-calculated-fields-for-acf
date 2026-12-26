<?php
/**
 * Data tree builder.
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

/**
 * Turns field definitions plus stored and submitted values into the engine's data tree.
 *
 * @since 1.0.0
 */
class Tree {

	/**
	 * Reads a stored value by meta name.
	 *
	 * @since 1.0.0
	 *
	 * @var callable
	 */
	private $reader;

	/**
	 * Whether formula fields become cells, or are read like any other value.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	private bool $calculate;

	/**
	 * Whether paginated repeaters were submitted a page at a time.
	 *
	 * @since 1.0.0
	 *
	 * @var bool
	 */
	private bool $paged;

	/**
	 * Choice labels by field name.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	public array $labels = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param callable $reader    Returns the stored value of a meta name, null when absent.
	 * @param bool     $calculate Build cells for formula fields.
	 * @param bool     $paged     Submitted paginated repeaters hold only some rows.
	 */
	public function __construct( callable $reader, bool $calculate = true, bool $paged = false ) {
		$this->reader    = $reader;
		$this->calculate = $calculate;
		$this->paged     = $paged;
	}

	/**
	 * A tree reading the values stored for an object.
	 *
	 * @since 1.0.0
	 *
	 * @param int|string $post_id   ACF post ID.
	 * @param bool       $calculate Build cells.
	 * @param bool       $paged     Paginated submission.
	 * @return self
	 */
	public static function for_post( $post_id, bool $calculate = true, bool $paged = false ): self {
		return new self(
			static function ( string $name ) use ( $post_id ) {
				return acf_get_metadata_by_field( $post_id, array( 'name' => $name ) );
			},
			$calculate,
			$paged
		);
	}

	/**
	 * Build a record.
	 *
	 * @since 1.0.0
	 *
	 * @param array       $fields    Field definitions.
	 * @param array|null  $submitted Submitted values keyed by field key, null when not submitted.
	 * @param string      $prefix    Meta name prefix values will be written under.
	 * @param string      $read      Meta name prefix values are stored under now.
	 * @param string[]    $parents   Meta names of the containing fields.
	 * @param string[]    $path      Submitted keys leading to these fields.
	 * @param string|null $origin   Meta name prefix these fields had before rows moved.
	 * @return array
	 */
	public function record( array $fields, ?array $submitted = null, string $prefix = '', ?string $read = null, array $parents = array(), array $path = array(), ?string $origin = null ): array {
		$read   = $read ?? $prefix;
		$origin = $origin ?? $read;
		$record = array();

		foreach ( $fields as $field ) {
			$name = (string) ( $field['_name'] ?? '' );
			if ( '' === $name || '' === (string) $field['name'] || in_array( $field['type'], array( 'tab', 'message', 'accordion', 'password' ), true ) ) {
				continue;
			}
			list( $posted, $value, $used ) = $this->submitted_value( $field, $submitted );
			$meta                          = $prefix . $field['name'];
			$stored                        = $read . $field['name'];
			$inner                         = array_merge( $parents, array( $meta ) );

			switch ( $field['type'] ) {
				case 'group':
					$record[ $name ] = $this->record( $field['sub_fields'] ?? array(), $posted ? (array) $value : null, $meta . '_', $stored . '_', $inner, array_merge( $path, $used ), $origin . $field['name'] . '_' );
					break;

				case 'clone':
					$record[ $name ] = $this->record( $field['sub_fields'] ?? array(), $posted ? (array) $value : null, $prefix, $read, $parents, array_merge( $path, $used ), $origin );
					// Unprefixed clones store values beside their siblings, so the bare names resolve too.
					foreach ( $field['sub_fields'] ?? array() as $sub_field ) {
						$bare = (string) ( $sub_field['_name'] ?? '' );
						if ( $bare === (string) $sub_field['name'] && array_key_exists( $bare, $record[ $name ] ) && ! array_key_exists( $bare, $record ) ) {
							$record[ $bare ] = $record[ $name ][ $bare ];
						}
					}
					break;

				case 'repeater':
				case 'flexible_content':
					$record[ $name ] = $this->rows( $field, $posted, $value, $meta, $stored, $inner, array_merge( $path, $used ), $origin . $field['name'] );
					break;

				default:
					if ( isset( $field['choices'] ) ) {
						$this->labels[ $name ] = (array) ( $this->labels[ $name ] ?? array() ) + (array) $field['choices'];
					}
					$formula = Schema::formula( $field );
					if ( '' !== $formula && $this->calculate ) {
						$decimals              = isset( $field['formula_decimals'] ) && is_numeric( $field['formula_decimals'] ) ? max( 0, min( 15, (int) $field['formula_decimals'] ) ) : null;
						$field['wzcf_posted']  = $posted;
						$field['wzcf_parents'] = $parents;
						$field['wzcf_from']    = $origin . $field['name'];
						$field['wzcf_input']   = $posted ? implode( '/', array_merge( $path, $used ) ) : '';
						$record[ $name ]       = new Cell( $formula, (string) $field['type'], $decimals, $meta, $field );

						$record[ $name ]->current = $this->leaf( $posted ? $value : ( $this->reader )( $field['wzcf_from'] ) );
					} else {
						if ( ! $posted ) {
							$value = ( $this->reader )( $stored );
							if ( null === $value && isset( $field['default_value'] ) ) {
								$value = $field['default_value'];
							}
						}
						$record[ $name ] = $this->leaf( $value );
					}
			}
		}

		return $record;
	}

	/**
	 * Find a field's submitted value.
	 *
	 * @since 1.0.0
	 *
	 * @param array      $field     Field.
	 * @param array|null $submitted Submitted values.
	 * @return array{0: bool, 1: mixed, 2: string[]} Whether found, the value and the keys used.
	 */
	private function submitted_value( array $field, ?array $submitted ): array {
		if ( null === $submitted ) {
			return array( false, null, array() );
		}
		foreach ( array( $field['key'] ?? '', $field['__key'] ?? '', $field['_name'] ?? '' ) as $key ) {
			if ( '' !== $key && array_key_exists( $key, $submitted ) ) {
				return array( true, $submitted[ $key ], array( (string) $key ) );
			}
		}
		$clone = $field['_clone'] ?? '';
		$key   = $field['__key'] ?? '';
		if ( '' !== $clone && is_array( $submitted[ $clone ] ?? null ) && array_key_exists( $key, $submitted[ $clone ] ) ) {
			return array( true, $submitted[ $clone ][ $key ], array( (string) $clone, (string) $key ) );
		}

		return array( false, null, array() );
	}

	/**
	 * Normalise a non-container value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private function leaf( $value ) {
		if ( is_array( $value ) ) {
			return array_values( array_filter( $value, 'is_scalar' ) );
		}

		return null === $value || false === $value ? '' : ( is_scalar( $value ) ? $value : '' );
	}

	/**
	 * Build the rows of a repeater or flexible content field.
	 *
	 * Paginated submissions are merged in the order ACF's repeater stores them.
	 *
	 * @since 1.0.0
	 *
	 * @param array    $field   Field.
	 * @param bool     $posted  Whether submitted.
	 * @param mixed    $value   Submitted value.
	 * @param string   $meta    Meta name written.
	 * @param string   $stored  Meta name stored now.
	 * @param string[] $parents Containing meta names.
	 * @param string[] $path    Submitted keys leading to this field.
	 * @param string   $origin  Meta name of this field before rows moved.
	 * @return array[]
	 */
	private function rows( array $field, bool $posted, $value, string $meta, string $stored, array $parents, array $path, string $origin ): array {
		$flexible = 'flexible_content' === $field['type'];
		$layouts  = array();
		foreach ( $flexible ? (array) ( $field['layouts'] ?? array() ) : array() as $layout ) {
			$layouts[ $layout['name'] ] = $layout['sub_fields'] ?? array();
		}

		$paged  = $posted && $this->paged && ! $flexible && ! empty( $field['pagination'] );
		$source = array();
		if ( ! $posted || $paged ) {
			$count = ( $this->reader )( $stored );
			if ( $flexible ) {
				foreach ( array_values( (array) $count ) as $i => $layout ) {
					$source[] = array( $i, null, $layout, '' );
				}
			} else {
				$total = min( 10000, (int) $count );
				for ( $i = 0; $i < $total; $i++ ) {
					$source[] = array( $i, null, '', '' );
				}
			}
		}

		if ( $paged ) {
			$source = $this->merge_page( $source, is_array( $value ) ? $value : array() );
		} elseif ( $posted ) {
			foreach ( is_array( $value ) ? $value : array() as $key => $row ) {
				if ( 'acfcloneindex' === $key || ! is_array( $row ) ) {
					continue;
				}
				$old      = preg_match( '/^row-(\d+)$/', (string) $key, $match ) ? (int) $match[1] : -1;
				$source[] = array( $old, $row, $row['acf_fc_layout'] ?? '', (string) $key );
			}
		}

		$rows = array();
		foreach ( $source as list( $index, $row, $layout, $key ) ) {
			$i      = count( $rows );
			$layout = is_string( $layout ) ? $layout : '';
			$sub    = $flexible ? ( $layouts[ $layout ] ?? array() ) : ( $field['sub_fields'] ?? array() );
			// ACF writes a submitted row by position and leaves unsent values there; untouched rows move whole.
			$from   = null === $row ? $index : $i;
			$record = $this->record( $sub, $row, "{$meta}_{$i}_", "{$stored}_{$from}_", $parents, array_merge( $path, array( $key ) ), "{$origin}_{$index}_" );
			if ( $flexible ) {
				$record['acf_fc_layout'] = $layout;
			}
			$rows[] = $record;
		}

		return $rows;
	}

	/**
	 * Apply one submitted page of a paginated repeater to its stored rows.
	 *
	 * @since 1.0.0
	 *
	 * @param array $rows  Stored rows as array( old index, values, layout, submitted key ).
	 * @param array $value Submitted rows, keyed "row-N" for existing ones.
	 * @return array
	 */
	private function merge_page( array $rows, array $value ): array {
		$count    = count( $rows );
		$moved    = array();
		$inserted = array();
		$appended = array();

		foreach ( $value as $key => $row ) {
			$key = (string) $key;
			if ( 'acfcloneindex' === $key || ! is_array( $row ) ) {
				continue;
			}
			$to = isset( $row['acf_reordered'] ) ? (int) $row['acf_reordered'] : null;
			if ( false === strpos( $key, 'row' ) ) {
				if ( null !== $to && $to <= $count ) {
					$inserted[ $to ][] = array( -1, $row, '', $key );
				} else {
					$appended[] = array( -1, $row, '', $key );
				}
				continue;
			}
			$old = (int) str_replace( 'row-', '', $key );
			if ( ! isset( $rows[ $old ] ) ) {
				continue;
			}
			if ( isset( $row['acf_deleted'] ) ) {
				$rows[ $old ] = null;
			} elseif ( null !== $to ) {
				$moved[ $to ][] = array( $old, $row, '', $key );
				unset( $rows[ $old ] );
			} else {
				$rows[ $old ] = array( $old, $row, '', $key );
			}
		}

		ksort( $moved );
		foreach ( $moved as $at => $entries ) {
			array_splice( $rows, $at, 0, $entries );
		}
		krsort( $inserted );
		foreach ( $inserted as $at => $entries ) {
			array_splice( $rows, $at, 0, $entries );
		}

		return array_merge( array_values( array_filter( $rows ) ), $appended );
	}
}

<?php
/**
 * Adapter tests against stubbed WordPress and ACF.
 *
 * @package WebberZone_Calculated_Fields
 */

use WebberZone\Calculated_Fields\ACF\Calculator;
use WebberZone\Calculated_Fields\ACF\Save_Handler;
use WebberZone\Calculated_Fields\ACF\Tree;

require_once dirname( __DIR__ ) . '/stubs.php';

/**
 * Storage, recalculation and tree building.
 */
class AdapterTest extends \Yoast\PHPUnitPolyfills\TestCases\TestCase {

	/**
	 * Handler under test.
	 *
	 * @var Save_Handler
	 */
	private $handler;

	/**
	 * Fresh hooks, fields and meta.
	 */
	protected function set_up() {
		ini_set( 'error_log', '/dev/null' );
		$GLOBALS['wz_hooks']   = array();
		$GLOBALS['wz_writes']  = array();
		$GLOBALS['wz_private'] = array();
		$GLOBALS['wz_meta']    = array();
		$GLOBALS['wz_fields']  = array(
			$this->field( 'qty' ),
			$this->field( 'rate' ),
			$this->field( 'note', 'text' ),
			$this->field( 'total', 'number', 'qty * rate' ),
			$this->field( 'double', 'number', 'total * 2' ),
		);
		$this->handler         = new Save_Handler();
		$this->handler->register();
		$_POST = array();
	}

	/**
	 * A field definition.
	 *
	 * @param string $name    Name.
	 * @param string $type    Type.
	 * @param string $formula Formula.
	 * @param array  $extra   Other settings.
	 * @return array
	 */
	private function field( string $name, string $type = 'number', string $formula = '', array $extra = array() ): array {
		return $extra + array(
			'key'     => "field_{$name}",
			'name'    => $name,
			'_name'   => $name,
			'type'    => $type,
			'formula' => $formula,
			'parent'  => 'group_1',
		);
	}

	/**
	 * Simulate update_field().
	 *
	 * @param string $name  Field.
	 * @param mixed  $value Value.
	 */
	private function update( string $name, $value ): void {
		acf_update_value( $value, 1, $this->field( $name, 'number', 'total' === $name ? 'qty * rate' : '' ) );
	}

	/**
	 * Only the exact stored representation counts as unchanged.
	 */
	public function test_exact_comparison() {
		$this->assertFalse( Calculator::same( '007', 7 ) );
		$this->assertFalse( Calculator::same( '12.5', '12.50' ) );
		$this->assertFalse( Calculator::same( '1000000000', 1000000000.5 ) );
		$this->assertTrue( Calculator::same( '12.5', 12.5 ) );
		$this->assertFalse( Calculator::is_noise( '007', 7 ) );
		$this->assertTrue( Calculator::is_noise( '0.30000000001', 0.3 ) );

		$GLOBALS['wz_fields'] = array( $this->field( 'code', 'text', '"7"' ) );
		$GLOBALS['wz_meta'][1] = array( 'code' => '007' );
		$this->assertArrayHasKey( 'code', Calculator::recalculate( 1 ) );
		$this->assertSame( '7', $GLOBALS['wz_meta'][1]['code'] );
	}

	/**
	 * A change to something no formula reads writes nothing.
	 */
	public function test_unrelated_update_writes_nothing() {
		$GLOBALS['wz_meta'][1] = array(
			'qty'    => '2',
			'rate'   => '3',
			'total'  => '999',
			'double' => '5',
		);
		$this->update( 'note', 'seen' );
		$this->handler->flush_all();
		$this->assertSame( array( 'note' ), $GLOBALS['wz_writes'] );

		$this->update( 'qty', '4' );
		$this->handler->flush_all();
		$this->assertSame( '12', $GLOBALS['wz_meta'][1]['total'] );
		$this->assertSame( '24', $GLOBALS['wz_meta'][1]['double'] );
	}

	/**
	 * Writing a formula field restores its result and nothing else.
	 */
	public function test_formula_field_update_is_recalculated() {
		$GLOBALS['wz_meta'][1] = array(
			'qty'    => '2',
			'rate'   => '3',
			'total'  => '6',
			'double' => '5',
		);
		$this->update( 'total', '100' );
		$this->handler->flush_all();
		$this->assertSame( '6', $GLOBALS['wz_meta'][1]['total'] );
		$this->assertSame( '5', $GLOBALS['wz_meta'][1]['double'] );
	}

	/**
	 * Reading while the operand is still being written must not use the old one.
	 */
	public function test_no_flush_before_the_operand_is_stored() {
		$GLOBALS['wz_meta'][1] = array(
			'qty'   => '2',
			'rate'  => '3',
			'total' => '6',
		);
		add_filter(
			'acf/pre_update_metadata',
			static function ( $pre, $post_id, $name, $value, $hidden ) {
				if ( 'qty' === $name && ! $hidden ) {
					apply_filters( 'acf/pre_load_value', null, $post_id, array() );
				}
				return $pre;
			},
			1,
			5
		);
		$this->update( 'qty', '5' );
		apply_filters( 'acf/pre_load_value', null, 1, array() );
		$this->assertSame( '15', $GLOBALS['wz_meta'][1]['total'] );
	}

	/**
	 * An unreadable related post keeps the stored value, and dependants keep theirs.
	 */
	public function test_unreadable_related_post_keeps_value() {
		$GLOBALS['wz_fields']  = array(
			$this->field( 'jobs', 'relationship' ),
			$this->field( 'cost', 'number', 'sum(jobs->cost_each)' ),
			$this->field( 'margin', 'number', '100 - cost' ),
			$this->field( 'own', 'number', '1 + 1' ),
		);
		$GLOBALS['wz_private'] = array( 7 );
		$GLOBALS['wz_meta'][1] = array(
			'jobs'   => array( '7' ),
			'cost'   => '40',
			'margin' => '60',
		);
		Calculator::recalculate( 1 );
		$this->assertSame( '40', $GLOBALS['wz_meta'][1]['cost'] );
		$this->assertSame( '60', $GLOBALS['wz_meta'][1]['margin'] );
		$this->assertSame( '2', $GLOBALS['wz_meta'][1]['own'] );
	}

	/**
	 * A failing custom function keeps the stored value, even over a submitted one.
	 */
	public function test_throwing_function_keeps_value_on_save() {
		add_filter(
			'wzcf_functions',
			static function () {
				return array(
					'boom' => array(
						'callback' => static function () {
							throw new \RuntimeException( 'down' );
						},
						'min'      => 0,
						'max'      => 0,
					),
				);
			}
		);
		$GLOBALS['wz_fields']  = array( $this->field( 'live', 'number', 'iferror(boom(), 0)' ) );
		$GLOBALS['wz_meta'][1] = array( 'live' => '8' );
		$_POST                 = array( 'acf' => array( 'field_live' => '' ) );
		add_action(
			'acf/save_post',
			static function () {
				acf_update_value( '', 1, $GLOBALS['wz_fields'][0] );
			}
		);
		do_action( 'acf/save_post', 1 );
		$this->assertSame( '8', $GLOBALS['wz_meta'][1]['live'] );
	}

	/**
	 * The live rows: the amount was typed in and its inputs never filled.
	 *
	 * @return array
	 */
	private function live_rows(): array {
		$GLOBALS['wz_fields']  = array(
			$this->field( 'cost_per_unit' ),
			$this->field( 'cost_no_units' ),
			$this->field( 'cost_fx' ),
			$this->field( 'cost_amount', 'number', 'cost_per_unit*cost_no_units' ),
			$this->field( 'cost_total', 'number', 'cost_amount*cost_fx' ),
		);
		$GLOBALS['wz_meta'][1] = array(
			'cost_fx'     => '1.0',
			'cost_amount' => '525',
			'cost_total'  => '525',
		);

		return $GLOBALS['wz_meta'][1];
	}

	/**
	 * Recalculation and the site check leave a hand-entered amount alone.
	 */
	public function test_blank_inputs_keep_stored_value() {
		$meta = $this->live_rows();
		$this->assertSame( array(), Calculator::recalculate( 1 ) );
		$this->assertSame( array(), ( new \WebberZone\Calculated_Fields\Site_Check() )->compare( 1 )['differences'] );
		$this->assertSame( $meta, $GLOBALS['wz_meta'][1] );

		unset( $GLOBALS['wz_meta'][1]['cost_amount'], $GLOBALS['wz_meta'][1]['cost_total'] );
		// An empty amount stays empty. The total still has one input, fx, so it is calculated.
		$this->assertSame( array( 'cost_total' ), array_keys( Calculator::recalculate( 1 ) ) );
		$this->assertArrayNotHasKey( 'cost_amount', $GLOBALS['wz_meta'][1] );
	}

	/**
	 * A form save keeps what was submitted, and dependants use it.
	 */
	public function test_blank_inputs_keep_submitted_value() {
		$this->live_rows();
		$_POST = array(
			'acf' => array(
				'field_cost_per_unit' => '',
				'field_cost_no_units' => '',
				'field_cost_fx'       => '2',
				'field_cost_amount'   => '600',
				'field_cost_total'    => '525',
			),
		);
		add_action(
			'acf/save_post',
			static function () {
				foreach ( $GLOBALS['wz_fields'] as $field ) {
					acf_update_value( $_POST['acf'][ $field['key'] ], 1, $field );
				}
			}
		);
		do_action( 'acf/save_post', 1 );
		$this->assertSame( '600', $GLOBALS['wz_meta'][1]['cost_amount'] );
		$this->assertSame( '1200', $GLOBALS['wz_meta'][1]['cost_total'] );
	}

	/**
	 * A programmatic update of an input, and then clearing it.
	 */
	public function test_blank_inputs_programmatic() {
		$this->live_rows();
		acf_update_value( '2', 1, $GLOBALS['wz_fields'][2] );
		do_action( 'shutdown' );
		$this->assertSame( '525', $GLOBALS['wz_meta'][1]['cost_amount'] );
		$this->assertSame( '1050', $GLOBALS['wz_meta'][1]['cost_total'] );

		acf_update_value( '10', 1, $GLOBALS['wz_fields'][0] );
		acf_update_value( '3', 1, $GLOBALS['wz_fields'][1] );
		do_action( 'shutdown' );
		$this->assertSame( '30', $GLOBALS['wz_meta'][1]['cost_amount'] );

		acf_update_value( '', 1, $GLOBALS['wz_fields'][0] );
		acf_update_value( '', 1, $GLOBALS['wz_fields'][1] );
		do_action( 'shutdown' );
		$this->assertSame( '30', $GLOBALS['wz_meta'][1]['cost_amount'] );
	}

	/**
	 * An import can set a formula field whose inputs are all blank, in a row too.
	 */
	public function test_blank_inputs_accept_programmatic_value() {
		$this->live_rows();
		unset( $GLOBALS['wz_meta'][1]['cost_amount'], $GLOBALS['wz_meta'][1]['cost_total'] );
		acf_update_value( '600', 1, $GLOBALS['wz_fields'][3] );
		do_action( 'shutdown' );
		$this->assertSame( '600', $GLOBALS['wz_meta'][1]['cost_amount'] );
		$this->assertSame( '600', $GLOBALS['wz_meta'][1]['cost_total'] );

		// Its input is filled, so the total does not take a value.
		acf_update_value( '1', 1, $GLOBALS['wz_fields'][4] );
		do_action( 'shutdown' );
		$this->assertSame( '600', $GLOBALS['wz_meta'][1]['cost_total'] );

		$amount                = $this->field( 'amount', 'number', 'units * 2' );
		$GLOBALS['wz_fields']  = array( $this->field( 'rows', 'repeater', '', array( 'sub_fields' => array( $this->field( 'units' ), $amount ) ) ) );
		$GLOBALS['wz_meta'][1] = array( 'rows' => '1' );
		acf_update_value( '9', 1, array( 'name' => 'rows_0_amount' ) + $amount );
		do_action( 'shutdown' );
		$this->assertSame( '9', $GLOBALS['wz_meta'][1]['rows_0_amount'] );
	}

	/**
	 * An input that has no result does not matter in a branch never taken.
	 */
	public function test_unused_unavailable_input() {
		add_filter(
			'wzcf_functions',
			static function () {
				return array(
					'boom' => array(
						'callback' => static function () {
							throw new \Exception( 'down' );
						},
						'min'      => 0,
						'max'      => 0,
					),
				);
			}
		);
		$GLOBALS['wz_fields']  = array(
			$this->field( 'use_remote' ),
			$this->field( 'remote', 'number', 'boom()' ),
			$this->field( 'manual' ),
			$this->field( 'picked', 'number', 'if(use_remote, remote, manual)' ),
		);
		$GLOBALS['wz_meta'][1] = array(
			'manual' => '5',
			'remote' => '1',
		);
		Calculator::recalculate( 1 );
		$this->assertSame( '5', $GLOBALS['wz_meta'][1]['picked'] );
	}

	/**
	 * A row that cannot be calculated counts as 0 in the legacy aggregates.
	 */
	public function test_failing_row_counts_as_zero() {
		$GLOBALS['wz_fields']  = array(
			$this->field( 'rows', 'repeater', '', array( 'sub_fields' => array( $this->field( 'a' ), $this->field( 'b' ) ) ) ),
			$this->field( 'ratio', 'number', 'sum(rows.a / rows.b)' ),
		);
		$GLOBALS['wz_meta'][1] = array(
			'rows'     => '2',
			'rows_0_a' => '4',
			'rows_0_b' => '2',
			'rows_1_a' => '4',
			'rows_1_b' => '0',
			'ratio'    => '9',
		);
		Calculator::recalculate( 1 );
		$this->assertSame( '2', $GLOBALS['wz_meta'][1]['ratio'] );
	}

	/**
	 * An absent value takes the field's default.
	 */
	public function test_default_value() {
		$GLOBALS['wz_fields'][1]['default_value'] = '4';
		$GLOBALS['wz_meta'][1]                    = array( 'qty' => '2' );
		Calculator::recalculate( 1 );
		$this->assertSame( '8', $GLOBALS['wz_meta'][1]['total'] );
	}

	/**
	 * A paginated page with moved, inserted, deleted and new rows.
	 */
	public function test_paginated_row_order() {
		$meta = array( 'rows' => '4' );
		foreach ( array( 'A', 'B', 'C', 'D' ) as $i => $id ) {
			$meta[ "rows_{$i}_id" ] = $id;
		}
		$tree   = new Tree(
			static function ( $name ) use ( $meta ) {
				return $meta[ $name ] ?? null;
			},
			true,
			true
		);
		$record = $tree->record(
			array(
				$this->field(
					'rows',
					'repeater',
					'',
					array(
						'pagination' => 1,
						'sub_fields' => array( $this->field( 'id', 'text' ), $this->field( 'tag', 'text', 'id' ) ),
					)
				),
			),
			array(
				'field_rows' => array(
					'row-1' => array( 'acf_deleted' => '1' ),
					'row-3' => array(
						'acf_reordered' => '0',
						'field_id'      => 'D',
						'field_tag'     => '',
					),
					'n1'    => array(
						'acf_reordered' => '2',
						'field_id'      => 'X',
					),
					'n2'    => array( 'field_id' => 'Y' ),
				),
			)
		);

		// Expected order as ACF's repeater stores it: D moved first, X inserted, Y appended.
		$this->assertSame( array( 'D', 'A', 'X', 'C', 'Y' ), array_column( $record['rows'], 'id' ) );
		$this->assertSame( 'rows_0_tag', $record['rows'][0]['tag']->name );
		$this->assertSame( 'field_rows/row-3/field_tag', $record['rows'][0]['tag']->field['wzcf_input'] );
	}

	/**
	 * A programmatic write to a formula field with no available result keeps the stored value.
	 */
	public function test_unavailable_programmatic_write_keeps_value() {
		$GLOBALS['wz_fields']  = array( $this->field( 'jobs' ), $this->field( 'cost', 'number', 'sum(jobs->each)' ) );
		$GLOBALS['wz_private'] = array( 7 );
		$GLOBALS['wz_meta'][1] = array(
			'jobs' => '7',
			'cost' => '40',
		);
		acf_update_value( '100', 1, $GLOBALS['wz_fields'][1] );
		$this->handler->flush_all();
		$this->assertSame( '40', $GLOBALS['wz_meta'][1]['cost'] );
	}

	/**
	 * With nothing stored, a submitted number is not kept when there is no result.
	 */
	public function test_unavailable_save_with_nothing_stored() {
		$GLOBALS['wz_fields']  = array( $this->field( 'jobs' ), $this->field( 'cost', 'number', 'sum(jobs->each)' ) );
		$GLOBALS['wz_private'] = array( 7 );
		$_POST                 = array(
			'acf' => array(
				'field_jobs' => '7',
				'field_cost' => '123',
			),
		);
		add_action(
			'acf/save_post',
			static function () {
				acf_update_value( '7', 1, $GLOBALS['wz_fields'][0] );
				acf_update_value( '123', 1, $GLOBALS['wz_fields'][1] );
			}
		);
		do_action( 'acf/save_post', 1 );
		$this->assertSame( '', $GLOBALS['wz_meta'][1]['cost'] );
	}

	/**
	 * Reordered rows: unsent operands are positional, kept values follow their row.
	 */
	public function test_reordered_rows_without_pagination() {
		$meta = array(
			'rows'        => '2',
			'rows_0_id'   => 'A',
			'rows_0_qty'  => '1',
			'rows_0_cost' => '10',
			'rows_1_id'   => 'B',
			'rows_1_qty'  => '2',
			'rows_1_cost' => '20',
		);
		$tree = new Tree(
			static function ( $name ) use ( $meta ) {
				return $meta[ $name ] ?? null;
			}
		);
		$rows = $tree->record(
			array(
				$this->field(
					'rows',
					'repeater',
					'',
					array( 'sub_fields' => array( $this->field( 'id' ), $this->field( 'qty' ), $this->field( 'cost', 'number', 'qty' ) ) )
				),
			),
			array(
				'field_rows' => array(
					'row-1' => array( 'field_id' => 'B' ),
					'row-0' => array( 'field_id' => 'A' ),
				),
			)
		)['rows'];

		$this->assertSame( '1', $rows[0]['qty'] );
		$this->assertSame( 'rows_0_cost', $rows[0]['cost']->name );
		$this->assertSame( 'rows_1_cost', $rows[0]['cost']->field['wzcf_from'] );
	}

	/**
	 * A read during a deletion does not recalculate from the value being removed.
	 */
	public function test_deletion_is_listed_until_done() {
		$GLOBALS['wz_meta'][1] = array(
			'qty'   => '2',
			'rate'  => '3',
			'total' => '6',
		);
		add_filter(
			'acf/pre_delete_metadata',
			static function ( $pre, $post_id, $name, $hidden ) {
				if ( 'qty' === $name && ! $hidden ) {
					apply_filters( 'acf/pre_load_value', null, $post_id, array() );
				}
				return $pre;
			},
			1,
			4
		);
		acf_update_value( null, 1, $GLOBALS['wz_fields'][0] );
		apply_filters( 'acf/pre_load_value', null, 1, array() );
		$this->assertSame( '0', $GLOBALS['wz_meta'][1]['total'] );
	}

	/**
	 * The old plugin's figures for rows of 10/2, 8/0 and 6/3.
	 */
	public function test_legacy_aggregates_with_a_failing_row() {
		$rows = array();
		foreach ( array( array( 10, 2 ), array( 8, 0 ), array( 6, 3 ) ) as list( $y, $z ) ) {
			$rows[] = array(
				'y' => $y,
				'z' => $z,
			);
		}
		$expected  = array(
			'sum'     => 7.0,
			'average' => 7 / 3,
			'count'   => 3.0,
			'min'     => 0.0,
			'max'     => 5.0,
		);
		$evaluator = new \WebberZone\Calculated_Fields\Engine\Evaluator();
		foreach ( $expected as $name => $value ) {
			$this->assertEqualsWithDelta( $value, $evaluator->evaluate( "{$name}(rows.y / rows.z)", array( 'rows' => $rows ) ), 1e-12, $name );
		}
	}

	/**
	 * Rewriting rows by position, as delete_row() does, keeps each row's own value when there is no result.
	 */
	public function test_moved_row_keeps_its_own_value() {
		$amount                = $this->field( 'amount', 'number', 'sum(jobs->each)' );
		$rows                  = $this->field( 'rows', 'repeater', '', array( 'sub_fields' => array( $this->field( 'jobs' ), $amount ) ) );
		$GLOBALS['wz_fields']  = array( $rows );
		$GLOBALS['wz_private'] = array( 7 );
		$GLOBALS['wz_meta'][1] = array(
			'rows'          => '2',
			'rows_0_jobs'   => '7',
			'rows_0_amount' => '100',
			'rows_1_jobs'   => '7',
			'rows_1_amount' => '200',
		);
		// Stands in for the repeater's own update_value(), which writes each row by position.
		add_filter(
			'acf/update_value',
			static function ( $value, $post_id, $field ) {
				if ( 'rows' !== $field['name'] ) {
					return $value;
				}
				foreach ( array_values( $value ) as $i => $row ) {
					foreach ( $field['sub_fields'] as $sub_field ) {
						$name              = $sub_field['name'];
						$sub_field['name'] = "rows_{$i}_{$name}";
						acf_update_value( $row[ $name ], $post_id, $sub_field );
					}
				}
				return (string) count( $value );
			},
			10,
			3
		);

		acf_update_value(
			array(
				array(
					'jobs'   => '7',
					'amount' => '200',
				),
			),
			1,
			$rows
		);
		$this->handler->flush_all();
		$this->assertSame( '200', $GLOBALS['wz_meta'][1]['rows_0_amount'] );
	}

	/**
	 * Another changed object must not flush while the old values of this one are being read.
	 */
	public function test_snapshot_does_not_flush_another_object_early() {
		$GLOBALS['wz_fields'] = array(
			$this->field( 'link', 'relationship' ),
			$this->field( 'qty' ),
			$this->field( 'peer', 'number', 'sum(link->qty)' ),
		);
		$GLOBALS['wz_meta']   = array(
			1 => array(
				'link'  => '2',
				'_link' => 'field_link',
				'qty'   => '1',
				'_qty'  => 'field_qty',
				'peer'  => '1',
			),
			2 => array(
				'link'  => '1',
				'_link' => 'field_link',
				'qty'   => '1',
				'_qty'  => 'field_qty',
				'peer'  => '1',
			),
		);
		acf_update_value( '1', 2, $GLOBALS['wz_fields'][1] );
		acf_update_value( '5', 1, $GLOBALS['wz_fields'][1] );
		$this->handler->flush_all();
		$this->assertSame( '5', $GLOBALS['wz_meta'][2]['peer'] );
	}
}

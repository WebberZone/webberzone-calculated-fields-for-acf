<?php
/**
 * Site check, formula tester and permissions.
 *
 * @package WebberZone_Calculated_Fields
 */

use WebberZone\Calculated_Fields\Admin\Tools_Controller;
use WebberZone\Calculated_Fields\Formula_Tester;
use WebberZone\Calculated_Fields\Site_Check;

require_once dirname( __DIR__ ) . '/stubs.php';

/**
 * The logic behind the admin screen.
 */
class ScreenTest extends \Yoast\PHPUnitPolyfills\TestCases\TestCase {

	/**
	 * Two posts, one with a stale total.
	 */
	protected function set_up() {
		$GLOBALS['wz_hooks']   = array();
		$GLOBALS['wz_writes']  = array();
		$GLOBALS['wz_private'] = array();
		$GLOBALS['wz_caps']    = array();
		$field                 = static function ( $name, $formula = '' ) {
			return array(
				'key'     => "field_{$name}",
				'name'    => $name,
				'_name'   => $name,
				'type'    => 'number',
				'formula' => $formula,
				'parent'  => 'group_1',
			);
		};
		$GLOBALS['wz_fields']  = array( $field( 'qty' ), $field( 'total', 'qty * 2' ), $field( 'bad', 'nope + 1' ) );
		$GLOBALS['wz_meta']    = array(
			1 => array(
				'qty'   => '2',
				'total' => '4',
				'bad'   => '0',
			),
			2 => array(
				'qty'   => '5',
				'total' => '999',
				'bad'   => '0',
			),
		);
	}

	/**
	 * Differences are reported in batches and nothing is written.
	 */
	public function test_check_is_batched_and_read_only() {
		$before = $GLOBALS['wz_meta'];
		$check  = new Site_Check();

		$first = $check->batch( array( 1, 2 ), 0, 1 );
		$this->assertSame( 1, $first['next'] );
		$this->assertSame( array(), $first['differences'] );

		$second = $check->batch( array( 1, 2 ), 1, 1 );
		$this->assertNull( $second['next'] );
		$this->assertSame( 'total', $second['differences'][0]['field'] );
		$this->assertSame( '999', $second['differences'][0]['old'] );

		$this->assertSame( $before, $GLOBALS['wz_meta'] );
		$this->assertSame( array(), $GLOBALS['wz_writes'] );
	}

	/**
	 * Repeater rows are compared under the names a real write would use.
	 */
	public function test_check_matches_dry_run_on_rows() {
		$sub_field                        = $GLOBALS['wz_fields'][1];
		$GLOBALS['wz_fields']             = array(
			array(
				'sub_fields' => array( $GLOBALS['wz_fields'][0], $sub_field ),
				'type'       => 'repeater',
			) + array(
				'key'     => 'field_rows',
				'name'    => 'rows',
				'_name'   => 'rows',
				'formula' => '',
			) + $sub_field,
		);
		$GLOBALS['wz_meta'][1]            = array(
			'rows'         => '2',
			'rows_0_qty'   => '1',
			'rows_0_total' => '2',
			'rows_1_qty'   => '3',
			'rows_1_total' => '0',
		);

		$dry      = \WebberZone\Calculated_Fields\ACF\Calculator::recalculate( 1, true );
		$compared = array_column( ( new Site_Check() )->compare( 1 )['differences'], null, 'field' );

		$this->assertSame( array( 'rows_1_total' ), array_keys( $dry ) );
		$this->assertSame( array_keys( $dry ), array_keys( $compared ) );
		$this->assertSame( $dry['rows_1_total']['new'], $compared['rows_1_total']['new'] );
	}

	/**
	 * Lint counts formulas and names the problem.
	 */
	public function test_lint() {
		$lint = ( new Site_Check() )->lint();
		$this->assertSame( 2, $lint['count'] );
		$this->assertCount( 1, $lint['problems'] );
		$this->assertStringContainsString( 'nope', $lint['problems'][0] );
	}

	/**
	 * The tester gives a result or a positioned error.
	 */
	public function test_tester() {
		$tester = new Formula_Tester();
		$this->assertSame( '30', $tester->run( 'qty * price', "qty = 3\nprice = 10" )['result'] );
		$this->assertSame( '7', $tester->run( 'sum(rows.a)', '{"rows":[{"a":3},{"a":4}]}' )['result'] );
		$error = $tester->run( '1 + ', '' );
		$this->assertFalse( $error['valid'] );
		$this->assertGreaterThan( 0, $error['position'] );
		$this->assertFalse( $tester->run( '1', 'no equals sign' )['valid'] );
		foreach ( array( 'relationship->field', 'post.title', 'option.x' ) as $formula ) {
			$this->assertFalse( $tester->run( $formula, 'relationship = 5' )['valid'], $formula );
		}
	}

	/**
	 * Only people who manage field groups may use the routes.
	 */
	public function test_permissions() {
		$controller = new Tools_Controller();
		$this->assertFalse( $controller->can_manage() );
		$GLOBALS['wz_caps'] = array( 'edit_posts' );
		$this->assertFalse( $controller->can_manage() );
		$GLOBALS['wz_caps'] = array( 'manage_options' );
		$this->assertTrue( $controller->can_manage() );
	}

	/**
	 * The self-contained operator examples on the screen are true.
	 */
	public function test_operator_examples() {
		$page = file_get_contents( dirname( __DIR__, 2 ) . '/includes/admin/views/page.php' );
		preg_match_all( "/\), '([^'\\n]+)  =>  ([^'\\n]+)' \)/", $page, $found, PREG_SET_ORDER );
		$this->assertCount( 6, $found );
		foreach ( $found as list( , $formula, $expected ) ) {
			$this->assertSame( trim( $expected, '"' ), ( new Formula_Tester() )->run( $formula, '' )['result'], $formula );
		}
	}

	/**
	 * Every built-in function has a description and an example on the screen.
	 */
	public function test_reference_is_complete() {
		$strings   = require dirname( __DIR__, 2 ) . '/includes/admin/reference-strings.php';
		$functions = new \WebberZone\Calculated_Fields\Engine\Functions();
		foreach ( $functions->names() as $name ) {
			$this->assertSame( $functions->get( $name )['description'], $strings[ $name ][0] ?? null, $name );
			$this->assertNotSame( '', $strings[ $name ][1], $name );
		}
	}
}

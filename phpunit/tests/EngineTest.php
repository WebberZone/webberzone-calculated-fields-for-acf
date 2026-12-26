<?php
/**
 * Engine tests.
 *
 * @package WebberZone_Calculated_Fields
 */

use PHPUnit\Framework\TestCase;
use WebberZone\Calculated_Fields\Engine\Cell;
use WebberZone\Calculated_Fields\Engine\Date_Value;
use WebberZone\Calculated_Fields\Engine\Evaluator;
use WebberZone\Calculated_Fields\Engine\Formula_Error;
use WebberZone\Calculated_Fields\Engine\Functions;
use WebberZone\Calculated_Fields\Engine\Value;

/**
 * Runs the shared fixtures against the PHP engine.
 */
class EngineTest extends TestCase {

	private static function document(): array {
		return json_decode( file_get_contents( dirname( __DIR__, 2 ) . '/tests/fixtures/engine.json' ), true );
	}

	public static function cases(): array {
		$out = array();
		foreach ( self::document()['cases'] as $case ) {
			$out[ $case['f'] ] = array( $case );
		}

		return $out;
	}

	/**
	 * @dataProvider cases
	 */
	public function test_case( array $case ): void {
		$document  = self::document();
		$evaluator = new Evaluator( null, null, $document['now'] );
		try {
			$result = $evaluator->evaluate( $case['f'], $document['data'] );
		} catch ( Formula_Error $e ) {
			$this->assertTrue( $case['error'] ?? false, $e->getMessage() );
			return;
		}
		$this->assertArrayNotHasKey( 'error', $case, 'Expected an error.' );
		$this->assertSameValue( $case['expected'], $result );
	}

	private function assertSameValue( $expected, $actual ): void {
		if ( $actual instanceof Date_Value ) {
			$actual = (string) $actual;
		}
		if ( is_array( $expected ) ) {
			$this->assertIsArray( $actual );
			$this->assertCount( count( $expected ), $actual );
			foreach ( $expected as $key => $value ) {
				$this->assertSameValue( $value, $actual[ $key ] );
			}
		} elseif ( is_int( $expected ) || is_float( $expected ) ) {
			$this->assertIsNotString( $actual );
			$this->assertEqualsWithDelta( (float) $expected, (float) $actual, 1e-9 );
		} else {
			$this->assertSame( $expected, $actual );
		}
	}

	public function test_committed_fixture_matches_parser(): void {
		$this->assertSame( wzcf_fixture_json(), file_get_contents( dirname( __DIR__, 2 ) . '/tests/fixtures/engine.json' ) );
	}

	public function test_every_function_has_a_case_and_is_documented(): void {
		$cases = implode( "\n", array_column( self::document()['cases'], 'f' ) ) . "\nrow_number( running_total(";
		$docs  = file_get_contents( dirname( __DIR__, 2 ) . '/docs/formulas.md' );
		foreach ( ( new Functions() )->names() as $name ) {
			$this->assertMatchesRegularExpression( '/(?<![a-z0-9_])' . $name . '\s*\(/i', $cases, "No fixture for {$name}" );
			$this->assertStringContainsString( '`' . $name . '(', $docs, "{$name} missing from docs" );
		}
	}

	public function test_trees(): void {
		foreach ( wzcf_fixture_trees() as $tree ) {
			$build = static function ( array $data ) use ( &$build ) {
				foreach ( $data as $key => $value ) {
					if ( is_array( $value ) && isset( $value['$f'] ) ) {
						$data[ $key ] = new Cell( $value['$f'], $value['$t'], $value['$d'] ?? null );
						$data[ $key ]->current = $value['$c'] ?? '';
					} elseif ( is_array( $value ) ) {
						$data[ $key ] = $build( $value );
					}
				}
				return $data;
			};
			$cells = ( new Evaluator() )->calculate( $build( $tree['data'] ) );
			$this->assertCount( count( $tree['expected'] ), $cells );
			foreach ( $tree['expected'] as $i => $expected ) {
				$this->assertSameValue( $expected, $cells[ $i ]->value );
			}
		}
	}

	public function test_blank_related_value_is_kept(): void {
		$resolver      = new class() extends \WebberZone\Calculated_Fields\Engine\Resolver {
			/**
			 * A selected post whose field is blank.
			 *
			 * @param mixed  $ids    IDs.
			 * @param string $member Field.
			 * @return mixed
			 */
			public function follow( $ids, string $member ) {
				return '';
			}
		};
		$cell          = new Cell( 'client->rate * 2' );
		$cell->current = '525';
		( new Evaluator( null, $resolver ) )->calculate(
			array(
				'client' => '7',
				'total'  => $cell,
			)
		);
		$this->assertTrue( $cell->kept );
		$this->assertSame( '525', $cell->value );
	}

	public function test_cycle_is_reported(): void {
		$cells = ( new Evaluator() )->calculate(
			array(
				'a' => new Cell( 'b + 1' ),
				'b' => new Cell( 'a + 1' ),
			)
		);
		$this->assertSame( 'Circular reference.', $cells[0]->error );
		$this->assertSame( 0, $cells[1]->value );
	}

	public function test_storage_matches_native_float_strings(): void {
		foreach ( array( 0.1 + 0.2, 1 / 3, 83333.333333333333, -1.5e-10 ) as $number ) {
			$this->assertSame( (string) $number, (string) Value::coerce( $number, 'number' ) );
		}
		$this->assertSame( 15, Value::coerce( 15.0, 'text' ) );
		$this->assertSame( 0, Value::coerce( INF, 'number' ) );
		$this->assertSame( '', Value::coerce( '', 'date_picker' ) );
		$this->assertSame( '2025-01-02 00:00:00', Value::coerce( '20250102', 'date_time_picker' ) );
		$this->assertSame( '1.50', Value::coerce( 1.5, 'number', 2 ) );
	}

	public function test_custom_functions_and_limits(): void {
		$evaluator = new Evaluator(
			new Functions(
				array(
					'twice' => array(
						'callback' => static function ( $x ) {
							return 2 * $x;
						},
						'min'      => 1,
						'max'      => 1,
					),
					'sum'   => array( 'callback' => 'strlen' ),
				)
			)
		);
		$this->assertSame( 8.0, $evaluator->evaluate( 'twice(4)' ) );
		$this->assertSame( 3.0, $evaluator->evaluate( 'sum(1, 2)' ) );
		foreach ( array( str_repeat( '(', 100 ) . '1' . str_repeat( ')', 100 ), str_repeat( '1+', 3000 ) . '1', 'system("id")', 'phpinfo()' ) as $formula ) {
			try {
				$evaluator->evaluate( $formula );
				$this->fail( "No error for {$formula}" );
			} catch ( Formula_Error $e ) {
				$this->assertNotSame( '', $e->getMessage() );
			}
		}
	}
}

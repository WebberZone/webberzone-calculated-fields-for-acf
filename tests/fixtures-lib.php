<?php
/**
 * Shared fixture data for the PHP and JavaScript engines.
 *
 * @package WebberZone_Calculated_Fields
 */

require_once __DIR__ . '/autoload.php';

/**
 * Data tree used by every case. Cells are written as { "$f": formula, "$t": type }.
 *
 * @return array
 */
function wzcf_fixture_data(): array {
	return array(
		'qty'        => '3',
		'price'      => '10',
		'rate'       => 2,
		'factor'     => 9,
		'blank'      => '',
		'text_value' => 'abc',
		'choice'     => 'b',
		'd'          => '20250315',
		'my-field'   => 4,
		'2nd'        => 5,
		'grp'        => array( 'x' => 7 ),
		'none'       => array(),
		'rows'       => array(
			array(
				'a'      => '2',
				'b'      => '3',
				'price'  => '10',
				'zero'   => 0,
				'paid'   => 1,
				'name'   => 'Ann',
				'my col' => 1,
			),
			array(
				'a'      => '4',
				'b'      => '5',
				'price'  => '20',
				'zero'   => 0,
				'paid'   => 0,
				'name'   => 'Bob',
				'my col' => 2,
			),
		),
		'orders'     => array(
			array(
				'fee'   => 3,
				'items' => array( array( 'q' => 1 ), array( 'q' => 2 ) ),
			),
			array(
				'fee'   => 5,
				'items' => array( array( 'q' => 3 ), array( 'q' => 4 ) ),
			),
		),
	);
}

/**
 * Data trees with formula cells, and the values each cell must end with.
 *
 * @return array
 */
function wzcf_fixture_trees(): array {
	$cell = static function ( string $formula, string $type = 'number' ): array {
		return array(
			'$f' => $formula,
			'$t' => $type,
		);
	};
	$row  = static function ( $a, $b ) use ( $cell ): array {
		return array(
			'a'       => $a,
			'b'       => $b,
			'total'   => $cell( 'a*b' ),
			'running' => $cell( 'running_total(total)' ),
			'n'       => $cell( 'row_number()' ),
			'share'   => $cell( 'total / sum(parent.rows.total)' ),
		);
	};

	$kept = static function ( string $formula, $current ) use ( $cell ): array {
		return $cell( $formula ) + array( '$c' => $current );
	};

	return array(
		array(
			// The live rows: inputs never entered, so the hand-entered amount stands.
			'data'     => array(
				'fx'     => '1.0',
				'amount' => $kept( 'per_unit * units', '525' ),
				'total'  => $kept( 'amount * fx', '525' ),
				'empty'  => $kept( 'per_unit * units', '' ),
				'ratio'  => $kept( 'per_unit / units', '7' ),
				'some'   => $kept( 'fx * units', '525' ),
				'fixed'  => $kept( '2 * 3', '525' ),
				'handle' => $kept( 'coalesce(per_unit, 0) * 2', '525' ),
				'isit'   => $kept( 'if(isblank(per_unit), 4, 5)', '525' ),
				'quoted' => $kept( 'if(per_unit == "", 4, 5)', '525' ),
				'case'   => $kept( 'switch(per_unit, "", 4, 5)', '525' ),
				'rows'   => array(),
				'summed' => $kept( 'sum(rows.a)', '525' ),
				'per_unit' => '',
				'units'    => '',
			),
			'expected' => array( '525', 525, '', '7', 0, 6, 0, 4, 4, 4, 0 ),
		),
		array(
			'data'     => array(
				'grand' => $cell( 'sum(rows.total)', 'text' ),
				'rate'  => 2,
				'rows'  => array( $row( '2', '3' ), $row( '4', '5' ) ),
				'grp'   => array(
					'x' => 5,
					'y' => $cell( 'x * parent.rate + parent_rate' ),
				),
				'viag'  => $cell( 'grp.y + grp_x' ),
				'c1'    => $cell( 'c2 + 1' ),
				'c2'    => $cell( 'c1 + 1' ),
				'after' => $cell( 'c1 + 7' ),
				'due'   => $cell( 'date_add("20250101", rate, "days")', 'date_picker' ),
				'flag'  => $cell( 'rate > 1', 'true_false' ),
				'word'  => $cell( '"n" & rate', 'text' ),
				'fixed' => array(
					'$f' => 'rate / 3',
					'$t' => 'number',
					'$d' => 2,
				),
				'bad'   => $cell( 'rate +', 'date_picker' ),
			),
			'expected' => array(
				26,
				6,
				6,
				1,
				0.23076923076923078,
				20,
				26,
				2,
				0.7692307692307693,
				12,
				17,
				0,
				0,
				7,
				'20250103',
				1,
				'n2',
				'0.67',
				'',
			),
		),
	);
}

/**
 * Fixture document.
 *
 * @return string
 * @throws Exception When a case line is malformed.
 */
function wzcf_fixture_json(): string {
	$functions = new \WebberZone\Calculated_Fields\Engine\Functions();
	$cases     = array();

	foreach ( file( __DIR__ . '/cases.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $line ) {
		if ( '#' === $line[0] ) {
			continue;
		}
		$at       = strrpos( $line, ' => ' );
		$formula  = substr( $line, 0, $at );
		$expected = substr( $line, $at + 4 );
		$case     = array( 'f' => $formula );
		if ( 'ERR' === $expected ) {
			$case['error'] = true;
		} else {
			$case['expected'] = json_decode( $expected, true, 512, JSON_THROW_ON_ERROR );
		}
		try {
			$case['ast'] = ( new \WebberZone\Calculated_Fields\Engine\Parser( $functions ) )->parse( $formula );
		} catch ( \WebberZone\Calculated_Fields\Engine\Formula_Error $e ) {
			$case['ast'] = null;
		}
		$cases[] = $case;
	}

	$trees = wzcf_fixture_trees();
	$asts  = array();
	array_walk_recursive(
		$trees,
		static function ( $value, $key ) use ( $functions, &$asts ) {
			if ( '$f' === $key ) {
				try {
					$asts[ $value ] = ( new \WebberZone\Calculated_Fields\Engine\Parser( $functions ) )->parse( $value );
				} catch ( \WebberZone\Calculated_Fields\Engine\Formula_Error $e ) {
					$asts[ $value ] = null;
				}
			}
		}
	);

	$names = array();
	foreach ( $functions->names() as $name ) {
		$spec           = $functions->get( $name );
		$names[ $name ] = array(
			'list' => $spec['list'],
		);
	}

	return json_encode(
		array(
			'now'       => '2025-12-25 10:30:00',
			'functions' => $names,
			'data'      => wzcf_fixture_data(),
			'cases'     => $cases,
			'trees'     => $trees,
			'asts'      => $asts,
		),
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
	) . "\n";
}

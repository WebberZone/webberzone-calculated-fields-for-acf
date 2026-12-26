<?php
/**
 * Function registry.
 *
 * @package WebberZone_Calculated_Fields
 */

declare(strict_types=1);

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception text is data, escaped where it is shown.

namespace WebberZone\Calculated_Fields\Engine;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	die;
}

/**
 * Registry of the functions formulas may call. Only names listed here ever run.
 *
 * @since 1.0.0
 */
class Functions {

	/**
	 * Longest text a formula may build, in bytes.
	 *
	 * @since 1.0.0
	 */
	public const MAX_TEXT = 100000;

	/**
	 * Built-in table.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	private array $table;

	/**
	 * Alternative spellings.
	 *
	 * @since 1.0.0
	 */
	private const ALIASES = array(
		'arcsin'  => 'asin',
		'arccos'  => 'acos',
		'arctan'  => 'atan',
		'arcsinh' => 'asinh',
		'arccosh' => 'acosh',
		'arctanh' => 'atanh',
		'arsinh'  => 'asinh',
		'arcosh'  => 'acosh',
		'artanh'  => 'atanh',
	);

	/**
	 * Custom PHP functions.
	 *
	 * @since 1.0.0
	 *
	 * @var array
	 */
	private array $custom = array();

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param array $custom Custom functions as name => array( 'callback' => callable, 'min' => int, 'max' => int|null ).
	 */
	public function __construct( array $custom = array() ) {
		$this->table = require __DIR__ . '/functions-table.php';

		foreach ( $custom as $name => $spec ) {
			$name = strtolower( (string) $name );
			if ( ! preg_match( '/^[a-z_]\w*$/', $name ) || $this->has( $name ) || empty( $spec['callback'] ) || ! is_callable( $spec['callback'] ) ) {
				continue;
			}
			$this->custom[ $name ] = array(
				'callback' => $spec['callback'],
				'min'      => (int) ( $spec['min'] ?? 0 ),
				'max'      => isset( $spec['max'] ) ? (int) $spec['max'] : null,
			);
		}
	}

	/**
	 * Is this a function name?
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Name, any case.
	 * @return bool
	 */
	public function has( string $name ): bool {
		$name = strtolower( $name );

		return isset( $this->table[ $name ] ) || isset( self::ALIASES[ $name ] ) || isset( $this->custom[ $name ] );
	}

	/**
	 * Built-in function names.
	 *
	 * @since 1.0.0
	 *
	 * @return string[]
	 */
	public function names(): array {
		return array_keys( $this->table );
	}

	/**
	 * Details of a function.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name Lower-case name.
	 * @return array{min: int, max: int|null, list: bool, raw: bool, custom: bool, category: string, usage: string, description: string}
	 */
	public function get( string $name ): array {
		if ( isset( $this->custom[ $name ] ) ) {
			return array(
				'min'         => $this->custom[ $name ]['min'],
				'max'         => $this->custom[ $name ]['max'],
				'list'        => false,
				'raw'         => false,
				'custom'      => true,
				'category'    => 'Custom',
				'usage'       => $name . '()',
				'description' => '',
			);
		}
		$row = $this->table[ self::ALIASES[ $name ] ?? $name ];

		return array(
			'min'         => $row[0],
			'max'         => $row[1],
			'list'        => 'l' === $row[2],
			'raw'         => 'z' === $row[2],
			'custom'      => false,
			'category'    => $row[3],
			'usage'       => $row[4],
			'description' => $row[5],
		);
	}

	/**
	 * Run a function.
	 *
	 * @since 1.0.0
	 *
	 * @param Evaluator $evaluator Evaluator.
	 * @param string    $name      Lower-case name.
	 * @param array     $nodes     Argument nodes.
	 * @param array     $frame     Frame.
	 * @return mixed
	 * @throws Unavailable When there is no result.
	 */
	public function call( Evaluator $evaluator, string $name, array $nodes, array $frame ) {
		$name = self::ALIASES[ $name ] ?? $name;
		$spec = $this->get( $name );

		if ( $spec['raw'] ) {
			return $this->lazy( $evaluator, $name, $nodes, $frame );
		}

		$args = array();
		foreach ( $nodes as $node ) {
			$args[] = $spec['list'] ? $evaluator->map( $node, $frame, $name ) : $evaluator->run( $node, $frame );
		}

		if ( $spec['custom'] ) {
			foreach ( $args as $i => $arg ) {
				$args[ $i ] = $arg instanceof Date_Value ? (string) $arg : $arg;
			}
			try {
				$result = call_user_func_array( $this->custom[ $name ]['callback'], $args );
			} catch ( \Throwable $e ) {
				throw new Unavailable( '%s', 0, $e->getMessage() );
			}
			return is_int( $result ) ? (float) $result : $result;
		}

		switch ( $spec['category'] ) {
			case 'Lists':
				return Functions_List::call( $name, $args );
			case 'Logic':
				if ( $spec['list'] ) {
					return Functions_List::logic( $name, $args );
				}
				break;
			case 'Math':
				if ( $spec['list'] ) {
					return Functions_List::integers( $name, $args );
				}
				break;
			case 'Money':
				if ( $spec['list'] ) {
					return Functions_List::npv( $args );
				}
				break;
			case 'Text':
				if ( $spec['list'] ) {
					return Functions_List::concat( $args );
				}
				break;
		}

		if ( 'networkdays' === $name || 'workday' === $name ) {
			return Functions_Date::call( $name, $args, $evaluator->now );
		}

		return $evaluator->broadcast(
			static function ( ...$values ) use ( $name, $spec, $evaluator ) {
				switch ( $spec['category'] ) {
					case 'Math':
						return Functions_Math::call( $name, $values );
					case 'Text':
						return Functions_Text::call( $name, $values );
					case 'Dates':
						return Functions_Date::call( $name, $values, $evaluator->now );
					case 'Money':
						return Functions_Math::money( $name, $values );
				}
				switch ( $name ) {
					case 'not':
						return ! Value::to_bool( $values[0] );
					case 'isblank':
						return Value::is_blank( $values[0] );
					case 'isnumber':
						return Value::is_numeric( $values[0] );
					case 'between':
						return Value::compare( $values[0], $values[1] ) >= 0 && Value::compare( $values[0], $values[2] ) <= 0;
				}
				throw new Formula_Error( 'Unknown function.' );
			},
			$args
		);
	}

	/**
	 * Functions that decide for themselves which arguments to evaluate.
	 *
	 * @since 1.0.0
	 *
	 * @param Evaluator $evaluator Evaluator.
	 * @param string    $name      Name.
	 * @param array     $nodes     Argument nodes.
	 * @param array     $frame     Frame.
	 * @return mixed
	 * @throws Formula_Error On any error.
	 * @throws Unavailable When there is no result.
	 */
	private function lazy( Evaluator $evaluator, string $name, array $nodes, array $frame ) {
		switch ( $name ) {
			case 'if':
				if ( Value::to_bool( $evaluator->run( $nodes[0], $frame ) ) ) {
					return $evaluator->run( $nodes[1], $frame );
				}
				return isset( $nodes[2] ) ? $evaluator->run( $nodes[2], $frame ) : '';

			case 'ifs':
				$count = count( $nodes );
				for ( $i = 0; $i + 1 < $count; $i += 2 ) {
					if ( Value::to_bool( $evaluator->run( $nodes[ $i ], $frame ) ) ) {
						return $evaluator->run( $nodes[ $i + 1 ], $frame );
					}
				}
				return $count % 2 ? $evaluator->run( $nodes[ $count - 1 ], $frame ) : '';

			case 'switch':
				$value = $evaluator->run( $nodes[0], $frame );
				$count = count( $nodes );
				for ( $i = 1; $i + 1 < $count; $i += 2 ) {
					if ( 0 === Value::compare( $value, $evaluator->run( $nodes[ $i ], $frame ) ) ) {
						return $evaluator->run( $nodes[ $i + 1 ], $frame );
					}
				}
				return 0 === $count % 2 ? $evaluator->run( $nodes[ $count - 1 ], $frame ) : '';

			case 'iferror':
				try {
					return $evaluator->run( $nodes[0], $frame );
				} catch ( Unavailable $e ) {
					throw $e;
				} catch ( Formula_Error $e ) {
					return $evaluator->run( $nodes[1], $frame );
				}

			case 'coalesce':
				foreach ( $nodes as $node ) {
					$value = $evaluator->run( $node, $frame );
					if ( ! Value::is_blank( $value ) ) {
						return $value;
					}
				}
				return '';

			case 'choose':
				$index = (int) Value::to_number( $evaluator->run( $nodes[0], $frame ) );
				if ( $index < 1 || $index >= count( $nodes ) ) {
					throw new Formula_Error( 'Choose index out of range.' );
				}
				return $evaluator->run( $nodes[ $index ], $frame );

			case 'row_number':
				$scope = $this->row_scope( $frame );
				return (float) ( $scope[0]['i'] + 1 );

			case 'running_total':
				list( $scope, $key ) = $this->row_scope( $frame );
				$total               = 0.0;
				for ( $i = 0; $i <= $scope['i']; $i++ ) {
					$frame[ $key ][ count( $frame[ $key ] ) - 1 ] = array(
						'r' => $scope['s'][ $i ],
						'i' => $i,
						's' => $scope['s'],
					);
					$total                                       += Value::to_number( $evaluator->run( $nodes[0], $frame ) );
				}
				return $total;

			case 'label':
				if ( 'r' !== $nodes[0][0] ) {
					throw new Formula_Error( 'label() needs a field name.' );
				}
				$path  = $nodes[0][1];
				$field = $path[ count( $path ) - 1 ];
				return $evaluator->broadcast(
					static function ( $value ) use ( $evaluator, $field ) {
						return $evaluator->resolver->label( $field, $value );
					},
					array( $evaluator->run( $nodes[0], $frame ) )
				);
		}

		throw new Formula_Error( 'Unknown function.' );
	}

	/**
	 * The innermost repeater row in a frame.
	 *
	 * @since 1.0.0
	 *
	 * @param array $frame Frame.
	 * @return array{0: array, 1: string} Scope and the frame key holding it.
	 * @throws Formula_Error Outside a repeater row.
	 */
	private function row_scope( array $frame ): array {
		foreach ( array( 'rows', 'chain' ) as $key ) {
			if ( $frame[ $key ] ) {
				$scope = $frame[ $key ][ count( $frame[ $key ] ) - 1 ];
				if ( null !== $scope['i'] ) {
					return array( $scope, $key );
				}
			}
		}

		throw new Formula_Error( 'This only works inside a repeater row.' );
	}

	/**
	 * Stop text growing without limit.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Text.
	 * @return string
	 * @throws Unavailable When there is no result.
	 */
	public static function limit( string $text ): string {
		if ( strlen( $text ) > self::MAX_TEXT ) {
			throw new Unavailable( 'Text is too long.' );
		}

		return $text;
	}
}

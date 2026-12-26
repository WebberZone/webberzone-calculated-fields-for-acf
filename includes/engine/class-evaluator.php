<?php
/**
 * Formula evaluator.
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
 * Evaluates syntax trees against a data tree.
 *
 * A record is an associative array of name to value, Cell, record or list of
 * records. A frame is array( 'chain' => scopes of the formula, 'rows' => scopes
 * added while mapping a list function, 'alias' => path to scopes ).
 * A scope is array( 'r' => record, 'i' => row index or null, 's' => sibling rows ).
 *
 * @since 1.0.0
 */
class Evaluator {

	/**
	 * Most syntax nodes evaluated per tree.
	 *
	 * @since 1.0.0
	 */
	private const MAX_STEPS = 2000000;

	/**
	 * Longest chain of formulas depending on each other.
	 *
	 * @since 1.0.0
	 */
	private const MAX_CHAIN = 200;

	/**
	 * Function registry.
	 *
	 * @since 1.0.0
	 *
	 * @var Functions
	 */
	public Functions $functions;

	/**
	 * Resolver for outside data.
	 *
	 * @since 1.0.0
	 *
	 * @var Resolver
	 */
	public Resolver $resolver;

	/**
	 * Current site time as Y-m-d H:i:s.
	 *
	 * @since 1.0.0
	 *
	 * @var string
	 */
	public string $now;

	/**
	 * Parsed formulas.
	 *
	 * @since 1.0.0
	 *
	 * @var array<string, array|Formula_Error>
	 */
	private array $parsed = array();

	/**
	 * Cells being calculated.
	 *
	 * @since 1.0.0
	 *
	 * @var Cell[]
	 */
	private array $stack = array();

	/**
	 * Cells found to be part of a cycle.
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, bool>
	 */
	private array $cyclic = array();

	/**
	 * Nodes evaluated so far.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private int $steps = 0;

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 *
	 * @param Functions|null $functions Function registry.
	 * @param Resolver|null  $resolver  Resolver.
	 * @param string         $now       Current site time, Y-m-d H:i:s.
	 */
	public function __construct( ?Functions $functions = null, ?Resolver $resolver = null, string $now = '' ) {
		$this->functions = $functions ?? new Functions();
		$this->resolver  = $resolver ?? new Resolver();
		$this->now       = '' !== $now ? $now : gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Parse a formula, once.
	 *
	 * @since 1.0.0
	 *
	 * @param string $formula Formula.
	 * @return array
	 * @throws Formula_Error When invalid.
	 */
	public function parse( string $formula ): array {
		if ( ! isset( $this->parsed[ $formula ] ) ) {
			try {
				$this->parsed[ $formula ] = ( new Parser( $this->functions ) )->parse( $formula );
			} catch ( Formula_Error $e ) {
				$this->parsed[ $formula ] = $e;
			}
		}
		if ( $this->parsed[ $formula ] instanceof Formula_Error ) {
			throw $this->parsed[ $formula ];
		}

		return $this->parsed[ $formula ];
	}

	/**
	 * Calculate every cell in a data tree.
	 *
	 * @since 1.0.0
	 *
	 * @param array $data Root record.
	 * @return Cell[] All cells, calculated.
	 */
	public function calculate( array $data ): array {
		$cells       = array();
		$this->steps = 0;
		$this->attach(
			array(
				array(
					'r' => $data,
					'i' => null,
					's' => array(),
				),
			),
			$cells
		);
		foreach ( $cells as $cell ) {
			$this->cell( $cell );
		}

		return $cells;
	}

	/**
	 * Evaluate one formula against a record, without storing anything.
	 *
	 * @since 1.0.0
	 *
	 * @param string $formula Formula.
	 * @param array  $data    Root record.
	 * @return mixed Raw result.
	 * @throws Formula_Error On any error.
	 */
	public function evaluate( string $formula, array $data = array() ) {
		$node  = $this->parse( $formula );
		$chain = array(
			array(
				'r' => $data,
				'i' => null,
				's' => array(),
			),
		);
		$cells = array();
		$this->attach( $chain, $cells );
		$this->steps = 0;

		return $this->run(
			$node,
			array(
				'chain' => $chain,
				'rows'  => array(),
				'alias' => array(),
			)
		);
	}

	/**
	 * Give every cell its scope chain.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $chain Chain ending in the record to walk.
	 * @param Cell[] $cells Collected cells.
	 */
	private function attach( array $chain, array &$cells ): void {
		$record = $chain[ count( $chain ) - 1 ]['r'];
		foreach ( $record as $value ) {
			if ( $value instanceof Cell ) {
				// A cell aliased from an unprefixed clone belongs to the outermost record holding it.
				if ( ! in_array( $value, $cells, true ) ) {
					$value->chain = $chain;
					$value->done  = false;
					$cells[]      = $value;
				} elseif ( count( $chain ) < count( $value->chain ) ) {
					$value->chain = $chain;
				}
				continue;
			}
			if ( ! is_array( $value ) ) {
				continue;
			}
			$is_rows = Value::is_list( $value );
			foreach ( $is_rows ? $value : array( $value ) as $i => $row ) {
				if ( is_array( $row ) && ! Value::is_list( $row ) ) {
					$next   = $chain;
					$next[] = array(
						'r' => $row,
						'i' => $is_rows ? $i : null,
						's' => $is_rows ? $value : array(),
					);
					$this->attach( $next, $cells );
				}
			}
		}
	}

	/**
	 * Value of a cell, calculating it and its dependencies if needed.
	 *
	 * @since 1.0.0
	 *
	 * @param Cell $cell Cell.
	 * @return mixed
	 * @throws Unavailable When there is no result.
	 */
	private function cell( Cell $cell ) {
		if ( $cell->done ) {
			return $cell->value;
		}

		$position = array_search( $cell, $this->stack, true );
		if ( false !== $position ) {
			foreach ( array_slice( $this->stack, (int) $position ) as $member ) {
				$this->cyclic[ spl_object_id( $member ) ] = true;
			}
			return 0;
		}

		$this->stack[]     = $cell;
		$cell->error       = '';
		$cell->unavailable = false;
		$cell->kept        = false;
		try {
			if ( count( $this->stack ) > self::MAX_CHAIN ) {
				throw new Unavailable( 'Too many dependent formulas.' );
			}
			$node  = $this->parse( $cell->formula );
			$frame = array(
				'chain' => $cell->chain,
				'rows'  => array(),
				'alias' => array(),
			);
			if ( $this->blank_inputs( $node, $frame ) ) {
				$cell->kept = true;
				$result     = $cell->current;
			} else {
				$result = Value::coerce( $this->run( $node, $frame ), $cell->type, $cell->decimals );
			}
		} catch ( \Throwable $e ) {
			// Anything but a genuine formula error means there is no result at all.
			$cell->unavailable = $e instanceof Unavailable || ! $e instanceof Formula_Error;
			$cell->error       = $e->getMessage();
			$result            = Value::coerce( in_array( $cell->type, array( 'date_picker', 'date_time_picker', 'time_picker' ), true ) ? '' : 0.0, $cell->type, $cell->decimals );
		}
		array_pop( $this->stack );

		if ( isset( $this->cyclic[ spl_object_id( $cell ) ] ) ) {
			unset( $this->cyclic[ spl_object_id( $cell ) ] );
			$cell->error = 'Circular reference.';
			$result      = Value::coerce( 0.0, $cell->type, $cell->decimals );
		}

		$cell->value = $result;
		$cell->done  = true;

		return $result;
	}

	/**
	 * Does a formula read fields, all of them blank, without saying what blanks mean?
	 *
	 * @since 1.0.0
	 *
	 * @param array $node  Formula.
	 * @param array $frame Frame.
	 * @return bool
	 */
	private function blank_inputs( array $node, array $frame ): bool {
		$inputs = array();
		if ( ! $this->inputs( $node, $inputs ) ) {
			return false;
		}

		try {
			// Plain values first: one that is filled in settles it without calculating anything.
			$later = array();
			$blank = 0;
			foreach ( $inputs as $input ) {
				$item = 'r' === $input[0] ? $this->lookup( $input[1], $frame ) : null;
				if ( 'r' !== $input[0] || $item instanceof Cell || is_array( $item ) ) {
					$later[] = $input;
				} elseif ( ! $this->count_blank( $item, $blank ) ) {
					return false;
				}
			}
			foreach ( $later as $input ) {
				if ( ! $this->count_blank( $this->run( $input, $frame ), $blank ) ) {
					return false;
				}
			}
		} catch ( Formula_Error $e ) {
			// An input that cannot be read may sit in a branch never taken; calculating will tell.
			return false;
		}

		return $blank > 0;
	}

	/**
	 * Count the blanks in an input.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $input Value or list.
	 * @param int   $blank Running count.
	 * @return bool False when something is filled in.
	 */
	private function count_blank( $input, int &$blank ): bool {
		$items = array( $input );
		while ( $items ) {
			$item = array_pop( $items );
			if ( is_array( $item ) && Value::is_list( $item ) ) {
				array_push( $items, ...$item );
			} elseif ( null === $item || '' === $item ) {
				++$blank;
			} elseif ( ! is_bool( $item ) && M_PI !== $item && M_E !== $item ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Collect every field read, unless the formula handles blanks itself or aggregates.
	 *
	 * @since 1.0.0
	 *
	 * @param array $node  Node.
	 * @param array $paths Collected reference nodes.
	 * @return bool False when blanks are handled by the formula.
	 */
	private function inputs( array $node, array &$paths ): bool {
		switch ( $node[0] ) {
			case 'r':
			case 'a':
			case 'm':
				// A related field is judged by what it reads, not by the relationship.
				$paths[] = $node;
				return true;
			case 'u':
				return $this->inputs( $node[2], $paths );
			case 'b':
				if ( in_array( $node[1], array( '==', '!=' ), true ) && ( array( 's', '' ) === $node[2] || array( 's', '' ) === $node[3] ) ) {
					return false;
				}
				return $this->inputs( $node[2], $paths ) && $this->inputs( $node[3], $paths );
			case 'c':
				if ( 'switch' === $node[1] ) {
					for ( $i = 1, $last = count( $node[2] ) - 1; $i < $last; $i += 2 ) {
						if ( array( 's', '' ) === $node[2][ $i ] ) {
							return false;
						}
					}
				}
				if ( in_array( $node[1], array( 'isblank', 'isnumber', 'coalesce', 'iferror', 'running_total' ), true ) || $this->functions->get( $node[1] )['list'] ) {
					return false;
				}
				foreach ( $node[2] as $arg ) {
					if ( ! $this->inputs( $arg, $paths ) ) {
						return false;
					}
				}
				return true;
		}

		return true;
	}

	/**
	 * Evaluate a node.
	 *
	 * @since 1.0.0
	 *
	 * @param array $node  Node.
	 * @param array $frame Frame.
	 * @return mixed
	 * @throws Formula_Error On any error.
	 * @throws Unavailable When there is no result.
	 */
	public function run( array $node, array $frame ) {
		if ( ++$this->steps > self::MAX_STEPS ) {
			throw new Unavailable( 'Formula takes too long to calculate.' );
		}

		switch ( $node[0] ) {
			case 'n':
			case 's':
				return $node[1];

			case 'r':
				return $this->value( $this->lookup( $node[1], $frame ) );

			case 'u':
				$op = $node[1];
				return $this->broadcast(
					static function ( $a ) use ( $op ) {
						return 'not' === $op ? ! Value::to_bool( $a ) : -1.0 * Value::to_number( $a );
					},
					array( $this->run( $node[2], $frame ) )
				);

			case 'b':
				$op = $node[1];
				return $this->broadcast(
					static function ( $a, $b ) use ( $op ) {
						return self::binary( $op, $a, $b );
					},
					array( $this->run( $node[2], $frame ), $this->run( $node[3], $frame ) )
				);

			case 'c':
				return $this->functions->call( $this, $node[1], $node[2], $frame );

			case 'a':
				return $this->resolver->follow( $this->run( $node[1], $frame ), $node[2] );

			case 'm':
				return $this->value( $this->member( $this->run( $node[1], $frame ), $node[2] ) );
		}

		throw new Formula_Error( 'Invalid formula.' );
	}

	/**
	 * Apply a scalar operation across any lists among the arguments.
	 *
	 * @since 1.0.0
	 *
	 * @param callable $operation Operation on scalars.
	 * @param array    $args      Arguments.
	 * @return mixed
	 * @throws Formula_Error When the result is not a finite number.
	 */
	public function broadcast( callable $operation, array $args ) {
		$length = null;
		foreach ( $args as $arg ) {
			if ( is_array( $arg ) ) {
				$length = max( (int) $length, count( $arg ) );
			}
		}
		if ( null === $length ) {
			$result = $operation( ...$args );
			if ( is_float( $result ) && ! is_finite( $result ) ) {
				throw new Formula_Error( 'Result is not a number.' );
			}
			return $result;
		}

		$out = array();
		for ( $i = 0; $i < $length; $i++ ) {
			$item = array();
			foreach ( $args as $arg ) {
				$item[] = is_array( $arg ) ? ( $arg[ $i ] ?? null ) : $arg;
			}
			$out[] = $this->broadcast( $operation, $item );
		}

		return $out;
	}

	/**
	 * Apply a binary operator to two scalars.
	 *
	 * @since 1.0.0
	 *
	 * @param string $op Operator.
	 * @param mixed  $a  Left.
	 * @param mixed  $b  Right.
	 * @return mixed
	 * @throws Formula_Error On division by zero.
	 */
	private static function binary( string $op, $a, $b ) {
		switch ( $op ) {
			case '==':
				return 0 === Value::compare( $a, $b ) ? 1.0 : 0.0;
			case '!=':
				return 0 !== Value::compare( $a, $b ) ? 1.0 : 0.0;
			case '>':
				return Value::compare( $a, $b ) > 0 ? 1.0 : 0.0;
			case '<':
				return Value::compare( $a, $b ) < 0 ? 1.0 : 0.0;
			case '>=':
				return Value::compare( $a, $b ) >= 0 ? 1.0 : 0.0;
			case '<=':
				return Value::compare( $a, $b ) <= 0 ? 1.0 : 0.0;
			case 'and':
				return Value::to_bool( $a ) && Value::to_bool( $b ) ? 1.0 : 0.0;
			case 'or':
				return Value::to_bool( $a ) || Value::to_bool( $b ) ? 1.0 : 0.0;
			case '&':
				return Functions::limit( Value::to_string( $a ) . Value::to_string( $b ) );
		}

		if ( ( '+' === $op || '-' === $op ) && ( $a instanceof Date_Value || $b instanceof Date_Value ) ) {
			if ( $a instanceof Date_Value && $b instanceof Date_Value ) {
				if ( '-' === $op ) {
					return ( $a->ts - $b->ts ) / 86400;
				}
			} elseif ( $a instanceof Date_Value ) {
				$shift = (int) Value::round( Value::to_number( $b ) * 86400 );
				return new Date_Value( '+' === $op ? $a->ts + $shift : $a->ts - $shift, $a->kind );
			} elseif ( '+' === $op ) {
				return new Date_Value( $b->ts + (int) Value::round( Value::to_number( $a ) * 86400 ), $b->kind );
			}
		}

		$x = Value::to_number( $a );
		$y = Value::to_number( $b );
		switch ( $op ) {
			case '+':
				return $x + $y;
			case '-':
				return $x - $y;
			case '*':
				return $x * $y;
			case '/':
				if ( 0.0 === $y ) {
					throw new Formula_Error( 'Division by zero.' );
				}
				return $x / $y;
			case '%':
				$x = $x < 0 ? ceil( $x ) : floor( $x );
				$y = $y < 0 ? ceil( $y ) : floor( $y );
				if ( 0.0 === $y ) {
					throw new Formula_Error( 'Division by zero.' );
				}
				return fmod( $x, $y );
			case '^':
				return (float) pow( $x, $y );
		}

		throw new Formula_Error( 'Unknown operator.' );
	}

	/**
	 * Turn a looked-up item into a value.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $item Scalar, Cell, record or list.
	 * @return mixed
	 * @throws Unavailable When there is no result.
	 */
	private function value( $item ) {
		if ( $item instanceof Cell ) {
			$cell = $item;
			$item = $this->cell( $cell );
			if ( $cell->unavailable ) {
				throw new Unavailable( '%s', 0, $cell->error );
			}
		}
		if ( is_int( $item ) ) {
			return (float) $item;
		}
		if ( is_array( $item ) && Value::is_list( $item ) ) {
			return array_map( array( $this, 'value' ), $item );
		}

		return $item;
	}

	/**
	 * Member of a record, or of every record in a list.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $item Record or list.
	 * @param string $name Member name.
	 * @return mixed
	 * @throws Formula_Error When there is no such member.
	 */
	private function member( $item, string $name ) {
		if ( Value::is_blank( $item ) ) {
			return array() === $item ? array() : null;
		}
		if ( is_array( $item ) ) {
			if ( Value::is_list( $item ) ) {
				$out = array();
				foreach ( $item as $row ) {
					$value = $this->member( $row, $name );
					if ( is_array( $value ) && Value::is_list( $value ) ) {
						foreach ( $value as $leaf ) {
							$out[] = $leaf;
						}
					} else {
						$out[] = $value;
					}
				}
				return $out;
			}
			if ( array_key_exists( $name, $item ) ) {
				return $item[ $name ];
			}
		}

		throw new Formula_Error( "Unknown name '%s'.", 0, $name );
	}

	/**
	 * Resolve a reference path to a scalar, Cell, record or list.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $path  Path.
	 * @param array    $frame Frame.
	 * @return mixed
	 * @throws Formula_Error On an unknown name.
	 */
	private function lookup( array $path, array $frame ) {
		for ( $length = count( $path ); $length > 0; $length-- ) {
			$key = implode( '.', array_slice( $path, 0, $length ) );
			if ( isset( $frame['alias'][ $key ] ) && $length < count( $path ) ) {
				$item = $frame['alias'][ $key ];
				foreach ( array_slice( $path, $length ) as $segment ) {
					$item = $this->member( $item, $segment );
				}
				return $item;
			}
		}

		for ( $i = count( $frame['rows'] ) - 1; $i >= 0; $i-- ) {
			if ( array_key_exists( $path[0], $frame['rows'][ $i ]['r'] ) ) {
				return $this->walk( $frame['rows'][ $i ]['r'][ $path[0] ], array_slice( $path, 1 ) );
			}
		}

		return $this->in_scope( $path, $frame['chain'] );
	}

	/**
	 * Follow the remaining segments of a path.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed    $item Starting item.
	 * @param string[] $path Segments.
	 * @return mixed
	 */
	private function walk( $item, array $path ) {
		foreach ( $path as $segment ) {
			$item = $this->member( $item, $segment );
		}

		return $item;
	}

	/**
	 * Resolve a path in the innermost record of a chain.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $path  Path.
	 * @param array    $chain Scope chain.
	 * @return mixed
	 * @throws Formula_Error On an unknown name.
	 */
	private function in_scope( array $path, array $chain ) {
		$record = $chain ? $chain[ count( $chain ) - 1 ]['r'] : array();
		$name   = $path[0];
		$rest   = array_slice( $path, 1 );

		if ( array_key_exists( $name, $record ) ) {
			return $this->walk( $record[ $name ], $rest );
		}
		if ( 'parent' === $name && $rest && count( $chain ) > 1 ) {
			return $this->in_scope( $rest, array_slice( $chain, 0, -1 ) );
		}
		if ( 0 === strpos( $name, 'parent_' ) && count( $chain ) > 1 ) {
			return $this->in_scope( array_merge( array( substr( $name, 7 ) ), $rest ), array_slice( $chain, 0, -1 ) );
		}
		for ( $at = strpos( $name, '_' ); false !== $at; $at = strpos( $name, '_', $at + 1 ) ) {
			$group = substr( $name, 0, $at );
			$field = substr( $name, $at + 1 );
			if ( isset( $record[ $group ] ) && is_array( $record[ $group ] ) && ! Value::is_list( $record[ $group ] ) && array_key_exists( $field, $record[ $group ] ) ) {
				return $this->walk( $record[ $group ][ $field ], $rest );
			}
		}
		if ( 'post' === $name && 1 === count( $rest ) ) {
			return $this->resolver->post( $rest[0] );
		}
		if ( 'option' === $name && $rest ) {
			return $this->walk( $this->resolver->option( $rest[0] ), array_slice( $rest, 1 ) );
		}
		if ( ! $rest ) {
			$constants = array(
				'pi'    => M_PI,
				'e'     => M_E,
				'true'  => true,
				'false' => false,
			);
			if ( isset( $constants[ $name ] ) ) {
				return $constants[ $name ];
			}
		}

		throw new Formula_Error( "Unknown name '%s'.", 0, implode( '.', $path ) );
	}

	/**
	 * Evaluate the argument of a list function, once per row when it reads repeater columns.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $node  Argument node.
	 * @param array  $frame Frame.
	 * @param string $name     Function the rows are for.
	 * @return mixed Value, or a list with one result per row.
	 * @throws Formula_Error On an error in a row, except as the legacy aggregates allow.
	 * @throws Unavailable When a row has no result.
	 */
	public function map( array $node, array $frame, string $name = '' ) {
		$paths = array();
		$this->references( $node, $paths );

		$containers = array();
		foreach ( $paths as $path ) {
			for ( $length = count( $path ) - 1; $length > 0; $length-- ) {
				$prefix = array_slice( $path, 0, $length );
				$scopes = $this->rows( $prefix, $frame );
				if ( null !== $scopes ) {
					$containers[ implode( '.', $prefix ) ] = $scopes;
					break;
				}
			}
		}

		if ( ! $containers ) {
			return $this->run( $node, $frame );
		}

		// The legacy aggregates carry on past a row that cannot be calculated.
		$legacy = in_array( $name, array( 'sum', 'average', 'count', 'min', 'max' ), true );
		$count  = max( array_map( 'count', $containers ) );
		$out    = array();
		$failed = false;
		for ( $i = 0; $i < $count; $i++ ) {
			$next = $frame;
			foreach ( $containers as $key => $scopes ) {
				if ( isset( $scopes[ $i ] ) ) {
					foreach ( $scopes[ $i ] as $scope ) {
						$next['rows'][] = $scope;
					}
					$next['alias'][ $key ] = $scopes[ $i ][ count( $scopes[ $i ] ) - 1 ]['r'];
				}
			}
			try {
				$out[] = $this->run( $node, $next );
			} catch ( Unavailable $e ) {
				throw $e;
			} catch ( Formula_Error $e ) {
				if ( ! $legacy ) {
					throw $e;
				}
				// As the old plugin did: max() ignores the row, the others count it as 0.
				$failed = true;
				if ( 'max' !== $name ) {
					$out[] = 0.0;
				}
			}
		}

		// The old min() was 0 whenever any row failed.
		return $failed && 'min' === $name ? array( 0.0 ) : $out;
	}

	/**
	 * Collect reference paths, leaving nested list functions to map their own.
	 *
	 * @since 1.0.0
	 *
	 * @param array $node  Node.
	 * @param array $paths Collected paths.
	 */
	private function references( array $node, array &$paths ): void {
		switch ( $node[0] ) {
			case 'r':
				$paths[] = $node[1];
				break;
			case 'u':
				$this->references( $node[2], $paths );
				break;
			case 'b':
				$this->references( $node[2], $paths );
				$this->references( $node[3], $paths );
				break;
			case 'a':
			case 'm':
				$this->references( $node[1], $paths );
				break;
			case 'c':
				if ( ! $this->functions->get( $node[1] )['list'] ) {
					foreach ( $node[2] as $arg ) {
						$this->references( $arg, $paths );
					}
				}
				break;
		}
	}

	/**
	 * Rows at a path, each as the list of scopes leading to it.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $path  Path to a repeater.
	 * @param array    $frame Frame.
	 * @return array|null Null when the path is not a repeater.
	 */
	private function rows( array $path, array $frame ): ?array {
		try {
			$item = $this->lookup( array( $path[0] ), $frame );
		} catch ( Formula_Error $e ) {
			return null;
		}

		$scopes = array( array() );
		$items  = array( $item );
		foreach ( $path as $depth => $segment ) {
			$next_scopes = array();
			$next_items  = array();
			foreach ( $items as $k => $current ) {
				if ( $depth > 0 ) {
					if ( ! is_array( $current ) || ! array_key_exists( $segment, $current ) ) {
						return null;
					}
					$current = $current[ $segment ];
				}
				if ( ! is_array( $current ) ) {
					return null;
				}
				$is_rows = Value::is_list( $current );
				foreach ( $is_rows ? $current : array( $current ) as $i => $row ) {
					if ( ! is_array( $row ) || ( Value::is_list( $row ) && array() !== $row ) ) {
						return null;
					}
					$scope         = $scopes[ $k ];
					$scope[]       = array(
						'r' => $row,
						'i' => $is_rows ? $i : null,
						's' => $is_rows ? $current : array(),
					);
					$next_scopes[] = $scope;
					$next_items[]  = $row;
				}
			}
			$scopes = $next_scopes;
			$items  = $next_items;
		}

		if ( 1 === count( $path ) && ! Value::is_list( $item ) ) {
			return null;
		}

		return $scopes;
	}
}

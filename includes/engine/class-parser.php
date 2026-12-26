<?php
/**
 * Formula parser.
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
 * Recursive descent parser producing plain array syntax trees.
 *
 * Nodes: n (number), s (string), r (reference path), u (unary), b (binary),
 * c (function call), a (arrow), m (member).
 *
 * @since 1.0.0
 */
class Parser {

	/**
	 * Deepest nesting accepted.
	 *
	 * @since 1.0.0
	 */
	private const MAX_DEPTH = 60;

	/**
	 * Function registry.
	 *
	 * @since 1.0.0
	 *
	 * @var Functions
	 */
	private Functions $functions;

	/**
	 * Tokens.
	 *
	 * @since 1.0.0
	 *
	 * @var array<int, array{0: string, 1: string, 2: int}>
	 */
	private array $tokens = array();

	/**
	 * Current token.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private int $at = 0;

	/**
	 * Current nesting depth.
	 *
	 * @since 1.0.0
	 *
	 * @var int
	 */
	private int $depth = 0;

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
	 * Parse a formula.
	 *
	 * @since 1.0.0
	 *
	 * @param string $formula Formula.
	 * @return array Syntax tree.
	 * @throws Formula_Error When the formula is invalid.
	 */
	public function parse( string $formula ): array {
		$this->tokens = Lexer::tokenise( $formula );
		$this->at     = 0;
		$this->depth  = 0;

		if ( 'end' === $this->tokens[0][0] ) {
			throw new Formula_Error( 'Formula is empty.', 1 );
		}

		$node = $this->expression();

		if ( 'end' !== $this->tokens[ $this->at ][0] ) {
			throw $this->error( 'Unexpected input.' );
		}

		return $node;
	}

	/**
	 * Parse from the lowest precedence level.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function expression(): array {
		$this->enter();
		$node = $this->disjunction();
		--$this->depth;

		return $node;
	}

	/**
	 * Track nesting depth.
	 *
	 * @since 1.0.0
	 *
	 * @throws Formula_Error When nested too deeply.
	 */
	private function enter(): void {
		if ( ++$this->depth > self::MAX_DEPTH ) {
			throw $this->error( 'Formula is nested too deeply.' );
		}
	}

	/**
	 * Or level.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function disjunction(): array {
		$node = $this->conjunction();
		while ( $this->word( 'or' ) || $this->op( '||' ) ) {
			++$this->at;
			$node = array( 'b', 'or', $node, $this->conjunction() );
		}

		return $node;
	}

	/**
	 * And level.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function conjunction(): array {
		$node = $this->negation();
		while ( $this->word( 'and' ) || $this->op( '&&' ) ) {
			++$this->at;
			$node = array( 'b', 'and', $node, $this->negation() );
		}

		return $node;
	}

	/**
	 * Not level.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function negation(): array {
		$next = $this->tokens[ $this->at + 1 ] ?? array( 'end', '', 0 );
		if ( $this->word( 'not' ) && ( in_array( $next[0], array( 'num', 'name', 'brace', 'str' ), true ) || '(' === $next[1] ) ) {
			if ( '(' !== $next[1] ) {
				++$this->at;
				$this->enter();
				$node = array( 'u', 'not', $this->negation() );
				--$this->depth;

				return $node;
			}
		}

		return $this->comparison();
	}

	/**
	 * Comparison level.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function comparison(): array {
		$map  = array(
			'==' => '==',
			'='  => '==',
			'!=' => '!=',
			'<>' => '!=',
			'>'  => '>',
			'<'  => '<',
			'>=' => '>=',
			'<=' => '<=',
		);
		$node = $this->concatenation();
		while ( 'op' === $this->tokens[ $this->at ][0] && isset( $map[ $this->tokens[ $this->at ][1] ] ) ) {
			$op   = $map[ $this->tokens[ $this->at++ ][1] ];
			$node = array( 'b', $op, $node, $this->concatenation() );
		}

		return $node;
	}

	/**
	 * Concatenation level.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function concatenation(): array {
		$node = $this->additive();
		while ( $this->op( '&' ) ) {
			++$this->at;
			$node = array( 'b', '&', $node, $this->additive() );
		}

		return $node;
	}

	/**
	 * Addition and subtraction.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function additive(): array {
		$node = $this->multiplicative();
		while ( $this->op( '+' ) || $this->op( '-' ) ) {
			$op   = $this->tokens[ $this->at++ ][1];
			$node = array( 'b', $op, $node, $this->multiplicative() );
		}

		return $node;
	}

	/**
	 * Multiplication, division, modulo and implicit multiplication.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function multiplicative(): array {
		$node = $this->unary();
		while ( true ) {
			if ( $this->op( '*' ) || $this->op( '/' ) || $this->op( '%' ) ) {
				$op   = $this->tokens[ $this->at++ ][1];
				$node = array( 'b', $op, $node, $this->unary() );
				continue;
			}

			list( $type, $text ) = $this->tokens[ $this->at ];
			$implicit            = 'num' === $type || 'brace' === $type || ( '(' === $text && 'punct' === $type )
				|| ( 'name' === $type && ! in_array( strtolower( $text ), array( 'and', 'or' ), true ) );
			if ( ! $implicit ) {
				return $node;
			}
			$node = array( 'b', '*', $node, $this->unary() );
		}
	}

	/**
	 * Unary minus.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function unary(): array {
		if ( $this->op( '-' ) ) {
			++$this->at;
			$this->enter();
			$node = array( 'u', '-', $this->unary() );
			--$this->depth;

			return $node;
		}

		return $this->power();
	}

	/**
	 * Right-associative exponentiation.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function power(): array {
		$node = $this->postfix();
		if ( $this->op( '^' ) ) {
			++$this->at;
			$this->enter();
			$node = array( 'b', '^', $node, $this->unary() );
			--$this->depth;
		}

		return $node;
	}

	/**
	 * Arrows and member access.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	private function postfix(): array {
		$node  = $this->primary();
		$arrow = false;
		while ( true ) {
			if ( $this->op( '->' ) ) {
				++$this->at;
				$node  = array( 'a', $node, $this->segment() );
				$arrow = true;
			} elseif ( $arrow && '.' === $this->tokens[ $this->at ][1] && 'punct' === $this->tokens[ $this->at ][0] ) {
				++$this->at;
				$node = array( 'm', $node, $this->segment() );
			} else {
				return $node;
			}
		}
	}

	/**
	 * A field name after a dot or arrow.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 * @throws Formula_Error On invalid syntax.
	 */
	private function segment(): string {
		list( $type, $text ) = $this->tokens[ $this->at ];
		if ( 'name' !== $type && 'brace' !== $type ) {
			throw $this->error( 'Expected a field name.' );
		}
		++$this->at;

		return $text;
	}

	/**
	 * Literals, references, calls and parentheses.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 * @throws Formula_Error When no value is found.
	 */
	private function primary(): array {
		list( $type, $text, $position ) = $this->tokens[ $this->at ];

		if ( 'num' === $type ) {
			++$this->at;
			return array( 'n', (float) $text );
		}
		if ( 'str' === $type ) {
			++$this->at;
			return array( 's', $text );
		}
		if ( 'punct' === $type && '(' === $text ) {
			++$this->at;
			$node = $this->expression();
			$this->close();
			return $node;
		}
		if ( 'name' === $type && '(' === $this->tokens[ $this->at + 1 ][1] && 'punct' === $this->tokens[ $this->at + 1 ][0] && $this->functions->has( $text ) ) {
			return $this->call( strtolower( $text ), $position );
		}
		if ( 'name' === $type || 'brace' === $type ) {
			++$this->at;
			$path = array( $text );
			while ( 'punct' === $this->tokens[ $this->at ][0] && '.' === $this->tokens[ $this->at ][1] ) {
				++$this->at;
				$path[] = $this->segment();
			}
			return array( 'r', $path );
		}

		throw $this->error( 'end' === $type ? 'Formula ends unexpectedly.' : "Unexpected '%s'.", $text );
	}

	/**
	 * Function call.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name     Function name.
	 * @param int    $position Position of the name.
	 * @return array
	 * @throws Formula_Error On a wrong number of arguments.
	 */
	private function call( string $name, int $position ): array {
		$this->at += 2;
		$args      = array();

		if ( ')' !== $this->tokens[ $this->at ][1] || 'punct' !== $this->tokens[ $this->at ][0] ) {
			while ( true ) {
				$args[] = $this->expression();
				if ( 'punct' === $this->tokens[ $this->at ][0] && ',' === $this->tokens[ $this->at ][1] ) {
					++$this->at;
					continue;
				}
				break;
			}
		}
		$this->close();

		$spec  = $this->functions->get( $name );
		$count = count( $args );
		if ( $count < $spec['min'] || ( null !== $spec['max'] && $count > $spec['max'] ) ) {
			throw new Formula_Error( 'Wrong number of arguments for %s().', $position, $name );
		}

		return array( 'c', $name, $args );
	}

	/**
	 * Consume a closing parenthesis.
	 *
	 * @since 1.0.0
	 * @throws Formula_Error On invalid syntax.
	 */
	private function close(): void {
		if ( 'punct' !== $this->tokens[ $this->at ][0] || ')' !== $this->tokens[ $this->at ][1] ) {
			throw $this->error( "Expected ')'." );
		}
		++$this->at;
	}

	/**
	 * Is the current token this operator?
	 *
	 * @since 1.0.0
	 *
	 * @param string $op Operator.
	 * @return bool
	 */
	private function op( string $op ): bool {
		return 'op' === $this->tokens[ $this->at ][0] && $op === $this->tokens[ $this->at ][1];
	}

	/**
	 * Is the current token this word?
	 *
	 * @since 1.0.0
	 *
	 * @param string $word Lower-case word.
	 * @return bool
	 */
	private function word( string $word ): bool {
		return 'name' === $this->tokens[ $this->at ][0] && strtolower( $this->tokens[ $this->at ][1] ) === $word;
	}

	/**
	 * An error at the current token.
	 *
	 * @since 1.0.0
	 *
	 * @param string $message Message.
	 * @param string ...$values Placeholder values.
	 * @return Formula_Error
	 */
	private function error( string $message, string ...$values ): Formula_Error {
		return new Formula_Error( $message, $this->tokens[ $this->at ][2], ...$values );
	}
}

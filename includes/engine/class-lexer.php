<?php
/**
 * Formula tokeniser.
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
 * Turns a formula string into tokens.
 *
 * @since 1.0.0
 */
class Lexer {

	/**
	 * Longest formula accepted, in bytes.
	 *
	 * @since 1.0.0
	 */
	public const MAX_LENGTH = 5000;

	/**
	 * Tokenise a formula.
	 *
	 * @since 1.0.0
	 *
	 * @param string $formula Formula.
	 * @return array<int, array{0: string, 1: string, 2: int}> Tokens as type, text and position.
	 * @throws Formula_Error On an illegal character or an over-long formula.
	 */
	public static function tokenise( string $formula ): array {
		if ( strlen( $formula ) > self::MAX_LENGTH ) {
			throw new Formula_Error( 'Formula is too long.' );
		}

		$formula = rtrim( $formula, " \n\r\t\f\v\x00" );
		if ( ';' === substr( $formula, -1 ) ) {
			$formula = substr( $formula, 0, -1 );
		}

		$pattern = '/\G(?:'
			. '(?<space>\s+)'
			. '|(?<num>\d+(?:\.\d*)?|\.\d+)'
			. '|(?<name>[A-Za-z_]\w*)'
			. '|(?<brace>\{[^{}]+\})'
			. '|(?<str>"(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\')'
			. '|(?<op>->|==|!=|<>|>=|<=|&&|\|\||[-+*\/^%=<>&])'
			. '|(?<punct>[(),.])'
			. ')/s';

		$tokens = array();
		$offset = 0;
		$length = strlen( $formula );

		while ( $offset < $length ) {
			if ( ! preg_match( $pattern, $formula, $match, 0, $offset ) ) {
				throw new Formula_Error( 'Unexpected character.', $offset + 1 );
			}
			foreach ( array( 'space', 'num', 'name', 'brace', 'str', 'op', 'punct' ) as $type ) {
				if ( isset( $match[ $type ] ) && '' !== $match[ $type ] ) {
					if ( 'space' !== $type ) {
						$text = $match[ $type ];
						if ( 'str' === $type ) {
							$text = (string) preg_replace( '/\\\\(.)/s', '$1', substr( $text, 1, -1 ) );
						} elseif ( 'brace' === $type ) {
							$text = trim( substr( $text, 1, -1 ), " \n\r\t\f\v\x00" );
						}
						$tokens[] = array( $type, $text, $offset + 1 );
					}
					break;
				}
			}
			$offset += strlen( $match[0] );
		}

		$tokens[] = array( 'end', '', $length + 1 );

		return $tokens;
	}
}

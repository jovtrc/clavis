<?php
/**
 * PCRE patterns to ECMA-262.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the PCRE patterns WordPress uses into the ECMA-262 ones JSON Schema expects.
 *
 * The result is valid in Unicode mode, which JSON Schema 2020-12 recommends and
 * validators use. It rejects escapes PCRE lets through, like `\_`. Syntax that
 * ECMA-262 doesn't have, or that means something else there, has no result.
 */
final class Ecma_Pattern {

	/**
	 * Letters that mean the same after a backslash, outside a class.
	 */
	private const ESCAPED_LETTERS = 'dDwWsSbBnrtf';

	/**
	 * Letters that mean the same after a backslash, in a class.
	 */
	private const ESCAPED_LETTERS_IN_CLASS = 'dDwWsSnrtf';

	/**
	 * Characters Unicode mode lets a backslash precede.
	 */
	private const SYNTAX = '^$\\.*+?()[]{}|/';

	/**
	 * The ECMA-262 pattern, or null when there isn't one.
	 *
	 * @param string $pattern PCRE pattern, without delimiters.
	 */
	public function convert( string $pattern ): ?string {
		$result = '';
		$length = strlen( $pattern );
		$offset = 0;

		while ( $offset < $length ) {
			$part = match ( $pattern[ $offset ] ) {
				'\\'               => $this->escape( $pattern, $offset, self::ESCAPED_LETTERS, self::SYNTAX ),
				'['                => $this->character_class( $pattern, $offset ),
				'('                => $this->group( $pattern, $offset ),
				'*', '+', '?', '{' => $this->quantifier( $pattern, $offset ),
				']', '}'           => '\\' . $pattern[ $offset++ ],
				default            => $pattern[ $offset++ ],
			};

			if ( null === $part ) {
				return null;
			}

			$result .= $part;
		}

		return $result;
	}

	/**
	 * A backslash and the character after it, without the backslash when it isn't needed.
	 *
	 * @param string $pattern Pattern.
	 * @param int    $offset  Position of the backslash, moved past the escape.
	 * @param string $letters Letters that may follow the backslash.
	 * @param string $syntax  Other characters that may.
	 */
	private function escape( string $pattern, int &$offset, string $letters, string $syntax ): ?string {
		$char    = $pattern[ $offset + 1 ] ?? '';
		$offset += 2;

		if ( '' === $char || ctype_alnum( $char ) ) {
			return '' !== $char && str_contains( $letters, $char ) ? '\\' . $char : null;
		}

		return str_contains( $syntax, $char ) ? '\\' . $char : $char;
	}

	/**
	 * A character class.
	 *
	 * @param string $pattern Pattern.
	 * @param int    $offset  Position of the opening bracket, moved past the class.
	 */
	private function character_class( string $pattern, int &$offset ): ?string {
		preg_match( '/\G\[\^?/', $pattern, $open, 0, $offset );
		$result  = $open[0];
		$offset += strlen( $open[0] );
		$first   = true;

		while ( isset( $pattern[ $offset ] ) ) {
			if ( ']' === $pattern[ $offset ] && ! $first ) {
				++$offset;
				return $result . ']';
			}

			$part = $this->class_member( $pattern, $offset, $result );

			if ( null === $part ) {
				return null;
			}

			$result .= $part;
			$first   = false;
		}

		return null;
	}

	/**
	 * One character or escape of a character class.
	 *
	 * @param string $pattern Pattern.
	 * @param int    $offset  Position of the character, moved past it.
	 * @param string $before  The class so far.
	 */
	private function class_member( string $pattern, int &$offset, string $before ): ?string {
		if ( preg_match( '/\G\[[:.=]/', $pattern, $posix, 0, $offset ) ) {
			return null;
		}

		if ( '\\' === $pattern[ $offset ] ) {
			return $this->escape( $pattern, $offset, self::ESCAPED_LETTERS_IN_CLASS, self::SYNTAX . '-' );
		}

		$char = $pattern[ $offset++ ];

		if ( ']' === $char || ( '-' === $char && $this->is_literal_dash( $pattern, $offset, $before ) ) ) {
			return '\\' . $char;
		}

		return $char;
	}

	/**
	 * Whether a dash is next to an escape class, where PCRE reads a dash and Unicode mode an invalid range.
	 *
	 * @param string $pattern Pattern.
	 * @param int    $offset  Position after the dash.
	 * @param string $before  The class before the dash.
	 */
	private function is_literal_dash( string $pattern, int $offset, string $before ): bool {
		if ( ']' === ( $pattern[ $offset ] ?? '' ) ) {
			return false;
		}

		return preg_match( '/(?<!\\\\)(?:\\\\\\\\)*\\\\[dDwWsS]$/', $before )
			|| ( ! preg_match( '/^\[\^?$/', $before ) && preg_match( '/\G\\\\[dDwWsS]/', $pattern, $escape, 0, $offset ) );
	}

	/**
	 * The opening of a group.
	 *
	 * @param string $pattern Pattern.
	 * @param int    $offset  Position of the opening parenthesis, moved past the opening.
	 */
	private function group( string $pattern, int &$offset ): ?string {
		if ( ! preg_match( '/\G\((?:\?(?:[:=!]|<[=!]|P?<[A-Za-z_]\w*>)|(?![?*]))/', $pattern, $open, 0, $offset ) ) {
			return null;
		}

		$offset += strlen( $open[0] );

		return str_replace( '(?P<', '(?<', $open[0] );
	}

	/**
	 * A quantifier, or a literal opening brace.
	 *
	 * @param string $pattern Pattern.
	 * @param int    $offset  Position of the quantifier, moved past it.
	 */
	private function quantifier( string $pattern, int &$offset ): ?string {
		if ( preg_match( '/\G(?:[*+?]|\{\d+(?:,\d*)?\})(\+)?\??/', $pattern, $match, 0, $offset ) ) {
			$offset += strlen( $match[0] );

			return isset( $match[1] ) ? null : $match[0];
		}

		if ( preg_match( '/\G\{,/', $pattern, $match, 0, $offset ) ) {
			return null;
		}

		++$offset;

		return '\\{';
	}
}

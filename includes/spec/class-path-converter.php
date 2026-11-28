<?php
/**
 * Route regexes to OpenAPI paths.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a REST route regex into OpenAPI path templates and their path parameters.
 *
 * Named groups become `{name}`, and optional parts become one more path each.
 * What a template can't express (unnamed groups, alternation, lookarounds,
 * patterns outside a parameter) is reported with a problem code, never guessed.
 *
 * @phpstan-type Parameter array{name: string, pattern: ?string, wp_pattern: string, allows_slash: bool}
 * @phpstan-type Variant array{path: string, parameters: array<int, Parameter>}
 */
final class Path_Converter {

	/**
	 * Most paths one route may become before it counts as unsupported.
	 */
	private const MAX_VARIANTS = 8;

	/**
	 * Values with a slash, tried against a parameter's pattern.
	 */
	private const SLASH_PROBES = array( 'a/b', '1/2', 'a-1/b_2' );

	/**
	 * PCRE syntax ECMA-262 patterns don't have: atomic and conditional groups,
	 * inline flags, recursion, possessive quantifiers and PCRE-only escapes.
	 */
	private const PCRE_ONLY = '/\(\?>|\(\?\(|\(\?[a-zA-Z]|\(\?R\)|\(\?\d|[*+?}]\+|\\\\[AzZhHRKpPQEG]/';

	/**
	 * Paths for a route regex, or the reason there are none.
	 *
	 * @param string $route Route regex, as registered.
	 * @return array{variants: array<int, Variant>, problem: ?string}
	 */
	public function convert( string $route ): array {
		try {
			$variants = $this->expand( $this->parse( $this->strip_anchors( $route ) ) );
		} catch ( Unsupported_Route $problem ) {
			return array(
				'variants' => array(),
				'problem'  => $problem->getMessage(),
			);
		}

		return array(
			'variants' => $this->unique_paths( array_map( array( $this, 'variant' ), $variants ) ),
			'problem'  => null,
		);
	}

	/**
	 * Removes the start and end anchors WordPress adds when it matches routes.
	 *
	 * @param string $route Route regex.
	 */
	private function strip_anchors( string $route ): string {
		if ( str_starts_with( $route, '^' ) ) {
			$route = substr( $route, 1 );
		}

		if ( str_ends_with( $route, '$' ) && ! str_ends_with( $route, '\\$' ) ) {
			$route = substr( $route, 0, -1 );
		}

		return $route;
	}

	/**
	 * Reads a regex into literal, parameter and optional nodes.
	 *
	 * @param string $regex Regex without anchors.
	 * @return array<int, array{0: string, 1: mixed, 2?: string}>
	 * @throws Unsupported_Route When the regex has something a path can't express.
	 */
	private function parse( string $regex ): array {
		$nodes  = array();
		$length = strlen( $regex );
		$i      = 0;

		while ( $i < $length ) {
			$char = $regex[ $i ];

			if ( '\\' === $char ) {
				$next = $regex[ $i + 1 ] ?? '';

				if ( '' === $next || ctype_alnum( $next ) ) {
					throw new Unsupported_Route( 'pattern_outside_parameter' );
				}

				$nodes[] = array( 'literal', $next );
				$i      += 2;
				continue;
			}

			if ( '(' === $char ) {
				$close = $this->closing_paren( $regex, $i );
				$group = $this->group( substr( $regex, $i + 1, $close - $i - 1 ) );
				$i     = $close + 1;

				$quantifier = $regex[ $i ] ?? '';

				if ( '?' === $quantifier ) {
					$nodes[] = array( 'optional', $group );
					++$i;
					continue;
				}

				if ( in_array( $quantifier, array( '*', '+', '{' ), true ) ) {
					throw new Unsupported_Route( 'repeated_group' );
				}

				array_push( $nodes, ...$group );
				continue;
			}

			$nodes[] = $this->literal( $char, $nodes );
			++$i;
		}

		return $nodes;
	}

	/**
	 * The node for one character outside a group.
	 *
	 * @param string                                             $char  Character.
	 * @param array<int, array{0: string, 1: mixed, 2?: string}> $nodes Nodes read so far; an optional character takes the last one.
	 * @return array{0: string, 1: mixed}
	 * @throws Unsupported_Route When the character is regex syntax a path can't express.
	 */
	private function literal( string $char, array &$nodes ): array {
		if ( '?' === $char ) {
			$previous = array_pop( $nodes );

			if ( null === $previous || 'literal' !== $previous[0] ) {
				throw new Unsupported_Route( 'pattern_outside_parameter' );
			}

			return array( 'optional', array( $previous ) );
		}

		return match ( $char ) {
			'|' => throw new Unsupported_Route( 'alternation' ),
			')' => throw new Unsupported_Route( 'unbalanced' ),
			'[', '*', '+', '{', '^', '$' => throw new Unsupported_Route( 'pattern_outside_parameter' ),
			default => array( 'literal', $char ),
		};
	}

	/**
	 * Nodes for the inside of a group: a parameter, or the parts of a non-capturing group.
	 *
	 * @param string $inside Text between the parentheses.
	 * @return array<int, array{0: string, 1: mixed, 2?: string}>
	 * @throws Unsupported_Route When the group can't be part of a path.
	 */
	private function group( string $inside ): array {
		if ( preg_match( '/^\?P?<([A-Za-z_]\w*)>/', $inside, $match ) ) {
			return array( array( 'param', $match[1], substr( $inside, strlen( $match[0] ) ) ) );
		}

		if ( str_starts_with( $inside, '?:' ) ) {
			if ( $this->has_top_level_alternation( substr( $inside, 2 ) ) ) {
				throw new Unsupported_Route( 'alternation' );
			}

			return $this->parse( substr( $inside, 2 ) );
		}

		if ( preg_match( '/^\?(=|!|<=|<!)/', $inside ) ) {
			throw new Unsupported_Route( 'lookaround' );
		}

		if ( preg_match( '/^\?[a-zA-Z-]/', $inside ) ) {
			throw new Unsupported_Route( 'inline_flag' );
		}

		throw new Unsupported_Route( str_starts_with( $inside, '?' ) ? 'unsupported_group' : 'unnamed_group' );
	}

	/**
	 * Position of the parenthesis that closes the one at `$open`, skipping escapes and classes.
	 *
	 * @param string $regex Regex.
	 * @param int    $open  Position of the opening parenthesis.
	 * @throws Unsupported_Route When the group never closes.
	 */
	private function closing_paren( string $regex, int $open ): int {
		$depth  = 0;
		$length = strlen( $regex );

		for ( $i = $open; $i < $length; $i++ ) {
			$char = $regex[ $i ];

			if ( '\\' === $char ) {
				++$i;
			} elseif ( '[' === $char ) {
				$i = $this->closing_bracket( $regex, $i );
			} elseif ( '(' === $char ) {
				++$depth;
			} elseif ( ')' === $char && 0 === --$depth ) {
				return $i;
			}
		}

		throw new Unsupported_Route( 'unbalanced' );
	}

	/**
	 * Position of the bracket that closes the class opened at `$open`. A `]` right after `[` or `[^` is literal.
	 *
	 * @param string $regex Regex.
	 * @param int    $open  Position of the opening bracket.
	 * @throws Unsupported_Route When the class never closes.
	 */
	private function closing_bracket( string $regex, int $open ): int {
		$length = strlen( $regex );
		$i      = $open + 1;

		if ( '^' === ( $regex[ $i ] ?? '' ) ) {
			++$i;
		}

		if ( ']' === ( $regex[ $i ] ?? '' ) ) {
			++$i;
		}

		for ( ; $i < $length; $i++ ) {
			if ( '\\' === $regex[ $i ] ) {
				++$i;
			} elseif ( ']' === $regex[ $i ] ) {
				return $i;
			}
		}

		throw new Unsupported_Route( 'unbalanced' );
	}

	/**
	 * Whether a regex has a `|` outside its groups and classes.
	 *
	 * @param string $regex Regex.
	 */
	private function has_top_level_alternation( string $regex ): bool {
		$depth  = 0;
		$length = strlen( $regex );

		for ( $i = 0; $i < $length; $i++ ) {
			$char = $regex[ $i ];

			if ( '\\' === $char ) {
				++$i;
			} elseif ( '[' === $char ) {
				$i = $this->closing_bracket( $regex, $i );
			} elseif ( '(' === $char ) {
				++$depth;
			} elseif ( ')' === $char ) {
				--$depth;
			} elseif ( '|' === $char && 0 === $depth ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Every combination of the optional nodes present or not, absent first.
	 *
	 * @param array<int, array{0: string, 1: mixed, 2?: string}> $nodes Nodes.
	 * @return array<int, array<int, array{0: string, 1: mixed, 2?: string}>>
	 * @throws Unsupported_Route When there are too many combinations.
	 */
	private function expand( array $nodes ): array {
		$variants = array( array() );

		foreach ( $nodes as $node ) {
			$options = 'optional' === $node[0] ? array_merge( array( array() ), $this->expand( $node[1] ) ) : array( array( $node ) );
			$next    = array();

			foreach ( $variants as $variant ) {
				foreach ( $options as $option ) {
					$next[] = array_merge( $variant, $option );
				}
			}

			if ( count( $next ) > self::MAX_VARIANTS ) {
				throw new Unsupported_Route( 'too_many_variants' );
			}

			$variants = $next;
		}

		return $variants;
	}

	/**
	 * The path template and parameters of one combination of nodes.
	 *
	 * @param array<int, array{0: string, 1: mixed, 2?: string}> $nodes Literal and parameter nodes.
	 * @return Variant
	 */
	private function variant( array $nodes ): array {
		$path       = '';
		$parameters = array();

		foreach ( $nodes as $node ) {
			if ( 'param' === $node[0] ) {
				$path        .= '{' . $node[1] . '}';
				$parameters[] = $this->parameter( (string) $node[1], (string) ( $node[2] ?? '' ) );
			} else {
				$path .= (string) $node[1];
			}
		}

		$path = (string) preg_replace( '#/{2,}#', '/', '/' . ltrim( $path, '/' ) );

		return array(
			'path'       => $path,
			'parameters' => $parameters,
		);
	}

	/**
	 * A path parameter from a named group.
	 *
	 * @param string $name       Group name.
	 * @param string $wp_pattern Group pattern, as registered.
	 * @return Parameter
	 */
	private function parameter( string $name, string $wp_pattern ): array {
		return array(
			'name'         => $name,
			'pattern'      => $this->ecma_pattern( $wp_pattern ),
			'wp_pattern'   => $wp_pattern,
			'allows_slash' => $this->allows_slash( $wp_pattern ),
		);
	}

	/**
	 * The pattern as an anchored ECMA-262 regex, or null when it uses PCRE-only syntax.
	 *
	 * @param string $pattern Group pattern.
	 */
	private function ecma_pattern( string $pattern ): ?string {
		$pattern = str_replace( '(?P<', '(?<', $pattern );

		if ( preg_match( self::PCRE_ONLY, $pattern ) ) {
			return null;
		}

		return '^' . ( $this->has_top_level_alternation( $pattern ) ? '(?:' . $pattern . ')' : $pattern ) . '$';
	}

	/**
	 * Whether a value for this pattern may contain a slash, matched the way WordPress matches routes.
	 *
	 * @param string $pattern Group pattern.
	 */
	private function allows_slash( string $pattern ): bool {
		foreach ( self::SLASH_PROBES as $probe ) {
			if ( 1 === preg_match( '@^(?:' . $pattern . ')$@i', $probe ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Drops repeated paths, keeping the first.
	 *
	 * @param array<int, Variant> $variants Paths.
	 * @return array<int, Variant>
	 */
	private function unique_paths( array $variants ): array {
		$seen = array();

		foreach ( $variants as $variant ) {
			$seen[ $variant['path'] ] ??= $variant;
		}

		return array_values( $seen );
	}
}

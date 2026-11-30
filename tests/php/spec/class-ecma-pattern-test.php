<?php
/**
 * Tests for turning PCRE patterns into ECMA-262 ones.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Spec\Ecma_Pattern;
use WP_UnitTestCase;

/**
 * PCRE patterns become ECMA-262 patterns that are valid in Unicode mode, or nothing when they can't mean the same.
 *
 * @covers \Clavis\Spec\Ecma_Pattern
 */
final class Ecma_Pattern_Test extends WP_UnitTestCase {

	/**
	 * Patterns that mean the same in both.
	 *
	 * @dataProvider same
	 *
	 * @param string $pattern PCRE pattern.
	 */
	public function test_keeps_what_both_understand( string $pattern ): void {
		$this->assertSame( $pattern, ( new Ecma_Pattern() )->convert( $pattern ) );
	}

	/**
	 * Patterns that need rewriting.
	 *
	 * @dataProvider rewritten
	 *
	 * @param string $pattern  PCRE pattern.
	 * @param string $expected ECMA-262 pattern.
	 */
	public function test_rewrites_what_unicode_mode_rejects( string $pattern, string $expected ): void {
		$this->assertSame( $expected, ( new Ecma_Pattern() )->convert( $pattern ) );
	}

	/**
	 * Patterns ECMA-262 can't express.
	 *
	 * @dataProvider unsupported
	 *
	 * @param string $pattern PCRE pattern.
	 */
	public function test_gives_up_on_pcre_only_syntax( string $pattern ): void {
		$this->assertNull( ( new Ecma_Pattern() )->convert( $pattern ) );
	}

	/**
	 * Patterns that don't change.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function same(): array {
		return array(
			'nothing'                     => array( '' ),
			'an escape class'             => array( '\d+' ),
			'a class'                     => array( '[\w\-]+' ),
			'a class ending in a dash'    => array( '[\w-]{32}' ),
			'a class starting with one'   => array( '[-a-z]+' ),
			'a negated class'             => array( '[^/]+' ),
			'syntax escaped in a class'   => array( '[^\/:<>\*\?"\|]+' ),
			'quantifiers in a class'      => array( '[+*]+' ),
			'a lazy quantifier'           => array( '[a-z]+?' ),
			'bounded quantifiers'         => array( 'a{2}b{2,}c{2,3}' ),
			'groups and alternation'      => array( '^(?:[\d]+|me)$' ),
			'lookarounds'                 => array( '(?=a)(?!b)(?<=c)(?<!d)' ),
			'an ECMA named group'         => array( '(?<id>\d+)' ),
			'a date with a time zone'     => array( '^\d{4}-\d{2}-\d{2}(?:\.\d+)?(?:Z|[+-]\d{2})?$' ),
			'a letter outside ASCII'      => array( 'caf[éê]' ),
			'an escaped control letter'   => array( '[\r\n\t]' ),
			'an opening bracket in class' => array( '[[a]' ),
		);
	}

	/**
	 * Patterns, and what they become.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function rewritten(): array {
		return array(
			'a PCRE named group'            => array( '(?P<id>\d+)', '(?<id>\d+)' ),
			'a needless escape'             => array( '\@\_\%', '@_%' ),
			'an escaped dash outside class' => array( 'a\-b', 'a-b' ),
			'a needless escape in a class'  => array( '[\w\-\_]+', '[\w\-_]+' ),
			'a dash after an escape class'  => array( '[\w-.]+', '[\w\-.]+' ),
			'a dash before an escape class' => array( '[a-\d]', '[a\-\d]' ),
			'a literal brace'               => array( '{a}', '\{a\}' ),
			'a literal bracket'             => array( 'a]', 'a\]' ),
			'a bracket starting a class'    => array( '[]a]', '[\]a]' ),
			'one starting a negated class'  => array( '[^]a]', '[^\]a]' ),
		);
	}

	/**
	 * Patterns with no ECMA-262 counterpart.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unsupported(): array {
		return array(
			'a possessive quantifier'         => array( '\d++' ),
			'a possessive bounded quantifier' => array( '\d{2}+' ),
			'an atomic group'                 => array( '(?>a)' ),
			'a conditional group'             => array( '(?(1)a|b)' ),
			'an inline flag'                  => array( '(?i)a' ),
			'a comment'                       => array( '(?#a)b' ),
			'recursion'                       => array( '(?R)' ),
			'a verb'                          => array( '(*FAIL)' ),
			'a quoted group name'             => array( "(?'id'a)" ),
			'a PCRE anchor'                   => array( '\Aa\z' ),
			'a PCRE escape class'             => array( '\h+' ),
			'one in a class'                  => array( '[\h]' ),
			'a Unicode property'              => array( '\p{L}' ),
			'a hexadecimal escape'            => array( '\x41' ),
			'a backreference'                 => array( '(a)\1' ),
			'a POSIX class'                   => array( '[[:alpha:]]' ),
			'a quantifier with no minimum'    => array( 'a{,3}' ),
			'an unclosed class'               => array( '[a' ),
			'a dangling escape'               => array( 'a\\' ),
		);
	}
}

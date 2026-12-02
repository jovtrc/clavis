<?php
/**
 * Unique names for components and operations.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Hands out names made of the characters OpenAPI allows in component keys, each once:
 * a name already taken gets a number.
 */
final class Component_Names {

	/**
	 * Names handed out or reserved.
	 *
	 * @var array<string, true>
	 */
	private array $taken = array();

	/**
	 * Sets how numbers are joined to taken names, and the names nobody may take.
	 *
	 * @param string   $separator Put between a taken name and its number.
	 * @param string[] $reserved  Names already in use.
	 */
	public function __construct( private readonly string $separator = '-', array $reserved = array() ) {
		$this->taken = array_fill_keys( $reserved, true );
	}

	/**
	 * A component key from a path: `/wp/v2/posts/{id}` → `wp.v2.posts.id`.
	 *
	 * @param string $path OpenAPI path or namespace and title.
	 */
	public static function key( string $path ): string {
		$key = (string) preg_replace( '/[^A-Za-z0-9._-]+/', '-', str_replace( '/', '.', trim( str_replace( array( '{', '}' ), '', $path ), '/' ) ) );

		return '' === $key ? 'root' : $key;
	}

	/**
	 * The name, or the name with the first number that makes it unique.
	 *
	 * @param string $name Wanted name.
	 */
	public function claim( string $name ): string {
		$unique = $name;

		for ( $number = 2; isset( $this->taken[ $unique ] ); $number++ ) {
			$unique = $name . $this->separator . $number;
		}

		$this->taken[ $unique ] = true;

		return $unique;
	}
}

<?php
/**
 * Tests for turning route regexes into OpenAPI paths.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Spec\Path_Converter;
use WP_UnitTestCase;

/**
 * Route regexes become OpenAPI path templates with path parameters; what a template can't express is reported.
 *
 * @covers \Clavis\Spec\Path_Converter
 */
final class Path_Converter_Test extends WP_UnitTestCase {

	/**
	 * Routes that become one or more paths.
	 *
	 * @dataProvider paths
	 *
	 * @param string                                                                                                                                 $route    Route regex.
	 * @param array<int, array{path: string, parameters: array<int, array{name: string, pattern: ?string, wp_pattern: string, allows_slash: bool}>}> $variants Expected paths.
	 */
	public function test_converts_routes_to_paths( string $route, array $variants ): void {
		$this->assertSame(
			array(
				'variants' => $variants,
				'problem'  => null,
			),
			( new Path_Converter() )->convert( $route )
		);
	}

	/**
	 * Routes with constructs a path template can't express.
	 *
	 * @dataProvider unsupported
	 *
	 * @param string $route   Route regex.
	 * @param string $problem Expected problem code.
	 */
	public function test_reports_what_a_path_cant_express( string $route, string $problem ): void {
		$this->assertSame(
			array(
				'variants' => array(),
				'problem'  => $problem,
			),
			( new Path_Converter() )->convert( $route )
		);
	}

	/**
	 * Routes, and the paths they become.
	 *
	 * @return array<string, array{0: string, 1: array<int, array<string, mixed>>}>
	 */
	public static function paths(): array {
		return array(
			'the index'                         => array( '/', array( self::path( '/' ) ) ),
			'a plain route'                     => array( '/wp/v2/posts', array( self::path( '/wp/v2/posts' ) ) ),
			'a named group'                     => array(
				'/wp/v2/posts/(?P<id>[\d]+)',
				array( self::path( '/wp/v2/posts/{id}', self::param( 'id', '^[\d]+$', '[\d]+' ) ) ),
			),
			'the (?<name>) syntax'              => array(
				'/wp/v2/posts/(?<id>\d+)',
				array( self::path( '/wp/v2/posts/{id}', self::param( 'id', '^\d+$', '\d+' ) ) ),
			),
			'two parameters'                    => array(
				'/wp/v2/posts/(?P<parent>[\d]+)/revisions/(?P<id>[\d]+)',
				array(
					self::path(
						'/wp/v2/posts/{parent}/revisions/{id}',
						self::param( 'parent', '^[\d]+$', '[\d]+' ),
						self::param( 'id', '^[\d]+$', '[\d]+' )
					),
				),
			),
			'groups nested in a parameter'      => array(
				'/wp/v2/plugins/(?P<plugin>[^.\/]+(?:\/[^.\/]+)?)',
				array( self::path( '/wp/v2/plugins/{plugin}', self::param( 'plugin', '^[^.\/]+(?:\/[^.\/]+)?$', '[^.\/]+(?:\/[^.\/]+)?', true ) ) ),
			),
			'a capturing group in a parameter'  => array(
				'/wp/v2/templates/(?P<id>([^\/:<>\*\?"\|]+(?:\/[^\/:<>\*\?"\|]+)?)[\/\w%-]+)',
				array( self::path( '/wp/v2/templates/{id}', self::param( 'id', '^([^\/:<>\*\?"\|]+(?:\/[^\/:<>\*\?"\|]+)?)[\/\w%-]+$', '([^\/:<>\*\?"\|]+(?:\/[^\/:<>\*\?"\|]+)?)[\/\w%-]+', true ) ) ),
			),
			'a slash-free negated class'        => array(
				'/tribe/events/v1/events/by-slug/(?P<slug>[^/]+)',
				array( self::path( '/tribe/events/v1/events/by-slug/{slug}', self::param( 'slug', '^[^/]+$', '[^/]+' ) ) ),
			),
			'a parameter taking any path'       => array(
				'/elementor/v1/events/api/(?P<path>.+)',
				array( self::path( '/elementor/v1/events/api/{path}', self::param( 'path', '^.+$', '.+', true ) ) ),
			),
			'a lazy parameter before a segment' => array(
				'/wp-abilities/v1/abilities/(?P<name>[a-zA-Z0-9\-\/]+?)/run',
				array( self::path( '/wp-abilities/v1/abilities/{name}/run', self::param( 'name', '^[a-zA-Z0-9\-\/]+?$', '[a-zA-Z0-9\-\/]+?', true ) ) ),
			),
			'alternation inside a parameter'    => array(
				'/acme/v1/things/(?P<status>publish|draft)',
				array( self::path( '/acme/v1/things/{status}', self::param( 'status', '^(?:publish|draft)$', 'publish|draft' ) ) ),
			),
			'an unescaped dot in a namespace'   => array( '/oembed/1.0/embed', array( self::path( '/oembed/1.0/embed' ) ) ),
			'an escaped literal'                => array( '/acme/v1/feed\.json', array( self::path( '/acme/v1/feed.json' ) ) ),
			'anchors'                           => array( '^/wp/v2/posts$', array( self::path( '/wp/v2/posts' ) ) ),
			'an optional segment'               => array(
				'/acme/v1/items(?:/(?P<id>\d+))?',
				array(
					self::path( '/acme/v1/items' ),
					self::path( '/acme/v1/items/{id}', self::param( 'id', '^\d+$', '\d+' ) ),
				),
			),
			'an optional parameter'             => array(
				'/acme/v1/items/(?P<id>\d+)?',
				array(
					self::path( '/acme/v1/items/' ),
					self::path( '/acme/v1/items/{id}', self::param( 'id', '^\d+$', '\d+' ) ),
				),
			),
			'an optional trailing slash'        => array(
				'/acme/v1/items/?',
				array( self::path( '/acme/v1/items' ), self::path( '/acme/v1/items/' ) ),
			),
			'escapes only PCRE accepts'         => array(
				'/acme/v1/items/(?P<slug>[\w\-\_]+)',
				array( self::path( '/acme/v1/items/{slug}', self::param( 'slug', '^[\w\-_]+$', '[\w\-\_]+' ) ) ),
			),
			'a pattern only PCRE understands'   => array(
				'/acme/v1/items/(?P<id>\d++)',
				array( self::path( '/acme/v1/items/{id}', self::param( 'id', null, '\d++' ) ) ),
			),
		);
	}

	/**
	 * Routes a path template can't express, and why.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function unsupported(): array {
		return array(
			'an unnamed group'             => array( '/acme/v1/items/(\d+)', 'unnamed_group' ),
			'alternation between segments' => array( '/acme/v1/(?:items|things)', 'alternation' ),
			'a lookahead'                  => array( '/acme/v1/items(?=/)', 'lookaround' ),
			'a class outside a parameter'  => array( '/acme/v1/[a-z]+', 'pattern_outside_parameter' ),
			'an escape class outside one'  => array( '/acme/v1/\d+', 'pattern_outside_parameter' ),
			'an inline flag'               => array( '(?i)/acme/v1/items', 'inline_flag' ),
			'a repeated parameter'         => array( '/acme/v1/items/(?P<id>\d)+', 'repeated_group' ),
			'an unclosed group'            => array( '/acme/v1/items/(?P<id>\d+', 'unbalanced' ),
			'too many optional parts'      => array( '/a/?b/?c/?d/?e/?', 'too_many_variants' ),
		);
	}

	/**
	 * An expected path.
	 *
	 * @param string               $path       Path template.
	 * @param array<string, mixed> ...$params Path parameters.
	 * @return array<string, mixed>
	 */
	private static function path( string $path, array ...$params ): array {
		return array(
			'path'       => $path,
			'parameters' => $params,
		);
	}

	/**
	 * An expected path parameter.
	 *
	 * @param string      $name         Name.
	 * @param string|null $pattern      ECMA-262 pattern, or null when the route's can't be one.
	 * @param string      $wp_pattern   The route's own pattern.
	 * @param bool        $allows_slash Whether a value may contain "/".
	 * @return array<string, mixed>
	 */
	private static function param( string $name, ?string $pattern, string $wp_pattern, bool $allows_slash = false ): array {
		return array(
			'name'         => $name,
			'pattern'      => $pattern,
			'wp_pattern'   => $wp_pattern,
			'allows_slash' => $allows_slash,
		);
	}
}

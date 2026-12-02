<?php
/**
 * Tests for leaving routes out by the settings.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Spec\Route_Filter;
use WP_UnitTestCase;

/**
 * Hidden namespaces and denied paths leave routes out; allowed paths, when there are any, keep only theirs.
 *
 * @covers \Clavis\Spec\Route_Filter
 */
final class Route_Filter_Test extends WP_UnitTestCase {

	/**
	 * The settings keep the routes they should.
	 *
	 * @dataProvider settings
	 *
	 * @param array<string, string[]> $settings Settings to apply.
	 * @param string[]                $kept     Routes kept.
	 */
	public function test_keeps_what_the_settings_keep( array $settings, array $kept ): void {
		$settings += array(
			'hidden_namespaces' => array(),
			'allowed_paths'     => array(),
			'denied_paths'      => array(),
		);

		$this->assertSame( $kept, array_keys( ( new Route_Filter() )->filter( self::routes(), $settings ) ) );
	}

	/**
	 * Settings, and the routes they keep.
	 *
	 * @return array<string, array{0: array<string, string[]>, 1: string[]}>
	 */
	public static function settings(): array {
		$all = array_keys( self::routes() );

		return array(
			'nothing set'                        => array( array(), $all ),
			'a hidden namespace'                 => array(
				array( 'hidden_namespaces' => array( 'wp/v2' ) ),
				array( '/', '/oembed/1.0/embed', '/demo/v1/(?:a|b)', '/demo/v1/items(?:/(?P<id>\d+))?' ),
			),
			'a hidden namespace in other case'   => array(
				array( 'hidden_namespaces' => array( 'OEMBED/1.0' ) ),
				array_values( array_diff( $all, array( '/oembed/1.0/embed' ) ) ),
			),
			'a denied path and what follows'     => array(
				array( 'denied_paths' => array( 'wp/v2/users*' ) ),
				array_values( array_diff( $all, array( '/wp/v2/users', '/wp/v2/users/(?P<id>[\d]+)' ) ) ),
			),
			'a denied path in other case'        => array(
				array( 'denied_paths' => array( 'WP/V2/USERS' ) ),
				array_values( array_diff( $all, array( '/wp/v2/users' ) ) ),
			),
			'a denied path with its parameter'   => array(
				array( 'denied_paths' => array( '/wp/v2/users/{id}' ) ),
				array_values( array_diff( $all, array( '/wp/v2/users/(?P<id>[\d]+)' ) ) ),
			),
			'a dot that is only a dot'           => array(
				array( 'denied_paths' => array( 'wp.v2*' ) ),
				$all,
			),
			'allowed paths only'                 => array(
				array( 'allowed_paths' => array( 'wp/v2/*' ) ),
				array( '/wp/v2/users', '/wp/v2/users/(?P<id>[\d]+)', '/wp/v2/posts' ),
			),
			'allowed then denied'                => array(
				array(
					'allowed_paths' => array( 'wp/v2*' ),
					'denied_paths'  => array( 'wp/v2/users*' ),
				),
				array( '/wp/v2', '/wp/v2/posts' ),
			),
			'a route with no path, by its regex' => array(
				array( 'denied_paths' => array( 'demo/v1/(*' ) ),
				array_values( array_diff( $all, array( '/demo/v1/(?:a|b)' ) ) ),
			),
			'any of a route\'s paths'            => array(
				array( 'denied_paths' => array( 'demo/v1/items/{id}' ) ),
				array_values( array_diff( $all, array( '/demo/v1/items(?:/(?P<id>\d+))?' ) ) ),
			),
		);
	}

	/**
	 * Routes as Route_Source gives them, by route regex.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function routes(): array {
		$routes = array(
			'/'                               => '',
			'/wp/v2'                          => 'wp/v2',
			'/wp/v2/users'                    => 'wp/v2',
			'/wp/v2/users/(?P<id>[\d]+)'      => 'wp/v2',
			'/wp/v2/posts'                    => 'wp/v2',
			'/oembed/1.0/embed'               => 'oembed/1.0',
			'/demo/v1/(?:a|b)'                => 'demo/v1',
			'/demo/v1/items(?:/(?P<id>\d+))?' => 'demo/v1',
		);

		return array_map(
			static fn ( string $route_ns ): array => array(
				'namespace' => $route_ns,
				'methods'   => array( 'GET' ),
				'endpoints' => array(),
			),
			$routes
		);
	}
}

<?php
/**
 * Tests for registering routes as the REST index does.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use WP_UnitTestCase;

/**
 * Requests to Clavis see the routes plugins register only for the index, and nothing else changes.
 *
 * @covers \Clavis\Spec\Index_Request
 */
final class Index_Request_Test extends WP_UnitTestCase {

	/**
	 * The query vars before the test.
	 *
	 * @var array<string, mixed>
	 */
	private array $query_vars;

	/**
	 * The REST route each `rest_api_init` callback saw.
	 *
	 * @var string[]
	 */
	private array $seen = array();

	/**
	 * Adds a plugin that registers routes lazily, on a fresh REST server.
	 */
	public function set_up(): void {
		parent::set_up();

		$this->query_vars = $GLOBALS['wp']->query_vars;
		add_action( 'rest_api_init', array( $this, 'register_lazily' ) );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core's REST server: a fresh one per test.
	}

	/**
	 * Restores the query vars and drops the server.
	 */
	public function tear_down(): void {
		$GLOBALS['wp']->query_vars = $this->query_vars;
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core's REST server: a fresh one per test.
		parent::tear_down();
	}

	/**
	 * Registers a route only for the index, an unknown request or its own namespace, as WooCommerce does.
	 */
	public function register_lazily(): void {
		$route        = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
		$this->seen[] = $route;

		if ( in_array( $route, array( '', '/' ), true ) || str_starts_with( $route, '/lazy/v1' ) ) {
			register_rest_route(
				'lazy/v1',
				'/items',
				array(
					'methods'             => 'GET',
					'callback'            => '__return_empty_array',
					'permission_callback' => '__return_true',
				)
			);
		}
	}

	/**
	 * Requests to Clavis's namespace register routes as for the index, then get their route back.
	 *
	 * @dataProvider clavis_routes
	 *
	 * @param string $route REST route of the request.
	 */
	public function test_clavis_requests_see_every_route( string $route ): void {
		$GLOBALS['wp']->query_vars['rest_route'] = $route;

		$routes = rest_get_server()->get_routes();

		$this->assertArrayHasKey( '/lazy/v1/items', $routes );
		$this->assertSame( array( '/' ), $this->seen );
		$this->assertSame( $route, $GLOBALS['wp']->query_vars['rest_route'] );
	}

	/**
	 * Routes in Clavis's namespace.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function clavis_routes(): array {
		return array(
			'the document'           => array( '/clavis/v1/openapi' ),
			'the namespace'          => array( '/clavis/v1' ),
			'with a trailing slash'  => array( '/clavis/v1/openapi/' ),
			'in another letter case' => array( '/CLAVIS/V1/openapi' ),
		);
	}

	/**
	 * Other requests keep their route throughout.
	 *
	 * @dataProvider other_routes
	 *
	 * @param string $route REST route of the request.
	 */
	public function test_other_requests_are_left_alone( string $route ): void {
		$GLOBALS['wp']->query_vars['rest_route'] = $route;

		rest_get_server();

		$this->assertSame( array( $route ), $this->seen );
		$this->assertSame( $route, $GLOBALS['wp']->query_vars['rest_route'] );
	}

	/**
	 * Routes outside Clavis's namespace.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function other_routes(): array {
		return array(
			'core'                    => array( '/wp/v2/posts' ),
			'the index'               => array( '/' ),
			'a longer namespace'      => array( '/clavis/v10/openapi' ),
			'a namespace that starts' => array( '/clavis/v1x' ),
			'no leading slash'        => array( 'clavis/v1/openapi' ),
		);
	}

	/**
	 * Requests WordPress hasn't parsed as REST requests keep having no route.
	 */
	public function test_requests_without_a_route_are_left_alone(): void {
		unset( $GLOBALS['wp']->query_vars['rest_route'] );

		rest_get_server();

		$this->assertSame( array( '' ), $this->seen );
		$this->assertArrayNotHasKey( 'rest_route', $GLOBALS['wp']->query_vars );
	}
}

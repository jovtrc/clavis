<?php
/**
 * Tests for collecting the site's routes.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Spec\Route_Source;
use Clavis\Spec\Source_Locator;
use Clavis\Tests\Fixtures\Plugin\Controller;
use WP_UnitTestCase;

/**
 * Routes come as the REST index describes them, with what their handlers show and where they come from.
 *
 * @covers \Clavis\Spec\Route_Source
 */
final class Route_Source_Test extends WP_UnitTestCase {

	private const FIXTURES = __DIR__ . '/../fixtures/sources';

	/**
	 * Registers the fixture routes on a fresh REST server.
	 */
	public function set_up(): void {
		parent::set_up();

		require_once __DIR__ . '/../fixtures/sources/plugins/fixture-plugin/fixture-plugin.php';
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core's REST server: a fresh one per test.
	}

	/**
	 * Drops the server with the fixture routes.
	 */
	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core's REST server: a fresh one per test.
		parent::tear_down();
	}

	/**
	 * The fixture plugin's routes.
	 */
	public function register_routes(): void {
		$controller = new Controller();

		register_rest_route(
			'fixture/v1',
			'/items',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $controller, 'get_items' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'page' => array(
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $controller, 'create_item' ),
					'permission_callback' => array( $controller, 'create_item_permissions_check' ),
				),
				'schema' => array( $controller, 'get_public_item_schema' ),
			)
		);
		register_rest_route(
			'fixture/v1',
			'/partly-hidden',
			array(
				array(
					'methods'             => 'DELETE',
					'callback'            => array( $controller, 'delete_item' ),
					'permission_callback' => array( $controller, 'delete_item_permissions_check' ),
					'show_in_index'       => false,
				),
				array(
					'methods'             => 'GET',
					'callback'            => array( $controller, 'get_items' ),
					'permission_callback' => array( $controller, 'get_items_permissions_check' ),
				),
			)
		);
		register_rest_route(
			'fixture/v1',
			'/hidden',
			array(
				'methods'             => 'GET',
				'callback'            => array( $controller, 'get_items' ),
				'permission_callback' => '__return_true',
				'show_in_index'       => false,
			)
		);
		register_rest_route(
			'fixture/v1',
			'/broken',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $controller, 'get_item' ),
					'permission_callback' => '__return_true',
					'args'                => array(
						'id' => array( 'type' => 'integer' ),
					),
				),
				'schema' => array( $controller, 'broken_schema' ),
			)
		);
	}

	/**
	 * Route data is the index's, in the help context.
	 */
	public function test_collects_routes_as_the_index_describes_them(): void {
		$route = $this->routes()['/fixture/v1/items'];

		$this->assertSame( 'fixture/v1', $route['namespace'] );
		$this->assertSame( array( 'GET', 'POST' ), $route['methods'] );
		$this->assertSame(
			array(
				'type'     => 'integer',
				'required' => false,
			),
			$route['endpoints'][0]['args']['page']
		);
		$this->assertSame( 'fixture', $route['schema']['title'] );
	}

	/**
	 * Each endpoint says what its handler shows: source, action, keyed list, upload, open.
	 */
	public function test_tells_what_each_handler_shows(): void {
		$endpoints = $this->routes()['/fixture/v1/items']['endpoints'];
		$source    = array(
			'type' => 'plugin',
			'slug' => 'fixture-plugin',
			'name' => 'Fixture Plugin',
		);

		$this->assertSame(
			array(
				'source' => $source,
				'action' => 'list',
				'keyed'  => false,
				'upload' => false,
				'open'   => true,
			),
			$endpoints[0]['clavis']
		);
		$this->assertSame(
			array(
				'source' => $source,
				'action' => 'create',
				'keyed'  => false,
				'upload' => false,
				'open'   => false,
			),
			$endpoints[1]['clavis']
		);
	}

	/**
	 * Routes and handlers hidden from the index aren't collected.
	 */
	public function test_leaves_out_what_the_index_hides(): void {
		$routes = $this->routes();

		$this->assertArrayNotHasKey( '/fixture/v1/hidden', $routes );
		$this->assertSame( array( 'GET' ), $routes['/fixture/v1/partly-hidden']['methods'] );
		$this->assertCount( 1, $routes['/fixture/v1/partly-hidden']['endpoints'] );
		$this->assertSame( 'list', $routes['/fixture/v1/partly-hidden']['endpoints'][0]['clavis']['action'] );
	}

	/**
	 * A schema callback that throws loses its schema, not the route or the others.
	 */
	public function test_a_broken_schema_keeps_the_route_and_the_rest(): void {
		$routes = $this->routes();
		$broken = $routes['/fixture/v1/broken'];

		$this->assertSame( array( 'error' => 'schema_failed' ), $broken['clavis'] );
		$this->assertArrayNotHasKey( 'schema', $broken );
		$this->assertSame( array( 'GET' ), $broken['methods'] );
		$this->assertArrayHasKey( 'id', $broken['endpoints'][0]['args'] );
		$this->assertArrayHasKey( 'schema', $routes['/fixture/v1/items'] );
	}

	/**
	 * Core's filters on the endpoints and on the index's route data apply.
	 */
	public function test_applies_the_index_filters(): void {
		add_filter(
			'rest_endpoints',
			static function ( array $endpoints ): array {
				unset( $endpoints['/fixture/v1/broken'] );
				return $endpoints;
			}
		);
		add_filter(
			'rest_endpoints_description',
			static fn ( array $data ): array => array( 'description' => 'Described.' ) + $data
		);
		add_filter(
			'rest_route_data',
			static function ( array $available ): array {
				unset( $available['/fixture/v1/partly-hidden'] );
				return $available;
			}
		);

		$routes = $this->routes();

		$this->assertArrayNotHasKey( '/fixture/v1/broken', $routes );
		$this->assertArrayNotHasKey( '/fixture/v1/partly-hidden', $routes );
		$this->assertSame( 'Described.', $routes['/fixture/v1/items']['description'] );
	}

	/**
	 * Core's media route takes uploads and lists media, and comes from WordPress.
	 */
	public function test_finds_media_uploads_in_core(): void {
		$endpoints = $this->routes( new Source_Locator() )['/wp/v2/media']['endpoints'];
		$facts     = array_column( $endpoints, 'clavis' );

		$this->assertSame( array( array( 'GET' ), array( 'POST' ) ), array_column( $endpoints, 'methods' ) );
		$this->assertSame( array( 'list', 'create' ), array_column( $facts, 'action' ) );
		$this->assertSame( array( false, true ), array_column( $facts, 'upload' ) );
		$this->assertSame( 'WordPress', $facts[0]['source']['name'] );
	}

	/**
	 * Core's types, taxonomies, statuses and menu locations are lists keyed by name.
	 */
	public function test_finds_lists_keyed_by_name_in_core(): void {
		$routes = $this->routes();

		foreach ( array( '/wp/v2/types', '/wp/v2/taxonomies', '/wp/v2/statuses', '/wp/v2/menu-locations' ) as $route ) {
			$this->assertTrue( $routes[ $route ]['endpoints'][0]['clavis']['keyed'], $route );
		}

		$this->assertFalse( $routes['/wp/v2/posts']['endpoints'][0]['clavis']['keyed'] );
	}

	/**
	 * Core's controller methods name the action; other callbacks have none.
	 */
	public function test_names_the_action_from_the_controller_method(): void {
		$routes = $this->routes();

		$this->assertSame(
			array( 'get', 'update', 'delete' ),
			array_column( array_column( $routes['/wp/v2/posts/(?P<id>[\\d]+)']['endpoints'], 'clavis' ), 'action' )
		);
		$this->assertNull( $routes['/wp/v2']['endpoints'][0]['clavis']['action'] );
	}

	/**
	 * A handler with no permission callback is open to everyone, as core treats it.
	 */
	public function test_handlers_without_a_permission_callback_are_open(): void {
		$this->setExpectedIncorrectUsage( 'register_rest_route' );
		add_action(
			'rest_api_init',
			static function (): void {
				register_rest_route(
					'fixture/v1',
					'/unguarded',
					array(
						'methods'  => 'GET',
						'callback' => 'Clavis\Tests\Fixtures\Plugin\callback',
					)
				);
			}
		);

		$this->assertTrue( $this->routes()['/fixture/v1/unguarded']['endpoints'][0]['clavis']['open'] );
	}

	/**
	 * Collects the routes with the fixture roots, or the given locator.
	 *
	 * @param Source_Locator|null $locator Where sources are looked up.
	 * @return array<string, array<string, mixed>>
	 */
	private function routes( ?Source_Locator $locator = null ): array {
		$locator ??= new Source_Locator( array( self::FIXTURES . '/plugins' => 'plugin' ) );

		return ( new Route_Source( rest_get_server(), $locator ) )->routes();
	}
}

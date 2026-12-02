<?php
/**
 * Collects the site's routes as the REST index sees them.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use WP_REST_Attachments_Controller;
use WP_REST_Menu_Locations_Controller;
use WP_REST_Post_Statuses_Controller;
use WP_REST_Post_Types_Controller;
use WP_REST_Server;
use WP_REST_Taxonomies_Controller;

defined( 'ABSPATH' ) || exit;

/**
 * Reads each route's index data in the help context, and what its raw handlers show: where they come
 * from, what they do, and whether they're open to everyone. Handlers are inspected, never called.
 */
final class Route_Source {

	/**
	 * Actions named by WP_REST_Controller's methods.
	 */
	private const ACTIONS = array(
		'get_items'   => 'list',
		'get_item'    => 'get',
		'create_item' => 'create',
		'update_item' => 'update',
		'delete_item' => 'delete',
	);

	/**
	 * Core controllers whose lists are objects keyed by name.
	 */
	private const KEYED = array(
		WP_REST_Post_Types_Controller::class,
		WP_REST_Taxonomies_Controller::class,
		WP_REST_Post_Statuses_Controller::class,
		WP_REST_Menu_Locations_Controller::class,
	);

	/**
	 * Takes the REST server to read routes from.
	 *
	 * @param WP_REST_Server $server  REST server, with its routes registered.
	 * @param Source_Locator $locator Finds where handlers come from.
	 */
	public function __construct(
		private readonly WP_REST_Server $server,
		private readonly Source_Locator $locator = new Source_Locator()
	) {}

	/**
	 * Route data as the index has it, keyed by route regex, with Clavis's findings under `clavis`.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function routes(): array {
		$routes    = $this->server->get_routes();
		$available = array();

		foreach ( $routes as $route => $handlers ) {
			$data = $this->route( (string) $route, $this->visible( $handlers ) );

			if ( null !== $data ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter, applied as the index applies it.
				$available[ $route ] = apply_filters( 'rest_endpoints_description', $data );
			}
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's filter, applied as the index applies it.
		$available = apply_filters( 'rest_route_data', $available, $routes );

		return array_filter( is_array( $available ) ? $available : array(), 'is_array' );
	}

	/**
	 * The handlers the index shows.
	 *
	 * @param mixed $handlers A route's handlers.
	 * @return array<int, array<string, mixed>>
	 */
	private function visible( mixed $handlers ): array {
		return array_values(
			array_filter(
				is_array( $handlers ) ? $handlers : array(),
				static fn ( $handler ): bool => is_array( $handler ) && ! empty( $handler['show_in_index'] )
			)
		);
	}

	/**
	 * A route's data with what each handler shows, or null when the index doesn't list it.
	 *
	 * @param string                           $route    Route regex.
	 * @param array<int, array<string, mixed>> $handlers Handlers the index shows.
	 * @return array<string, mixed>|null
	 */
	private function route( string $route, array $handlers ): ?array {
		$data = $handlers ? $this->data( $route, $handlers ) : null;

		if ( null === $data ) {
			return null;
		}

		foreach ( $handlers as $index => $handler ) {
			$data['endpoints'][ $index ]['clavis'] = $this->findings( $handler );
		}

		return $data;
	}

	/**
	 * Core's data for a route. When the schema callback fails, the data without the schema.
	 *
	 * @param string                           $route    Route regex.
	 * @param array<int, array<string, mixed>> $handlers Handlers the index shows.
	 * @return array<string, mixed>|null
	 */
	private function data( string $route, array $handlers ): ?array {
		try {
			return $this->server->get_data_for_route( $route, $handlers, 'help' );
		} catch ( \Throwable ) {
			$data = $this->server->get_data_for_route( $route, $handlers, 'view' );

			return null === $data ? null : $data + array( 'clavis' => array( 'error' => 'schema_failed' ) );
		}
	}

	/**
	 * What a handler shows without being called.
	 *
	 * @param array<string, mixed> $handler Raw handler.
	 * @return array{source: array{type: string, slug: string, name: string}|null, action: string|null, keyed: bool, upload: bool, open: bool}
	 */
	private function findings( array $handler ): array {
		$callback   = $handler['callback'] ?? null;
		$action     = self::ACTIONS[ $this->method( $callback ) ] ?? null;
		$controller = is_array( $callback ) ? ( $callback[0] ?? null ) : null;
		$permission = $handler['permission_callback'] ?? null;

		return array(
			'source' => $this->locator->locate( $callback ),
			'action' => $action,
			'keyed'  => 'list' === $action && $this->is_any( $controller, self::KEYED ),
			'upload' => 'create' === $action && $this->is_any( $controller, array( WP_REST_Attachments_Controller::class ) ),
			'open'   => empty( $permission ) || '__return_true' === $permission,
		);
	}

	/**
	 * The method name of a callback, in lowercase; empty when it's not a method.
	 *
	 * @param mixed $callback Route callback.
	 */
	private function method( mixed $callback ): string {
		$method = is_array( $callback ) && isset( $callback[0], $callback[1] ) ? $callback[1] : null;

		return is_string( $method ) ? strtolower( $method ) : '';
	}

	/**
	 * Whether a controller is an instance of one of the classes.
	 *
	 * @param mixed    $controller Controller object or class name.
	 * @param string[] $classes    Class names.
	 */
	private function is_any( mixed $controller, array $classes ): bool {
		foreach ( $classes as $class ) {
			if ( ( is_object( $controller ) || is_string( $controller ) ) && is_a( $controller, $class, true ) ) {
				return true;
			}
		}

		return false;
	}
}

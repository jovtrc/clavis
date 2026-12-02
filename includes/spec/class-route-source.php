<?php
/**
 * Collects the site's routes as the REST index sees them.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use WP_REST_Attachments_Controller;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Reads each route's index data in the help context, and what its raw handlers show: where they come
 * from, whether they list or upload, and whether they're open to everyone. Handlers are inspected,
 * never called.
 */
final class Route_Source {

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
	 * @return array{source: array{type: string, slug: string, name: string}|null, collection: bool, upload: bool, open: bool}
	 */
	private function findings( array $handler ): array {
		$callback   = $handler['callback'] ?? null;
		$method     = $this->method( $callback );
		$permission = $handler['permission_callback'] ?? null;

		return array(
			'source'     => $this->locator->locate( $callback ),
			'collection' => 'get_items' === $method,
			'upload'     => 'create_item' === $method && is_a( $callback[0], WP_REST_Attachments_Controller::class, true ),
			'open'       => empty( $permission ) || '__return_true' === $permission,
		);
	}

	/**
	 * The method name of a callback, in lowercase, or null when it's not a method.
	 *
	 * @param mixed $callback Route callback.
	 */
	private function method( mixed $callback ): ?string {
		$method = is_array( $callback ) && isset( $callback[0], $callback[1] ) ? $callback[1] : null;

		return is_string( $method ) ? strtolower( $method ) : null;
	}
}

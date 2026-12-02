<?php
/**
 * Requests to Clavis register routes as the REST index does.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use Clavis\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Some plugins register routes only for the index or their own namespace. While routes are
 * registered for a request to Clavis, the request's REST route reads `/`, then gets its route back.
 */
final class Index_Request {

	/**
	 * The request's REST route while it reads `/`.
	 *
	 * @var string|null
	 */
	private ?string $route = null;

	/**
	 * Wraps route registration.
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'pose_as_index' ), PHP_INT_MIN );
		add_action( 'rest_api_init', array( $this, 'restore_route' ), PHP_INT_MAX );
	}

	/**
	 * Makes a request to Clavis read as a request for the index.
	 */
	public function pose_as_index(): void {
		global $wp;

		$route = $wp instanceof \WP ? ( $wp->query_vars['rest_route'] ?? null ) : null;

		if ( ! is_string( $route ) || ! $this->is_clavis_route( $route ) ) {
			return;
		}

		$this->route                  = $route;
		$wp->query_vars['rest_route'] = '/';
	}

	/**
	 * Gives the request its route back.
	 */
	public function restore_route(): void {
		global $wp;

		if ( null === $this->route ) {
			return;
		}

		$wp->query_vars['rest_route'] = $this->route;
		$this->route                  = null;
	}

	/**
	 * Whether a REST route is in Clavis's namespace, matched as WordPress matches routes.
	 *
	 * @param string $route REST route.
	 */
	private function is_clavis_route( string $route ): bool {
		return 1 === preg_match( '#^/' . preg_quote( Plugin::REST_NAMESPACE, '#' ) . '(?:/|$)#i', $route );
	}
}

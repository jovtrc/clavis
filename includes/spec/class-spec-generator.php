<?php
/**
 * The document for the current request.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use Clavis\Settings\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the document from the routes this request sees, so it describes what its user
 * gets, leaving out what the settings and the `clavis_include_route` filter leave out.
 * Never called for another user.
 */
final class Spec_Generator {

	/**
	 * Sets up the generator.
	 *
	 * @param Document_Builder $builder  Builds the document.
	 * @param Route_Filter     $filter   Applies the settings.
	 * @param string           $audience Who the document is for, for the filters: `private`.
	 */
	public function __construct(
		private readonly Document_Builder $builder = new Document_Builder(),
		private readonly Route_Filter $filter = new Route_Filter(),
		private readonly string $audience = 'private'
	) {}

	/**
	 * The document and the problems found.
	 *
	 * @return array{document: array<string, mixed>, problems: array<int, array{code: string, route: string, path: string, namespace: string}>}
	 */
	public function generate(): array {
		return $this->builder->build( $this->included( ( new Route_Source( rest_get_server() ) )->routes() ), $this->site() );
	}

	/**
	 * The routes the settings keep, with the last word to the `clavis_include_route` filter.
	 *
	 * @param array<string, array<string, mixed>> $routes Routes the REST index shows.
	 * @return array<string, array<string, mixed>>
	 */
	private function included( array $routes ): array {
		$kept = $this->filter->filter( $routes, Settings::get() );

		foreach ( $routes as $route => $data ) {
			/**
			 * Filters whether a route is in the API docs. Routes hidden from the REST index never get here.
			 *
			 * @param bool   $include  Whether the settings keep it.
			 * @param string $route    Route regex, such as `/wp/v2/posts/(?P<id>[\d]+)`.
			 * @param array  $data     Route data from the REST index, with Clavis's findings under `clavis`.
			 * @param string $audience Who the document is for: `private`.
			 */
			if ( ! apply_filters( 'clavis_include_route', isset( $kept[ $route ] ), (string) $route, $data, $this->audience ) ) {
				unset( $routes[ $route ] );
			}
		}

		return $routes;
	}

	/**
	 * What the document says about the site: its name, REST URL, Clavis's version and whether it has Application Passwords.
	 *
	 * @return array{name: string, url: string, version: string, application_passwords: bool}
	 */
	private function site(): array {
		$name = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );

		return array(
			'name'                  => '' === $name ? (string) wp_parse_url( home_url(), PHP_URL_HOST ) : $name,
			'url'                   => untrailingslashit( rest_url() ),
			'version'               => CLAVIS_VERSION,
			'application_passwords' => wp_is_application_passwords_available(),
		);
	}
}

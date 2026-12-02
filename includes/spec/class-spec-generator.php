<?php
/**
 * The document for the current request.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the document from the routes this request sees, so it describes what its user
 * gets. Never called for another user.
 */
final class Spec_Generator {

	/**
	 * Sets up the generator.
	 *
	 * @param Document_Builder $builder Builds the document.
	 */
	public function __construct( private readonly Document_Builder $builder = new Document_Builder() ) {}

	/**
	 * The document and the problems found.
	 *
	 * @return array{document: array<string, mixed>, problems: array<int, array{code: string, route: string, path: string, namespace: string}>}
	 */
	public function generate(): array {
		return $this->builder->build( ( new Route_Source( rest_get_server() ) )->routes(), $this->site() );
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

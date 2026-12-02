<?php
/**
 * Leaves routes out by the settings.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the routes the settings keep. A route goes when its namespace is hidden or one of
 * its OpenAPI paths matches a denied pattern; when there are allowed patterns, a route
 * stays only if one of its paths matches one. Patterns match case-insensitively, with
 * `*` for any text, `/` included. A route with no OpenAPI path is matched by its regex.
 */
final class Route_Filter {

	/**
	 * Sets up the filter.
	 *
	 * @param Path_Converter $path_converter Finds each route's OpenAPI paths.
	 */
	public function __construct( private readonly Path_Converter $path_converter = new Path_Converter() ) {}

	/**
	 * The routes the settings keep.
	 *
	 * @param array<string, array<string, mixed>>                                                 $routes   Route data, by route regex.
	 * @param array{hidden_namespaces: string[], allowed_paths: string[], denied_paths: string[]} $settings Settings.
	 * @return array<string, array<string, mixed>>
	 */
	public function filter( array $routes, array $settings ): array {
		$hidden  = array_map( static fn ( string $name ): string => strtolower( trim( $name, '/' ) ), $settings['hidden_namespaces'] );
		$allowed = array_map( array( $this, 'pattern' ), $settings['allowed_paths'] );
		$denied  = array_map( array( $this, 'pattern' ), $settings['denied_paths'] );

		return array_filter(
			$routes,
			function ( array $data, $route ) use ( $hidden, $allowed, $denied ): bool {
				$paths = $this->paths( (string) $route );

				return ! in_array( strtolower( (string) ( $data['namespace'] ?? '' ) ), $hidden, true )
					&& ( array() === $allowed || $this->matches( $paths, $allowed ) )
					&& ! $this->matches( $paths, $denied );
			},
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * A route's OpenAPI paths without the leading slash, or its regex when it has none.
	 *
	 * @param string $route Route regex.
	 * @return string[]
	 */
	private function paths( string $route ): array {
		$paths = array_column( $this->path_converter->convert( $route )['variants'], 'path' );

		return array_map( static fn ( string $path ): string => trim( $path, '/' ), array() === $paths ? array( $route ) : $paths );
	}

	/**
	 * A pattern as a regex: anchored, case-insensitive, with `*` for any text.
	 *
	 * @param string $pattern Pattern from the settings.
	 */
	private function pattern( string $pattern ): string {
		return '#^' . str_replace( '\*', '.*', preg_quote( trim( $pattern, '/' ), '#' ) ) . '$#i';
	}

	/**
	 * Whether any path matches any of the regexes.
	 *
	 * @param string[] $paths   Paths.
	 * @param string[] $regexes Regexes.
	 */
	private function matches( array $paths, array $regexes ): bool {
		foreach ( $regexes as $regex ) {
			if ( array() !== preg_grep( $regex, $paths ) ) {
				return true;
			}
		}

		return false;
	}
}

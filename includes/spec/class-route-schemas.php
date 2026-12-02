<?php
/**
 * Route schemas as components.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Makes each distinct route schema one component. It's named by namespace and title,
 * or by its first route's path when the title names other schemas too, so names don't
 * depend on which plugin registered first.
 */
final class Route_Schemas {

	/**
	 * Sets up the schemas.
	 *
	 * @param Schema_Converter $converter Converts each schema.
	 */
	public function __construct( private readonly Schema_Converter $converter = new Schema_Converter() ) {}

	/**
	 * The schema components, each route's reference to its own, and the problems found.
	 *
	 * @param array<string, array<string, mixed>> $routes Route data, by route regex.
	 * @param array<string, string>               $paths  The first path of each route to document.
	 * @param Component_Names                     $names  Schema names in use.
	 * @return array{schemas: array<string, mixed>, refs: array<string, string>, problems: array<int, array{code: string, route: string, path: string}>}
	 */
	public function collect( array $routes, array $paths, Component_Names $names ): array {
		$groups = $this->groups( $routes, $paths );
		$titles = array_count_values( array_column( array_filter( $groups, static fn ( $group ) => '' !== $group['title'] ), 'label' ) );
		$result = array(
			'schemas'  => array(),
			'refs'     => array(),
			'problems' => array(),
		);

		foreach ( $groups as $group ) {
			$unique    = '' !== $group['title'] && 1 === $titles[ $group['label'] ];
			$name      = $names->claim( Component_Names::key( $unique ? $group['label'] : $group['path'] ) );
			$converted = $this->converter->convert( $group['schema'], '#/components/schemas/' . $name );

			$result['schemas'][ $name ] = array() === $converted['schema'] ? new stdClass() : $converted['schema'];
			$result['refs']            += array_fill_keys( $group['routes'], '#/components/schemas/' . $name );

			foreach ( $converted['problems'] as $problem ) {
				$result['problems'][] = array(
					'code'  => $problem['code'],
					'route' => $group['routes'][0],
					'path'  => '/schema' . $problem['path'],
				);
			}
		}

		return $result;
	}

	/**
	 * Routes grouped by identical schema, in route order.
	 *
	 * @param array<string, array<string, mixed>> $routes Route data.
	 * @param array<string, string>               $paths  The first path of each route to document.
	 * @return array<string, array{schema: array<string, mixed>, title: string, label: string, path: string, routes: array<int, string>}>
	 */
	private function groups( array $routes, array $paths ): array {
		$groups = array();

		foreach ( $paths as $route => $path ) {
			$schema = $routes[ $route ]['schema'] ?? null;

			if ( ! is_array( $schema ) || array() === $schema ) {
				continue;
			}

			$json        = wp_json_encode( $schema );
			$fingerprint = false === $json ? "route:$route" : md5( $json );
			$title       = is_string( $schema['title'] ?? null ) ? $schema['title'] : '';

			$groups[ $fingerprint ] ??= array(
				'schema' => $schema,
				'title'  => $title,
				'label'  => ( $routes[ $route ]['namespace'] ?? '' ) . '/' . $title,
				'path'   => $path,
				'routes' => array(),
			);

			$groups[ $fingerprint ]['routes'][] = (string) $route;
		}

		return $groups;
	}
}

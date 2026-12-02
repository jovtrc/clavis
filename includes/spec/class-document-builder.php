<?php
/**
 * The OpenAPI document.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the OpenAPI 3.1 document from the routes Route_Source collects: each route's
 * paths, one operation per method, and the components they share. What can't be
 * described is left out or marked, and reported with where it is in the route data.
 *
 * @phpstan-type Problem array{code: string, route: string, path: string, namespace: string}
 */
final class Document_Builder {

	/**
	 * Methods OpenAPI 3.1 has.
	 */
	private const METHODS = array( 'get', 'put', 'post', 'delete', 'options', 'head', 'patch', 'trace' );

	/**
	 * What Route_Source finds when a filter dropped it.
	 */
	private const NO_FINDINGS = array(
		'source' => null,
		'action' => null,
		'keyed'  => false,
		'upload' => false,
		'open'   => false,
	);

	/**
	 * Path items, by path.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $paths = array();

	/**
	 * The path and route that first had each template, with the parameter names left out, to find routes that collide.
	 *
	 * @var array<string, array{path: string, route: string}>
	 */
	private array $templates = array();

	/**
	 * Request bodies shared by several operations.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $bodies = array();

	/**
	 * Namespaces with operations, as tags.
	 *
	 * @var array<string, true>
	 */
	private array $tags = array();

	/**
	 * What couldn't be described.
	 *
	 * @var array<int, Problem>
	 */
	private array $problems = array();

	/**
	 * Each route's namespace, for its problems.
	 *
	 * @var array<string, string>
	 */
	private array $namespaces = array();

	/**
	 * Operation IDs in use.
	 *
	 * @var Component_Names
	 */
	private Component_Names $ids;

	/**
	 * Request body names in use.
	 *
	 * @var Component_Names
	 */
	private Component_Names $body_names;

	/**
	 * Sets up the builder.
	 *
	 * @param Path_Converter    $path_converter Route regexes to paths.
	 * @param Route_Schemas     $route_schemas  Route schemas to components.
	 * @param Parameter_Builder $parameters     Args to parameters and bodies.
	 * @param Operation_Builder $operations     One operation per method.
	 * @param Shared_Components $shared         Components every document has.
	 */
	public function __construct(
		private readonly Path_Converter $path_converter = new Path_Converter(),
		private readonly Route_Schemas $route_schemas = new Route_Schemas(),
		private readonly Parameter_Builder $parameters = new Parameter_Builder(),
		private readonly Operation_Builder $operations = new Operation_Builder(),
		private readonly Shared_Components $shared = new Shared_Components()
	) {
		$this->ids        = new Component_Names( '' );
		$this->body_names = new Component_Names();
	}

	/**
	 * The document, and what couldn't be described exactly.
	 *
	 * @param array<string, array<string, mixed>>                                            $routes Route data from Route_Source, by route regex.
	 * @param array{name: string, url: string, version: string, application_passwords: bool} $site Site name, REST URL, Clavis's version, and whether Application Passwords are available.
	 * @return array{document: array<string, mixed>, problems: array<int, Problem>}
	 */
	public function build( array $routes, array $site ): array {
		$this->start();
		$this->namespaces = array_map( static fn ( $data ): string => is_string( $data['namespace'] ?? null ) ? $data['namespace'] : '', $routes );

		$variants = $this->variants( $routes );
		$schemas  = $this->route_schemas->collect(
			$routes,
			array_map( static fn ( array $route_variants ): string => $route_variants[0]['path'], $variants ),
			new Component_Names( '-', array( 'WP_Error' ) )
		);

		foreach ( $schemas['problems'] as $problem ) {
			$this->report( $problem['code'], $problem['route'], $problem['path'] );
		}

		foreach ( $variants as $route => $route_variants ) {
			$this->add_route( (string) $route, $routes[ $route ], $route_variants, $schemas['refs'][ $route ] ?? null );
		}

		return array(
			'document' => $this->document( $site, $schemas['schemas'] ),
			'problems' => $this->in_route_order( array_keys( $routes ) ),
		);
	}

	/**
	 * Clears what the last build left.
	 */
	private function start(): void {
		$this->paths      = array();
		$this->templates  = array();
		$this->bodies     = array();
		$this->tags       = array();
		$this->problems   = array();
		$this->ids        = new Component_Names( '' );
		$this->body_names = new Component_Names();
	}

	/**
	 * The paths of each route that has some; the others are reported.
	 *
	 * @param array<string, array<string, mixed>> $routes Route data.
	 * @return array<string, array<int, array{path: string, parameters: array<int, array{name: string, pattern: ?string, wp_pattern: string, allows_slash: bool}>}>>
	 */
	private function variants( array $routes ): array {
		$variants = array();

		foreach ( array_keys( $routes ) as $route ) {
			$converted = $this->path_converter->convert( (string) $route );

			if ( null === $converted['problem'] && array() !== $converted['variants'] ) {
				$variants[ $route ] = $converted['variants'];
			} else {
				$this->report( (string) $converted['problem'], (string) $route, '' );
			}
		}

		return $variants;
	}

	/**
	 * Adds a route's operations to each of its paths.
	 *
	 * @param string                           $route    Route regex.
	 * @param array<string, mixed>             $data     Route data.
	 * @param array<int, array<string, mixed>> $variants The route's paths.
	 * @param string|null                      $schema   Reference to the route schema.
	 */
	private function add_route( string $route, array $data, array $variants, ?string $schema ): void {
		$endpoints = $this->endpoints( $route, $data );
		$error     = is_string( $data['clavis']['error'] ?? null ) ? $data['clavis']['error'] : null;

		if ( null !== $error ) {
			$this->report( $error, $route, '/schema' );
		}

		$context = array(
			'route'     => $route,
			'namespace' => is_string( $data['namespace'] ?? null ) ? $data['namespace'] : '',
			'schema'    => $schema,
			'title'     => is_string( $data['schema']['title'] ?? null ) ? $data['schema']['title'] : '',
			'error'     => $error,
		);

		foreach ( $variants as $variant ) {
			$this->add_variant( $endpoints, $variant, $context );
		}
	}

	/**
	 * The route's endpoints with their findings, converted args and the methods OpenAPI has.
	 *
	 * @param string               $route Route regex.
	 * @param array<string, mixed> $data  Route data.
	 * @return array<int, array<string, mixed>>
	 */
	private function endpoints( string $route, array $data ): array {
		$endpoints = array();

		foreach ( is_array( $data['endpoints'] ?? null ) ? $data['endpoints'] : array() as $index => $endpoint ) {
			$converted = $this->parameters->convert( $endpoint['args'] ?? array(), "/endpoints/$index/args" );

			foreach ( $converted['problems'] as $problem ) {
				$this->report( $problem['code'], $route, $problem['path'] );
			}

			$endpoints[] = array(
				'index'     => $index,
				'methods'   => $this->methods( $route, $index, $endpoint['methods'] ?? array() ),
				'args'      => is_array( $endpoint['args'] ?? null ) ? $endpoint['args'] : array(),
				'converted' => $converted['args'],
				'clavis'    => ( is_array( $endpoint['clavis'] ?? null ) ? $endpoint['clavis'] : array() ) + self::NO_FINDINGS,
			);
		}

		return $endpoints;
	}

	/**
	 * An endpoint's methods in lowercase, keyed by their place; the ones OpenAPI lacks are reported.
	 *
	 * @param string $route   Route regex.
	 * @param int    $index   Endpoint's place in the route.
	 * @param mixed  $methods HTTP methods.
	 * @return array<int, string>
	 */
	private function methods( string $route, int $index, mixed $methods ): array {
		$result = array();

		foreach ( is_array( $methods ) ? $methods : array() as $place => $method ) {
			$method = strtolower( (string) $method );

			if ( in_array( $method, self::METHODS, true ) ) {
				$result[ $place ] = $method;
			} else {
				$this->report( 'unsupported_method', $route, "/endpoints/$index/methods/$place" );
			}
		}

		return $result;
	}

	/**
	 * Adds the operations to one path, merging into a path that only differs in parameter names.
	 *
	 * @param array<int, array<string, mixed>> $endpoints Endpoints.
	 * @param array<string, mixed>             $variant   Path and path parameters.
	 * @param array<string, mixed>             $context   Route, namespace, schema reference and title, error.
	 */
	private function add_variant( array $endpoints, array $variant, array $context ): void {
		$in_path  = array_column( $variant['parameters'], 'name' );
		$template = (string) preg_replace( '/\{[^}]*\}/', '{}', $variant['path'] );
		$owner    = $this->templates[ $template ] ??= array(
			'path'  => $variant['path'],
			'route' => $context['route'],
		);
		$path     = $owner['path'];

		if ( $owner['route'] !== $context['route'] ) {
			$this->report( 'path_collision', $context['route'], '' );
		} elseif ( ! isset( $this->paths[ $path ] ) ) {
			$args                 = array_merge( array(), ...array_reverse( array_column( $endpoints, 'converted' ) ) );
			$this->paths[ $path ] = array_filter( array( 'parameters' => $this->parameters->path_parameters( $variant['parameters'], $args ) ) );
		}

		$context += array(
			'path'    => $path,
			'in_path' => $in_path,
		);

		foreach ( $endpoints as $endpoint ) {
			$context['body'] = $this->body( $endpoint, $context );

			foreach ( $endpoint['methods'] as $place => $method ) {
				$this->add_operation( $method, $place, $endpoint, $context );
			}
		}
	}

	/**
	 * An endpoint's request body, shared as a component when several of its methods take it.
	 *
	 * @param array<string, mixed> $endpoint Endpoint.
	 * @param array<string, mixed> $context  The operation's context.
	 * @return array<string, mixed>|null
	 */
	private function body( array $endpoint, array $context ): ?array {
		$takers = array_intersect( $endpoint['methods'], Operation_Builder::BODY_METHODS );
		$body   = array() === $takers ? null : $this->parameters->request_body( $endpoint['converted'], $context['in_path'], $endpoint['clavis']['upload'] );

		if ( null === $body || count( $takers ) < 2 ) {
			return $body;
		}

		$name                  = $this->body_names->claim( Component_Names::key( $context['path'] ) );
		$this->bodies[ $name ] = $body;

		return Shared_Components::ref( 'requestBodies', $name );
	}

	/**
	 * Adds one operation, unless the path already has one for the method.
	 *
	 * @param string               $method   HTTP method, in lowercase.
	 * @param int                  $place    Method's place in the endpoint.
	 * @param array<string, mixed> $endpoint Endpoint.
	 * @param array<string, mixed> $context  The operation's context.
	 */
	private function add_operation( string $method, int $place, array $endpoint, array $context ): void {
		if ( isset( $this->paths[ $context['path'] ][ $method ] ) ) {
			$this->report( 'duplicate_operation', $context['route'], "/endpoints/{$endpoint['index']}/methods/$place" );
			return;
		}

		$this->paths[ $context['path'] ][ $method ] = $this->operations->operation( $method, $endpoint, $context, $this->ids );

		if ( '' !== $context['namespace'] ) {
			$this->tags[ $context['namespace'] ] = true;
		}
	}

	/**
	 * The document.
	 *
	 * @param array{name: string, url: string, version: string, application_passwords: bool} $site    Site details.
	 * @param array<string, mixed>                                                           $schemas Route schema components.
	 * @return array<string, mixed>
	 */
	private function document( array $site, array $schemas ): array {
		$components             = $this->shared->components( $site['application_passwords'] );
		$components['schemas'] += $schemas;

		if ( array() !== $this->bodies ) {
			$components = array_slice( $components, 0, 3 ) + array( 'requestBodies' => $this->bodies ) + $components;
		}

		return array(
			'openapi'    => '3.1.0',
			'info'       => array(
				'title'       => $site['name'],
				'version'     => $site['version'],
				'description' => __( 'Dates in the `date-time` format may come without a time zone: WordPress gives fields such as `date` in the site’s time zone, and fields ending in `_gmt` in UTC.', 'clavis' ),
			),
			'servers'    => array( array( 'url' => $site['url'] ) ),
			'security'   => $this->shared->security( $site['application_passwords'] ),
			'tags'       => array_map( static fn ( string $name ): array => array( 'name' => $name ), array_keys( $this->tags ) ),
			'paths'      => array() === $this->paths ? new stdClass() : $this->paths,
			'components' => $components,
		);
	}

	/**
	 * Records a problem.
	 *
	 * @param string $code  Problem code.
	 * @param string $route Route regex.
	 * @param string $path  Where in the route data.
	 */
	private function report( string $code, string $route, string $path ): void {
		$this->problems[] = array(
			'code'      => $code,
			'route'     => $route,
			'path'      => $path,
			'namespace' => $this->namespaces[ $route ] ?? '',
		);
	}

	/**
	 * The problems in the order of their routes.
	 *
	 * @param array<int, int|string> $routes Route regexes, in order.
	 * @return array<int, Problem>
	 */
	private function in_route_order( array $routes ): array {
		$order    = array_flip( array_map( 'strval', $routes ) );
		$problems = $this->problems;

		usort( $problems, static fn ( array $a, array $b ): int => $order[ $a['route'] ] <=> $order[ $b['route'] ] );

		return $problems;
	}
}

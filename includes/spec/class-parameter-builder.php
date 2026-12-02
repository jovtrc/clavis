<?php
/**
 * Route args to OpenAPI parameters and request bodies.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an endpoint's args into path parameters, query parameters or a request body,
 * serialized the way WordPress reads them.
 *
 * @phpstan-type Arg array{schema: array<string, mixed>, required: bool}
 */
final class Parameter_Builder {

	/**
	 * Sets up the builder.
	 *
	 * @param Schema_Converter $converter Converts each arg's schema.
	 */
	public function __construct( private readonly Schema_Converter $converter = new Schema_Converter() ) {}

	/**
	 * Each arg's schema in JSON Schema 2020-12, and whether it's required.
	 *
	 * @param mixed  $args WordPress args.
	 * @param string $path Where the args are in the route data, for the problems.
	 * @return array{args: array<string, Arg>, problems: array<int, array{code: string, path: string}>}
	 */
	public function convert( mixed $args, string $path ): array {
		$result = array(
			'args'     => array(),
			'problems' => array(),
		);

		foreach ( is_array( $args ) ? $args : array() as $name => $arg ) {
			if ( ! is_array( $arg ) ) {
				continue;
			}

			$converted = $this->converter->convert( array_diff_key( $arg, array( 'required' => true ) ) );

			$result['args'][ (string) $name ] = array(
				'schema'   => $converted['schema'],
				'required' => ! empty( $arg['required'] ),
			);

			foreach ( $converted['problems'] as $problem ) {
				$result['problems'][] = array(
					'code' => $problem['code'],
					'path' => "$path/$name" . $problem['path'],
				);
			}
		}

		return $result;
	}

	/**
	 * The path parameters of a path, typed by their args.
	 *
	 * @param array<int, array{name: string, pattern: ?string, wp_pattern: string, allows_slash: bool}> $parameters Path parameters.
	 * @param array<string, Arg>                                                                        $args       Converted args.
	 * @return array<int, array<string, mixed>>
	 */
	public function path_parameters( array $parameters, array $args ): array {
		$result = array();

		foreach ( $parameters as $parameter ) {
			$schema    = $args[ $parameter['name'] ]['schema'] ?? array();
			$is_string = 'string' === ( $schema['type'] ?? 'string' );

			if ( $is_string ) {
				$schema = array( 'type' => 'string' ) + $schema + array_filter( array( 'pattern' => $parameter['pattern'] ) );
			}

			$result[] = array(
				'name'     => $parameter['name'],
				'in'       => 'path',
				'required' => true,
			)
				+ $this->described( $schema )
				+ ( $is_string && null === $parameter['pattern'] ? array( 'x-wp-pattern' => $parameter['wp_pattern'] ) : array() )
				+ ( $parameter['allows_slash'] ? array( 'x-wp-allow-slash' => true ) : array() );
		}

		return $result;
	}

	/**
	 * Query parameters from the args not in the path.
	 *
	 * @param array<string, Arg> $args    Converted args.
	 * @param string[]           $in_path Names of the path parameters.
	 * @return array<int, array<string, mixed>>
	 */
	public function query_parameters( array $args, array $in_path ): array {
		$result = array();

		foreach ( array_diff_key( $args, array_flip( $in_path ) ) as $name => $arg ) {
			$result[] = array(
				'name' => (string) $name,
				'in'   => 'query',
			)
				+ ( $arg['required'] ? array( 'required' => true ) : array() )
				+ $this->style( $arg['schema'] )
				+ $this->described( $arg['schema'] );
		}

		return $result;
	}

	/**
	 * A request body from the args not in the path: a file for media uploads, JSON otherwise.
	 *
	 * @param array<string, Arg> $args    Converted args.
	 * @param string[]           $in_path Names of the path parameters.
	 * @param bool               $upload  Whether the handler takes a media upload.
	 * @return array<string, mixed>|null
	 */
	public function request_body( array $args, array $in_path, bool $upload ): ?array {
		if ( $upload ) {
			return $this->upload_body();
		}

		$properties = array();
		$required   = array();

		foreach ( array_diff_key( $args, array_flip( $in_path ) ) as $name => $arg ) {
			$properties[ $name ] = $this->body_property( $arg['schema'] );

			if ( $arg['required'] ) {
				$required[] = (string) $name;
			}
		}

		if ( array() === $properties ) {
			return null;
		}

		$schema = array(
			'type'       => 'object',
			'properties' => $properties,
		) + ( $required ? array( 'required' => $required ) : array() );

		return ( $required ? array( 'required' => true ) : array() ) + array(
			'content' => array( 'application/json' => array( 'schema' => $schema ) ),
		);
	}

	/**
	 * A multipart body with the file to upload.
	 *
	 * @return array<string, mixed>
	 */
	private function upload_body(): array {
		return array(
			'required' => true,
			'content'  => array(
				'multipart/form-data' => array(
					'schema' => array(
						'type'       => 'object',
						'properties' => array(
							'file' => array(
								'type'             => 'string',
								'contentMediaType' => 'application/octet-stream',
							),
						),
						'required'   => array( 'file' ),
					),
				),
			),
		);
	}

	/**
	 * A body property. Fields with `raw` and `rendered` also take the raw value as a string, as WordPress does.
	 *
	 * @param array<string, mixed> $schema Converted arg schema.
	 * @return array<string, mixed>|stdClass
	 */
	private function body_property( array $schema ): array|stdClass {
		$properties = $schema['properties'] ?? null;

		if ( ! is_array( $properties ) || ! isset( $properties['raw'], $properties['rendered'] ) ) {
			return array() === $schema ? new stdClass() : $schema;
		}

		return array_intersect_key( $schema, array( 'description' => true ) ) + array(
			'oneOf' => array( array( 'type' => 'string' ), array_diff_key( $schema, array( 'description' => true ) ) ),
		);
	}

	/**
	 * How an array or object is written in the query string, so PHP reads it back.
	 *
	 * @param array<string, mixed> $schema Converted arg schema.
	 * @return array<string, mixed>
	 */
	private function style( array $schema ): array {
		$types = (array) ( $schema['type'] ?? array() );

		if ( in_array( 'array', $types, true ) ) {
			return array(
				'style'   => 'form',
				'explode' => false,
			);
		}

		if ( in_array( 'object', $types, true ) ) {
			return array(
				'style'   => 'deepObject',
				'explode' => true,
			);
		}

		return array();
	}

	/**
	 * A parameter's description, taken out of its schema, and the schema.
	 *
	 * @param array<string, mixed> $schema Converted schema.
	 * @return array<string, mixed>
	 */
	private function described( array $schema ): array {
		$rest = array_diff_key( $schema, array( 'description' => true ) );

		return array_intersect_key( $schema, array( 'description' => true ) ) + array(
			'schema' => array() === $rest ? new stdClass() : $rest,
		);
	}
}

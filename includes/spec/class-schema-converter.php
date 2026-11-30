<?php
/**
 * WordPress's JSON Schema to JSON Schema 2020-12.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the JSON Schema WordPress uses (a subset of draft-04, with its own additions) into JSON Schema 2020-12.
 *
 * It describes what WordPress enforces. Keywords with no exact counterpart move
 * to an `x-wp-*` one, and what is invalid is dropped and reported. Core's
 * wp_prepare_json_schema_for_client() (7.1+) does part of this, for draft-04.
 *
 * @phpstan-type Schema array<string, mixed>
 * @phpstan-type Problem array{code: string, path: string}
 */
final class Schema_Converter {

	/**
	 * Keywords that aren't part of the result: the schema version, what only
	 * the server uses, and `nullable`, which becomes a type.
	 */
	private const INTERNAL = array( '$schema', 'sanitize_callback', 'validate_callback', 'arg_options', 'nullable' );

	/**
	 * What the schema being converted couldn't describe exactly.
	 *
	 * @var array<int, Problem>
	 */
	private array $problems = array();

	/**
	 * Names of the definitions of the schema being converted.
	 *
	 * @var array<int, string>
	 */
	private array $definitions = array();

	/**
	 * Where the schema being converted will be in the document.
	 *
	 * @var string
	 */
	private string $pointer = '#';

	/**
	 * Sets up the converter.
	 *
	 * @param Keyword_Converter $keyword_converter Converts the keywords that hold no schemas.
	 * @param Ecma_Pattern      $ecma_pattern      Converts the patterns of `patternProperties`.
	 */
	public function __construct(
		private readonly Keyword_Converter $keyword_converter = new Keyword_Converter(),
		private readonly Ecma_Pattern $ecma_pattern = new Ecma_Pattern()
	) {}

	/**
	 * The schema in JSON Schema 2020-12, and what it couldn't describe exactly.
	 *
	 * Nested schemas with no keywords are objects, so they encode as `{}`.
	 *
	 * @param array<string, mixed> $schema  WordPress schema.
	 * @param string               $pointer Where the schema will be in the document, for its references.
	 * @return array{schema: Schema, problems: array<int, Problem>}
	 */
	public function convert( array $schema, string $pointer = '#' ): array {
		$this->problems    = array();
		$this->definitions = array_map( 'strval', array_keys( $this->map( $schema['definitions'] ?? $schema['$defs'] ?? null ) ?? array() ) );
		$this->pointer     = $pointer;

		return array(
			'schema'   => $this->schema( $schema, '' ),
			'problems' => $this->problems,
		);
	}

	/**
	 * One schema, with the ones inside it.
	 *
	 * @param array<int|string, mixed> $schema WordPress schema.
	 * @param string                   $path   Where it is.
	 * @return Schema
	 */
	private function schema( array $schema, string $path ): array {
		$result = array();

		foreach ( array_diff_key( $schema, array_flip( self::INTERNAL ) ) as $keyword => $value ) {
			$result = array_merge( $result, $this->keyword( (string) $keyword, $value, $schema, $path . '/' . $keyword ) );
		}

		$required = $this->required_properties( $schema );

		return array() === $required ? $result : array_merge( $result, array( 'required' => $required ) );
	}

	/**
	 * The keywords one WordPress keyword becomes.
	 *
	 * @param string                   $keyword Keyword.
	 * @param mixed                    $value   Its value.
	 * @param array<int|string, mixed> $schema  Schema it belongs to.
	 * @param string                   $path    Where it is.
	 * @return Schema
	 */
	private function keyword( string $keyword, mixed $value, array $schema, string $path ): array {
		return match ( $keyword ) {
			'items'                                  => $this->items( $value, $path ),
			'additionalItems'                        => $this->additional_items( $value, $schema, $path ),
			'additionalProperties'                   => $this->schema_or_boolean( $keyword, $value, $path ),
			'not'                                    => $this->nested( $keyword, $value, $path ),
			'properties'                             => $this->schema_map( $keyword, $value, $path ),
			'definitions', '$defs'                   => $this->schema_map( '$defs', $value, $path ),
			'patternProperties'                      => $this->pattern_properties( $value, $path ),
			'allOf', 'anyOf', 'oneOf', 'prefixItems' => $this->schema_list( $keyword, $value, $path ),
			'links'                                  => $this->links( $value, $path ),
			'$ref'                                   => $this->reference( $value, $path ),
			default                                  => $this->simple( $keyword, $value, $schema, $path ),
		};
	}

	/**
	 * A keyword that holds no schemas.
	 *
	 * @param string                   $keyword Keyword.
	 * @param mixed                    $value   Its value.
	 * @param array<int|string, mixed> $schema  Schema it belongs to.
	 * @param string                   $path    Where it is.
	 * @return Schema
	 */
	private function simple( string $keyword, mixed $value, array $schema, string $path ): array {
		$converted = $this->keyword_converter->convert( $keyword, $value, $schema );

		if ( null !== $converted['problem'] ) {
			$this->report( $converted['problem'], $path );
		}

		return $converted['keywords'];
	}

	/**
	 * Names of the properties that say they are required. As in core, a list in the schema replaces them.
	 *
	 * @param array<int|string, mixed> $schema WordPress schema.
	 * @return array<int, string>
	 */
	private function required_properties( array $schema ): array {
		if ( is_array( $schema['required'] ?? null ) ) {
			return array();
		}

		$required = array();

		foreach ( $this->map( $schema['properties'] ?? null ) ?? array() as $name => $property ) {
			if ( true === ( $this->map( $property )['required'] ?? false ) ) {
				$required[] = (string) $name;
			}
		}

		return $required;
	}

	/**
	 * The schema of every item, or of each one in a tuple.
	 *
	 * @param mixed  $value Schema or list of schemas.
	 * @param string $path  Where it is.
	 * @return Schema
	 */
	private function items( mixed $value, string $path ): array {
		return $this->is_filled_list( $value ) ? $this->schema_list( 'prefixItems', $value, $path ) : $this->nested( 'items', $value, $path );
	}

	/**
	 * The schema of the items after a tuple. Without one it has no meaning.
	 *
	 * @param mixed                    $value  Schema or boolean.
	 * @param array<int|string, mixed> $schema Schema it belongs to.
	 * @param string                   $path   Where it is.
	 * @return Schema
	 */
	private function additional_items( mixed $value, array $schema, string $path ): array {
		return $this->is_filled_list( $schema['items'] ?? null ) ? $this->schema_or_boolean( 'items', $value, $path ) : array();
	}

	/**
	 * A keyword that takes a schema or a boolean.
	 *
	 * @param string $keyword Keyword.
	 * @param mixed  $value   Its value.
	 * @param string $path    Where it is.
	 * @return Schema
	 */
	private function schema_or_boolean( string $keyword, mixed $value, string $path ): array {
		return is_bool( $value ) ? array( $keyword => $value ) : $this->nested( $keyword, $value, $path );
	}

	/**
	 * A keyword that takes a schema, or nothing when its value isn't one.
	 *
	 * @param string $keyword Keyword.
	 * @param mixed  $value   Its value.
	 * @param string $path    Where it is.
	 * @return array<string, Schema|stdClass>
	 */
	private function nested( string $keyword, mixed $value, string $path ): array {
		$schema = $this->map( $value );

		if ( null === $schema || $this->is_filled_list( $schema ) ) {
			return $this->report( 'invalid_keyword', $path );
		}

		$converted = $this->schema( $schema, $path );

		return array( $keyword => array() === $converted ? new stdClass() : $converted );
	}

	/**
	 * A keyword that takes a list of schemas.
	 *
	 * @param string $keyword Keyword.
	 * @param mixed  $value   Its value.
	 * @param string $path    Where it is.
	 * @return Schema
	 */
	private function schema_list( string $keyword, mixed $value, string $path ): array {
		if ( ! is_array( $value ) || array() === $value ) {
			return $this->report( 'invalid_keyword', $path );
		}

		$schemas = $this->schemas( $value, $path );

		return array() === $schemas ? array() : array( $keyword => array_values( $schemas ) );
	}

	/**
	 * A keyword that takes schemas by name.
	 *
	 * @param string $keyword Keyword.
	 * @param mixed  $value   Its value.
	 * @param string $path    Where it is.
	 * @return Schema
	 */
	private function schema_map( string $keyword, mixed $value, string $path ): array {
		$map = $this->map( $value );

		if ( null === $map ) {
			return $this->report( 'invalid_keyword', $path );
		}

		$schemas = $this->schemas( $map, $path );

		return array( $keyword => array_is_list( $schemas ) ? (object) $schemas : $schemas );
	}

	/**
	 * Each value's schema, without the ones that aren't schemas.
	 *
	 * @param array<int|string, mixed> $values Schemas.
	 * @param string                   $path   Where they are.
	 * @return array<int|string, Schema|stdClass>
	 */
	private function schemas( array $values, string $path ): array {
		$schemas = array();

		foreach ( $values as $key => $value ) {
			$schemas += $this->nested( (string) $key, $value, $path . '/' . $key );
		}

		return $schemas;
	}

	/**
	 * Schemas for the properties matching each pattern.
	 *
	 * @param mixed  $value Schemas by pattern.
	 * @param string $path  Where they are.
	 * @return Schema
	 */
	private function pattern_properties( mixed $value, string $path ): array {
		$schemas = array();

		foreach ( $this->map( $value ) ?? array() as $pattern => $schema ) {
			$ecma_pattern = $this->ecma_pattern->convert( (string) $pattern );

			if ( null === $ecma_pattern ) {
				$this->report( 'invalid_keyword', $path . '/' . $pattern );
			} else {
				$schemas[ $ecma_pattern ] = $schema;
			}
		}

		return $this->schema_map( 'patternProperties', null === $this->map( $value ) ? null : $schemas, $path );
	}

	/**
	 * Links to what the current user may do, from JSON Hyper-Schema.
	 *
	 * @param mixed  $value Links.
	 * @param string $path  Where they are.
	 * @return Schema
	 */
	private function links( mixed $value, string $path ): array {
		if ( ! is_array( $value ) ) {
			return $this->report( 'invalid_keyword', $path );
		}

		$links = array();

		foreach ( $value as $index => $item ) {
			$link = $this->map( $item );

			if ( null === $link ) {
				$this->report( 'invalid_keyword', $path . '/' . $index );
				continue;
			}

			if ( isset( $link['targetSchema'] ) ) {
				$target = $this->nested( 'targetSchema', $link['targetSchema'], "$path/$index/targetSchema" );
				$link   = array_merge( array_diff_key( $link, array( 'targetSchema' => true ) ), $target );
			}

			$links[] = $link;
		}

		return array( 'x-wp-links' => $links );
	}

	/**
	 * A reference to the schema or its definitions. Any other would point out of the document, or at nothing.
	 *
	 * @param mixed  $value Reference.
	 * @param string $path  Where it is.
	 * @return Schema
	 */
	private function reference( mixed $value, string $path ): array {
		if ( '#' === $value ) {
			return array( '$ref' => $this->pointer );
		}

		if ( is_string( $value ) && preg_match( '~^#/(?:definitions|\$defs)/([^/]+)$~', $value, $match ) && in_array( $match[1], $this->definitions, true ) ) {
			return array( '$ref' => $this->pointer . '/$defs/' . $match[1] );
		}

		$this->report( 'unresolved_ref', $path );

		return array( 'x-wp-ref' => $value );
	}

	/**
	 * Values by name, from an array or an object, or null when it's neither.
	 *
	 * @param mixed $value Value.
	 * @return array<int|string, mixed>|null
	 */
	private function map( mixed $value ): ?array {
		if ( $value instanceof stdClass ) {
			return get_object_vars( $value );
		}

		return is_array( $value ) ? $value : null;
	}

	/**
	 * Whether a value is a list with something in it, which is never a schema.
	 *
	 * @param mixed $value Value.
	 */
	private function is_filled_list( mixed $value ): bool {
		return is_array( $value ) && array() !== $value && array_is_list( $value );
	}

	/**
	 * Reports a problem. Gives no keywords, for what is dropped.
	 *
	 * @param string $code Problem code.
	 * @param string $path Where it is in the WordPress schema.
	 * @return array{}
	 */
	private function report( string $code, string $path ): array {
		$this->problems[] = array(
			'code' => $code,
			'path' => $path,
		);

		return array();
	}
}

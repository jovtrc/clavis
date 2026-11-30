<?php
/**
 * Single JSON Schema keywords to JSON Schema 2020-12.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Turns the keywords that hold no schemas (types, formats, bounds, enums…) into JSON Schema 2020-12.
 *
 * Schema_Converter does the ones that hold schemas.
 *
 * @phpstan-type Converted array{keywords: array<string, mixed>, problem: ?string}
 */
final class Keyword_Converter {

	/**
	 * Keywords that mean the same in both, and the kind of value they take.
	 */
	private const SAME = array(
		'title'            => 'string',
		'description'      => 'string',
		'const'            => 'any',
		'examples'         => 'list',
		'deprecated'       => 'boolean',
		'readOnly'         => 'boolean',
		'writeOnly'        => 'boolean',
		'multipleOf'       => 'number',
		'minimum'          => 'number',
		'maximum'          => 'number',
		'exclusiveMinimum' => 'number',
		'exclusiveMaximum' => 'number',
		'minLength'        => 'count',
		'maxLength'        => 'count',
		'minItems'         => 'count',
		'maxItems'         => 'count',
		'minProperties'    => 'count',
		'maxProperties'    => 'count',
		'uniqueItems'      => 'boolean',
		'contentEncoding'  => 'string',
		'contentMediaType' => 'string',
	);

	/**
	 * Types JSON Schema has.
	 */
	private const TYPES = array( 'array', 'boolean', 'integer', 'null', 'number', 'object', 'string' );

	/**
	 * Types plugins use for others.
	 */
	private const TYPE_ALIASES = array(
		'bool'      => 'boolean',
		'date-time' => 'string',
		'float'     => 'number',
		'int'       => 'integer',
	);

	/**
	 * Formats JSON Schema and OpenAPI define.
	 */
	private const FORMATS = array(
		'date',
		'date-time',
		'double',
		'duration',
		'email',
		'float',
		'hostname',
		'idn-email',
		'idn-hostname',
		'int32',
		'int64',
		'ipv4',
		'ipv6',
		'iri',
		'iri-reference',
		'json-pointer',
		'password',
		'regex',
		'relative-json-pointer',
		'time',
		'uri',
		'uri-reference',
		'uri-template',
		'uuid',
	);

	/**
	 * What rest_parse_hex_color() accepts.
	 */
	private const HEX_COLOR = '^#([A-Fa-f0-9]{3}){1,2}$';

	/**
	 * Sets up the converter.
	 *
	 * @param Ecma_Pattern $ecma_pattern Converts the patterns.
	 */
	public function __construct( private readonly Ecma_Pattern $ecma_pattern = new Ecma_Pattern() ) {}

	/**
	 * The keywords one WordPress keyword becomes, and the problem with it, if any.
	 *
	 * @param string                   $keyword Keyword.
	 * @param mixed                    $value   Its value.
	 * @param array<int|string, mixed> $schema  Schema it belongs to.
	 * @return Converted
	 */
	public function convert( string $keyword, mixed $value, array $schema ): array {
		return match ( $keyword ) {
			'type'                                 => $this->type( $value, $schema ),
			'format'                               => $this->format( $value, $schema ),
			'pattern'                              => $this->pattern( $value ),
			'enum'                                 => $this->enum( $value ),
			'default'                              => $this->default_value( $value, $schema ),
			'minimum', 'maximum'                   => $this->bound( $keyword, $value, $schema ),
			'exclusiveMinimum', 'exclusiveMaximum' => is_bool( $value ) ? $this->keywords( array() ) : $this->same( $keyword, $value ),
			'required'                             => $this->required( $value ),
			'readonly'                             => $this->keywords( empty( $value ) ? array() : array( 'readOnly' => true ) ),
			'context'                              => $this->context( $value ),
			default                                => $this->same( $keyword, $value ),
		};
	}

	/**
	 * A keyword that means the same in both.
	 *
	 * @param string $keyword Keyword.
	 * @param mixed  $value   Its value.
	 * @return Converted
	 */
	private function same( string $keyword, mixed $value ): array {
		if ( ! isset( self::SAME[ $keyword ] ) ) {
			return $this->problem( 'unknown_keyword' );
		}

		$is_valid = match ( self::SAME[ $keyword ] ) {
			'string'  => is_string( $value ),
			'boolean' => is_bool( $value ),
			'number'  => is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ),
			'count'   => is_int( $value ) && $value >= 0,
			'list'    => is_array( $value ) && array_is_list( $value ),
			default   => true,
		};

		return $is_valid ? $this->keywords( array( $keyword => $value ) ) : $this->problem( 'invalid_keyword' );
	}

	/**
	 * Types, with the names plugins use for them, and null when the schema is nullable.
	 *
	 * @param mixed                    $value  One type or a list.
	 * @param array<int|string, mixed> $schema Schema.
	 * @return Converted
	 */
	private function type( mixed $value, array $schema ): array {
		$given = (array) $value;

		if ( array() === $given || ! $this->are_strings( $given ) ) {
			return $this->problem( 'invalid_keyword' );
		}

		if ( in_array( 'mixed', $given, true ) ) {
			return $this->keywords( array() );
		}

		$types = array_map( static fn( string $type ): string => self::TYPE_ALIASES[ $type ] ?? $type, $given );

		if ( array_diff( $types, self::TYPES ) ) {
			return $this->problem( 'unknown_type', array( 'x-wp-type' => $value ) );
		}

		if ( true === ( $schema['nullable'] ?? false ) ) {
			$types[] = 'null';
		}

		$types    = array_values( array_unique( $types ) );
		$keywords = array( 'type' => 1 === count( $types ) ? $types[0] : $types );

		if ( in_array( 'date-time', $given, true ) && ! isset( $schema['format'] ) ) {
			$keywords['format'] = 'date-time';
		}

		return array_intersect( $given, array_keys( self::TYPE_ALIASES ) ) ? $this->problem( 'type_alias', $keywords ) : $this->keywords( $keywords );
	}

	/**
	 * A format, or what it checks when only WordPress has it.
	 *
	 * @param mixed                    $value  Format.
	 * @param array<int|string, mixed> $schema Schema.
	 * @return Converted
	 */
	private function format( mixed $value, array $schema ): array {
		if ( ! is_string( $value ) ) {
			return $this->problem( 'invalid_keyword' );
		}

		return $this->keywords(
			match ( true ) {
				'ip' === $value && ! isset( $schema['anyOf'] ) => array( 'anyOf' => array( array( 'format' => 'ipv4' ), array( 'format' => 'ipv6' ) ) ),
				'hex-color' === $value && ! isset( $schema['pattern'] ) => array( 'pattern' => self::HEX_COLOR ),
				in_array( $value, self::FORMATS, true ) => array( 'format' => $value ),
				default => array( 'x-wp-format' => $value ),
			}
		);
	}

	/**
	 * A pattern, or the original when ECMA-262 can't express it.
	 *
	 * @param mixed $value PCRE pattern.
	 * @return Converted
	 */
	private function pattern( mixed $value ): array {
		if ( ! is_string( $value ) ) {
			return $this->problem( 'invalid_keyword' );
		}

		$pattern = $this->ecma_pattern->convert( $value );

		return $this->keywords( null === $pattern ? array( 'x-wp-pattern' => $value ) : array( 'pattern' => $pattern ) );
	}

	/**
	 * Enum values, without repeated ones.
	 *
	 * @param mixed $value Values.
	 * @return Converted
	 */
	private function enum( mixed $value ): array {
		if ( ! is_array( $value ) || array() === $value ) {
			return $this->problem( 'invalid_keyword' );
		}

		$unique = array();

		foreach ( $value as $item ) {
			if ( ! in_array( $item, $unique, true ) ) {
				$unique[] = $item;
			}
		}

		return $this->keywords( array( 'enum' => $unique ) );
	}

	/**
	 * A default, where an empty array is an empty object if the schema takes objects and not arrays.
	 *
	 * @param mixed                    $value  Default.
	 * @param array<int|string, mixed> $schema Schema.
	 * @return Converted
	 */
	private function default_value( mixed $value, array $schema ): array {
		$types     = (array) ( $schema['type'] ?? array() );
		$is_object = in_array( 'object', $types, true ) && ! in_array( 'array', $types, true );

		return $this->keywords( array( 'default' => array() === $value && $is_object ? new stdClass() : $value ) );
	}

	/**
	 * A minimum or maximum, exclusive when a boolean next to it says so.
	 *
	 * @param string                   $keyword `minimum` or `maximum`.
	 * @param mixed                    $value   Bound.
	 * @param array<int|string, mixed> $schema  Schema.
	 * @return Converted
	 */
	private function bound( string $keyword, mixed $value, array $schema ): array {
		$exclusive = 'exclusive' . ucfirst( $keyword );

		return $this->same( true === ( $schema[ $exclusive ] ?? false ) ? $exclusive : $keyword, $value );
	}

	/**
	 * A list of required properties. A boolean belongs to the parent or the request argument.
	 *
	 * @param mixed $value List or boolean.
	 * @return Converted
	 */
	private function required( mixed $value ): array {
		if ( is_bool( $value ) ) {
			return $this->keywords( array() );
		}

		if ( ! is_array( $value ) || ! $this->are_strings( $value ) ) {
			return $this->problem( 'invalid_keyword' );
		}

		return $this->keywords( array( 'required' => array_values( array_unique( $value ) ) ) );
	}

	/**
	 * The contexts a field shows up in.
	 *
	 * @param mixed $value Contexts.
	 * @return Converted
	 */
	private function context( mixed $value ): array {
		return is_array( $value ) && $this->are_strings( $value )
			? $this->keywords( array( 'x-wp-context' => array_values( $value ) ) )
			: $this->problem( 'invalid_keyword' );
	}

	/**
	 * Whether every value is a string.
	 *
	 * @param array<int|string, mixed> $values Values.
	 * @phpstan-assert-if-true array<int|string, string> $values
	 */
	private function are_strings( array $values ): bool {
		return count( array_filter( $values, 'is_string' ) ) === count( $values );
	}

	/**
	 * Keywords with no problem.
	 *
	 * @param array<string, mixed> $keywords Keywords.
	 * @return Converted
	 */
	private function keywords( array $keywords ): array {
		return array(
			'keywords' => $keywords,
			'problem'  => null,
		);
	}

	/**
	 * A problem, with the keywords to use instead.
	 *
	 * @param string               $code     Problem code.
	 * @param array<string, mixed> $keywords Keywords.
	 * @return Converted
	 */
	private function problem( string $code, array $keywords = array() ): array {
		return array(
			'keywords' => $keywords,
			'problem'  => $code,
		);
	}
}

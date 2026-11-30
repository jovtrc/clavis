<?php
/**
 * Tests for turning WordPress's JSON Schema into JSON Schema 2020-12.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Spec\Schema_Converter;
use WP_UnitTestCase;

/**
 * Schemas come out as JSON Schema 2020-12; what it can't express is marked or dropped, and reported.
 *
 * Schemas are compared as JSON, where an empty object and an empty list differ.
 *
 * @covers \Clavis\Spec\Schema_Converter
 */
final class Schema_Converter_Test extends WP_UnitTestCase {

	/**
	 * Schemas that convert with nothing to report.
	 *
	 * @dataProvider exact
	 *
	 * @param array<string, mixed> $schema   WordPress schema.
	 * @param string               $expected Expected schema, as JSON.
	 */
	public function test_converts_schemas( array $schema, string $expected ): void {
		$this->assert_converts( $schema, $expected, array() );
	}

	/**
	 * Schemas with something to report.
	 *
	 * @dataProvider reported
	 *
	 * @param array<string, mixed>                          $schema   WordPress schema.
	 * @param string                                        $expected Expected schema, as JSON.
	 * @param array<int, array{code: string, path: string}> $problems Expected problems.
	 */
	public function test_reports_what_it_cant_describe( array $schema, string $expected, array $problems ): void {
		$this->assert_converts( $schema, $expected, $problems );
	}

	/**
	 * References inside a document start at the document's root, not at the schema's.
	 */
	public function test_points_references_at_where_the_schema_will_be(): void {
		$schema = array(
			'properties'  => array( 'parent' => array( '$ref' => '#/definitions/node' ) ),
			'definitions' => array( 'node' => array( 'type' => 'string' ) ),
		);

		$converted = ( new Schema_Converter() )->convert( $schema, '#/components/schemas/Node' );

		$this->assertSame( '#/components/schemas/Node/$defs/node', $converted['schema']['properties']['parent']['$ref'] );
	}

	/**
	 * One conversion's problems don't show up in the next one's.
	 */
	public function test_starts_each_schema_with_no_problems(): void {
		$converter = new Schema_Converter();

		$converter->convert( array( 'job_id' => 'integer' ) );

		$this->assertSame( array(), $converter->convert( array( 'type' => 'string' ) )['problems'] );
	}

	/**
	 * Schemas, and the JSON they become.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function exact(): array {
		return array_merge( self::structure(), self::required(), self::types(), self::formats(), self::values() );
	}

	/**
	 * Keywords kept, renamed, moved or removed.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	private static function structure(): array {
		return array(
			'nothing'                            => array( array(), '[]' ),
			'keywords that mean the same'        => array(
				array(
					'title'       => 'Post',
					'description' => 'A post.',
					'type'        => 'string',
					'minLength'   => 1,
					'maxLength'   => 10,
				),
				'{"title":"Post","description":"A post.","type":"string","minLength":1,"maxLength":10}',
			),
			'the schema version'                 => array(
				array(
					'$schema' => 'http://json-schema.org/draft-04/schema#',
					'type'    => 'object',
				),
				'{"type":"object"}',
			),
			'callbacks and options leaking'      => array(
				array(
					'type'       => 'object',
					'properties' => array(
						'id' => array(
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
							'validate_callback' => 'rest_validate_request_arg',
							'arg_options'       => array( 'sanitize_callback' => null ),
						),
					),
				),
				'{"type":"object","properties":{"id":{"type":"integer"}}}',
			),
			'read-only properties'               => array(
				array(
					'properties' => array(
						'id'   => array( 'readonly' => true ),
						'name' => array( 'readonly' => false ),
					),
				),
				'{"properties":{"id":{"readOnly":true},"name":{}}}',
			),
			'the contexts a field shows up in'   => array(
				array(
					'type'    => 'string',
					'context' => array( 'view', 'edit' ),
				),
				'{"type":"string","x-wp-context":["view","edit"]}',
			),
			'action links'                       => array(
				array(
					'type'  => 'object',
					'links' => array(
						array(
							'rel'          => 'https://api.w.org/action-publish',
							'href'         => 'https://example.org/wp-json/wp/v2/posts/{id}',
							'targetSchema' => array( 'type' => 'object' ),
						),
					),
				),
				'{"type":"object","x-wp-links":[{"rel":"https://api.w.org/action-publish","href":"https://example.org/wp-json/wp/v2/posts/{id}","targetSchema":{"type":"object"}}]}',
			),
			'action links as objects'            => array(
				array( 'links' => array( (object) array( 'targetSchema' => array( 'readonly' => true ) ) ) ),
				'{"x-wp-links":[{"targetSchema":{"readOnly":true}}]}',
			),
			'properties named like keywords'     => array(
				array(
					'properties' => array(
						'required' => array( 'type' => 'boolean' ),
						'context'  => array( 'type' => 'string' ),
						'$schema'  => array( 'type' => 'string' ),
					),
				),
				'{"properties":{"required":{"type":"boolean"},"context":{"type":"string"},"$schema":{"type":"string"}}}',
			),
			'no properties'                      => array(
				array(
					'type'       => 'object',
					'properties' => array(),
				),
				'{"type":"object","properties":{}}',
			),
			'properties with numbers for names'  => array(
				array( 'properties' => array( array( 'type' => 'string' ), array( 'type' => 'integer' ) ) ),
				'{"properties":{"0":{"type":"string"},"1":{"type":"integer"}}}',
			),
			'objects for arrays'                 => array(
				array( 'properties' => (object) array( 'id' => (object) array( 'type' => 'integer' ) ) ),
				'{"properties":{"id":{"type":"integer"}}}',
			),
			'any item'                           => array(
				array(
					'type'  => 'array',
					'items' => array(),
				),
				'{"type":"array","items":{}}',
			),
			'a tuple'                            => array(
				array(
					'type'            => 'array',
					'items'           => array( array( 'type' => 'string' ), array( 'readonly' => true ) ),
					'additionalItems' => false,
				),
				'{"type":"array","prefixItems":[{"type":"string"},{"readOnly":true}],"items":false}',
			),
			'additional items without a tuple'   => array(
				array(
					'items'           => array( 'type' => 'string' ),
					'additionalItems' => false,
				),
				'{"items":{"type":"string"}}',
			),
			'no additional properties'           => array( array( 'additionalProperties' => false ), '{"additionalProperties":false}' ),
			'additional properties'              => array(
				array( 'additionalProperties' => array( 'readonly' => true ) ),
				'{"additionalProperties":{"readOnly":true}}',
			),
			'any additional property'            => array( array( 'additionalProperties' => array() ), '{"additionalProperties":{}}' ),
			'properties matching a pattern'      => array(
				array( 'patternProperties' => array( '^\@\w+$' => array( 'readonly' => true ) ) ),
				'{"patternProperties":{"^@\\\\w+$":{"readOnly":true}}}',
			),
			'combinations'                       => array(
				array(
					'anyOf' => array( array( 'readonly' => true ) ),
					'oneOf' => array( 2 => array( 'readonly' => true ) ),
					'allOf' => array( array( 'readonly' => true ) ),
					'not'   => array( 'readonly' => true ),
				),
				'{"anyOf":[{"readOnly":true}],"oneOf":[{"readOnly":true}],"allOf":[{"readOnly":true}],"not":{"readOnly":true}}',
			),
			'definitions and references to them' => array(
				array(
					'properties'  => array( 'parent' => array( '$ref' => '#/definitions/node' ) ),
					'definitions' => array( 'node' => array( 'readonly' => true ) ),
				),
				'{"properties":{"parent":{"$ref":"#/$defs/node"}},"$defs":{"node":{"readOnly":true}}}',
			),
			'a reference to the schema itself'   => array(
				array( 'properties' => array( 'parent' => array( '$ref' => '#' ) ) ),
				'{"properties":{"parent":{"$ref":"#"}}}',
			),
		);
	}

	/**
	 * Required properties, the way WordPress enforces them.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	private static function required(): array {
		return array(
			'required properties'                  => array(
				array(
					'type'       => 'object',
					'properties' => array(
						'id'   => array( 'required' => true ),
						'name' => array( 'required' => false ),
						'slug' => array( 'required' => true ),
					),
				),
				'{"type":"object","properties":{"id":{},"name":{},"slug":{}},"required":["id","slug"]}',
			),
			'a list winning over the properties'   => array(
				array(
					'required'   => array( 'id' ),
					'properties' => array(
						'id'   => array( 'type' => 'integer' ),
						'name' => array( 'required' => true ),
					),
				),
				'{"required":["id"],"properties":{"id":{"type":"integer"},"name":{}}}',
			),
			'an empty list winning too'            => array(
				array(
					'required'   => array(),
					'properties' => array( 'name' => array( 'required' => true ) ),
				),
				'{"required":[],"properties":{"name":{}}}',
			),
			'a list with no properties next to it' => array( array( 'required' => array( 'type', 'args' ) ), '{"required":["type","args"]}' ),
			'a repeated name'                      => array( array( 'required' => array( 'id', 'id' ) ), '{"required":["id"]}' ),
			'a required argument'                  => array(
				array(
					'type'     => 'string',
					'required' => true,
				),
				'{"type":"string"}',
			),
			'required items'                       => array( array( 'items' => array( 'required' => true ) ), '{"items":{}}' ),
			'a required property in a nested one'  => array(
				array( 'items' => array( 'properties' => array( 'id' => array( 'required' => true ) ) ) ),
				'{"items":{"properties":{"id":{}},"required":["id"]}}',
			),
		);
	}

	/**
	 * Types.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	private static function types(): array {
		return array(
			'a type list'                => array( array( 'type' => array( 'string', 'null' ) ), '{"type":["string","null"]}' ),
			'a list with one type'       => array( array( 'type' => array( 'boolean' ) ), '{"type":"boolean"}' ),
			'a repeated type'            => array( array( 'type' => array( 'string', 'string', 'null' ) ), '{"type":["string","null"]}' ),
			'nullable'                   => array(
				array(
					'type'     => 'string',
					'nullable' => true,
				),
				'{"type":["string","null"]}',
			),
			'nullable twice'             => array(
				array(
					'type'     => array( 'string', 'null' ),
					'nullable' => true,
				),
				'{"type":["string","null"]}',
			),
			'nullable without a type'    => array( array( 'nullable' => true ), '[]' ),
			'not nullable'               => array(
				array(
					'type'     => 'string',
					'nullable' => false,
				),
				'{"type":"string"}',
			),
			'a type that means anything' => array( array( 'type' => 'mixed' ), '[]' ),
		);
	}

	/**
	 * Formats and patterns.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	private static function formats(): array {
		return array(
			'a JSON Schema format'         => array(
				array(
					'type'   => 'string',
					'format' => 'date-time',
				),
				'{"type":"string","format":"date-time"}',
			),
			'an OpenAPI format'            => array(
				array(
					'type'   => 'number',
					'format' => 'double',
				),
				'{"type":"number","format":"double"}',
			),
			'an IP address'                => array(
				array(
					'type'   => 'string',
					'format' => 'ip',
				),
				'{"type":"string","anyOf":[{"format":"ipv4"},{"format":"ipv6"}]}',
			),
			'an IP address among others'   => array(
				array(
					'format' => 'ip',
					'anyOf'  => array( array( 'type' => 'string' ) ),
				),
				'{"x-wp-format":"ip","anyOf":[{"type":"string"}]}',
			),
			'a color'                      => array(
				array(
					'type'   => 'string',
					'format' => 'hex-color',
				),
				'{"type":"string","pattern":"^#([A-Fa-f0-9]{3}){1,2}$"}',
			),
			'a color with its own pattern' => array(
				array(
					'format'  => 'hex-color',
					'pattern' => '^#',
				),
				'{"x-wp-format":"hex-color","pattern":"^#"}',
			),
			'a WordPress format'           => array(
				array(
					'type'   => 'string',
					'format' => 'text-field',
				),
				'{"type":"string","x-wp-format":"text-field"}',
			),
			'a plugin format'              => array(
				array(
					'type'   => 'number',
					'format' => 'currency',
				),
				'{"type":"number","x-wp-format":"currency"}',
			),
			'a pattern'                    => array( array( 'pattern' => '[a-zA-Z0-9_\%-]+' ), '{"pattern":"[a-zA-Z0-9_%-]+"}' ),
			'a pattern only PCRE has'      => array( array( 'pattern' => '\A\d++\z' ), '{"x-wp-pattern":"\\\\A\\\\d++\\\\z"}' ),
		);
	}

	/**
	 * Bounds, enums and defaults.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	private static function values(): array {
		return array(
			'exclusive bounds'                 => array(
				array(
					'type'             => 'integer',
					'minimum'          => 0,
					'exclusiveMinimum' => true,
					'maximum'          => 360,
					'exclusiveMaximum' => true,
				),
				'{"type":"integer","exclusiveMinimum":0,"exclusiveMaximum":360}',
			),
			'inclusive bounds'                 => array(
				array(
					'minimum'          => 0,
					'exclusiveMinimum' => false,
					'maximum'          => 1.5,
				),
				'{"minimum":0,"maximum":1.5}',
			),
			'an exclusive bound with no bound' => array( array( 'exclusiveMaximum' => true ), '[]' ),
			'numeric exclusive bounds'         => array( array( 'exclusiveMinimum' => 0 ), '{"exclusiveMinimum":0}' ),
			'an enum'                          => array( array( 'enum' => array( 'a', 'b' ) ), '{"enum":["a","b"]}' ),
			'an enum with keys'                => array(
				array(
					'enum' => array(
						'post' => 'post',
						'page' => 'page',
					),
				),
				'{"enum":["post","page"]}',
			),
			'a repeated enum value'            => array( array( 'enum' => array( 'a', 'b', 'a' ) ), '{"enum":["a","b"]}' ),
			'enum values that look alike'      => array(
				array( 'enum' => array( 0, '0', false, '', null, 1, '1', true ) ),
				'{"enum":[0,"0",false,"",null,1,"1",true]}',
			),
			'an empty array'                   => array(
				array(
					'type'    => 'array',
					'default' => array(),
				),
				'{"type":"array","default":[]}',
			),
			'an empty object'                  => array(
				array(
					'type'    => 'object',
					'default' => array(),
				),
				'{"type":"object","default":{}}',
			),
			'an empty object that may be null' => array(
				array(
					'type'    => array( 'null', 'object' ),
					'default' => array(),
				),
				'{"type":["null","object"],"default":{}}',
			),
			'an empty object or array'         => array(
				array(
					'type'    => array( 'object', 'array' ),
					'default' => array(),
				),
				'{"type":["object","array"],"default":[]}',
			),
			'no value'                         => array( array( 'default' => null ), '{"default":null}' ),
		);
	}

	/**
	 * Schemas, the JSON they become and what is reported.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string, 2: array<int, array{code: string, path: string}>}>
	 */
	public static function reported(): array {
		return array(
			'a keyword that does not exist'       => array(
				array(
					'type'   => 'object',
					'job_id' => 'integer',
				),
				'{"type":"object"}',
				array( self::problem( 'unknown_keyword', '/job_id' ) ),
			),
			'one deep in the schema'              => array(
				array( 'properties' => array( 'items' => array( 'items' => array( 'indicator' => true ) ) ) ),
				'{"properties":{"items":{"items":{}}}}',
				array( self::problem( 'unknown_keyword', '/properties/items/items/indicator' ) ),
			),
			'a keyword with the wrong value'      => array(
				array(
					'description' => array( 'A post.' ),
					'maxLength'   => '10',
					'uniqueItems' => 'yes',
					'minimum'     => null,
				),
				'[]',
				array(
					self::problem( 'invalid_keyword', '/description' ),
					self::problem( 'invalid_keyword', '/maxLength' ),
					self::problem( 'invalid_keyword', '/uniqueItems' ),
					self::problem( 'invalid_keyword', '/minimum' ),
				),
			),
			'a number JSON does not have'         => array(
				array( 'maximum' => INF ),
				'[]',
				array( self::problem( 'invalid_keyword', '/maximum' ) ),
			),
			'a link that is not one'              => array(
				array( 'links' => array( 'https://example.org', array( 'rel' => 'self' ) ) ),
				'{"x-wp-links":[{"rel":"self"}]}',
				array( self::problem( 'invalid_keyword', '/links/0' ) ),
			),
			'a link to what is not a schema'      => array(
				array(
					'links' => array(
						array(
							'rel'          => 'self',
							'targetSchema' => 'object',
						),
					),
				),
				'{"x-wp-links":[{"rel":"self"}]}',
				array( self::problem( 'invalid_keyword', '/links/0/targetSchema' ) ),
			),
			'a type name for a schema'            => array(
				array(
					'type'  => 'array',
					'items' => 'string',
				),
				'{"type":"array"}',
				array( self::problem( 'invalid_keyword', '/items' ) ),
			),
			'a property that is not a schema'     => array(
				array(
					'properties' => array(
						'type' => 'object',
						'id'   => array( 'type' => 'integer' ),
					),
				),
				'{"properties":{"id":{"type":"integer"}}}',
				array( self::problem( 'invalid_keyword', '/properties/type' ) ),
			),
			'a combination that is not a schema'  => array(
				array( 'anyOf' => array( 'string', array( 'type' => 'integer' ) ) ),
				'{"anyOf":[{"type":"integer"}]}',
				array( self::problem( 'invalid_keyword', '/anyOf/0' ) ),
			),
			'a combination of nothing'            => array(
				array( 'oneOf' => array() ),
				'[]',
				array( self::problem( 'invalid_keyword', '/oneOf' ) ),
			),
			'one required name instead of a list' => array(
				array( 'anyOf' => array( array( 'required' => 'layout_row' ) ) ),
				'{"anyOf":[{}]}',
				array( self::problem( 'invalid_keyword', '/anyOf/0/required' ) ),
			),
			'an enum with no values'              => array(
				array(
					'type' => 'string',
					'enum' => array(),
				),
				'{"type":"string"}',
				array( self::problem( 'invalid_keyword', '/enum' ) ),
			),
			'a PHP type name'                     => array(
				array(
					'properties' => array(
						'id'    => array( 'type' => 'int' ),
						'on'    => array( 'type' => array( 'bool', 'null' ) ),
						'total' => array( 'type' => 'float' ),
					),
				),
				'{"properties":{"id":{"type":"integer"},"on":{"type":["boolean","null"]},"total":{"type":"number"}}}',
				array(
					self::problem( 'type_alias', '/properties/id/type' ),
					self::problem( 'type_alias', '/properties/on/type' ),
					self::problem( 'type_alias', '/properties/total/type' ),
				),
			),
			'a format for a type'                 => array(
				array( 'type' => 'date-time' ),
				'{"type":"string","format":"date-time"}',
				array( self::problem( 'type_alias', '/type' ) ),
			),
			'a type that does not exist'          => array(
				array( 'type' => 'file' ),
				'{"x-wp-type":"file"}',
				array( self::problem( 'unknown_type', '/type' ) ),
			),
			'one in a list'                       => array(
				array( 'type' => array( 'string', 'file' ) ),
				'{"x-wp-type":["string","file"]}',
				array( self::problem( 'unknown_type', '/type' ) ),
			),
			'no types'                            => array(
				array( 'type' => array() ),
				'[]',
				array( self::problem( 'invalid_keyword', '/type' ) ),
			),
			'a reference out of the schema'       => array(
				array( 'items' => array( '$ref' => 'https://example.org/docs#/components/schemas/Event' ) ),
				'{"items":{"x-wp-ref":"https://example.org/docs#/components/schemas/Event"}}',
				array( self::problem( 'unresolved_ref', '/items/$ref' ) ),
			),
			'a reference to nothing'              => array(
				array( '$ref' => '#/definitions/node' ),
				'{"x-wp-ref":"#/definitions/node"}',
				array( self::problem( 'unresolved_ref', '/$ref' ) ),
			),
			'pattern properties only PCRE has'    => array(
				array( 'patternProperties' => array( '\A\w++' => array( 'type' => 'string' ) ) ),
				'{"patternProperties":{}}',
				array( self::problem( 'invalid_keyword', '/patternProperties/\A\w++' ) ),
			),
		);
	}

	/**
	 * Checks a conversion.
	 *
	 * @param array<string, mixed>                          $schema   WordPress schema.
	 * @param string                                        $expected Expected schema, as JSON.
	 * @param array<int, array{code: string, path: string}> $problems Expected problems.
	 */
	private function assert_converts( array $schema, string $expected, array $problems ): void {
		$converted = ( new Schema_Converter() )->convert( $schema );

		$this->assertSame( $expected, wp_json_encode( $converted['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
		$this->assertSame( $problems, $converted['problems'] );
	}

	/**
	 * An expected problem.
	 *
	 * @param string $code Problem code.
	 * @param string $path Where in the WordPress schema.
	 * @return array{code: string, path: string}
	 */
	private static function problem( string $code, string $path ): array {
		return array(
			'code' => $code,
			'path' => $path,
		);
	}
}

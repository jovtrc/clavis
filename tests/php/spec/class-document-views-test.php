<?php
/**
 * Tests for the views of a built document.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Spec\Document_Views;
use stdClass;
use WP_UnitTestCase;

/**
 * A document narrows to one namespace with the components it uses, and lists its operations in a light index.
 *
 * @covers \Clavis\Spec\Document_Views
 */
final class Document_Views_Test extends WP_UnitTestCase {

	private const SOURCE = array(
		'type' => 'plugin',
		'slug' => 'demo',
		'name' => 'Demo',
	);

	/**
	 * The namespaces are the document's tags.
	 */
	public function test_lists_the_namespaces(): void {
		$this->assertSame( array( 'a/v1', 'b/v1' ), ( new Document_Views() )->namespaces( self::document() ) );
	}

	/**
	 * One namespace keeps its operations and only the components they use, at any depth.
	 */
	public function test_narrows_to_one_namespace(): void {
		$document = ( new Document_Views() )->for_namespace( self::document(), 'a/v1' );

		$this->assertSame( array( '/a/v1/things/{id}', '/mixed' ), array_keys( $document['paths'] ) );
		$this->assertSame( array( 'parameters', 'get', 'post' ), array_keys( $document['paths']['/a/v1/things/{id}'] ) );
		$this->assertSame( array( 'get' ), array_keys( $document['paths']['/mixed'] ) );
		$this->assertSame( array( array( 'name' => 'a/v1' ) ), $document['tags'] );
		$this->assertSame( array( 'schemas', 'responses', 'parameters', 'requestBodies', 'securitySchemes' ), array_keys( $document['components'] ) );
		$this->assertSame( array( 'WP_Error', 'a.v1.thing', 'a.v1.part' ), array_keys( $document['components']['schemas'] ) );
		$this->assertSame( array( 'not_found' ), array_keys( $document['components']['responses'] ) );
		$this->assertSame( array( '_fields' ), array_keys( $document['components']['parameters'] ) );
		$this->assertSame( self::document()['info'], $document['info'] );
		$this->assertSame( self::document()['security'], $document['security'] );
	}

	/**
	 * The index has what the list of operations shows, searches and filters by.
	 */
	public function test_indexes_the_operations(): void {
		$problems = array(
			array(
				'code'      => 'unknown_type',
				'route'     => '/b/v1/other',
				'path'      => '/schema/type',
				'namespace' => 'b/v1',
			),
		);

		$index = ( new Document_Views() )->index( self::document(), $problems );

		$this->assertSame( 'Site', $index['title'] );
		$this->assertSame(
			array(
				array(
					'name'       => 'a/v1',
					'operations' => 3,
				),
				array(
					'name'       => 'b/v1',
					'operations' => 2,
				),
			),
			$index['namespaces']
		);
		$this->assertSame(
			array(
				'method'      => 'get',
				'path'        => '/a/v1/things/{id}',
				'route'       => '/a/v1/things/(?P<id>\d+)',
				'namespace'   => 'a/v1',
				'operationId' => 'getAV1ThingsId',
				'summary'     => 'Retrieve thing',
				'source'      => self::SOURCE,
				'open'        => false,
				'error'       => null,
				'fields'      => array( 'id', 'context' ),
			),
			$index['operations'][0]
		);
		$this->assertSame( array( 'id', 'name', 'note' ), $index['operations'][1]['fields'] );
		$this->assertTrue( $index['operations'][1]['open'] );
		$this->assertSame( 'schema_failed', $index['operations'][4]['error'] );
		$this->assertNull( $index['operations'][4]['summary'] );
		$this->assertSame( $problems, $index['problems'] );
	}

	/**
	 * Problems narrow to a namespace too.
	 */
	public function test_narrows_problems_to_one_namespace(): void {
		$problems = array(
			array(
				'code'      => 'alternation',
				'route'     => '/a/v1/(?:x|y)',
				'path'      => '',
				'namespace' => 'a/v1',
			),
			array(
				'code'      => 'unknown_type',
				'route'     => '/b/v1/other',
				'path'      => '/schema/type',
				'namespace' => 'b/v1',
			),
		);

		$this->assertSame( array( $problems[1] ), ( new Document_Views() )->problems_in( $problems, 'b/v1' ) );
	}

	/**
	 * A small document with two namespaces, as Document_Builder makes it.
	 *
	 * @return array<string, mixed>
	 */
	private static function document(): array {
		$ref = static fn ( string $type, string $name ): array => array( '$ref' => "#/components/$type/$name" );

		return array(
			'openapi'    => '3.1.0',
			'info'       => array(
				'title'   => 'Site',
				'version' => '1.0.0',
			),
			'servers'    => array( array( 'url' => 'https://example.test/wp-json' ) ),
			'security'   => array( array( 'cookieNonce' => array() ) ),
			'tags'       => array( array( 'name' => 'a/v1' ), array( 'name' => 'b/v1' ) ),
			'paths'      => array(
				'/a/v1/things/{id}' => array(
					'parameters' => array(
						array(
							'name'     => 'id',
							'in'       => 'path',
							'required' => true,
							'schema'   => array( 'type' => 'integer' ),
						),
					),
					'get'        => array(
						'summary'        => 'Retrieve thing',
						'operationId'    => 'getAV1ThingsId',
						'parameters'     => array(
							array(
								'name'   => 'context',
								'in'     => 'query',
								'schema' => array( 'type' => 'string' ),
							),
							$ref( 'parameters', '_fields' ),
						),
						'responses'      => array(
							200 => array(
								'description' => 'Success',
								'content'     => array( 'application/json' => array( 'schema' => $ref( 'schemas', 'a.v1.thing' ) ) ),
							),
							404 => $ref( 'responses', 'not_found' ),
						),
						'x-wp-route'     => '/a/v1/things/(?P<id>\d+)',
						'x-wp-namespace' => 'a/v1',
						'x-wp-source'    => self::SOURCE,
					),
					'post'       => array(
						'operationId'    => 'postAV1ThingsId',
						'requestBody'    => $ref( 'requestBodies', 'a.v1.things.id' ),
						'responses'      => array( 200 => array( 'description' => 'Success' ) ),
						'x-wp-route'     => '/a/v1/things/(?P<id>\d+)',
						'x-wp-namespace' => 'a/v1',
						'x-wp-open'      => true,
					),
				),
				'/b/v1/other'       => array(
					'get' => array(
						'operationId'    => 'getBV1Other',
						'responses'      => array(
							200 => array(
								'description' => 'Success',
								'content'     => array( 'application/json' => array( 'schema' => $ref( 'schemas', 'b.v1.other' ) ) ),
							),
						),
						'x-wp-route'     => '/b/v1/other',
						'x-wp-namespace' => 'b/v1',
					),
				),
				'/mixed'            => array(
					'get'    => array(
						'operationId'    => 'getMixed',
						'responses'      => array( 200 => array( 'description' => 'Success' ) ),
						'x-wp-route'     => '/mixed',
						'x-wp-namespace' => 'a/v1',
					),
					'delete' => array(
						'operationId'    => 'deleteMixed',
						'responses'      => array( 200 => array( 'description' => 'Success' ) ),
						'x-wp-route'     => '/mixed',
						'x-wp-namespace' => 'b/v1',
						'x-wp-error'     => 'schema_failed',
					),
				),
			),
			'components' => array(
				'schemas'         => array(
					'WP_Error'   => array( 'properties' => array( 'details' => $ref( 'schemas', 'WP_Error' ) ) ),
					'a.v1.thing' => array( 'properties' => array( 'part' => $ref( 'schemas', 'a.v1.part' ) ) ),
					'a.v1.part'  => array( 'type' => 'object' ),
					'b.v1.other' => array( 'type' => 'object' ),
				),
				'responses'       => array(
					'bad_request' => array( 'description' => 'Invalid' ),
					'not_found'   => array(
						'description' => 'Not found',
						'content'     => array( 'application/json' => array( 'schema' => $ref( 'schemas', 'WP_Error' ) ) ),
					),
				),
				'parameters'      => array(
					'_fields' => array(
						'name' => '_fields',
						'in'   => 'query',
					),
					'_embed'  => array(
						'name' => '_embed',
						'in'   => 'query',
					),
				),
				'requestBodies'   => array(
					'a.v1.things.id' => array(
						'content' => array(
							'application/json' => array(
								'schema' => array(
									'type'       => 'object',
									'properties' => array(
										'name' => array( 'type' => 'string' ),
										'note' => new stdClass(),
									),
								),
							),
						),
					),
				),
				'headers'         => array( 'X-WP-Total' => array( 'schema' => array( 'type' => 'integer' ) ) ),
				'securitySchemes' => array(
					'cookieNonce' => array(
						'type' => 'apiKey',
						'in'   => 'header',
						'name' => 'X-WP-Nonce',
					),
				),
			),
		);
	}
}

<?php
/**
 * Tests for building the OpenAPI document.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Spec\Document_Builder;
use stdClass;
use WP_UnitTestCase;

/**
 * Routes become an OpenAPI 3.1 document: one operation per method, with parameters, bodies,
 * responses, security and where each comes from, and the problems found on the way.
 *
 * @covers \Clavis\Spec\Document_Builder
 * @covers \Clavis\Spec\Operation_Builder
 * @covers \Clavis\Spec\Parameter_Builder
 * @covers \Clavis\Spec\Response_Builder
 * @covers \Clavis\Spec\Route_Schemas
 * @covers \Clavis\Spec\Shared_Components
 * @covers \Clavis\Spec\Component_Names
 */
final class Document_Builder_Test extends WP_UnitTestCase {

	private const SITE = array(
		'name'                  => 'Example & Co',
		'url'                   => 'https://example.test/wp-json',
		'version'               => '1.2.3',
		'application_passwords' => true,
	);

	private const SOURCE = array(
		'type' => 'plugin',
		'slug' => 'demo',
		'name' => 'Demo',
	);

	private const ITEM = '#/components/schemas/demo.v1.item';

	/**
	 * The document says which site it describes and how to sign in.
	 */
	public function test_describes_the_site_and_how_to_sign_in(): void {
		$document = $this->document( array() );

		$this->assertSame( '3.1.0', $document['openapi'] );
		$this->assertSame( 'Example & Co', $document['info']['title'] );
		$this->assertSame( '1.2.3', $document['info']['version'] );
		$this->assertStringContainsString( 'time zone', $document['info']['description'] );
		$this->assertSame( array( array( 'url' => 'https://example.test/wp-json' ) ), $document['servers'] );
		$this->assertSame( '[{"cookieNonce":[]},{"applicationPassword":[]}]', wp_json_encode( $document['security'] ) );
		$this->assertSame(
			array(
				'type' => 'apiKey',
				'in'   => 'header',
				'name' => 'X-WP-Nonce',
			),
			array_diff_key( $document['components']['securitySchemes']['cookieNonce'], array( 'description' => true ) )
		);
		$this->assertSame(
			array(
				'type'   => 'http',
				'scheme' => 'basic',
			),
			array_diff_key( $document['components']['securitySchemes']['applicationPassword'], array( 'description' => true ) )
		);
		$this->assertSame( '{}', wp_json_encode( $document['paths'] ) );
	}

	/**
	 * Application Passwords are offered only where the site has them.
	 */
	public function test_offers_application_passwords_only_when_available(): void {
		$document = $this->document( array(), array( 'application_passwords' => false ) + self::SITE );

		$this->assertSame( '[{"cookieNonce":[]}]', wp_json_encode( $document['security'] ) );
		$this->assertSame( array( 'cookieNonce' ), array_keys( $document['components']['securitySchemes'] ) );
	}

	/**
	 * Each method of each route is an operation, tagged by namespace, with where it comes from.
	 */
	public function test_makes_one_operation_per_method(): void {
		$document = $this->document( self::items() );

		$this->assertSame( array( '/demo/v1/items', '/demo/v1/items/{id}' ), array_keys( $document['paths'] ) );
		$this->assertSame( array( 'get', 'post' ), array_keys( $document['paths']['/demo/v1/items'] ) );
		$this->assertSame( array( 'parameters', 'get', 'post', 'put', 'patch', 'delete' ), array_keys( $document['paths']['/demo/v1/items/{id}'] ) );
		$this->assertSame( array( array( 'name' => 'demo/v1' ) ), $document['tags'] );
		$this->assertSame(
			array(
				'getDemoV1ItemsId'    => 'Retrieve item',
				'postDemoV1ItemsId'   => 'Update item',
				'putDemoV1ItemsId'    => 'Update item',
				'patchDemoV1ItemsId'  => 'Update item',
				'deleteDemoV1ItemsId' => 'Delete item',
			),
			array_column( array_slice( $document['paths']['/demo/v1/items/{id}'], 1 ), 'summary', 'operationId' )
		);
	}

	/**
	 * A list: query parameters, an array of the route schema with pagination headers, and the errors it can give.
	 */
	public function test_describes_a_list(): void {
		$this->assertJsonEquals(
			array(
				'tags'           => array( 'demo/v1' ),
				'summary'        => 'List items',
				'operationId'    => 'getDemoV1Items',
				'parameters'     => array(
					array(
						'name'        => 'per_page',
						'in'          => 'query',
						'description' => 'Items per page.',
						'schema'      => array(
							'type'    => 'integer',
							'default' => 10,
						),
					),
					array( '$ref' => '#/components/parameters/_fields' ),
					array( '$ref' => '#/components/parameters/_embed' ),
					array( '$ref' => '#/components/parameters/_envelope' ),
				),
				'responses'      => array(
					'200' => array(
						'description' => 'Success',
						'headers'     => array(
							'X-WP-Total'      => array( '$ref' => '#/components/headers/X-WP-Total' ),
							'X-WP-TotalPages' => array( '$ref' => '#/components/headers/X-WP-TotalPages' ),
							'Link'            => array( '$ref' => '#/components/headers/Link' ),
						),
						'content'     => self::json_content(
							array(
								'type'  => 'array',
								'items' => array( '$ref' => self::ITEM ),
							)
						),
					),
					'400' => array( '$ref' => '#/components/responses/bad_request' ),
					'401' => array( '$ref' => '#/components/responses/unauthorized' ),
					'403' => array( '$ref' => '#/components/responses/forbidden' ),
				),
				'x-wp-route'     => '/demo/v1/items',
				'x-wp-namespace' => 'demo/v1',
				'x-wp-source'    => self::SOURCE,
			),
			$this->document( self::items() )['paths']['/demo/v1/items']['get']
		);
	}

	/**
	 * A create: a JSON body from the args, and 201 with the route schema.
	 */
	public function test_describes_a_create(): void {
		$this->assertJsonEquals(
			array(
				'tags'           => array( 'demo/v1' ),
				'summary'        => 'Create item',
				'operationId'    => 'postDemoV1Items',
				'parameters'     => array( array( '$ref' => '#/components/parameters/_envelope' ) ),
				'requestBody'    => array(
					'required' => true,
					'content'  => self::json_content(
						array(
							'type'       => 'object',
							'properties' => array( 'name' => array( 'type' => 'string' ) ),
							'required'   => array( 'name' ),
						)
					),
				),
				'responses'      => array(
					'201' => array(
						'description' => 'Created',
						'content'     => self::json_content( array( '$ref' => self::ITEM ) ),
					),
					'400' => array( '$ref' => '#/components/responses/bad_request' ),
					'401' => array( '$ref' => '#/components/responses/unauthorized' ),
					'403' => array( '$ref' => '#/components/responses/forbidden' ),
				),
				'x-wp-route'     => '/demo/v1/items',
				'x-wp-namespace' => 'demo/v1',
				'x-wp-source'    => self::SOURCE,
			),
			$this->document( self::items() )['paths']['/demo/v1/items']['post']
		);
	}

	/**
	 * Path parameters belong to the path, typed by their args, and leave the query and the body.
	 */
	public function test_describes_path_parameters(): void {
		$path = $this->document( self::items() )['paths']['/demo/v1/items/{id}'];

		$this->assertJsonEquals(
			array(
				array(
					'name'        => 'id',
					'in'          => 'path',
					'required'    => true,
					'description' => 'Item ID.',
					'schema'      => array( 'type' => 'integer' ),
				),
			),
			$path['parameters']
		);
		$this->assertNotContains( 'id', array_column( $path['get']['parameters'], 'name' ) );
		$this->assertSame( '#/components/responses/not_found', $path['get']['responses'][404]['$ref'] );
	}

	/**
	 * Parameters with no arg are strings with the route's pattern, marked when it allows `/` or isn't ECMA-262.
	 *
	 * @dataProvider path_patterns
	 *
	 * @param string               $route    Route regex.
	 * @param string               $path     Its OpenAPI path.
	 * @param array<string, mixed> $expected Its path parameter.
	 */
	public function test_types_path_parameters_by_their_pattern( string $route, string $path, array $expected ): void {
		$routes = array( $route => self::route( array( self::endpoint( array( 'GET' ) ) ) ) );

		$this->assertJsonEquals( array( $expected ), $this->document( $routes )['paths'][ $path ]['parameters'] );
	}

	/**
	 * Route patterns, and the path parameters they give.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	public static function path_patterns(): array {
		return array(
			'a slug'          => array(
				'/demo/v1/items/(?P<slug>[\w-]+)',
				'/demo/v1/items/{slug}',
				array(
					'name'     => 'slug',
					'in'       => 'path',
					'required' => true,
					'schema'   => array(
						'type'    => 'string',
						'pattern' => '^[\w-]+$',
					),
				),
			),
			'a path'          => array(
				'/demo/v1/files/(?P<file>.+)',
				'/demo/v1/files/{file}',
				array(
					'name'             => 'file',
					'in'               => 'path',
					'required'         => true,
					'schema'           => array(
						'type'    => 'string',
						'pattern' => '^.+$',
					),
					'x-wp-allow-slash' => true,
				),
			),
			'a PCRE-only one' => array(
				'/demo/v1/codes/(?P<code>\d++)',
				'/demo/v1/codes/{code}',
				array(
					'name'         => 'code',
					'in'           => 'path',
					'required'     => true,
					'schema'       => array( 'type' => 'string' ),
					'x-wp-pattern' => '\d++',
				),
			),
		);
	}

	/**
	 * Query parameters serialize the way WordPress reads them.
	 *
	 * @dataProvider query_args
	 *
	 * @param array<string, mixed> $arg      WordPress arg.
	 * @param array<string, mixed> $expected Query parameter.
	 */
	public function test_serializes_query_parameters_as_wordpress_reads_them( array $arg, array $expected ): void {
		$routes = array( '/demo/v1/search' => self::route( array( self::endpoint( array( 'GET' ), array( 'q' => $arg ) ) ) ) );

		$this->assertJsonEquals( $expected, $this->document( $routes )['paths']['/demo/v1/search']['get']['parameters'][0] );
	}

	/**
	 * Args, and the query parameters they become.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function query_args(): array {
		return array(
			'a required string'   => array(
				array(
					'type'     => 'string',
					'required' => true,
				),
				array(
					'name'     => 'q',
					'in'       => 'query',
					'required' => true,
					'schema'   => array( 'type' => 'string' ),
				),
			),
			'a list'              => array(
				array(
					'type'     => 'array',
					'items'    => array( 'type' => 'integer' ),
					'required' => false,
				),
				array(
					'name'    => 'q',
					'in'      => 'query',
					'style'   => 'form',
					'explode' => false,
					'schema'  => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
			),
			'an object'           => array(
				array(
					'type'     => 'object',
					'required' => false,
				),
				array(
					'name'    => 'q',
					'in'      => 'query',
					'style'   => 'deepObject',
					'explode' => true,
					'schema'  => array( 'type' => 'object' ),
				),
			),
			'a list or an object' => array(
				array(
					'type'     => array( 'object', 'array' ),
					'required' => false,
				),
				array(
					'name'    => 'q',
					'in'      => 'query',
					'style'   => 'form',
					'explode' => false,
					'schema'  => array( 'type' => array( 'object', 'array' ) ),
				),
			),
			'an untyped one'      => array(
				array( 'required' => false ),
				array(
					'name'   => 'q',
					'in'     => 'query',
					'schema' => new stdClass(),
				),
			),
		);
	}

	/**
	 * POST, PUT and PATCH of one endpoint share one request body.
	 */
	public function test_shares_one_body_between_the_editable_methods(): void {
		$document = $this->document( self::items() );
		$path     = $document['paths']['/demo/v1/items/{id}'];
		$body     = array( '$ref' => '#/components/requestBodies/demo.v1.items.id' );

		$this->assertSame( array( $body, $body, $body ), array( $path['post']['requestBody'], $path['put']['requestBody'], $path['patch']['requestBody'] ) );
		$this->assertJsonEquals(
			array(
				'content' => self::json_content(
					array(
						'type'       => 'object',
						'properties' => array( 'name' => array( 'type' => 'string' ) ),
					)
				),
			),
			$document['components']['requestBodies']['demo.v1.items.id']
		);
	}

	/**
	 * Fields WordPress takes as a string or as `{raw}` accept both.
	 */
	public function test_takes_raw_fields_as_a_string_too(): void {
		$title  = array(
			'description' => 'The title.',
			'type'        => 'object',
			'properties'  => array(
				'raw'      => array( 'type' => 'string' ),
				'rendered' => array(
					'type'     => 'string',
					'readonly' => true,
				),
			),
			'required'    => false,
		);
		$routes = array( '/demo/v1/notes' => self::route( array( self::endpoint( array( 'POST' ), array( 'title' => $title ) ) ) ) );

		$this->assertJsonEquals(
			array(
				'description' => 'The title.',
				'oneOf'       => array(
					array( 'type' => 'string' ),
					array(
						'type'       => 'object',
						'properties' => array(
							'raw'      => array( 'type' => 'string' ),
							'rendered' => array(
								'type'     => 'string',
								'readOnly' => true,
							),
						),
					),
				),
			),
			$this->document( $routes )['paths']['/demo/v1/notes']['post']['requestBody']['content']['application/json']['schema']['properties']['title']
		);
	}

	/**
	 * Media uploads take a file as multipart form data.
	 */
	public function test_uploads_media_as_a_file(): void {
		$routes    = array(
			'/wp/v2/media' => self::route(
				array(
					self::endpoint(
						array( 'POST' ),
						array( 'alt_text' => array( 'type' => 'string' ) ),
						array(
							'action' => 'create',
							'upload' => true,
						)
					),
				),
				array( 'schema' => array( 'title' => 'attachment' ) ),
				'wp/v2'
			),
		);
		$operation = $this->document( $routes )['paths']['/wp/v2/media']['post'];

		$this->assertSame( 'Upload attachment', $operation['summary'] );
		$this->assertJsonEquals(
			array(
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
			),
			$operation['requestBody']
		);
	}

	/**
	 * The successful response follows what the handler does.
	 *
	 * @dataProvider successes
	 *
	 * @param array<string, mixed> $findings What the handler shows.
	 * @param array<string, mixed> $args     Its args.
	 * @param bool                 $schema   Whether the route has a schema.
	 * @param array<string, mixed> $expected Successful response.
	 */
	public function test_describes_the_successful_response( array $findings, array $args, bool $schema, array $expected ): void {
		$extra  = $schema ? array( 'schema' => array( 'title' => 'item' ) ) : array();
		$routes = array( '/demo/v1/things' => self::route( array( self::endpoint( array( 'GET' ), $args, $findings ) ), $extra ) );

		$responses = $this->document( $routes )['paths']['/demo/v1/things']['get']['responses'];

		$this->assertJsonEquals( $expected, array_intersect_key( $responses, array_flip( array( 200, 201 ) ) ) );
	}

	/**
	 * Handlers, and their successful responses.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: bool, 3: array<int, mixed>}>
	 */
	public static function successes(): array {
		return array(
			'a list keyed by name'   => array(
				array(
					'action' => 'list',
					'keyed'  => true,
				),
				array(),
				true,
				array(
					200 => array(
						'description' => 'Success',
						'content'     => self::json_content(
							array(
								'type'                 => 'object',
								'additionalProperties' => array( '$ref' => self::ITEM ),
							)
						),
					),
				),
			),
			'a list with no pages'   => array(
				array( 'action' => 'list' ),
				array(),
				true,
				array(
					200 => array(
						'description' => 'Success',
						'content'     => self::json_content(
							array(
								'type'  => 'array',
								'items' => array( '$ref' => self::ITEM ),
							)
						),
					),
				),
			),
			'a delete that may keep' => array(
				array( 'action' => 'delete' ),
				array( 'force' => array( 'type' => 'boolean' ) ),
				true,
				array(
					200 => array(
						'description' => 'Success',
						'content'     => self::json_content(
							array(
								'anyOf' => array(
									array( '$ref' => self::ITEM ),
									array(
										'type'       => 'object',
										'properties' => array(
											'deleted'  => array( 'type' => 'boolean' ),
											'previous' => array( '$ref' => self::ITEM ),
										),
									),
								),
							)
						),
					),
				),
			),
			'any other handler'      => array(
				array(),
				array(),
				true,
				array(
					200 => array(
						'description' => 'Success',
						'content'     => self::json_content( array( '$ref' => self::ITEM ) ),
					),
				),
			),
			'a route with no schema' => array(
				array(),
				array(),
				false,
				array(
					200 => array(
						'description' => 'Success',
						'content'     => array( 'application/json' => new stdClass() ),
					),
				),
			),
		);
	}

	/**
	 * A handler open to everyone needs no sign-in, and can't be refused.
	 */
	public function test_open_handlers_need_no_sign_in(): void {
		$routes    = array( '/demo/v1/ping' => self::route( array( self::endpoint( array( 'GET' ), array(), array( 'open' => true ) ) ) ) );
		$operation = $this->document( $routes )['paths']['/demo/v1/ping']['get'];

		$this->assertSame( '[{}]', wp_json_encode( $operation['security'] ) );
		$this->assertTrue( $operation['x-wp-open'] );
		$this->assertSame( array( 200 ), array_keys( $operation['responses'] ) );
	}

	/**
	 * Errors, headers and global parameters are shared components.
	 */
	public function test_shares_errors_headers_and_global_parameters(): void {
		$components = $this->document( array() )['components'];

		$this->assertSame( array( 'code', 'message' ), $components['schemas']['WP_Error']['required'] );
		$this->assertSame( array( 'bad_request', 'unauthorized', 'forbidden', 'not_found' ), array_keys( $components['responses'] ) );
		$this->assertSame(
			array( '$ref' => '#/components/schemas/WP_Error' ),
			$components['responses']['forbidden']['content']['application/json']['schema']
		);
		$this->assertSame( array( 'X-WP-Total', 'X-WP-TotalPages', 'Link' ), array_keys( $components['headers'] ) );
		$this->assertSame( array( '_fields', '_embed', '_envelope' ), array_keys( $components['parameters'] ) );
		$this->assertSame( array( '_fields', '_embed', '_envelope' ), array_column( $components['parameters'], 'name' ) );
	}

	/**
	 * Identical route schemas are one component named by namespace and title.
	 */
	public function test_shares_one_component_per_schema(): void {
		$schemas = $this->document( self::items() )['components']['schemas'];

		$this->assertSame( array( 'WP_Error', 'demo.v1.item' ), array_keys( $schemas ) );
		$this->assertJsonEquals(
			array(
				'title'      => 'item',
				'type'       => 'object',
				'properties' => array(
					'id' => array(
						'type'     => 'integer',
						'readOnly' => true,
					),
				),
			),
			$schemas['demo.v1.item']
		);
	}

	/**
	 * Different schemas with one title are named by their paths, whatever the order.
	 */
	public function test_names_different_schemas_with_one_title_by_path(): void {
		$routes = array(
			'/demo/v1/b' => self::route( array( self::endpoint( array( 'GET' ) ) ), array( 'schema' => array( 'title' => 'item' ) ) ),
			'/demo/v1/a' => self::route(
				array( self::endpoint( array( 'GET' ) ) ),
				array(
					'schema' => array(
						'title' => 'item',
						'type'  => 'object',
					),
				)
			),
		);

		$schemas = $this->document( $routes )['components']['schemas'];

		$this->assertSame( array( 'WP_Error', 'demo.v1.b', 'demo.v1.a' ), array_keys( $schemas ) );
	}

	/**
	 * References to a schema's own definitions point at its component.
	 */
	public function test_points_definitions_at_the_component(): void {
		$schema = array(
			'title'       => 'node',
			'type'        => 'object',
			'definitions' => array( 'node' => array( 'type' => 'object' ) ),
			'properties'  => array( 'parent' => array( '$ref' => '#/definitions/node' ) ),
		);
		$routes = array( '/demo/v1/nodes' => self::route( array( self::endpoint( array( 'GET' ) ) ), array( 'schema' => $schema ) ) );

		$this->assertSame(
			'#/components/schemas/demo.v1.node/$defs/node',
			$this->document( $routes )['components']['schemas']['demo.v1.node']['properties']['parent']['$ref']
		);
	}

	/**
	 * Operation IDs stay unique when paths read alike.
	 */
	public function test_keeps_operation_ids_unique(): void {
		$routes = array(
			'/demo/v1/a-b' => self::route( array( self::endpoint( array( 'GET' ) ) ) ),
			'/demo/v1/a/b' => self::route( array( self::endpoint( array( 'GET' ) ) ) ),
		);

		$paths = $this->document( $routes )['paths'];

		$this->assertSame( array( 'getDemoV1AB', 'getDemoV1AB2' ), array( $paths['/demo/v1/a-b']['get']['operationId'], $paths['/demo/v1/a/b']['get']['operationId'] ) );
	}

	/**
	 * What can't be described is left out or marked, and reported with where it is.
	 */
	public function test_reports_what_it_cant_describe(): void {
		$routes = array(
			'/demo/v1/(?:a|b)'                 => self::route( array( self::endpoint( array( 'GET' ) ) ) ),
			'/demo/v1/odd'                     => self::route(
				array( self::endpoint( array( 'GET', 'COPY' ), array( 'when' => array( 'type' => 'moment' ) ) ) ),
				array(
					'schema' => array(
						'title'      => 'odd',
						'properties' => array( 'at' => array( 'type' => 'moment' ) ),
					),
				)
			),
			'/demo/v1/broken'                  => self::route( array( self::endpoint( array( 'GET' ) ) ), array( 'clavis' => array( 'error' => 'schema_failed' ) ) ),
			'/demo/v1/items/(?P<id>\d+)'       => self::route( array( self::endpoint( array( 'GET' ) ) ) ),
			'/demo/v1/items/(?P<slug>[a-z-]+)' => self::route( array( self::endpoint( array( 'GET' ) ), self::endpoint( array( 'DELETE' ) ) ) ),
		);

		$built = ( new Document_Builder() )->build( $routes, self::SITE );
		$paths = $built['document']['paths'];

		$this->assertSame( array( '/demo/v1/odd', '/demo/v1/broken', '/demo/v1/items/{id}' ), array_keys( $paths ) );
		$this->assertSame( array( 'get' ), array_keys( $paths['/demo/v1/odd'] ) );
		$this->assertSame( 'schema_failed', $paths['/demo/v1/broken']['get']['x-wp-error'] );
		$this->assertSame( array( 'parameters', 'get', 'delete' ), array_keys( $paths['/demo/v1/items/{id}'] ) );
		$this->assertSame( '/demo/v1/items/(?P<slug>[a-z-]+)', $paths['/demo/v1/items/{id}']['delete']['x-wp-route'] );
		$this->assertSame(
			array(
				self::problem( 'alternation', '/demo/v1/(?:a|b)', '' ),
				self::problem( 'unknown_type', '/demo/v1/odd', '/schema/properties/at/type' ),
				self::problem( 'unknown_type', '/demo/v1/odd', '/endpoints/0/args/when/type' ),
				self::problem( 'unsupported_method', '/demo/v1/odd', '/endpoints/0/methods/1' ),
				self::problem( 'schema_failed', '/demo/v1/broken', '/schema' ),
				self::problem( 'path_collision', '/demo/v1/items/(?P<slug>[a-z-]+)', '' ),
				self::problem( 'duplicate_operation', '/demo/v1/items/(?P<slug>[a-z-]+)', '/endpoints/0/methods/0' ),
			),
			$built['problems']
		);
	}

	/**
	 * The "items" API: a list with create, and an item with read, update and delete.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function items(): array {
		$schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'item',
			'type'       => 'object',
			'properties' => array(
				'id' => array(
					'type'     => 'integer',
					'readonly' => true,
				),
			),
		);
		$id     = array(
			'description' => 'Item ID.',
			'type'        => 'integer',
			'required'    => false,
		);
		$name   = array( 'type' => 'string' );

		return array(
			'/demo/v1/items'               => self::route(
				array(
					self::endpoint(
						array( 'GET' ),
						array(
							'per_page' => array(
								'description' => 'Items per page.',
								'type'        => 'integer',
								'default'     => 10,
								'required'    => false,
							),
						),
						array(
							'action' => 'list',
							'source' => self::SOURCE,
						)
					),
					self::endpoint(
						array( 'POST' ),
						array( 'name' => $name + array( 'required' => true ) ),
						array(
							'action' => 'create',
							'source' => self::SOURCE,
						)
					),
				),
				array( 'schema' => $schema )
			),
			'/demo/v1/items/(?P<id>[\d]+)' => self::route(
				array(
					self::endpoint( array( 'GET' ), array( 'id' => $id ), array( 'action' => 'get' ) ),
					self::endpoint(
						array( 'POST', 'PUT', 'PATCH' ),
						array(
							'id'   => $id,
							'name' => $name + array( 'required' => false ),
						),
						array( 'action' => 'update' )
					),
					self::endpoint(
						array( 'DELETE' ),
						array(
							'id'    => $id,
							'force' => array(
								'type'     => 'boolean',
								'default'  => false,
								'required' => false,
							),
						),
						array( 'action' => 'delete' )
					),
				),
				array( 'schema' => $schema )
			),
		);
	}

	/**
	 * Route data as Route_Source gives it.
	 *
	 * @param array<int, array<string, mixed>> $endpoints Endpoints.
	 * @param array<string, mixed>             $extra     Schema, Clavis's findings.
	 * @param string                           $route_ns  Namespace.
	 * @return array<string, mixed>
	 */
	private static function route( array $endpoints, array $extra = array(), string $route_ns = 'demo/v1' ): array {
		return array(
			'namespace' => $route_ns,
			'methods'   => array_merge( ...array_column( $endpoints, 'methods' ) ),
			'endpoints' => $endpoints,
		) + $extra;
	}

	/**
	 * Endpoint data as Route_Source gives it.
	 *
	 * @param string[]             $methods  HTTP methods.
	 * @param array<string, mixed> $args     Args.
	 * @param array<string, mixed> $findings What the handler shows.
	 * @return array<string, mixed>
	 */
	private static function endpoint( array $methods, array $args = array(), array $findings = array() ): array {
		return array(
			'methods' => $methods,
			'args'    => $args,
			'clavis'  => $findings + array(
				'source' => null,
				'action' => null,
				'keyed'  => false,
				'upload' => false,
				'open'   => false,
			),
		);
	}

	/**
	 * JSON content with a schema.
	 *
	 * @param array<string, mixed> $schema Schema.
	 * @return array<string, mixed>
	 */
	private static function json_content( array $schema ): array {
		return array( 'application/json' => array( 'schema' => $schema ) );
	}

	/**
	 * A problem as the builder reports it, in the "demo/v1" namespace.
	 *
	 * @param string $code  Problem code.
	 * @param string $route Route regex.
	 * @param string $path  Where in the route data.
	 * @return array{code: string, route: string, path: string, namespace: string}
	 */
	private static function problem( string $code, string $route, string $path ): array {
		return array(
			'code'      => $code,
			'route'     => $route,
			'path'      => $path,
			'namespace' => 'demo/v1',
		);
	}

	/**
	 * The document built from routes.
	 *
	 * @param array<string, array<string, mixed>> $routes Route data.
	 * @param array<string, mixed>                $site   Site details.
	 * @return array<string, mixed>
	 */
	private function document( array $routes, array $site = self::SITE ): array {
		return ( new Document_Builder() )->build( $routes, $site )['document'];
	}

	/**
	 * Asserts two values encode to the same JSON, objects compared without key order.
	 *
	 * @param mixed $expected Expected value.
	 * @param mixed $actual   Actual value.
	 */
	private function assertJsonEquals( mixed $expected, mixed $actual ): void { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Named like PHPUnit's assertions.
		$this->assertEquals( json_decode( wp_json_encode( $expected ) ), json_decode( wp_json_encode( $actual ) ) );
	}
}

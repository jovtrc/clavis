<?php
/**
 * The OpenAPI document's REST route.
 *
 * @package Clavis
 */

namespace Clavis\Rest;

use Clavis\Plugin;
use Clavis\Spec\Document_Views;
use Clavis\Spec\Spec_Cache;
use Clavis\Spec\Spec_Generator;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `GET clavis/v1/openapi`: the signed-in user's document, whole, for one namespace,
 * or as the light index. Only for people with `clavis_view_docs`, and left out of the REST index.
 */
final class Spec_Controller extends WP_REST_Controller {

	/**
	 * Sets up the route.
	 *
	 * @param Spec_Cache     $cache     Keeps built documents.
	 * @param Spec_Generator $generator Builds the document.
	 * @param Document_Views $views     Narrows and indexes it.
	 */
	public function __construct(
		private readonly Spec_Cache $cache = new Spec_Cache(),
		private readonly Spec_Generator $generator = new Spec_Generator(),
		private readonly Document_Views $views = new Document_Views()
	) {
		$this->namespace = Plugin::REST_NAMESPACE;
		$this->rest_base = 'openapi';
	}

	/**
	 * Registers the route.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => array( $this, 'get_item_permissions_check' ),
					'args'                => array(
						'namespace' => array(
							'description' => __( 'Only the routes in this namespace.', 'clavis' ),
							'type'        => 'string',
						),
						'view'      => array(
							'description' => __( 'The whole document, or a light index of its operations.', 'clavis' ),
							'type'        => 'string',
							'enum'        => array( 'document', 'index' ),
							'default'     => 'document',
						),
					),
					'show_in_index'       => false,
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Only people who may see the docs get the document.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function get_item_permissions_check( $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- The parent's signature.
		if ( current_user_can( 'clavis_view_docs' ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to see the API docs.', 'clavis' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * The signed-in user's document, narrowed and viewed as asked.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( $request ) {
		$built     = $this->cache->get( 'user-' . get_current_user_id(), array( $this->generator, 'generate' ) );
		$document  = $built['document'];
		$problems  = $built['problems'];
		$namespace = $request['namespace'];

		if ( is_string( $namespace ) ) {
			if ( ! in_array( $namespace, $this->views->namespaces( $document ), true ) ) {
				return new WP_Error( 'clavis_unknown_namespace', __( 'The site has no routes in this namespace.', 'clavis' ), array( 'status' => 404 ) );
			}

			$document = $this->views->for_namespace( $document, $namespace );
			$problems = $this->views->problems_in( $problems, $namespace );
		}

		return new WP_REST_Response( 'index' === $request['view'] ? $this->views->index( $document, $problems ) : $document );
	}

	/**
	 * The response: an OpenAPI 3.1 document, or the index of its operations.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema() {
		if ( ! $this->schema ) {
			$this->schema = array(
				'$schema'     => 'http://json-schema.org/draft-04/schema#',
				'title'       => 'clavis-openapi',
				'description' => __( 'The site’s REST API as an OpenAPI 3.1 document, or the index of its operations.', 'clavis' ),
				'type'        => 'object',
				'properties'  => array(
					'openapi'    => $this->property( 'string', __( 'OpenAPI version.', 'clavis' ) ),
					'info'       => $this->property( 'object', __( 'The site’s name and Clavis’s version.', 'clavis' ) ),
					'servers'    => $this->property( 'array', __( 'The site’s REST API URL.', 'clavis' ) ),
					'security'   => $this->property( 'array', __( 'Ways to sign in.', 'clavis' ) ),
					'tags'       => $this->property( 'array', __( 'Namespaces.', 'clavis' ) ),
					'paths'      => $this->property( 'object', __( 'Operations, by path and method.', 'clavis' ) ),
					'components' => $this->property( 'object', __( 'Schemas, bodies, responses and parameters the operations share.', 'clavis' ) ),
					'title'      => $this->property( 'string', __( 'Index: the site’s name.', 'clavis' ) ),
					'namespaces' => $this->property( 'array', __( 'Index: namespaces, with how many operations each has.', 'clavis' ) ),
					'operations' => $this->property( 'array', __( 'Index: each operation’s method, path, summary, source and fields.', 'clavis' ) ),
					'problems'   => $this->property( 'array', __( 'Index: what couldn’t be described exactly, and where.', 'clavis' ) ),
				),
			);
		}

		return $this->add_additional_fields_schema( $this->schema );
	}

	/**
	 * A read-only property of the response.
	 *
	 * @param string $type        JSON type.
	 * @param string $description What it holds.
	 * @return array<string, mixed>
	 */
	private function property( string $type, string $description ): array {
		return array(
			'description' => $description,
			'type'        => $type,
			'context'     => array( 'view' ),
			'readonly'    => true,
		);
	}
}

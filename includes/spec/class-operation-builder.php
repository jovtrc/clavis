<?php
/**
 * One OpenAPI operation.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the operation for one method of an endpoint: tags, summary, ID, parameters,
 * body, responses, security, and where it comes from.
 */
final class Operation_Builder {

	/**
	 * Methods whose args go in the body.
	 */
	public const BODY_METHODS = array( 'post', 'put', 'patch' );

	/**
	 * Sets up the builder.
	 *
	 * @param Parameter_Builder $parameters Builds query parameters.
	 * @param Response_Builder  $responses  Builds responses.
	 */
	public function __construct(
		private readonly Parameter_Builder $parameters = new Parameter_Builder(),
		private readonly Response_Builder $responses = new Response_Builder()
	) {}

	/**
	 * The operation.
	 *
	 * @param string               $method   HTTP method, in lowercase.
	 * @param array<string, mixed> $endpoint Endpoint data, with its converted args under `converted`.
	 * @param array<string, mixed> $context  Route, namespace, path, path parameter names, schema reference and title, error, body.
	 * @param Component_Names      $ids      Operation IDs in use.
	 * @return array<string, mixed>
	 */
	public function operation( string $method, array $endpoint, array $context, Component_Names $ids ): array {
		$findings  = $endpoint['clavis'];
		$summary   = $this->summary( $findings, $context );
		$in_body   = in_array( $method, self::BODY_METHODS, true );
		$query     = $in_body ? array() : $this->parameters->query_parameters( $endpoint['converted'], $context['in_path'] );
		$operation = array_filter(
			array(
				'tags'        => '' === $context['namespace'] ? null : array( $context['namespace'] ),
				'summary'     => $summary,
				'operationId' => $ids->claim( $this->operation_id( $method, $context['path'] ) ),
				'parameters'  => array_merge( $query, $this->global_parameters( $method, $context['schema'] ) ),
				'requestBody' => $in_body ? $context['body'] : null,
				'responses'   => $this->responses->responses( $findings, $endpoint['args'], $context['schema'], array() !== $context['in_path'] ),
			)
		);

		return $operation + $this->security( $findings ) + array_filter(
			array(
				'x-wp-route'     => $context['route'],
				'x-wp-namespace' => $context['namespace'],
				'x-wp-source'    => $findings['source'],
				'x-wp-error'     => $context['error'],
				'x-wp-open'      => $findings['open'] ? true : null,
			)
		);
	}

	/**
	 * What the operation does, from the controller method that handles it; nothing for other callbacks.
	 *
	 * @param array<string, mixed> $findings What the handler shows.
	 * @param array<string, mixed> $context  The operation's context.
	 */
	private function summary( array $findings, array $context ): ?string {
		$literals = array_filter( explode( '/', $context['path'] ), static fn ( string $part ): bool => '' !== $part && ! str_contains( $part, '{' ) );
		$plural   = (string) end( $literals );
		$singular = '' === (string) $context['title'] ? $plural : (string) $context['title'];

		return match ( $findings['upload'] ? 'upload' : $findings['action'] ) {
			/* translators: %s: what the route lists, such as "posts". */
			'list'   => sprintf( __( 'List %s', 'clavis' ), $plural ),
			/* translators: %s: what the route returns, such as "post". */
			'get'    => sprintf( __( 'Retrieve %s', 'clavis' ), $singular ),
			/* translators: %s: what the route creates, such as "post". */
			'create' => sprintf( __( 'Create %s', 'clavis' ), $singular ),
			/* translators: %s: what the route uploads, such as "attachment". */
			'upload' => sprintf( __( 'Upload %s', 'clavis' ), $singular ),
			/* translators: %s: what the route updates, such as "post". */
			'update' => sprintf( __( 'Update %s', 'clavis' ), $singular ),
			/* translators: %s: what the route deletes, such as "post". */
			'delete' => sprintf( __( 'Delete %s', 'clavis' ), $singular ),
			default  => null,
		};
	}

	/**
	 * An ID from the method and the path's words: `get /wp/v2/posts/{id}` → `getWpV2PostsId`.
	 *
	 * @param string $method HTTP method, in lowercase.
	 * @param string $path   OpenAPI path.
	 */
	private function operation_id( string $method, string $path ): string {
		$words = preg_split( '/[^A-Za-z0-9]+/', $path, -1, PREG_SPLIT_NO_EMPTY );

		return $method . implode( '', array_map( 'ucfirst', is_array( $words ) ? $words : array() ) );
	}

	/**
	 * The global parameters that apply: `_fields` to reads, `_embed` to reads of resources, `_envelope` to all.
	 *
	 * @param string      $method HTTP method, in lowercase.
	 * @param string|null $schema Reference to the route schema.
	 * @return array<int, array<string, string>>
	 */
	private function global_parameters( string $method, ?string $schema ): array {
		$names = array_keys(
			array_filter(
				array(
					'_fields'   => 'get' === $method,
					'_embed'    => 'get' === $method && null !== $schema,
					'_envelope' => true,
				)
			)
		);

		return array_map( static fn ( string $name ): array => Shared_Components::ref( 'parameters', $name ), $names );
	}

	/**
	 * Open handlers need no sign-in; the others use the document's.
	 *
	 * @param array<string, mixed> $findings What the handler shows.
	 * @return array<string, mixed>
	 */
	private function security( array $findings ): array {
		return $findings['open'] ? array( 'security' => array( new \stdClass() ) ) : array();
	}
}

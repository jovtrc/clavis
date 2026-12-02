<?php
/**
 * Views of a built document.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Narrows a document to one namespace, keeping only the components its operations
 * use, and lists its operations in a light index for the docs screen.
 */
final class Document_Views {

	/**
	 * The document's namespaces.
	 *
	 * @param array<string, mixed> $document OpenAPI document.
	 * @return string[]
	 */
	public function namespaces( array $document ): array {
		return array_map( 'strval', array_column( $document['tags'] ?? array(), 'name' ) );
	}

	/**
	 * The document with one namespace's operations and the components they use.
	 *
	 * @param array<string, mixed> $document OpenAPI document.
	 * @param string               $name     Namespace.
	 * @return array<string, mixed>
	 */
	public function for_namespace( array $document, string $name ): array {
		$paths = array();

		foreach ( $this->paths( $document ) as $path => $item ) {
			$operations = array_filter(
				$this->operations( $item ),
				static fn ( array $operation ): bool => ( $operation['x-wp-namespace'] ?? '' ) === $name
			);

			if ( array() !== $operations ) {
				$paths[ $path ] = array_intersect_key( $item, array( 'parameters' => true ) ) + $operations;
			}
		}

		$document['paths']      = array() === $paths ? new stdClass() : $paths;
		$document['tags']       = array( array( 'name' => $name ) );
		$document['components'] = $this->used_components( $document['components'] ?? array(), $paths );

		return $document;
	}

	/**
	 * The problems in one namespace.
	 *
	 * @param array<int, array<string, string>> $problems Problems from Document_Builder.
	 * @param string                            $name     Namespace.
	 * @return array<int, array<string, string>>
	 */
	public function problems_in( array $problems, string $name ): array {
		return array_values( array_filter( $problems, static fn ( array $problem ): bool => $name === $problem['namespace'] ) );
	}

	/**
	 * The light index: the namespaces with how many operations each has, and each operation
	 * with what the list shows, searches and filters by.
	 *
	 * @param array<string, mixed>              $document OpenAPI document.
	 * @param array<int, array<string, string>> $problems Problems from Document_Builder.
	 * @return array<string, mixed>
	 */
	public function index( array $document, array $problems ): array {
		$operations = array();

		foreach ( $this->paths( $document ) as $path => $item ) {
			foreach ( $this->operations( $item ) as $method => $operation ) {
				$operations[] = array(
					'method'      => (string) $method,
					'path'        => (string) $path,
					'route'       => $operation['x-wp-route'] ?? '',
					'namespace'   => $operation['x-wp-namespace'] ?? '',
					'operationId' => $operation['operationId'] ?? '',
					'summary'     => $operation['summary'] ?? null,
					'source'      => $operation['x-wp-source'] ?? null,
					'open'        => ! empty( $operation['x-wp-open'] ),
					'error'       => $operation['x-wp-error'] ?? null,
					'fields'      => $this->fields( $item, $operation, $document['components'] ?? array() ),
				);
			}
		}

		$counts = array_count_values( array_filter( array_column( $operations, 'namespace' ) ) );

		return array(
			'title'      => $document['info']['title'] ?? '',
			'namespaces' => array_map(
				static fn ( string $name ): array => array(
					'name'       => $name,
					'operations' => $counts[ $name ] ?? 0,
				),
				$this->namespaces( $document )
			),
			'operations' => $operations,
			'problems'   => $problems,
		);
	}

	/**
	 * The document's path items.
	 *
	 * @param array<string, mixed> $document OpenAPI document.
	 * @return array<string, array<string, mixed>>
	 */
	private function paths( array $document ): array {
		return is_array( $document['paths'] ?? null ) ? $document['paths'] : array();
	}

	/**
	 * A path item's operations, by method.
	 *
	 * @param array<string, mixed> $item Path item.
	 * @return array<string, array<string, mixed>>
	 */
	private function operations( array $item ): array {
		return array_diff_key( $item, array( 'parameters' => true ) );
	}

	/**
	 * The names of an operation's parameters and body fields, for search.
	 *
	 * @param array<string, mixed> $item       Path item.
	 * @param array<string, mixed> $operation  Operation.
	 * @param array<string, mixed> $components The document's components.
	 * @return string[]
	 */
	private function fields( array $item, array $operation, array $components ): array {
		$parameters = array_merge( $item['parameters'] ?? array(), $operation['parameters'] ?? array() );
		$body       = $operation['requestBody'] ?? array();

		if ( isset( $body['$ref'] ) ) {
			$body = $components['requestBodies'][ basename( $body['$ref'] ) ] ?? array();
		}

		$content    = is_array( $body['content'] ?? null ) ? reset( $body['content'] ) : null;
		$properties = is_array( $content ) ? ( $content['schema']['properties'] ?? array() ) : array();

		return array_values(
			array_unique(
				array_merge(
					array_map( 'strval', array_column( $parameters, 'name' ) ),
					array_map( 'strval', array_keys( is_array( $properties ) ? $properties : array() ) )
				)
			)
		);
	}

	/**
	 * The components the paths refer to, at any depth, and every security scheme.
	 *
	 * @param array<string, mixed>                $components The document's components.
	 * @param array<string, array<string, mixed>> $paths      Path items kept.
	 * @return array<string, mixed>
	 */
	private function used_components( array $components, array $paths ): array {
		$used  = array();
		$queue = $this->references( $paths );

		while ( array() !== $queue ) {
			$reference = array_shift( $queue );

			if ( isset( $used[ $reference ] ) ) {
				continue;
			}

			$used[ $reference ]  = true;
			list( $type, $name ) = explode( '/', $reference );
			array_push( $queue, ...$this->references( $components[ $type ][ $name ] ?? array() ) );
		}

		$result = array();

		foreach ( $components as $type => $entries ) {
			$kept = 'securitySchemes' === $type ? $entries : array_filter(
				$entries,
				static fn ( $name ): bool => isset( $used[ "$type/$name" ] ),
				ARRAY_FILTER_USE_KEY
			);

			if ( array() !== $kept ) {
				$result[ $type ] = $kept;
			}
		}

		return $result;
	}

	/**
	 * The components a value refers to, as `type/name`.
	 *
	 * @param mixed $value Part of the document.
	 * @return string[]
	 */
	private function references( mixed $value ): array {
		$references = array();

		if ( is_array( $value ) ) {
			array_walk_recursive(
				$value,
				static function ( $target, $key ) use ( &$references ): void {
					if ( '$ref' === $key && is_string( $target ) && 1 === preg_match( '#^\#/components/([^/]+)/([^/]+)#', $target, $match ) ) {
						$references[] = $match[1] . '/' . $match[2];
					}
				}
			);
		}

		return $references;
	}
}

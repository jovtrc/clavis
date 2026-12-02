<?php
/**
 * Responses of an operation.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * The successful response follows what the handler does with the route schema: a list,
 * a list keyed by name, a created item or a delete that may keep the item. Errors follow
 * what the operation takes and who may call it.
 */
final class Response_Builder {

	/**
	 * The responses of an operation.
	 *
	 * @param array<string, mixed> $findings What the handler shows: action, keyed, open.
	 * @param array<string, mixed> $args     The endpoint's args, as WordPress has them.
	 * @param string|null          $schema   Reference to the route schema, if there is one.
	 * @param bool                 $in_path  Whether the path has parameters.
	 * @return array<int, array<string, mixed>>
	 */
	public function responses( array $findings, array $args, ?string $schema, bool $in_path ): array {
		$created = 'create' === $findings['action'];
		$success = array( 'description' => $created ? __( 'Created', 'clavis' ) : __( 'Success', 'clavis' ) );

		if ( 'list' === $findings['action'] && ( isset( $args['page'] ) || isset( $args['per_page'] ) ) ) {
			$success['headers'] = array_combine(
				Shared_Components::PAGINATION,
				array_map( static fn ( string $header ): array => Shared_Components::ref( 'headers', $header ), Shared_Components::PAGINATION )
			);
		}

		$success['content'] = $this->content( $findings, $args, $schema );

		return array( $created ? 201 : 200 => $success ) + $this->errors( $findings, $args, $in_path );
	}

	/**
	 * The JSON the handler gives back.
	 *
	 * @param array<string, mixed> $findings What the handler shows.
	 * @param array<string, mixed> $args     The endpoint's args.
	 * @param string|null          $schema   Reference to the route schema.
	 * @return array<string, mixed>
	 */
	private function content( array $findings, array $args, ?string $schema ): array {
		$item = null === $schema ? null : array( '$ref' => $schema );

		$body = match ( true ) {
			'list' === $findings['action'] && $findings['keyed'] => array( 'type' => 'object' ) + ( $item ? array( 'additionalProperties' => $item ) : array() ),
			'list' === $findings['action'] => array( 'type' => 'array' ) + ( $item ? array( 'items' => $item ) : array() ),
			null !== $item && 'delete' === $findings['action'] && isset( $args['force'] ) => $this->deleted( $item ),
			default => $item,
		};

		return array( 'application/json' => null === $body ? new stdClass() : array( 'schema' => $body ) );
	}

	/**
	 * A delete's response: the item, when it's kept in the trash, or what was deleted.
	 *
	 * @param array<string, string> $item Reference to the route schema.
	 * @return array<string, mixed>
	 */
	private function deleted( array $item ): array {
		return array(
			'anyOf' => array(
				$item,
				array(
					'type'       => 'object',
					'properties' => array(
						'deleted'  => array( 'type' => 'boolean' ),
						'previous' => $item,
					),
				),
			),
		);
	}

	/**
	 * The errors an operation can give: invalid parameters, sign-in, permission and not found.
	 *
	 * @param array<string, mixed> $findings What the handler shows.
	 * @param array<string, mixed> $args     The endpoint's args.
	 * @param bool                 $in_path  Whether the path has parameters.
	 * @return array<int, array<string, string>>
	 */
	private function errors( array $findings, array $args, bool $in_path ): array {
		$statuses = array_keys(
			array_filter(
				array(
					400 => array() !== $args,
					401 => ! $findings['open'],
					403 => ! $findings['open'],
					404 => $in_path,
				)
			)
		);

		return array_combine(
			$statuses,
			array_map( static fn ( int $status ): array => Shared_Components::ref( 'responses', Shared_Components::ERRORS[ $status ] ), $statuses )
		);
	}
}

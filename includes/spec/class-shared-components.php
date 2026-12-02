<?php
/**
 * Components every document has.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress's error, the error responses, the pagination headers, the global parameters
 * and the ways to sign in.
 */
final class Shared_Components {

	/**
	 * Error responses by status code.
	 */
	public const ERRORS = array(
		400 => 'bad_request',
		401 => 'unauthorized',
		403 => 'forbidden',
		404 => 'not_found',
	);

	/**
	 * Headers of a paginated list.
	 */
	public const PAGINATION = array( 'X-WP-Total', 'X-WP-TotalPages', 'Link' );

	/**
	 * A reference to a component.
	 *
	 * @param string $type Component type, such as `schemas`.
	 * @param string $name Component name.
	 * @return array<string, string>
	 */
	public static function ref( string $type, string $name ): array {
		return array( '$ref' => "#/components/$type/$name" );
	}

	/**
	 * The shared components.
	 *
	 * @param bool $application_passwords Whether the site offers Application Passwords.
	 * @return array<string, array<string, mixed>>
	 */
	public function components( bool $application_passwords ): array {
		return array(
			'schemas'         => array( 'WP_Error' => $this->error_schema() ),
			'responses'       => $this->error_responses(),
			'parameters'      => $this->global_parameters(),
			'headers'         => $this->pagination_headers(),
			'securitySchemes' => $this->security_schemes( $application_passwords ),
		);
	}

	/**
	 * The ways to sign in, any one of them.
	 *
	 * @param bool $application_passwords Whether the site offers Application Passwords.
	 * @return array<int, array<string, array{}>>
	 */
	public function security( bool $application_passwords ): array {
		return array_map(
			static fn ( string $scheme ): array => array( $scheme => array() ),
			array_keys( $this->security_schemes( $application_passwords ) )
		);
	}

	/**
	 * The body of a WP_Error response.
	 *
	 * @return array<string, mixed>
	 */
	private function error_schema(): array {
		return array(
			'type'       => 'object',
			'properties' => array(
				'code'              => array( 'type' => 'string' ),
				'message'           => array( 'type' => 'string' ),
				'data'              => array(
					'description' => __( 'More about the error, such as its HTTP status.', 'clavis' ),
					'properties'  => array(
						'status'  => array( 'type' => 'integer' ),
						'params'  => array(
							'description'          => __( 'What is wrong with each invalid parameter.', 'clavis' ),
							'type'                 => 'object',
							'additionalProperties' => array( 'type' => 'string' ),
						),
						'details' => array(
							'description'          => __( 'The error of each invalid parameter.', 'clavis' ),
							'type'                 => 'object',
							'additionalProperties' => self::ref( 'schemas', 'WP_Error' ),
						),
					),
				),
				'additional_errors' => array(
					'type'  => 'array',
					'items' => self::ref( 'schemas', 'WP_Error' ),
				),
			),
			'required'   => array( 'code', 'message' ),
		);
	}

	/**
	 * The error responses.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function error_responses(): array {
		$descriptions = array(
			'bad_request'  => __( 'Invalid or missing parameters', 'clavis' ),
			'unauthorized' => __( 'Not signed in', 'clavis' ),
			'forbidden'    => __( 'Not allowed for this user', 'clavis' ),
			'not_found'    => __( 'Not found', 'clavis' ),
		);

		return array_map(
			static fn ( string $description ): array => array(
				'description' => $description,
				'content'     => array( 'application/json' => array( 'schema' => self::ref( 'schemas', 'WP_Error' ) ) ),
			),
			$descriptions
		);
	}

	/**
	 * The parameters WordPress takes on any route.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function global_parameters(): array {
		return array(
			'_fields'   => array(
				'name'        => '_fields',
				'in'          => 'query',
				'description' => __( 'Only these fields in the response.', 'clavis' ),
				'style'       => 'form',
				'explode'     => false,
				'schema'      => array(
					'type'  => 'array',
					'items' => array( 'type' => 'string' ),
				),
			),
			'_embed'    => array(
				'name'        => '_embed',
				'in'          => 'query',
				'description' => __( 'Linked resources to embed in the response: all of them when empty, or these link relations.', 'clavis' ),
				'schema'      => array( 'type' => 'string' ),
			),
			'_envelope' => array(
				'name'        => '_envelope',
				'in'          => 'query',
				'description' => __( 'Puts the status and headers in the response body.', 'clavis' ),
				'schema'      => array( 'type' => 'boolean' ),
			),
		);
	}

	/**
	 * The headers of a paginated list.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function pagination_headers(): array {
		return array(
			'X-WP-Total'      => array(
				'description' => __( 'Number of items in all pages.', 'clavis' ),
				'schema'      => array( 'type' => 'integer' ),
			),
			'X-WP-TotalPages' => array(
				'description' => __( 'Number of pages.', 'clavis' ),
				'schema'      => array( 'type' => 'integer' ),
			),
			'Link'            => array(
				'description' => __( 'Links to the previous and next pages.', 'clavis' ),
				'schema'      => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * The ways to sign in.
	 *
	 * @param bool $application_passwords Whether the site offers Application Passwords.
	 * @return array<string, array<string, string>>
	 */
	private function security_schemes( bool $application_passwords ): array {
		$schemes = array(
			'cookieNonce' => array(
				'type'        => 'apiKey',
				'in'          => 'header',
				'name'        => 'X-WP-Nonce',
				'description' => __( 'The signed-in user’s cookie, with a `wp_rest` nonce in this header.', 'clavis' ),
			),
		);

		if ( $application_passwords ) {
			$schemes['applicationPassword'] = array(
				'type'        => 'http',
				'scheme'      => 'basic',
				'description' => __( 'A username and one of that user’s application passwords.', 'clavis' ),
			);
		}

		return $schemes;
	}
}

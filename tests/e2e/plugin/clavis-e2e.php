<?php
/**
 * Plugin Name: Clavis e2e helpers
 * Description: For the e2e tests only: the WordPress and PHP versions the test site runs, and routes Clavis can't describe exactly.
 * License:     GPL-2.0-or-later
 *
 * @package Clavis
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'rest_api_init',
	static function (): void {
		register_rest_route(
			'clavis-e2e/v1',
			'/versions',
			array(
				'methods'             => 'GET',
				'callback'            => static fn (): array => array(
					'wordpress' => get_bloginfo( 'version' ),
					'php'       => PHP_VERSION,
				),
				'permission_callback' => static fn (): bool => current_user_can( 'manage_options' ),
				'show_in_index'       => false,
			)
		);

		register_rest_route(
			'clavis-e2e/v1',
			'/(?:first|second)',
			array(
				'methods'             => 'GET',
				'callback'            => '__return_empty_array',
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			'clavis-e2e/v1',
			'/aliased',
			array(
				'methods'             => 'GET',
				'callback'            => '__return_empty_array',
				'permission_callback' => '__return_true',
				'args'                => array(
					'count' => array( 'type' => 'int' ),
				),
			)
		);
	}
);

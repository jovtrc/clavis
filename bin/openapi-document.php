<?php
/**
 * Writes the OpenAPI document of the site's routes, as the signed-in user sees them, to a file.
 * For `pnpm validate:openapi`; not part of the plugin.
 *
 * Usage: wp eval-file bin/openapi-document.php <file> --user=<user>
 *
 * @package Clavis
 */

defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/clavis.php';

$clavis_file = $args[0] ?? '';

if ( '' === $clavis_file ) {
	WP_CLI::error( 'Usage: wp eval-file bin/openapi-document.php <file> --user=<user>' );
}

$clavis_built = ( new Clavis\Spec\Spec_Generator() )->generate();

wp_mkdir_p( dirname( $clavis_file ) );

// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_put_contents -- A development script writing its output.
file_put_contents( $clavis_file, wp_json_encode( $clavis_built['document'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

WP_CLI::success( sprintf( '%d problems; document written to %s.', count( $clavis_built['problems'] ), $clavis_file ) );

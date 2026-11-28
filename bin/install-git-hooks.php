<?php
/**
 * Installs the git hooks from composer.json (extra.hooks) after composer install/update.
 * Exits quietly without a .git folder or without dev dependencies (release builds).
 *
 * @package Clavis
 */

$clavis_root = dirname( __DIR__ );
$clavis_bin  = $clavis_root . '/vendor/bin/cghooks';

if ( ! is_dir( $clavis_root . '/.git' ) || ! is_executable( $clavis_bin ) ) {
	exit( 0 );
}

passthru( escapeshellarg( $clavis_bin ) . ' update', $clavis_exit_code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_passthru -- Dev-only script, not shipped.
exit( $clavis_exit_code ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Exit status, not output.

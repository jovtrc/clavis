<?php
/**
 * Test bootstrap: WordPress's own test suite, inside wp-env (pnpm test:php).
 *
 * @package Clavis
 */

// phpcs:disable WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- WP_TESTS_DIR comes from wp-env.

$clavis_tests_dir = getenv( 'WP_TESTS_DIR' );
$clavis_tests_dir = $clavis_tests_dir ? $clavis_tests_dir : '/wordpress-phpunit';

require_once $clavis_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function () {
		require dirname( __DIR__, 2 ) . '/clavis.php';
	}
);

require $clavis_tests_dir . '/includes/bootstrap.php';

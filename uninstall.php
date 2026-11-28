<?php
/**
 * Runs when the plugin is deleted.
 *
 * @package Clavis
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/vendor/autoload.php';

Clavis\Setup\Uninstaller::uninstall();

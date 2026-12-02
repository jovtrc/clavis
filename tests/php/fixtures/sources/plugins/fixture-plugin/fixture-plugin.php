<?php
/**
 * Plugin Name: Fixture Plugin
 * Description: A plugin in a folder, for the source tests.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Fixtures\Plugin;

require_once __DIR__ . '/includes/class-controller.php';

/**
 * A plain function callback.
 */
function callback(): void {}

/**
 * A closure callback.
 *
 * @return \Closure
 */
function closure(): \Closure {
	return static function (): void {};
}

<?php
/**
 * Plugin bootstrap.
 *
 * @package Clavis
 */

namespace Clavis;

defined( 'ABSPATH' ) || exit;

/**
 * Wires every module to WordPress.
 */
final class Plugin {

	/**
	 * Namespace of Clavis's REST routes.
	 */
	public const REST_NAMESPACE = 'clavis/v1';

	/**
	 * Registers the hooks of every module.
	 */
	public static function boot(): void {
		( new Setup\Installer() )->register();
		( new Admin\Screen() )->register();
		( new Spec\Index_Request() )->register();
	}
}

<?php
/**
 * Per-site install and upgrades.
 *
 * @package Clavis
 */

namespace Clavis\Setup;

use Clavis\Access\Capability;

defined( 'ABSPATH' ) || exit;

/**
 * Sets a site up when its stored version differs from the plugin's.
 *
 * Checking on every request covers activation, network activation, sites
 * created later on a network, and upgrades.
 */
final class Installer {

	public const VERSION_OPTION = 'clavis_version';

	/**
	 * Hooks the version check.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'maybe_install' ), 1 );
	}

	/**
	 * Installs when this site runs an older version, or none.
	 */
	public function maybe_install(): void {
		if ( CLAVIS_VERSION !== get_option( self::VERSION_OPTION ) ) {
			self::install();
		}
	}

	/**
	 * Gives administrators the capability, then records the version.
	 */
	public static function install(): void {
		Capability::grant();
		update_option( self::VERSION_OPTION, CLAVIS_VERSION, true );
	}
}

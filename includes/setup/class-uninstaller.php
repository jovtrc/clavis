<?php
/**
 * Cleanup when the plugin is deleted.
 *
 * @package Clavis
 */

namespace Clavis\Setup;

use Clavis\Access\Capability;
use Clavis\Settings\Settings;
use Clavis\Spec\Spec_Cache;

defined( 'ABSPATH' ) || exit;

/**
 * Removes Clavis's capability and options from every site.
 */
final class Uninstaller {

	/**
	 * Cleans up the current site, or every site on a network.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}

		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);

		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.switch_to_blog_switch_to_blog -- Only roles and options change; no other site's hooks are needed.
			self::uninstall_site();
			restore_current_blog();
		}
	}

	/**
	 * Cleans up the current site.
	 */
	private static function uninstall_site(): void {
		Capability::revoke();
		delete_option( Installer::VERSION_OPTION );
		delete_option( Settings::OPTION );
		Spec_Cache::purge();
	}
}

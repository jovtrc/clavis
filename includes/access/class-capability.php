<?php
/**
 * Who may see the docs.
 *
 * @package Clavis
 */

namespace Clavis\Access;

defined( 'ABSPATH' ) || exit;

/**
 * The capability behind the docs screen, the OpenAPI document and the exports.
 * Administrators get it on install; any role editor can give it to others.
 */
final class Capability {

	public const VIEW_DOCS = 'clavis_view_docs';

	/**
	 * Gives the capability to the site's administrators.
	 */
	public static function grant(): void {
		get_role( 'administrator' )?->add_cap( self::VIEW_DOCS );
	}

	/**
	 * Takes the capability from every role of the site.
	 */
	public static function revoke(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			$role->remove_cap( self::VIEW_DOCS );
		}
	}
}

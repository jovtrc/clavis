<?php
/**
 * Tests for the install and upgrade routine.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Setup;

use Clavis\Access\Capability;
use Clavis\Setup\Installer;
use WP_UnitTestCase;

/**
 * Administrators can see the docs once the site runs the current version.
 *
 * @covers \Clavis\Setup\Installer
 * @covers \Clavis\Access\Capability
 */
final class Installer_Test extends WP_UnitTestCase {

	/**
	 * Starts each test from a site without Clavis installed.
	 */
	public function set_up(): void {
		parent::set_up();

		Capability::revoke();
		delete_option( Installer::VERSION_OPTION );
	}

	/**
	 * Restores roles from the rolled-back database.
	 */
	public function tear_down(): void {
		parent::tear_down();
		wp_cache_flush();
		wp_roles()->for_site();
	}

	/**
	 * Installing gives administrators the capability, and nobody else.
	 */
	public function test_gives_administrators_the_capability(): void {
		Installer::install();

		$this->assertTrue( get_role( 'administrator' )->has_cap( Capability::VIEW_DOCS ) );
		$this->assertFalse( get_role( 'editor' )->has_cap( Capability::VIEW_DOCS ) );
		$this->assertSame( CLAVIS_VERSION, get_option( Installer::VERSION_OPTION ) );
	}

	/**
	 * A site with an older version, or none, is installed on its next request.
	 */
	public function test_installs_when_the_stored_version_differs(): void {
		update_option( Installer::VERSION_OPTION, '0.0.1' );

		( new Installer() )->maybe_install();

		$this->assertTrue( get_role( 'administrator' )->has_cap( Capability::VIEW_DOCS ) );
		$this->assertSame( CLAVIS_VERSION, get_option( Installer::VERSION_OPTION ) );
	}

	/**
	 * A site already on this version is left alone, so removed capabilities stay removed.
	 */
	public function test_leaves_an_installed_site_alone(): void {
		update_option( Installer::VERSION_OPTION, CLAVIS_VERSION );

		( new Installer() )->maybe_install();

		$this->assertFalse( get_role( 'administrator' )->has_cap( Capability::VIEW_DOCS ) );
	}
}

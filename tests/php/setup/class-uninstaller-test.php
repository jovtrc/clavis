<?php
/**
 * Tests for cleanup on uninstall.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Setup;

use Clavis\Access\Capability;
use Clavis\Setup\Installer;
use Clavis\Settings\Settings;
use Clavis\Setup\Uninstaller;
use Clavis\Spec\Spec_Cache;
use WP_UnitTestCase;

/**
 * Deleting the plugin removes what it added.
 *
 * @covers \Clavis\Setup\Uninstaller
 */
final class Uninstaller_Test extends WP_UnitTestCase {

	/**
	 * Restores roles from the rolled-back database.
	 */
	public function tear_down(): void {
		parent::tear_down();
		wp_cache_flush();
		wp_roles()->for_site();
	}

	/**
	 * The capability goes from every role, and the stored version and settings go.
	 */
	public function test_removes_the_capability_the_version_and_the_settings(): void {
		Installer::install();
		get_role( 'editor' )->add_cap( Capability::VIEW_DOCS );
		update_option( Settings::OPTION, array( 'hidden_namespaces' => array( 'wp/v2' ) ) );

		Uninstaller::uninstall();

		$this->assertFalse( get_role( 'administrator' )->has_cap( Capability::VIEW_DOCS ) );
		$this->assertFalse( get_role( 'editor' )->has_cap( Capability::VIEW_DOCS ) );
		$this->assertFalse( get_option( Installer::VERSION_OPTION ) );
		$this->assertFalse( get_option( Settings::OPTION, false ) );
	}

	/**
	 * Stored documents go too.
	 */
	public function test_removes_the_stored_documents(): void {
		$cache = new Spec_Cache();
		$cache->get( 'user-1', static fn (): array => array( 'document' => array( 'openapi' => '3.1.0' ) ) );
		$key = $cache->key( 'user-1' );
		$cache->clear();

		Uninstaller::uninstall();

		$this->assertFalse( get_transient( $key ) );
		$this->assertFalse( get_option( Spec_Cache::GENERATION_OPTION ) );
	}

	/**
	 * Every site of a network is cleaned.
	 */
	public function test_cleans_every_site_of_a_network(): void {
		$this->skipWithoutMultisite();

		$site = self::factory()->blog->create();
		switch_to_blog( $site ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.switch_to_blog_switch_to_blog -- Installs on another site.
		Installer::install();
		restore_current_blog();

		Uninstaller::uninstall();

		switch_to_blog( $site ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.switch_to_blog_switch_to_blog -- Reads another site's roles.
		wp_roles()->for_site();
		$this->assertFalse( get_role( 'administrator' )->has_cap( Capability::VIEW_DOCS ) );
		$this->assertFalse( get_option( Installer::VERSION_OPTION ) );
		restore_current_blog();
	}
}

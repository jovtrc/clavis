<?php
/**
 * Tests for the docs screen.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Admin;

use Clavis\Access\Capability;
use Clavis\Admin\Screen;
use Clavis\Setup\Installer;
use WP_UnitTestCase;

/**
 * Tools → API Docs is there only for people who may see the docs.
 *
 * @covers \Clavis\Admin\Screen
 */
final class Screen_Test extends WP_UnitTestCase {

	/**
	 * Installs Clavis and starts from an empty admin menu.
	 */
	public function set_up(): void {
		parent::set_up();

		Installer::install();
		$GLOBALS['submenu'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resets the admin menu between tests.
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
	 * Administrators get the page under Tools.
	 */
	public function test_administrators_get_the_page_under_tools(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		( new Screen() )->add_page();

		$this->assertSame( array( Screen::SLUG ), $this->tools_pages() );
	}

	/**
	 * People without the capability don't.
	 */
	public function test_people_without_the_capability_get_no_page(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		( new Screen() )->add_page();

		$this->assertSame( array(), $this->tools_pages() );
	}

	/**
	 * Giving the capability to another role opens the page to it.
	 */
	public function test_the_capability_opens_the_page_to_other_roles(): void {
		get_role( 'editor' )->add_cap( Capability::VIEW_DOCS );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		( new Screen() )->add_page();

		$this->assertSame( array( Screen::SLUG ), $this->tools_pages() );
	}

	/**
	 * The app comes with its styles, on top of the components' styles.
	 */
	public function test_enqueues_the_app_and_its_styles(): void {
		( new Screen() )->enqueue();

		$this->assertTrue( wp_script_is( 'clavis-admin', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'clavis-admin', 'enqueued' ) );
		$this->assertContains( 'wp-components', wp_styles()->registered['clavis-admin']->deps );
	}

	/**
	 * The app hears whether the user may change the settings.
	 *
	 * @dataProvider settings_access
	 *
	 * @param string $role     Role.
	 * @param string $expected The mount point's flag.
	 */
	public function test_tells_the_app_who_may_change_the_settings( string $role, string $expected ): void {
		get_role( 'editor' )->add_cap( Capability::VIEW_DOCS );
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );

		ob_start();
		( new Screen() )->render();

		$this->assertStringContainsString( "data-can-manage-settings=\"$expected\"", (string) ob_get_clean() );
	}

	/**
	 * Roles, and whether they may change the settings.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function settings_access(): array {
		return array(
			'administrator'        => array( 'administrator', '1' ),
			'editor with the docs' => array( 'editor', '0' ),
		);
	}

	/**
	 * Slugs of the pages added under Tools.
	 *
	 * @return string[]
	 */
	private function tools_pages(): array {
		return array_column( $GLOBALS['submenu']['tools.php'] ?? array(), 2 );
	}
}

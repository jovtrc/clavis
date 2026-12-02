<?php
/**
 * Tests for Clavis's settings.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Settings;

use Clavis\Access\Capability;
use Clavis\Settings\Settings;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * One option, `clavis_settings`, with lists of hidden namespaces and allowed and denied paths,
 * cleaned on every save and edited through core's `wp/v2/settings`.
 *
 * @covers \Clavis\Settings\Settings
 */
final class Settings_Test extends WP_UnitTestCase {

	/**
	 * Starts from a fresh REST server, so the setting registers for it.
	 */
	public function set_up(): void {
		parent::set_up();

		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core's REST server: a fresh one per test.
	}

	/**
	 * Drops the server.
	 */
	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core's REST server: a fresh one per test.
		parent::tear_down();
	}

	/**
	 * With nothing saved, every list is empty.
	 */
	public function test_starts_empty(): void {
		$this->assertSame( self::empty_settings(), Settings::get() );
	}

	/**
	 * Every save is cleaned: trimmed strings, no duplicates, no empty or odd values, no other keys.
	 */
	public function test_cleans_what_is_saved(): void {
		update_option(
			Settings::OPTION,
			array(
				'hidden_namespaces' => array( ' /wp/v2/ ', 'wp/v2', '', 42, '<b>demo/v1</b>' ),
				'allowed_paths'     => 'wp/v2/*',
				'denied_paths'      => array( '/wp/v2/users*' ),
				'other'             => true,
			)
		);

		$this->assertSame(
			array(
				'hidden_namespaces' => array( 'wp/v2', 'demo/v1' ),
				'allowed_paths'     => array(),
				'denied_paths'      => array( 'wp/v2/users*' ),
			),
			get_option( Settings::OPTION )
		);
	}

	/**
	 * The option isn't loaded on every request.
	 */
	public function test_is_not_autoloaded(): void {
		global $wpdb;

		update_option( Settings::OPTION, array( 'hidden_namespaces' => array( 'wp/v2' ) ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the autoload flag itself.
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM $wpdb->options WHERE option_name = %s", Settings::OPTION ) );

		$this->assertNotContains( $autoload, wp_autoload_values_to_autoload() );
	}

	/**
	 * Administrators read and save it through core's settings route.
	 */
	public function test_administrators_edit_it_through_the_settings_route(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$settings = array(
			'hidden_namespaces' => array( 'oembed/1.0' ),
			'allowed_paths'     => array(),
			'denied_paths'      => array( 'wp/v2/users*' ),
		);

		$saved = $this->update( $settings );

		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( $settings, $saved->get_data()[ Settings::OPTION ] );
		$this->assertSame( $settings, rest_get_server()->dispatch( new WP_REST_Request( 'GET', '/wp/v2/settings' ) )->get_data()[ Settings::OPTION ] );
	}

	/**
	 * A value of the wrong shape is refused.
	 */
	public function test_refuses_a_value_of_the_wrong_shape(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->assertSame( 400, $this->update( array( 'unknown' => array() ) )->get_status() );
		$this->assertSame( 400, $this->update( array( 'hidden_namespaces' => array( array( 'wp/v2' ) ) ) )->get_status() );
	}

	/**
	 * A list may come as text separated by commas, as core reads lists.
	 */
	public function test_takes_a_list_as_text_separated_by_commas(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->update( array( 'hidden_namespaces' => 'wp/v2, oembed/1.0' ) );

		$this->assertSame( array( 'wp/v2', 'oembed/1.0' ), Settings::get()['hidden_namespaces'] );
	}

	/**
	 * Seeing the docs isn't enough to change what they hide: core asks for `manage_options`.
	 */
	public function test_people_who_only_see_the_docs_cant_change_it(): void {
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$user->add_cap( Capability::VIEW_DOCS );
		wp_set_current_user( $user->ID );

		$this->assertSame( 403, $this->update( self::empty_settings() )->get_status() );
	}

	/**
	 * Saves the settings through `wp/v2/settings`.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private function update( array $settings ): \WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_body_params( array( Settings::OPTION => $settings ) );

		return rest_get_server()->dispatch( $request );
	}

	/**
	 * Settings with nothing in them.
	 *
	 * @return array<string, string[]>
	 */
	private static function empty_settings(): array {
		return array(
			'hidden_namespaces' => array(),
			'allowed_paths'     => array(),
			'denied_paths'      => array(),
		);
	}
}

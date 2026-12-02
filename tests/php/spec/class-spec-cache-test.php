<?php
/**
 * Tests for the cache of built documents.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Spec\Spec_Cache;
use stdClass;
use WP_UnitTestCase;

/**
 * Each audience's document is built once, kept compressed, and built again when the site changes.
 *
 * @covers \Clavis\Spec\Spec_Cache
 */
final class Spec_Cache_Test extends WP_UnitTestCase {

	/**
	 * How many times the document was built.
	 *
	 * @var int
	 */
	private int $builds = 0;

	/**
	 * Builds a small document, counting.
	 *
	 * @return array<string, mixed>
	 */
	public function build(): array {
		++$this->builds;

		return self::built();
	}

	/**
	 * The second request gets the stored copy, exactly as built.
	 */
	public function test_builds_once_then_serves_the_stored_copy(): void {
		$cache = new Spec_Cache();

		$cache->get( 'user-1', array( $this, 'build' ) );
		$stored = $cache->get( 'user-1', array( $this, 'build' ) );

		$this->assertSame( 1, $this->builds );
		$this->assertSame( wp_json_encode( self::built() ), wp_json_encode( $stored ) );
		$this->assertInstanceOf( stdClass::class, $stored['document']['paths']['/a']['get']['responses'][200]['content']['application/json'] );
		$this->assertSame( array(), $stored['document']['tags'] );
	}

	/**
	 * Audiences never share a copy.
	 */
	public function test_keeps_one_copy_per_audience(): void {
		$cache = new Spec_Cache();

		$cache->get( 'user-1', array( $this, 'build' ) );
		$cache->get( 'user-2', array( $this, 'build' ) );

		$this->assertSame( 2, $this->builds );
		$this->assertNotSame( $cache->key( 'user-1' ), $cache->key( 'user-2' ) );
	}

	/**
	 * Events that may change the routes build the document again.
	 *
	 * @dataProvider events
	 *
	 * @param string            $hook Action fired.
	 * @param array<int, mixed> $args Its arguments.
	 */
	public function test_builds_again_after_events_that_change_routes( string $hook, array $args ): void {
		$cache = new Spec_Cache();
		remove_all_actions( $hook );
		$cache->register();

		$cache->get( 'user-1', array( $this, 'build' ) );
		do_action( $hook, ...$args ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Fires core's hooks.
		$cache->get( 'user-1', array( $this, 'build' ) );

		$this->assertSame( 2, $this->builds );
	}

	/**
	 * Events that may change the routes.
	 *
	 * @return array<string, array{0: string, 1: array<int, mixed>}>
	 */
	public static function events(): array {
		return array(
			'a plugin activated'   => array( 'activated_plugin', array( 'demo/demo.php', false ) ),
			'a plugin deactivated' => array( 'deactivated_plugin', array( 'demo/demo.php', false ) ),
			'an update'            => array( 'upgrader_process_complete', array( null, array() ) ),
			'a theme switched'     => array( 'switch_theme', array( 'Demo', null, null ) ),
		);
	}

	/**
	 * Changes to what the routes depend on build the document again.
	 *
	 * @dataProvider changes
	 *
	 * @param callable $change Changes the site.
	 */
	public function test_builds_again_when_the_site_changes( callable $change ): void {
		$cache = new Spec_Cache();
		$cache->register();
		add_option( 'clavis_settings', array( 'hidden_namespaces' => array( 'a/v1' ) ), '', false );

		$cache->get( 'user-1', array( $this, 'build' ) );
		$change();
		$cache->get( 'user-1', array( $this, 'build' ) );

		$this->assertSame( 2, $this->builds );
	}

	/**
	 * What changes the document.
	 *
	 * @return array<string, array{0: callable}>
	 */
	public static function changes(): array {
		return array(
			'the settings saved' => array( static fn () => update_option( 'clavis_settings', array( 'hidden_namespaces' => array( 'b/v1' ) ) ) ),
			'the active plugins' => array( static fn () => update_option( 'active_plugins', array( 'demo/demo.php' ) ) ),
			'the theme'          => array( static fn () => update_option( 'stylesheet', 'demo' ) ),
			'the locale'         => array( static fn () => add_filter( 'determine_locale', static fn () => 'pt_BR' ) ),
		);
	}

	/**
	 * The first save of the settings counts too.
	 */
	public function test_builds_again_when_the_settings_are_first_saved(): void {
		$cache = new Spec_Cache();
		$cache->register();

		$cache->get( 'user-1', array( $this, 'build' ) );
		update_option( 'clavis_settings', array( 'hidden_namespaces' => array( 'a/v1' ) ) );
		$cache->get( 'user-1', array( $this, 'build' ) );

		$this->assertSame( 2, $this->builds );
	}

	/**
	 * A new WordPress version builds the document again.
	 */
	public function test_builds_again_for_a_new_wordpress_version(): void {
		global $wp_version;

		$cache   = new Spec_Cache();
		$version = $wp_version;

		$cache->get( 'user-1', array( $this, 'build' ) );
		$wp_version = '99.0'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Pretends WordPress was updated.
		$cache->get( 'user-1', array( $this, 'build' ) );
		$wp_version = $version; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the version.

		$this->assertSame( 2, $this->builds );
	}

	/**
	 * The copy is stored compressed, as text the options table takes.
	 */
	public function test_stores_the_document_compressed(): void {
		$cache = new Spec_Cache();
		$built = array( 'document' => array( 'description' => str_repeat( 'Compressible text. ', 1000 ) ) );

		$cache->get( 'user-1', static fn (): array => $built );
		$stored = get_transient( $cache->key( 'user-1' ) );

		$this->assertIsString( $stored );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]+$/', $stored );
		$this->assertLessThan( strlen( (string) wp_json_encode( $built ) ) / 10, strlen( $stored ) );
	}

	/**
	 * A copy that can't be read is built again.
	 */
	public function test_builds_again_when_the_copy_is_unreadable(): void {
		$cache = new Spec_Cache();
		set_transient( $cache->key( 'user-1' ), 'not a document' );

		$cache->get( 'user-1', array( $this, 'build' ) );

		$this->assertSame( 1, $this->builds );
	}




	/**
	 * Purging removes every stored copy, for uninstall.
	 */
	public function test_purges_every_copy(): void {
		$cache = new Spec_Cache();
		$cache->get( 'user-1', array( $this, 'build' ) );
		$cache->get( 'user-2', array( $this, 'build' ) );
		$cache->clear();

		Spec_Cache::purge();

		$this->assertSame( array(), self::stored_options() );
	}

	/**
	 * Options the cache left in the database.
	 *
	 * @return string[]
	 */
	private static function stored_options(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks the table itself.
		return $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", '%clavis_spec_%' ) );
	}

	/**
	 * A small built document, with an empty object and an empty list.
	 *
	 * @return array<string, mixed>
	 */
	private static function built(): array {
		return array(
			'document' => array(
				'openapi' => '3.1.0',
				'tags'    => array(),
				'paths'   => array(
					'/a' => array(
						'get' => array(
							'responses' => array(
								200 => array(
									'description' => 'Success',
									'content'     => array( 'application/json' => new stdClass() ),
								),
							),
						),
					),
				),
			),
			'problems' => array(),
		);
	}
}

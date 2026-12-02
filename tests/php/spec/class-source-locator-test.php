<?php
/**
 * Tests for finding the code a route callback belongs to.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Spec\Source_Locator;
use Clavis\Tests\Fixtures\Plugin\Controller;
use WP_REST_Posts_Controller;
use WP_UnitTestCase;

/**
 * A callback belongs to WordPress, a plugin, a must-use plugin or a theme, named from its headers.
 *
 * @covers \Clavis\Spec\Source_Locator
 */
final class Source_Locator_Test extends WP_UnitTestCase {

	private const FIXTURES = __DIR__ . '/../fixtures/sources';

	/**
	 * Loads the fixture plugins and theme. Data providers run before the class is set up.
	 */
	private static function load_fixtures(): void {
		require_once __DIR__ . '/../fixtures/sources/plugins/fixture-plugin/fixture-plugin.php';
		require_once __DIR__ . '/../fixtures/sources/plugins/single-file.php';
		require_once __DIR__ . '/../fixtures/sources/plugins/no-header/no-header.php';
		require_once __DIR__ . '/../fixtures/sources/mu-plugins/fixture-mu.php';
		require_once __DIR__ . '/../fixtures/sources/themes/fixture-theme/functions.php';
		require_once __DIR__ . '/../fixtures/sources/elsewhere/outside.php';
	}

	/**
	 * Callbacks of every shape, and where they belong.
	 *
	 * @dataProvider callbacks
	 *
	 * @param mixed                                           $callback Route callback.
	 * @param array{type: string, slug: string, name: string} $expected Its source.
	 */
	public function test_finds_where_a_callback_belongs( $callback, array $expected ): void {
		$this->assertSame( $expected, $this->fixture_locator()->locate( $callback ) );
	}

	/**
	 * Callbacks, and the source of each.
	 *
	 * @return array<string, array{0: mixed, 1: array{type: string, slug: string, name: string}}>
	 */
	public static function callbacks(): array {
		self::load_fixtures();

		$plugin = array(
			'type' => 'plugin',
			'slug' => 'fixture-plugin',
			'name' => 'Fixture Plugin',
		);

		return array(
			'a function'                     => array( 'Clavis\Tests\Fixtures\Plugin\callback', $plugin ),
			'a closure'                      => array( \Clavis\Tests\Fixtures\Plugin\closure(), $plugin ),
			'a method of a plugin object'    => array( array( new Controller(), 'get_item_schema' ), $plugin ),
			'a method it inherits from core' => array( array( new Controller(), 'get_items' ), $plugin ),
			'a first-class callable'         => array( ( new Controller() )->get_items( ... ), $plugin ),
			'a static method string'         => array( Controller::class . '::get_items', $plugin ),
			'a class and method pair'        => array( array( Controller::class, 'get_items' ), $plugin ),
			'a plugin with no folder'        => array(
				'Clavis\Tests\Fixtures\Single\callback',
				array(
					'type' => 'plugin',
					'slug' => 'single-file.php',
					'name' => 'Single File',
				),
			),
			'a plugin with no header'        => array(
				'Clavis\Tests\Fixtures\No_Header\callback',
				array(
					'type' => 'plugin',
					'slug' => 'no-header',
					'name' => 'no-header',
				),
			),
			'a must-use plugin'              => array(
				'Clavis\Tests\Fixtures\Must_Use\callback',
				array(
					'type' => 'mu-plugin',
					'slug' => 'fixture-mu.php',
					'name' => 'Fixture MU',
				),
			),
			'a theme'                        => array(
				'Clavis\Tests\Fixtures\Theme\callback',
				array(
					'type' => 'theme',
					'slug' => 'fixture-theme',
					'name' => 'Fixture Theme',
				),
			),
		);
	}

	/**
	 * Callbacks with no file in a known place.
	 *
	 * @dataProvider unknown
	 *
	 * @param mixed $callback Route callback.
	 */
	public function test_knows_nothing_of_other_callbacks( $callback ): void {
		$this->assertNull( $this->fixture_locator()->locate( $callback ) );
	}

	/**
	 * Callbacks with no source.
	 *
	 * @return array<string, array{0: mixed}>
	 */
	public static function unknown(): array {
		self::load_fixtures();

		return array(
			'code outside every root' => array( 'Clavis\Tests\Fixtures\Elsewhere\callback' ),
			'a PHP function'          => array( 'strlen' ),
			'a missing function'      => array( 'clavis_no_such_function' ),
			'a missing class'         => array( array( 'Clavis_No_Such_Class', 'get_items' ) ),
			'not a callback'          => array( 42 ),
		);
	}

	/**
	 * A symlinked plugin is found under the folder WordPress loaded it from.
	 */
	public function test_follows_symlinked_plugins_back(): void {
		$temp = trailingslashit( get_temp_dir() ) . uniqid( 'clavis-sources-' );
		$real = "$temp/elsewhere/linked-plugin";
		wp_mkdir_p( $real );
		wp_mkdir_p( "$temp/plugins" );
		// phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_file_put_contents -- Writes a throwaway fixture.
		file_put_contents( "$real/linked-plugin.php", "<?php\n/**\n * Plugin Name: Linked Plugin\n */\nfunction clavis_linked_plugin_callback() {}\n" );
		symlink( $real, "$temp/plugins/linked-plugin" ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.file_ops_symlink -- In the temp folder.
		require_once "$temp/plugins/linked-plugin/linked-plugin.php"; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.NotAbsolutePath -- The throwaway fixture, by its symlink.

		$locator = new Source_Locator(
			array( "$temp/plugins" => 'plugin' ),
			array( realpath( $real ) => "$temp/plugins/linked-plugin" )
		);

		$this->assertSame(
			array(
				'type' => 'plugin',
				'slug' => 'linked-plugin',
				'name' => 'Linked Plugin',
			),
			$locator->locate( 'clavis_linked_plugin_callback' )
		);
	}

	/**
	 * By default the roots are WordPress's own.
	 */
	public function test_knows_core_and_installed_plugins(): void {
		$locator = new Source_Locator();

		$this->assertSame(
			array(
				'type' => 'core',
				'slug' => 'wordpress',
				'name' => 'WordPress',
			),
			$locator->locate( array( new WP_REST_Posts_Controller( 'post' ), 'get_items' ) )
		);
		$this->assertSame(
			array(
				'type' => 'plugin',
				'slug' => 'clavis',
				'name' => 'Clavis – REST API Docs',
			),
			$locator->locate( 'Clavis\Plugin::boot' )
		);
	}

	/**
	 * A locator with the fixture roots.
	 */
	private function fixture_locator(): Source_Locator {
		return new Source_Locator(
			array(
				self::FIXTURES . '/plugins'    => 'plugin',
				self::FIXTURES . '/mu-plugins' => 'mu-plugin',
				self::FIXTURES . '/themes'     => 'theme',
			)
		);
	}
}

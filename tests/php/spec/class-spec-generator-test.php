<?php
/**
 * Tests for building the document of the current request.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Spec;

use Clavis\Settings\Settings;
use Clavis\Spec\Spec_Generator;
use WP_UnitTestCase;

/**
 * The document leaves out what the settings hide, and the `clavis_include_route` filter has the last word,
 * except for routes hidden from the REST index, which it never sees.
 *
 * @covers \Clavis\Spec\Spec_Generator
 */
final class Spec_Generator_Test extends WP_UnitTestCase {

	/**
	 * Registers a visible and a hidden route on a fresh REST server.
	 */
	public function set_up(): void {
		parent::set_up();

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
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
	 * A route in the index and one hidden from it.
	 */
	public function register_routes(): void {
		foreach ( array(
			'shown'    => true,
			'unlisted' => false,
		) as $name => $in_index ) {
			register_rest_route(
				'demo/v1',
				"/$name",
				array(
					'methods'             => 'GET',
					'callback'            => '__return_empty_array',
					'permission_callback' => '__return_true',
					'show_in_index'       => $in_index,
				)
			);
		}
	}

	/**
	 * Hidden namespaces and denied paths leave the document.
	 */
	public function test_leaves_out_what_the_settings_hide(): void {
		update_option(
			Settings::OPTION,
			array(
				'hidden_namespaces' => array( 'oembed/1.0' ),
				'denied_paths'      => array( 'wp/v2/users*' ),
			)
		);

		$paths = array_keys( $this->paths() );

		$this->assertSame( array(), preg_grep( '#^/(oembed/1\.0|wp/v2/users)#', $paths ) );
		$this->assertContains( '/wp/v2/posts', $paths );
		$this->assertContains( '/demo/v1/shown', $paths );
	}

	/**
	 * The filter hears each route with what the settings decided, and who the document is for.
	 */
	public function test_asks_the_filter_about_each_route(): void {
		update_option( Settings::OPTION, array( 'hidden_namespaces' => array( 'demo/v1' ) ) );
		$asked = array();
		add_filter(
			'clavis_include_route',
			static function ( bool $keep, string $route, array $data, string $audience ) use ( &$asked ): bool {
				$asked[ $route ] = array( $keep, $data['namespace'], $audience );
				return $keep;
			},
			10,
			4
		);

		$this->paths();

		$this->assertSame( array( false, 'demo/v1', 'private' ), $asked['/demo/v1/shown'] );
		$this->assertSame( array( true, 'wp/v2', 'private' ), $asked['/wp/v2/posts'] );
	}

	/**
	 * The filter can drop a route the settings keep, and bring back one they hide.
	 */
	public function test_lets_the_filter_decide(): void {
		update_option( Settings::OPTION, array( 'hidden_namespaces' => array( 'demo/v1' ) ) );
		add_filter( 'clavis_include_route', static fn ( bool $keep, string $route ): bool => '/wp/v2/posts' !== $route && ( $keep || '/demo/v1/shown' === $route ), 10, 2 );

		$paths = $this->paths();

		$this->assertArrayNotHasKey( '/wp/v2/posts', $paths );
		$this->assertArrayHasKey( '/demo/v1/shown', $paths );
	}

	/**
	 * Routes hidden from the REST index never come back.
	 */
	public function test_never_lists_routes_hidden_from_the_index(): void {
		add_filter( 'clavis_include_route', '__return_true' );

		$this->assertArrayNotHasKey( '/demo/v1/unlisted', $this->paths() );
	}

	/**
	 * The document's paths, as an administrator sees them.
	 *
	 * @return array<string, mixed>
	 */
	private function paths(): array {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		return ( new Spec_Generator() )->generate()['document']['paths'];
	}
}

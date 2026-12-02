<?php
/**
 * Tests for the OpenAPI document's REST route.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Rest;

use Clavis\Access\Capability;
use Clavis\Setup\Installer;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

/**
 * `GET clavis/v1/openapi` serves the signed-in user's document, whole, for one namespace or as an index,
 * to people who may see the docs.
 *
 * @covers \Clavis\Rest\Spec_Controller
 * @covers \Clavis\Spec\Spec_Generator
 */
final class Spec_Controller_Test extends WP_UnitTestCase {

	/**
	 * Installs Clavis on a fresh REST server.
	 */
	public function set_up(): void {
		parent::set_up();

		Installer::install();
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core's REST server: a fresh one per test.
	}

	/**
	 * Drops the server and restores roles from the rolled-back database.
	 */
	public function tear_down(): void {
		$GLOBALS['wp_rest_server'] = null; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Core's REST server: a fresh one per test.
		parent::tear_down();
		wp_cache_flush();
		wp_roles()->for_site();
	}

	/**
	 * Only people with the capability get the document.
	 *
	 * @dataProvider people
	 *
	 * @param string|null $role    Role of the signed-in user, or null when logged out.
	 * @param bool        $granted Whether the user is granted the capability on top of the role.
	 * @param int         $status  Expected HTTP status.
	 */
	public function test_serves_only_people_who_may_see_the_docs( ?string $role, bool $granted, int $status ): void {
		if ( null !== $role ) {
			$user = self::factory()->user->create_and_get( array( 'role' => $role ) );
			if ( $granted ) {
				$user->add_cap( Capability::VIEW_DOCS );
			}
			wp_set_current_user( $user->ID );
		}

		$this->assertSame( $status, $this->get()->get_status() );
	}

	/**
	 * People, and what they get.
	 *
	 * @return array<string, array{0: string|null, 1: bool, 2: int}>
	 */
	public static function people(): array {
		return array(
			'logged out'           => array( null, false, 401 ),
			'a subscriber'         => array( 'subscriber', false, 403 ),
			'an editor'            => array( 'editor', false, 403 ),
			'an administrator'     => array( 'administrator', false, 200 ),
			'an editor granted it' => array( 'editor', true, 200 ),
		);
	}

	/**
	 * The document describes this site, by its decoded name and REST URL.
	 */
	public function test_serves_the_document_of_the_site(): void {
		update_option( 'blogname', 'Example & Co' );
		$this->sign_in();

		$document = $this->get()->get_data();

		$this->assertSame( '3.1.0', $document['openapi'] );
		$this->assertSame( 'Example & Co', $document['info']['title'] );
		$this->assertSame( CLAVIS_VERSION, $document['info']['version'] );
		$this->assertSame( array( array( 'url' => untrailingslashit( rest_url() ) ) ), $document['servers'] );
		$this->assertArrayHasKey( '/wp/v2/posts', $document['paths'] );
		$this->assertArrayNotHasKey( '/clavis/v1/openapi', $document['paths'] );
	}

	/**
	 * One namespace has only its operations.
	 */
	public function test_serves_one_namespace(): void {
		$this->sign_in();

		$document   = $this->get( array( 'namespace' => 'oembed/1.0' ) )->get_data();
		$namespaces = array();

		foreach ( $document['paths'] as $item ) {
			foreach ( array_diff_key( $item, array( 'parameters' => true ) ) as $operation ) {
				$namespaces[] = $operation['x-wp-namespace'];
			}
		}

		$this->assertSame( array( array( 'name' => 'oembed/1.0' ) ), $document['tags'] );
		$this->assertSame( array( 'oembed/1.0' ), array_values( array_unique( $namespaces ) ) );
	}

	/**
	 * A namespace the document doesn't have is not found.
	 */
	public function test_doesnt_find_an_unknown_namespace(): void {
		$this->sign_in();

		$response = $this->get( array( 'namespace' => 'nothing/v1' ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'clavis_unknown_namespace', $response->get_data()['code'] );
	}

	/**
	 * The index lists namespaces and operations.
	 */
	public function test_serves_the_index(): void {
		$this->sign_in();

		$index = $this->get( array( 'view' => 'index' ) )->get_data();
		$posts = array_values(
			array_filter(
				$index['operations'],
				static fn ( array $operation ): bool => '/wp/v2/posts' === $operation['path'] && 'get' === $operation['method']
			)
		);

		$this->assertSame( array( 'title', 'namespaces', 'operations', 'problems' ), array_keys( $index ) );
		$this->assertContains( 'wp/v2', array_column( $index['namespaces'], 'name' ) );
		$this->assertSame( 'List posts', $posts[0]['summary'] );
	}

	/**
	 * An unknown view is refused.
	 */
	public function test_refuses_an_unknown_view(): void {
		$this->sign_in();

		$this->assertSame( 400, $this->get( array( 'view' => 'everything' ) )->get_status() );
	}

	/**
	 * Each user's document is built and kept apart.
	 */
	public function test_keeps_each_users_document_apart(): void {
		global $wpdb;

		$this->sign_in();
		$this->get();
		$this->sign_in();
		$this->get();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counts the stored copies.
		$copies = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_clavis_spec_' ) . '%' ) );

		$this->assertSame( 2, $copies );
	}

	/**
	 * The route itself stays out of the REST index.
	 */
	public function test_stays_out_of_the_rest_index(): void {
		$routes = rest_get_server()->get_data_for_routes( rest_get_server()->get_routes( 'clavis/v1' ) );

		$this->assertArrayNotHasKey( '/clavis/v1/openapi', $routes );
	}

	/**
	 * Signs in a new administrator.
	 */
	private function sign_in(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Requests the document.
	 *
	 * @param array<string, string> $params Query parameters.
	 */
	private function get( array $params = array() ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/clavis/v1/openapi' );
		$request->set_query_params( $params );

		return rest_get_server()->dispatch( $request );
	}
}

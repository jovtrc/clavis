<?php
/**
 * A controller that inherits its callbacks from core.
 *
 * @package Clavis
 */

namespace Clavis\Tests\Fixtures\Plugin;

/**
 * Keeps core's get_items(), so its callbacks are declared in wp-includes.
 */
final class Controller extends \WP_REST_Controller {

	/**
	 * The route schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'fixture',
			'type'       => 'object',
			'properties' => array(
				'id' => array( 'type' => 'integer' ),
			),
		);
	}

	/**
	 * A route schema callback that fails.
	 *
	 * @throws \RuntimeException Always.
	 */
	public function broken_schema(): void {
		throw new \RuntimeException( 'Broken schema.' );
	}
}

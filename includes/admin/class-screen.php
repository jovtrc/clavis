<?php
/**
 * The docs admin screen.
 *
 * @package Clavis
 */

namespace Clavis\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Tools → API Docs (`tools.php?page=clavis`), where the docs app mounts.
 */
final class Screen {

	public const SLUG = 'clavis';

	private const HANDLE = 'clavis-admin';

	/**
	 * Hooks the menu item.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
	}

	/**
	 * Adds the page under Tools, for people who may see the docs.
	 */
	public function add_page(): void {
		$hook = add_management_page(
			__( 'API Docs', 'clavis' ),
			__( 'API Docs', 'clavis' ),
			'clavis_view_docs',
			self::SLUG,
			array( $this, 'render' )
		);

		if ( $hook ) {
			add_action( "load-{$hook}", array( $this, 'load' ) );
		}
	}

	/**
	 * Loads the app's assets on this screen only.
	 */
	public function load(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueues the docs app and its styles, with the dependencies and version from its build.
	 */
	public function enqueue(): void {
		$asset = require plugin_dir_path( CLAVIS_FILE ) . 'build/admin.asset.php';

		wp_enqueue_script( self::HANDLE, plugins_url( 'build/admin.js', CLAVIS_FILE ), $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( self::HANDLE, 'clavis' );
		wp_enqueue_style( self::HANDLE, plugins_url( 'build/style-admin.css', CLAVIS_FILE ), array( 'wp-components' ), $asset['version'] );
	}

	/**
	 * Prints the app's mount point, with whether the user may change the settings.
	 */
	public function render(): void {
		printf(
			'<div id="clavis-admin" class="wrap" data-can-manage-settings="%s"></div>',
			current_user_can( 'manage_options' ) ? '1' : '0'
		);
	}
}

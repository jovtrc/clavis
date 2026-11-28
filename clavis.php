<?php
/**
 * Plugin Name:       Clavis – REST API Docs
 * Description:       Docs for your site's REST API: an OpenAPI 3.1 document, a docs screen, a request runner, and Postman and cURL exports.
 * Version:           0.1.0
 * Requires at least: 7.0
 * Requires PHP:      8.2
 * Author:            João Carvalho
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       clavis
 *
 * @package Clavis
 */

defined( 'ABSPATH' ) || exit;

define( 'CLAVIS_VERSION', '0.1.0' );
define( 'CLAVIS_FILE', __FILE__ );

require_once __DIR__ . '/vendor/autoload.php';

register_activation_hook( __FILE__, array( Clavis\Setup\Installer::class, 'install' ) );

add_action( 'plugins_loaded', array( Clavis\Plugin::class, 'boot' ) );

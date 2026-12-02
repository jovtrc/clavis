<?php
/**
 * Constants PHPStan can't see: WordPress and clavis.php define them at runtime.
 *
 * @package Clavis
 */

define( 'WPINC', 'wp-includes' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
define( 'CLAVIS_VERSION', '0.0.0' );
define( 'CLAVIS_FILE', dirname( __DIR__ ) . '/clavis.php' );

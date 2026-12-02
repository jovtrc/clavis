<?php
/**
 * The cache of built documents.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

use stdClass;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps each audience's built document as a transient, compressed. The key changes with
 * what the routes depend on, and the hooks that change routes clear every copy, so a stale
 * document is never served. Expiry is only a safety net, and nothing depends on a copy.
 */
final class Spec_Cache {

	/**
	 * Option counting how many times the copies were cleared.
	 */
	public const GENERATION_OPTION = 'clavis_spec_generation';

	/**
	 * Prefix of every name the cache stores.
	 */
	private const PREFIX = 'clavis_spec_';

	/**
	 * Hooks after which the routes may have changed.
	 */
	private const CHANGES = array(
		'activated_plugin',
		'deactivated_plugin',
		'upgrader_process_complete',
		'switch_theme',
		'add_option_clavis_settings',
		'update_option_clavis_settings',
	);

	/**
	 * Clears the copies when the routes may have changed.
	 */
	public function register(): void {
		foreach ( self::CHANGES as $hook ) {
			add_action( $hook, array( $this, 'clear' ) );
		}
	}

	/**
	 * An audience's built document: the stored copy, or a new one, then stored.
	 *
	 * @param string   $audience Who the document is for, such as `user-1`.
	 * @param callable $build    Builds the document, as an array.
	 * @return array<string, mixed>
	 */
	public function get( string $audience, callable $build ): array {
		$key    = $this->key( $audience );
		$stored = $this->read( $key );

		if ( null !== $stored ) {
			return $stored;
		}

		$built = $build();
		$this->write( $key, $built );

		return $built;
	}

	/**
	 * The transient name of an audience's copy, from all the routes depend on: the generation,
	 * the WordPress and Clavis versions, the locale, the theme and the active plugins.
	 *
	 * @param string $audience Who the document is for.
	 */
	public function key( string $audience ): string {
		global $wp_version;

		$parts = array(
			$audience,
			(int) get_option( self::GENERATION_OPTION, 0 ),
			$wp_version,
			CLAVIS_VERSION,
			determine_locale(),
			get_stylesheet(),
			get_template(),
			get_option( 'active_plugins', array() ),
			is_multisite() ? get_site_option( 'active_sitewide_plugins', array() ) : array(),
		);

		return self::PREFIX . md5( (string) wp_json_encode( $parts ) );
	}

	/**
	 * Leaves every copy behind: the next request builds again.
	 */
	public function clear(): void {
		update_option( self::GENERATION_OPTION, (int) get_option( self::GENERATION_OPTION, 0 ) + 1, false );
	}

	/**
	 * Deletes every copy this site stored in the database, for uninstall. An object cache lets them expire.
	 */
	public static function purge(): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transients can't be listed through the options API.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE option_name LIKE %s", '%' . $wpdb->esc_like( self::PREFIX ) . '%' ) );

		foreach ( $names as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * The stored copy, or null when there is none or it can't be read.
	 *
	 * @param string $key Transient name.
	 * @return array<string, mixed>|null
	 */
	private function read( string $key ): ?array {
		$stored = get_transient( $key );

		if ( ! is_string( $stored ) || ! str_starts_with( $stored, '1f8b' ) || ! ctype_xdigit( $stored ) || 1 === strlen( $stored ) % 2 ) {
			return null;
		}

		$json  = gzdecode( (string) hex2bin( $stored ) );
		$value = false === $json ? null : json_decode( $json );

		return $value instanceof stdClass ? (array) $this->arrays( $value ) : null;
	}

	/**
	 * Stores a copy as gzip in hexadecimal, which the options table takes as text.
	 *
	 * @param string               $key   Transient name.
	 * @param array<string, mixed> $built Built document.
	 */
	private function write( string $key, array $built ): void {
		$json       = wp_json_encode( $built, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
		$compressed = false === $json || ! function_exists( 'gzencode' ) ? false : gzencode( $json, 6 );

		if ( false !== $compressed ) {
			set_transient( $key, bin2hex( $compressed ), DAY_IN_SECONDS );
		}
	}

	/**
	 * Decoded JSON back to arrays. Empty objects stay objects, so they encode as `{}` again.
	 *
	 * @param mixed $value Decoded JSON.
	 * @return mixed
	 */
	private function arrays( mixed $value ): mixed {
		if ( $value instanceof stdClass ) {
			$properties = get_object_vars( $value );

			return array() === $properties ? $value : array_map( array( $this, 'arrays' ), $properties );
		}

		return is_array( $value ) ? array_map( array( $this, 'arrays' ), $value ) : $value;
	}
}

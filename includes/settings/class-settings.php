<?php
/**
 * Clavis's settings.
 *
 * @package Clavis
 */

namespace Clavis\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * One option, `clavis_settings`: the namespaces to hide, and the paths to allow or deny.
 * Registered with core so it's edited through `wp/v2/settings`, which asks for
 * `manage_options`, and cleaned on every save.
 */
final class Settings {

	/**
	 * The option's name.
	 */
	public const OPTION = 'clavis_settings';

	/**
	 * Its lists.
	 */
	private const LISTS = array( 'hidden_namespaces', 'allowed_paths', 'denied_paths' );

	/**
	 * Registers the setting, and keeps it out of autoload.
	 */
	public function register(): void {
		add_action( 'init', array( $this, 'register_setting' ) );
		add_filter( 'wp_default_autoload_value', array( $this, 'autoload' ), 10, 2 );
	}

	/**
	 * Registers the setting with core, for `wp/v2/settings`.
	 */
	public function register_setting(): void {
		$list = array(
			'type'  => 'array',
			'items' => array( 'type' => 'string' ),
		);

		register_setting(
			'clavis',
			self::OPTION,
			array(
				'type'              => 'object',
				'description'       => __( 'Routes the API docs leave out.', 'clavis' ),
				'sanitize_callback' => array( self::class, 'sanitize' ),
				'default'           => self::sanitize( array() ),
				'show_in_rest'      => array(
					'schema' => array(
						'type'                 => 'object',
						'properties'           => array(
							'hidden_namespaces' => array( 'description' => __( 'Namespaces to leave out, such as wp/v2.', 'clavis' ) ) + $list,
							'allowed_paths'     => array( 'description' => __( 'When there are any, only paths matching one of these patterns are kept, such as wp/v2/*.', 'clavis' ) ) + $list,
							'denied_paths'      => array( 'description' => __( 'Paths matching one of these patterns are left out, such as wp/v2/users*.', 'clavis' ) ) + $list,
						),
						'additionalProperties' => false,
					),
				),
			)
		);
	}

	/**
	 * The option is created with autoload off: only the docs read it.
	 *
	 * @param bool|null $autoload Autoload WordPress would choose.
	 * @param string    $option   Option name.
	 * @return bool|null
	 */
	public function autoload( $autoload, $option ) {
		return self::OPTION === $option ? false : $autoload;
	}

	/**
	 * The saved settings, cleaned.
	 *
	 * @return array{hidden_namespaces: string[], allowed_paths: string[], denied_paths: string[]}
	 */
	public static function get(): array {
		return self::sanitize( get_option( self::OPTION, array() ) );
	}

	/**
	 * Each list as unique, trimmed strings without tags or surrounding slashes; anything else dropped.
	 *
	 * @param mixed $value Settings to save.
	 * @return array{hidden_namespaces: string[], allowed_paths: string[], denied_paths: string[]}
	 */
	public static function sanitize( mixed $value ): array {
		$value  = is_array( $value ) ? $value : array();
		$result = array();

		foreach ( self::LISTS as $list ) {
			$items           = is_array( $value[ $list ] ?? null ) ? $value[ $list ] : array();
			$clean           = array_map( static fn ( $item ): string => is_string( $item ) ? trim( sanitize_text_field( $item ), ' /' ) : '', $items );
			$result[ $list ] = array_values( array_unique( array_filter( $clean, static fn ( string $item ): bool => '' !== $item ) ) );
		}

		return $result;
	}
}

<?php
/**
 * Finds the code a route callback belongs to.
 *
 * @package Clavis
 */

namespace Clavis\Spec;

defined( 'ABSPATH' ) || exit;

/**
 * Names WordPress, the plugin, the must-use plugin or the theme whose folder holds a callback's code:
 * the file of the callback's runtime class, or of its function.
 */
final class Source_Locator {

	private const CORE = array(
		'type' => 'core',
		'slug' => 'wordpress',
		'name' => 'WordPress',
	);

	private const HEADERS = array(
		'plugin'    => 'Plugin Name',
		'mu-plugin' => 'Plugin Name',
		'theme'     => 'Theme Name',
	);

	/**
	 * Folders, with a trailing slash, and the type of source in them; longest first.
	 *
	 * @var array<string, string>
	 */
	private array $roots = array();

	/**
	 * Real folders of symlinked plugins, and the folders WordPress loaded them from; longest first.
	 *
	 * @var array<string, string>
	 */
	private array $aliases = array();

	/**
	 * Sources already named, by folder.
	 *
	 * @var array<string, array{type: string, slug: string, name: string}>
	 */
	private array $found = array();

	/**
	 * Sets where sources are looked up; WordPress's own folders by default.
	 *
	 * @param array<string, string>|null $roots   Folder => `core`, `plugin`, `mu-plugin` or `theme`.
	 * @param array<string, string>|null $aliases Real folder of a symlinked plugin => folder it was loaded from.
	 */
	public function __construct( ?array $roots = null, ?array $aliases = null ) {
		foreach ( $roots ?? self::wordpress_roots() as $root => $type ) {
			$this->roots[ self::folder( $root ) ]               = $type;
			$this->roots[ self::folder( self::real( $root ) ) ] = $type;
		}

		foreach ( $aliases ?? self::wordpress_aliases() as $real => $alias ) {
			$this->aliases[ self::folder( $real ) ] = self::folder( $alias );
		}

		uksort( $this->roots, array( self::class, 'longest_first' ) );
		uksort( $this->aliases, array( self::class, 'longest_first' ) );
	}

	/**
	 * Where a callback's code comes from, or null when it's outside every folder.
	 *
	 * @param mixed $callback Route callback.
	 * @return array{type: string, slug: string, name: string}|null
	 */
	public function locate( mixed $callback ): ?array {
		$file = $this->file( $callback );

		return null === $file ? null : $this->source( $this->unalias( $file ) );
	}

	/**
	 * WordPress's folders for core, plugins, must-use plugins and the active theme.
	 *
	 * @return array<string, string>
	 */
	private static function wordpress_roots(): array {
		return array(
			ABSPATH . WPINC                    => 'core',
			ABSPATH . 'wp-admin'               => 'core',
			WP_PLUGIN_DIR                      => 'plugin',
			WPMU_PLUGIN_DIR                    => 'mu-plugin',
			get_theme_root( get_stylesheet() ) => 'theme',
			get_theme_root( get_template() )   => 'theme',
		);
	}

	/**
	 * The symlinked plugins WordPress registered.
	 *
	 * @return array<string, string>
	 */
	private static function wordpress_aliases(): array {
		global $wp_plugin_paths;

		return is_array( $wp_plugin_paths ) ? array_flip( $wp_plugin_paths ) : array();
	}

	/**
	 * A folder path, normalized, with a trailing slash.
	 *
	 * @param string $path Folder path.
	 */
	private static function folder( string $path ): string {
		return trailingslashit( wp_normalize_path( $path ) );
	}

	/**
	 * A path with its symlinks resolved, when it exists.
	 *
	 * @param string $path File or folder path.
	 */
	private static function real( string $path ): string {
		$real = realpath( $path );

		return false === $real ? $path : $real;
	}

	/**
	 * Sorts paths so the longest, most specific one matches first.
	 *
	 * @param string $a A path.
	 * @param string $b Another path.
	 */
	private static function longest_first( string $a, string $b ): int {
		return strlen( $b ) <=> strlen( $a );
	}

	/**
	 * The file of the callback's runtime class, or of its function.
	 *
	 * @param mixed $callback Route callback.
	 */
	private function file( mixed $callback ): ?string {
		try {
			$file = match ( true ) {
				$callback instanceof \Closure => $this->closure_file( $callback ),
				is_array( $callback ) && isset( $callback[0] ) => $this->class_file( $callback[0] ),
				is_string( $callback ) && str_contains( $callback, '::' ) => $this->class_file( strstr( $callback, '::', true ) ),
				is_string( $callback ) => ( new \ReflectionFunction( $callback ) )->getFileName(),
				is_object( $callback ) => $this->class_file( $callback ),
				default => false,
			};
		} catch ( \ReflectionException ) {
			return null;
		}

		return is_string( $file ) ? wp_normalize_path( $file ) : null;
	}

	/**
	 * The file of a class, or of an object's runtime class.
	 *
	 * @param mixed $class_or_object Class name or object.
	 * @throws \ReflectionException When the class doesn't exist.
	 */
	private function class_file( mixed $class_or_object ): string|false {
		if ( ! is_object( $class_or_object ) && ! is_string( $class_or_object ) ) {
			return false;
		}

		return ( new \ReflectionClass( $class_or_object ) )->getFileName();
	}

	/**
	 * The file of the object a closure is bound to, or else the closure's own file.
	 *
	 * @param \Closure $closure Closure callback.
	 */
	private function closure_file( \Closure $closure ): string|false {
		$function = new \ReflectionFunction( $closure );
		$object   = $function->getClosureThis();
		$file     = null === $object ? false : $this->class_file( $object );

		return false === $file ? $function->getFileName() : $file;
	}

	/**
	 * A file's path as WordPress loaded it, when it's in a symlinked plugin.
	 *
	 * @param string $file File path.
	 */
	private function unalias( string $file ): string {
		foreach ( $this->aliases as $real => $alias ) {
			if ( str_starts_with( $file, $real ) ) {
				return $alias . substr( $file, strlen( $real ) );
			}
		}

		return $file;
	}

	/**
	 * The source whose folder holds a file.
	 *
	 * @param string $file File path.
	 * @return array{type: string, slug: string, name: string}|null
	 */
	private function source( string $file ): ?array {
		foreach ( $this->roots as $root => $type ) {
			if ( ! str_starts_with( $file, $root ) ) {
				continue;
			}

			if ( 'core' === $type ) {
				return self::CORE;
			}

			$slug = explode( '/', substr( $file, strlen( $root ) ), 2 )[0];

			$this->found[ $root . $slug ] ??= array(
				'type' => $type,
				'slug' => $slug,
				'name' => $this->name( $root . $slug, $type ),
			);

			return $this->found[ $root . $slug ];
		}

		return null;
	}

	/**
	 * The name in a plugin's or theme's header, read as WordPress reads it; its folder or file name when there is none.
	 *
	 * @param string $path Folder or file of the plugin or theme.
	 * @param string $type Type of source.
	 */
	private function name( string $path, string $type ): string {
		foreach ( $this->header_files( $path, $type ) as $file ) {
			$name = is_file( $file ) ? get_file_data( $file, array( 'name' => self::HEADERS[ $type ] ) )['name'] : '';

			if ( '' !== $name ) {
				return $name;
			}
		}

		return basename( $path );
	}

	/**
	 * The files that may hold a plugin's or theme's header, the likeliest first.
	 *
	 * @param string $path Folder or file of the plugin or theme.
	 * @param string $type Type of source.
	 * @return string[]
	 */
	private function header_files( string $path, string $type ): array {
		if ( 'theme' === $type ) {
			return array( "$path/style.css" );
		}

		if ( ! is_dir( $path ) ) {
			return array( $path );
		}

		$files = glob( "$path/*.php" );

		return array_unique( array( "$path/" . basename( $path ) . '.php', ...( is_array( $files ) ? $files : array() ) ) );
	}
}

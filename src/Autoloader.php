<?php
/**
 * PSR-4 autoloader for 開発室 (kaihatsu-room) classes.
 *
 * Maps the KaihatsuRoom\ namespace prefix to this src/ directory.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom;

defined( 'ABSPATH' ) || exit;

/**
 * PSR-4 autoloader for the KaihatsuRoom namespace.
 */
class Autoloader {

	const PREFIX = 'KaihatsuRoom\\';

	/**
	 * Register the autoloader.
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Autoload a class using PSR-4 mapping.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function autoload( $class_name ) {
		$class_name = ltrim( (string) $class_name, '\\' );
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return;
		}

		$relative_class = substr( $class_name, strlen( self::PREFIX ) );
		$relative_path  = str_replace( '\\', '/', $relative_class ) . '.php';
		$file           = __DIR__ . '/' . $relative_path;

		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
}

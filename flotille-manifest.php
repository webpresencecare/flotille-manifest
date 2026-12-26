<?php
/**
 * Plugin Name:       Flotille Manifest - Directory and Pixel Wall
 * Plugin URI:        https://www.webpresencecare.com/plugins
 * Description:       A directory with your own entry types, fields and links, and a pixel wall where sponsors request an area for their logo.
 * Version:           0.3.7
 * Requires at least: 7.2
 * Requires PHP:      8.4
 * Author:            Patricia BT
 * Author URI:        https://patriciabt.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       flotille-manifest
 * Domain Path:       /languages
 * Update URI:        https://github.com/webpresencecare/flotille-manifest
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FLOTILLE_MANIFEST_VERSION', '0.3.7' );
define( 'FLOTILLE_MANIFEST_FILE', __FILE__ );
define( 'FLOTILLE_MANIFEST_DIR', __DIR__ );
define( 'FLOTILLE_MANIFEST_PATH', __DIR__ . '/' );
define( 'FLOTILLE_MANIFEST_URL', plugin_dir_url( __FILE__ ) );

/*
 * Classes: Flotille\Manifest\Some_Name in includes/class-some-name.php; the two parts in their folders,
 * Flotille\Manifest\Directory\Some_Name in includes/directory/class-some-name.php (interfaces: interface-*.php).
 */
spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		$name  = strtolower( str_replace( '_', '-', (string) array_pop( $parts ) ) );
		if ( count( $parts ) > 1 ) {
			return;
		}
		$folder = array() === $parts ? '' : strtolower( $parts[0] ) . '/';
		foreach ( array( 'class', 'interface' ) as $kind ) {
			$file = __DIR__ . '/includes/' . $folder . $kind . '-' . $name . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
				return;
			}
		}
	}
);

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ) );
register_activation_hook( __FILE__, array( Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Plugin::class, 'deactivate' ) );

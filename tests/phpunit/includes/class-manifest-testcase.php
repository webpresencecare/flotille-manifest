<?php
/**
 * Base class of the plugin's tests: helpers shared by the test files.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Settings;

/**
 * Shared helpers.
 */
abstract class Manifest_TestCase extends WP_UnitTestCase {

	/**
	 * Pretends the plugin is activated for the whole network (the test library loads it without activating it).
	 */
	protected function activate_for_network(): void {
		$file            = plugin_basename( FLOTILLE_MANIFEST_FILE );
		$active          = get_site_option( 'active_sitewide_plugins', array() );
		$active          = is_array( $active ) ? $active : array();
		$active[ $file ] = time();
		update_site_option( 'active_sitewide_plugins', $active );
	}

	/**
	 * Pretends the plugin is activated on the current site.
	 */
	protected function activate_here(): void {
		$active   = (array) get_option( 'active_plugins', array() );
		$active[] = plugin_basename( FLOTILLE_MANIFEST_FILE );
		update_option( 'active_plugins', array_values( array_unique( $active ) ) );
	}

	/**
	 * A user with a role (and super admin rights when asked).
	 */
	protected function user( string $role, bool $super = false ): int {
		$id = self::factory()->user->create( array( 'role' => $role ) );
		if ( $super ) {
			grant_super_admin( $id );
		}
		return $id;
	}

	/**
	 * Switches the parts on the current site (the parts' classes were booted when the tests started: Directory on by
	 * default; tests of the wall boot it themselves).
	 *
	 * @param bool $directory Directory on.
	 * @param bool $wall      Pixel Wall on.
	 */
	protected function parts( bool $directory, bool $wall ): void {
		Settings::update_site(
			array(
				'directory' => $directory,
				'wall'      => $wall,
			)
		);
	}
}

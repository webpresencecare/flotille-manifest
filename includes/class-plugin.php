<?php
/**
 * Start-up: hooks the shared parts (settings, blocks, REST, privacy, WP-CLI, updates) and the parts that run on the
 * site (Directory, Pixel Wall; Settings::part_on()).
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Boots the plugin.
 */
final class Plugin {

	/**
	 * Hooks everything (on plugins_loaded). Works on a single site and on a network.
	 *
	 * @return void
	 */
	public static function boot(): void {
		Blocks::init();
		Rest::init();
		Payments::init();
		// Privacy tools run even when a part is off: its data stays until deleted.
		Directory\Privacy::init();
		Wall\Privacy::init();
		// A deleted network site takes its two tables with it, whichever parts are on where the site is deleted.
		add_filter( 'wpmu_drop_tables', array( Directory\Install::class, 'drop_with_site' ), 10, 2 );
		if ( Settings::part_on( 'directory' ) ) {
			Directory\Part::boot();
		}
		if ( Settings::part_on( 'wall' ) ) {
			Wall\Part::boot();
		}
		if ( is_admin() ) {
			Admin::init();
			Menu::init();
		}
		Updater::init();
	}

	/**
	 * Activation: the parts' addresses appear on the next request (rewrite rules rebuilt), on every site of the network
	 * when activated for the whole network. Tables and roles are made on each site's first request (Directory\Part).
	 *
	 * @param bool $network_wide Whether the plugin is being activated for the whole network.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		self::on_each_site( (bool) $network_wide, static fn() => delete_option( 'rewrite_rules' ) );
	}

	/**
	 * Deactivation: the parts' addresses go on the next request, and the daily task stops.
	 *
	 * @param bool $network_wide Whether the plugin is being deactivated for the whole network.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ): void {
		self::on_each_site(
			(bool) $network_wide,
			static function (): void {
				delete_option( 'rewrite_rules' );
				Payments::unschedule();
			}
		);
	}

	/**
	 * Runs a task on the current site, or on every site of the network.
	 *
	 * @param bool     $network_wide Every site.
	 * @param callable $task         Task.
	 * @return void
	 */
	private static function on_each_site( bool $network_wide, callable $task ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			$task();
			return;
		}
		foreach ( get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			$task();
			restore_current_blog();
		}
	}
}

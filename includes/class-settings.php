<?php
/**
 * The plugin's own settings, for every way it can run:
 *
 * - Each site where the plugin is active keeps OPTION: which parts run on it (Directory, Pixel Wall) and whether
 *   uninstalling deletes its data. Each part keeps its own settings (Directory\Settings, Wall\Settings).
 * - Activated for the whole network, the network keeps NETWORK_OPTION: whether uninstalling deletes the data on every
 *   site. Parts stay a choice of each site.
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads, checks and saves the settings.
 *
 * @phpstan-type Values array{directory: bool, wall: bool, delete_data: bool}
 * @phpstan-type NetworkValues array{delete_data: bool}
 */
final class Settings {

	/** Each site's option. */
	public const OPTION = 'flotille_manifest_settings';

	/** The network's option (network-wide only). */
	public const NETWORK_OPTION = 'flotille_manifest_network';

	/** The parts, by key: Directory on at first activation, Pixel Wall off. */
	public const PARTS = array(
		'directory' => true,
		'wall'      => false,
	);

	/**
	 * Whether the plugin is activated for the whole network.
	 *
	 * @return bool
	 */
	public static function network_wide(): bool {
		if ( ! is_multisite() ) {
			return false;
		}
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active_for_network( plugin_basename( FLOTILLE_MANIFEST_FILE ) );
	}

	/**
	 * The network's settings.
	 *
	 * @return NetworkValues
	 */
	public static function network_values(): array {
		$stored = get_site_option( self::NETWORK_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array( 'delete_data' => self::flag( $stored, 'delete_data', false ) );
	}

	/**
	 * The current site's settings.
	 *
	 * @return Values
	 */
	public static function site_values(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'directory'   => self::flag( $stored, 'directory', self::PARTS['directory'] ),
			'wall'        => self::flag( $stored, 'wall', self::PARTS['wall'] ),
			'delete_data' => self::flag( $stored, 'delete_data', false ),
		);
	}

	/**
	 * Whether a part runs on the current site.
	 *
	 * @param string $part directory or wall.
	 * @return bool
	 */
	public static function part_on( string $part ): bool {
		$values = self::site_values();
		return 'wall' === $part ? $values['wall'] : ( 'directory' === $part && $values['directory'] );
	}

	/**
	 * Saves the network's settings (unknown keys are ignored).
	 *
	 * @param array<string, mixed> $changes New values.
	 * @return NetworkValues The saved values.
	 */
	public static function update_network( array $changes ): array {
		$values = array( 'delete_data' => self::flag( $changes, 'delete_data', self::network_values()['delete_data'] ) );
		update_site_option( self::NETWORK_OPTION, $values );
		return $values;
	}

	/**
	 * Saves the current site's settings (unknown keys are ignored). A part switched on gets its tables and addresses on
	 * the next request (Plugin::boot()).
	 *
	 * @param array<string, mixed> $changes New values.
	 * @return Values The saved values.
	 */
	public static function update_site( array $changes ): array {
		$before = self::site_values();
		$values = array(
			'directory'   => self::flag( $changes, 'directory', $before['directory'] ),
			'wall'        => self::flag( $changes, 'wall', $before['wall'] ),
			'delete_data' => self::flag( $changes, 'delete_data', $before['delete_data'] ),
		);
		// Loaded with every page (autoload): every request reads which parts run.
		update_option( self::OPTION, $values, true );
		if ( $values['directory'] !== $before['directory'] || $values['wall'] !== $before['wall'] ) {
			// The parts' addresses come and go with them: WordPress rebuilds its rewrite rules on the next request.
			delete_option( 'rewrite_rules' );
		}
		return $values;
	}

	/**
	 * A yes or no value from an array.
	 *
	 * @param array<mixed> $values   Values.
	 * @param string       $key      Key.
	 * @param bool         $fallback Value when the key is missing.
	 * @return bool
	 */
	private static function flag( array $values, string $key, bool $fallback ): bool {
		return array_key_exists( $key, $values ) ? (bool) filter_var( $values[ $key ], FILTER_VALIDATE_BOOLEAN ) : $fallback;
	}
}

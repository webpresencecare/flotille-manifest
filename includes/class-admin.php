<?php
/**
 * The settings screens (React, DataForm), reading and saving through the plugin's REST routes (Rest):
 *
 * - each site's Flotille Manifest, Settings (the plugin's own menu, Menu; core's Settings menu when both parts are
 *   off): one screen with a tab for the plugin (parts, data on uninstall) and one for each part that runs on the site
 *   (Directory, Pixel Wall);
 * - Network Admin, Settings, Flotille Manifest, when the plugin is activated for the whole network (data on every
 *   site on uninstall).
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Menu entries, pages and scripts.
 */
final class Admin {

	/** Page slug (the same on both screens). */
	public const PAGE = 'flotille-manifest';

	/** The site screen's address, relative to wp-admin (`&tab=directory` or `&tab=wall` opens a part's tab). */
	public const SETTINGS_PATH = 'admin.php?page=' . self::PAGE;

	/**
	 * Hook suffixes of the pages added, and their scope (site or network).
	 *
	 * @var array<string, string>
	 */
	private static array $hooks = array();

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'network_admin_menu', array( __CLASS__, 'network_menu' ) );
		add_action( 'admin_menu', array( __CLASS__, 'site_menu' ) );
		add_filter( 'network_admin_plugin_action_links_' . plugin_basename( FLOTILLE_MANIFEST_FILE ), array( __CLASS__, 'network_action_links' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FLOTILLE_MANIFEST_FILE ), array( __CLASS__, 'site_action_links' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * A settings screen's address.
	 *
	 * @param string $scope site or network.
	 * @return string
	 */
	public static function url( string $scope = 'site' ): string {
		return 'network' === $scope
			? network_admin_url( 'settings.php?page=' . self::PAGE )
			: admin_url( self::SETTINGS_PATH );
	}

	/**
	 * Network Admin, Settings, when the plugin runs network-wide.
	 *
	 * @return void
	 */
	public static function network_menu(): void {
		if ( Settings::network_wide() ) {
			self::add( 'settings.php', 'manage_network_options', 'network' );
		}
	}

	/**
	 * The site's screen: last item of the Flotille Manifest menu (Menu), or under core's Settings when both parts are
	 * off.
	 *
	 * @return void
	 */
	public static function site_menu(): void {
		self::add( Menu::parent(), 'manage_options', 'site' );
	}

	/**
	 * Adds one page.
	 *
	 * @param string $parent_menu Parent menu.
	 * @param string $capability  Capability.
	 * @param string $scope       site or network.
	 * @return void
	 */
	private static function add( string $parent_menu, string $capability, string $scope ): void {
		// The plugin's name is not translated (only the words after " - " in its Plugin Name header are). In its own menu
		// the item is "Settings"; under core's Settings or Network Admin's, it carries the plugin's name.
		$own  = ! in_array( $parent_menu, array( 'options-general.php', 'settings.php' ), true );
		$hook = add_submenu_page( $parent_menu, 'Flotille Manifest', $own ? __( 'Settings', 'flotille-manifest' ) : 'Flotille Manifest', $capability, self::PAGE, array( __CLASS__, 'render' ) );
		if ( is_string( $hook ) ) {
			self::$hooks[ $hook ] = $scope;
		}
	}

	/**
	 * A Settings link on the network's Plugins screen.
	 *
	 * @param array<int|string, string> $links Links.
	 * @return array<int|string, string>
	 */
	public static function network_action_links( $links ): array {
		$links = (array) $links;
		if ( Settings::network_wide() && current_user_can( 'manage_network_options' ) ) {
			array_unshift( $links, self::link( 'network' ) );
		}
		return $links;
	}

	/**
	 * A Settings link on a site's Plugins screen.
	 *
	 * @param array<int|string, string> $links Links.
	 * @return array<int|string, string>
	 */
	public static function site_action_links( $links ): array {
		$links = (array) $links;
		if ( current_user_can( 'manage_options' ) ) {
			array_unshift( $links, self::link( 'site' ) );
		}
		return $links;
	}

	/**
	 * A Settings link.
	 *
	 * @param string $scope site or network.
	 * @return string
	 */
	private static function link( string $scope ): string {
		return sprintf( '<a href="%1$s">%2$s</a>', esc_url( self::url( $scope ) ), esc_html__( 'Settings', 'flotille-manifest' ) );
	}

	/**
	 * The page: a heading and the root the React screen fills.
	 *
	 * @return void
	 */
	public static function render(): void {
		echo '<div class="wrap"><h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		echo '<div id="flotille-manifest-settings"><noscript><p>' . esc_html__( 'This screen needs JavaScript.', 'flotille-manifest' ) . '</p></noscript></div></div>';
	}

	/**
	 * Loads the screen's script and styles on its pages only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public static function enqueue( $hook_suffix ): void {
		$scope = self::$hooks[ (string) $hook_suffix ] ?? '';
		if ( '' === $scope ) {
			return;
		}
		$asset = self::asset( 'settings' );
		wp_enqueue_script( 'flotille-manifest-settings', plugins_url( 'build/admin/settings.js', FLOTILLE_MANIFEST_FILE ), $asset['dependencies'], $asset['version'], array( 'in_footer' => true ) );
		wp_set_script_translations( 'flotille-manifest-settings', 'flotille-manifest', FLOTILLE_MANIFEST_DIR . '/languages' );
		wp_add_inline_script(
			'flotille-manifest-settings',
			'window.flotilleManifestSettings = ' . wp_json_encode(
				array(
					'scope'       => $scope,
					'networkWide' => Settings::network_wide(),
				)
			) . ';',
			'before'
		);
		if ( is_readable( FLOTILLE_MANIFEST_DIR . '/build/admin/settings.css' ) ) {
			wp_enqueue_style( 'flotille-manifest-settings', plugins_url( 'build/admin/settings.css', FLOTILLE_MANIFEST_FILE ), array( 'wp-components' ), $asset['version'] );
		}
	}

	/**
	 * Dependencies and version of a built admin script (build/admin/<name>.asset.php).
	 *
	 * @param string $name Entry name.
	 * @return array{dependencies: array<int, non-falsy-string>, version: string}
	 */
	public static function asset( string $name ): array {
		$file  = FLOTILLE_MANIFEST_DIR . '/build/admin/' . $name . '.asset.php';
		$asset = is_readable( $file ) ? require $file : array();
		return array(
			'dependencies' => is_array( $asset ) && isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? array_values( array_filter( array_map( 'strval', $asset['dependencies'] ) ) ) : array(),
			'version'      => is_array( $asset ) && isset( $asset['version'] ) ? (string) $asset['version'] : FLOTILLE_MANIFEST_VERSION,
		);
	}
}

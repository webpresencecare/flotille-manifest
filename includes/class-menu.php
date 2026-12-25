<?php
/**
 * One "Flotille Manifest" menu in the site's admin, holding both parts and the settings:
 *
 * - With the Directory on, the menu is the entry post type's own (its list is the first item, so members, editors and
 *   administrators all reach it); the Pixel Wall's screens and the settings are added under it.
 * - With only the Pixel Wall on, the wall's overview is the menu.
 * - With both parts off, the settings stay under core's Settings menu.
 *
 * Items keep their own capabilities; WordPress shows each person the items they may open.
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The menu's parent and the order of its items.
 */
final class Menu {

	/** The menu's name (the plugin's name: not translated). */
	public const TITLE = 'Flotille Manifest';

	/** The menu's icon (a core icon name). */
	public const ICON = 'core/category';

	/** The menu's position (core: below Comments). */
	public const POSITION = 26;

	/** The entry list's address, the menu when the Directory runs. */
	public const DIRECTORY = 'edit.php?post_type=flotille_mani_entry';

	/** The wall overview's page slug, the menu when only the Pixel Wall runs. */
	public const WALL = 'flotille-manifest-wall';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		// After every part (default priority) and after the members' menu clean-up (999).
		add_action( 'admin_menu', array( __CLASS__, 'order' ), 1000 );
		add_filter( 'parent_file', array( __CLASS__, 'parent_file' ) );
		add_filter( 'submenu_file', array( __CLASS__, 'submenu_file' ) );
	}

	/** The plugin's own screens (`page=` slugs), reached from the menu or from links such as `admin.php?page=…`. */
	private const PAGES = array( Admin::PAGE, self::WALL, 'flotille-manifest-featured', 'flotille-manifest-types-fields', 'flotille-manifest-review' );

	/**
	 * The plugin's screen being shown (its `page=` slug), or an empty string.
	 *
	 * @return string
	 */
	private static function own_page(): string {
		global $plugin_page;
		// Network Admin's screen has the same slug and stays under its own Settings menu.
		if ( is_network_admin() ) {
			return '';
		}
		return is_string( $plugin_page ) && in_array( $plugin_page, self::PAGES, true ) ? $plugin_page : '';
	}

	/**
	 * Opens the plugin's menu on its screens, whatever address led there.
	 *
	 * @param string $parent_file Current menu.
	 * @return string
	 */
	public static function parent_file( $parent_file ) {
		return '' !== self::own_page() && 'options-general.php' !== self::parent() ? self::parent() : $parent_file;
	}

	/**
	 * Highlights the screen's own item (core finds it only when the address is the menu's own).
	 *
	 * @param string|null $submenu_file Current item.
	 * @return string|null
	 */
	public static function submenu_file( $submenu_file ) {
		$page = self::own_page();
		return '' !== $page ? $page : $submenu_file;
	}

	/**
	 * The menu's slug: the entry list, the wall overview, or core's Settings menu when both parts are off.
	 *
	 * @return string
	 */
	public static function parent(): string {
		if ( Settings::part_on( 'directory' ) ) {
			return self::DIRECTORY;
		}
		return Settings::part_on( 'wall' ) ? self::WALL : 'options-general.php';
	}

	/**
	 * The items, in order, by the start of their address (`&amp;` as core writes it in taxonomy items).
	 *
	 * @return array<int, string>
	 */
	public static function sequence(): array {
		return array(
			self::DIRECTORY,
			'post-new.php?post_type=flotille_mani_entry',
			'flotille-manifest-featured',
			'flotille-manifest-types-fields',
			'flotille-manifest-review',
			'edit.php?post_status=pending&post_type=flotille_mani_entry',
			'edit-tags.php?taxonomy=flotille_manifest_tag',
			self::WALL,
			'edit.php?post_type=flotille_mani_spot',
			'edit.php?post_type=flotille_mani_req',
			'edit-tags.php?taxonomy=flotille_manifest_wall_cat',
		);
	}

	/**
	 * Puts the menu's items in order: the Directory's, then the Pixel Wall's, then any other plugin's, the settings
	 * last.
	 *
	 * @return void
	 */
	public static function order(): void {
		global $submenu;
		$parent = self::parent();
		if ( 'options-general.php' === $parent || empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
			return;
		}
		ksort( $submenu[ $parent ] );
		$items  = array_values( $submenu[ $parent ] );
		$sorted = array();
		foreach ( self::sequence() as $start ) {
			foreach ( $items as $i => $item ) {
				if ( str_starts_with( html_entity_decode( (string) ( $item[2] ?? '' ) ), $start ) ) {
					$sorted[] = $item;
					unset( $items[ $i ] );
					break;
				}
			}
		}
		$settings = array();
		foreach ( $items as $i => $item ) {
			if ( Admin::PAGE === ( $item[2] ?? '' ) ) {
				$settings[] = $item;
				unset( $items[ $i ] );
			}
		}
		$sorted = array_merge( $sorted, array_values( $items ), $settings );
		// Keys are positions: renumber in steps of 5, like core.
		$submenu[ $parent ] = array_combine( range( 5, 5 * count( $sorted ), 5 ), $sorted ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- ordering the plugin's own menu.
	}
}

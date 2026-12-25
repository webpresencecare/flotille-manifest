<?php
/**
 * One Flotille Manifest menu: its parent for the parts that run, the order of its items, the screen's own item.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Admin;
use Flotille\Manifest\Menu;

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- the menu reads core's menu globals: the tests set them.

/**
 * @covers \Flotille\Manifest\Menu
 */
class MenuTest extends Manifest_TestCase {

	public function tear_down(): void {
		global $submenu, $plugin_page;
		$submenu     = array();
		$plugin_page = null;
		$this->parts( true, false );
		parent::tear_down();
	}

	public function test_the_menu_follows_the_parts(): void {
		$this->parts( true, true );
		$this->assertSame( Menu::DIRECTORY, Menu::parent() );
		$this->parts( false, true );
		$this->assertSame( Menu::WALL, Menu::parent() );
		$this->parts( false, false );
		$this->assertSame( 'options-general.php', Menu::parent(), 'Both parts off: the settings stay under Settings.' );
	}

	public function test_items_in_order_others_before_the_settings(): void {
		global $submenu;
		$this->parts( true, true );
		$item    = static fn( string $slug ): array => array( $slug, 'read', $slug );
		$submenu = array(
			Menu::DIRECTORY => array(
				5  => $item( Menu::DIRECTORY ),
				10 => $item( 'post-new.php?post_type=flotille_mani_entry' ),
				15 => $item( 'edit-tags.php?taxonomy=flotille_manifest_tag&amp;post_type=flotille_mani_entry' ),
				16 => $item( Admin::PAGE ),
				17 => $item( 'flotille-manifest-types-fields' ),
				18 => $item( 'another-plugin' ),
				19 => $item( 'edit.php?post_type=flotille_mani_req' ),
				20 => $item( Menu::WALL ),
				21 => $item( 'flotille-manifest-featured' ),
			),
		);
		Menu::order();
		$this->assertSame(
			array(
				Menu::DIRECTORY,
				'post-new.php?post_type=flotille_mani_entry',
				'flotille-manifest-featured',
				'flotille-manifest-types-fields',
				'edit-tags.php?taxonomy=flotille_manifest_tag&amp;post_type=flotille_mani_entry',
				Menu::WALL,
				'edit.php?post_type=flotille_mani_req',
				'another-plugin',
				Admin::PAGE,
			),
			array_column( array_values( $submenu[ Menu::DIRECTORY ] ), 2 )
		);
		$this->assertSame( array( 5, 10, 15, 20, 25, 30, 35, 40, 45 ), array_keys( $submenu[ Menu::DIRECTORY ] ) );
	}

	public function test_the_screens_own_item_is_highlighted(): void {
		global $plugin_page;
		$plugin_page = Admin::PAGE;
		$this->assertSame( Menu::DIRECTORY, Menu::parent_file( 'admin.php' ) );
		$this->assertSame( Admin::PAGE, Menu::submenu_file( null ) );
		$plugin_page = 'another-plugin';
		$this->assertSame( 'admin.php', Menu::parent_file( 'admin.php' ) );
		$this->assertNull( Menu::submenu_file( null ) );
	}
}

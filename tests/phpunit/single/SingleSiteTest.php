<?php
/**
 * On a single site (no multisite): the site's settings for its administrators, no network screen; uninstall.
 * Run with phpunit-single.xml.dist.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Admin;
use Flotille\Manifest\Settings;
use Flotille\Manifest\Uninstall;

/**
 * @covers \Flotille\Manifest\Settings
 * @covers \Flotille\Manifest\Uninstall
 */
class SingleSiteTest extends WP_UnitTestCase {

	public function test_administrators_manage_the_sites_settings(): void {
		$this->assertFalse( is_multisite() );
		$this->assertFalse( Settings::network_wide() );
		$this->assertStringContainsString( 'admin.php?page=' . Admin::PAGE, Admin::url() );
		$this->assertTrue( post_type_exists( 'flotille_mani_entry' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, rest_do_request( new WP_REST_Request( 'GET', '/flotille-manifest/v1/settings' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/flotille-manifest/v1/network-settings' ) )->get_status(), 'No network: nobody manages network settings.' );
		Settings::update_site( array( 'wall' => true ) );
		$this->assertTrue( Settings::part_on( 'wall' ) );
	}

	public function test_uninstall_with_opt_in(): void {
		$id = self::factory()->post->create( array( 'post_type' => 'flotille_mani_entry' ) );
		Settings::update_site( array( 'delete_data' => true ) );
		Uninstall::run();
		$this->assertNull( get_post( $id ) );
		$this->assertFalse( get_option( Settings::OPTION ) );
	}
}

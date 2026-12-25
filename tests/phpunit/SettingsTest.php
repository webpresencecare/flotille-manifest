<?php
/**
 * The plugin's own settings: parts on or off, data on uninstall, for each site and for the network.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Settings;

/**
 * @covers \Flotille\Manifest\Settings
 */
class SettingsTest extends Manifest_TestCase {

	public function test_defaults_and_saving(): void {
		delete_option( Settings::OPTION );
		$this->assertTrue( Settings::part_on( 'directory' ) );
		$this->assertFalse( Settings::part_on( 'wall' ) );
		$this->assertFalse( Settings::part_on( 'other' ) );

		$saved = Settings::update_site(
			array(
				'wall'    => '1',
				'unknown' => true,
			)
		);
		$this->assertSame(
			array(
				'directory'   => true,
				'wall'        => true,
				'delete_data' => false,
			),
			$saved
		);
		$this->assertSame( $saved, get_option( Settings::OPTION ) );
		$this->assertTrue( Settings::part_on( 'wall' ) );
	}

	public function test_switching_a_part_rebuilds_the_addresses(): void {
		update_option( 'rewrite_rules', array( 'x' => 'y' ) );
		Settings::update_site( array( 'delete_data' => true ) );
		$this->assertNotFalse( get_option( 'rewrite_rules' ), 'Nothing else changes them.' );
		Settings::update_site( array( 'directory' => false ) );
		$this->assertFalse( get_option( 'rewrite_rules' ) );
	}

	public function test_network_values(): void {
		delete_site_option( Settings::NETWORK_OPTION );
		$this->assertSame( array( 'delete_data' => false ), Settings::network_values() );
		$this->assertSame( array( 'delete_data' => true ), Settings::update_network( array( 'delete_data' => 'yes' ) ) );
		$this->assertFalse( Settings::network_wide(), 'Not activated for the whole network in the tests.' );
		$this->activate_for_network();
		$this->assertTrue( Settings::network_wide() );
	}
}

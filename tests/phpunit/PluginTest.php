<?php
/**
 * Headers, constants and what the plugin registers.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Rest;
use Flotille\Manifest\Settings;

/**
 * @coversNothing
 */
class PluginTest extends Manifest_TestCase {

	/**
	 * The main file's headers.
	 *
	 * @return array<string, string>
	 */
	private function headers(): array {
		return get_file_data(
			FLOTILLE_MANIFEST_FILE,
			array(
				'Version'    => 'Version',
				'WP'         => 'Requires at least',
				'PHP'        => 'Requires PHP',
				'TextDomain' => 'Text Domain',
				'Network'    => 'Network',
				'UpdateURI'  => 'Update URI',
			)
		);
	}

	public function test_headers_match_the_constants_and_the_conventions(): void {
		$headers = $this->headers();
		$slug    = basename( FLOTILLE_MANIFEST_FILE, '.php' );
		$this->assertSame( FLOTILLE_MANIFEST_VERSION, $headers['Version'] );
		$this->assertSame( '7.2', $headers['WP'] );
		$this->assertSame( '8.4', $headers['PHP'] );
		$this->assertSame( $slug, $headers['TextDomain'] );
		$this->assertSame( 'https://github.com/webpresencecare/' . $slug, $headers['UpdateURI'], 'Always set, so wordpress.org never offers another plugin of the same name as an update.' );
	}

	public function test_site_by_site_without_network_header(): void {
		$this->assertSame( '', $this->headers()['Network'] );
	}

	public function test_version_is_the_same_in_package_json_and_readme(): void {
		$package = json_decode( (string) file_get_contents( FLOTILLE_MANIFEST_DIR . '/package.json' ), true );
		$this->assertIsArray( $package );
		$this->assertSame( FLOTILLE_MANIFEST_VERSION, $package['version'] );
		$this->assertMatchesRegularExpression( '/^Stable tag: ' . preg_quote( FLOTILLE_MANIFEST_VERSION, '/' ) . '$/m', (string) file_get_contents( FLOTILLE_MANIFEST_DIR . '/readme.txt' ) );
	}

	public function test_directory_runs_by_default_wall_does_not(): void {
		$this->assertSame(
			array(
				'directory'   => true,
				'wall'        => false,
				'delete_data' => false,
			),
			Settings::site_values()
		);
		$this->assertTrue( post_type_exists( 'flotille_mani_entry' ) );
		$this->assertFalse( post_type_exists( 'flotille_mani_spot' ) );
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'flotille-manifest/list' ) );
		$this->assertFalse( WP_Block_Type_Registry::get_instance()->is_registered( 'flotille-manifest/pixel-wall' ) );
	}

	public function test_registers_the_routes(): void {
		$this->assertArrayHasKey( '/' . Rest::REST_NAMESPACE . '/settings', rest_get_server()->get_routes() );
		$this->assertArrayHasKey( '/' . Rest::REST_NAMESPACE . '/network-settings', rest_get_server()->get_routes() );
		$this->assertArrayHasKey( '/' . Rest::REST_NAMESPACE . '/wall-settings', rest_get_server()->get_routes() );
		$this->assertArrayHasKey( '/' . Rest::REST_NAMESPACE . '/directory-settings', rest_get_server()->get_routes() );
	}
}

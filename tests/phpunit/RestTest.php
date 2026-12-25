<?php
/**
 * The settings routes: who may read and save them, and what they accept.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Settings;

/**
 * @covers \Flotille\Manifest\Rest
 */
class RestTest extends Manifest_TestCase {

	/**
	 * A REST request.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route after the namespace.
	 * @param array<string, mixed> $body   Parameters.
	 */
	private function call( string $method, string $route, array $body = array() ): WP_REST_Response {
		$request = new WP_REST_Request( $method, '/flotille-manifest/v1' . $route );
		foreach ( $body as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	public function test_site_route_for_site_administrators(): void {
		$this->assertSame( 401, $this->call( 'GET', '/settings' )->get_status() );
		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertSame( 403, $this->call( 'POST', '/settings', array( 'wall' => true ) )->get_status() );

		wp_set_current_user( $this->user( 'administrator' ) );
		$response = $this->call( 'POST', '/settings', array( 'wall' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['wall'] );
		$this->assertSame( 400, $this->call( 'POST', '/settings', array( 'wall' => 'perhaps' ) )->get_status() );
	}

	public function test_wall_route_only_while_the_wall_runs(): void {
		wp_set_current_user( $this->user( 'administrator' ) );
		$this->parts( true, false );
		$this->assertSame( 404, $this->call( 'GET', '/wall-settings' )->get_status() );

		$this->parts( true, true );
		$response = $this->call( 'GET', '/wall-settings' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 1000, $data['values']['canvas_w'] );
		$this->assertSame( 'featured', $data['logo'][0]['value'], 'The logo comes from the entry: its featured image by default.' );
		$this->assertSame( 'entry', $data['link'][0]['value'] );
		$this->assertArrayNotHasKey( 'providers', $data, 'No form plugins any more.' );

		$saved = $this->call(
			'POST',
			'/wall-settings',
			array(
				'canvas_w'   => 5000,
				'grid_color' => '#123abc',
				'link_field' => '<b>Site</b>',
			)
		)->get_data();
		$this->assertSame( 1000, $saved['values']['canvas_w'], 'At most 1000 px wide.' );
		$this->assertSame( '#123abc', $saved['values']['grid_color'] );
		$this->assertSame( 'bsiteb', $saved['values']['link_field'], 'A key, cleaned.' );
		$this->assertSame( 400, $this->call( 'POST', '/wall-settings', array( 'expiry_mode' => 'never' ) )->get_status() );
	}

	public function test_network_route_only_network_wide_and_for_network_administrators(): void {
		wp_set_current_user( $this->user( 'administrator', true ) );
		$this->assertSame( 404, $this->call( 'GET', '/network-settings' )->get_status() );
		$this->activate_for_network();
		$this->assertTrue( $this->call( 'POST', '/network-settings', array( 'delete_data' => true ) )->get_data()['delete_data'] );
		$this->assertTrue( Settings::network_values()['delete_data'] );

		wp_set_current_user( $this->user( 'administrator' ) );
		$this->assertSame( 403, $this->call( 'GET', '/network-settings' )->get_status() );
	}
}

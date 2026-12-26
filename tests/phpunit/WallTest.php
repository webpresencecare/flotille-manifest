<?php
/**
 * The Pixel Wall: geometry (snapping, bounds, collisions with the spacing buffer), placement states, settings,
 * members' requests (held area, or refused when it collides), and the wall block's markup for the Interactivity API.
 *
 * In the test database the Directory is on and the wall off when the plugin boots: these tests switch the wall on and
 * boot it themselves.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Wall\Geometry;
use Flotille\Manifest\Wall\Part;
use Flotille\Manifest\Wall\Post_Types;
use Flotille\Manifest\Wall\Requests;
use Flotille\Manifest\Wall\Settings;

/**
 * @covers \Flotille\Manifest\Wall\Geometry
 * @covers \Flotille\Manifest\Wall\Post_Types
 * @covers \Flotille\Manifest\Wall\Settings
 * @covers \Flotille\Manifest\Wall\Requests
 * @covers \Flotille\Manifest\Wall\Block
 */
class WallTest extends Manifest_TestCase {

	/** Whether the wall's classes were booted in this run (hooks are kept between tests). */
	private static bool $booted = false;

	public function set_up(): void {
		parent::set_up();
		$this->parts( true, true );
		if ( ! self::$booted ) {
			Part::boot();
			self::$booted = true;
		}
		if ( ! post_type_exists( Post_Types::PLACEMENT ) ) {
			Post_Types::register();
		}
		// The wall's blocks, as the plugin's Blocks registers them when the part is on.
		foreach ( Part::render_callbacks() as $name => $callback ) {
			if ( ! WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
				$folder = str_replace( 'flotille-manifest/', '', $name );
				register_block_type_from_metadata( FLOTILLE_MANIFEST_DIR . '/build/blocks/' . $folder, array( 'render_callback' => $callback ) );
			}
		}
		Settings::save(
			array(
				'canvas_w'        => 1000,
				'canvas_h'        => 600,
				'snap'            => 10,
				'buffer'          => 10,
				'min_w'           => 20,
				'min_h'           => 20,
				'price_per_pixel' => 2,
			)
		);
	}

	/**
	 * A placement with an area.
	 *
	 * @param string             $status Post status.
	 * @param array<string, int> $rect   Area.
	 * @param string             $end    End date, or empty.
	 */
	private function placement( string $status, array $rect, string $end = '' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => Post_Types::PLACEMENT,
				'post_status' => $status,
				'post_title'  => 'Sponsor ' . $status,
			)
		);
		update_post_meta( $id, Post_Types::META_X, $rect['x'] );
		update_post_meta( $id, Post_Types::META_Y, $rect['y'] );
		update_post_meta( $id, Post_Types::META_W, $rect['w'] );
		update_post_meta( $id, Post_Types::META_H, $rect['h'] );
		update_post_meta( $id, Post_Types::META_URL, 'https://example.org/' );
		if ( '' !== $end ) {
			update_post_meta( $id, Post_Types::META_END, $end );
		}
		return $id;
	}

	public function test_snapping_floors_to_the_grid(): void {
		$this->assertSame( 120, Geometry::snap( 129, 10 ) );
		$this->assertSame( 7, Geometry::snap( 7, 0 ) );
		$this->assertSame(
			array(
				'x' => 10,
				'y' => 20,
				'w' => 30,
				'h' => 40,
			),
			Geometry::snap_rect(
				array(
					'x' => 15,
					'y' => 29,
					'w' => 31,
					'h' => 40,
				),
				10
			)
		);
	}

	public function test_bounds_and_minimum_size(): void {
		$inside = array(
			'x' => 0,
			'y' => 0,
			'w' => 20,
			'h' => 20,
		);
		$this->assertTrue( Geometry::is_valid( $inside, 1000, 600, 20, 20 ) );
		$this->assertFalse( Geometry::is_valid( array_merge( $inside, array( 'w' => 10 ) ), 1000, 600, 20, 20 ) );
		$this->assertFalse( Geometry::is_valid( array_merge( $inside, array( 'x' => 990 ) ), 1000, 600, 20, 20 ) );
		$this->assertFalse( Geometry::is_valid( array_merge( $inside, array( 'y' => -10 ) ), 1000, 600, 20, 20 ) );
	}

	public function test_the_spacing_buffer_counts_as_taken(): void {
		$logo            = array(
			'x' => 100,
			'y' => 100,
			'w' => 100,
			'h' => 50,
		);
		$touching_buffer = array(
			'x' => 205,
			'y' => 100,
			'w' => 20,
			'h' => 20,
		);
		$past_buffer     = array_merge( $touching_buffer, array( 'x' => 210 ) );
		$this->assertTrue( Geometry::overlaps( $touching_buffer, $logo, 10 ) );
		$this->assertFalse( Geometry::overlaps( $past_buffer, $logo, 10 ) );
		$this->assertFalse( Geometry::overlaps( $touching_buffer, $logo, 0 ) );
		$this->assertTrue( Geometry::collides( $touching_buffer, array( $logo ), 10 ) );
	}

	public function test_placement_states_follow_status_and_end_date(): void {
		$area = array(
			'x' => 0,
			'y' => 0,
			'w' => 20,
			'h' => 20,
		);
		$this->assertSame( Post_Types::STATE_LIVE, Post_Types::placement_state( $this->placement( 'publish', $area ) ) );
		$this->assertSame( Post_Types::STATE_RESERVED, Post_Types::placement_state( $this->placement( 'pending', $area ) ) );
		$this->assertSame( Post_Types::STATE_HIDDEN, Post_Types::placement_state( $this->placement( 'draft', $area ) ) );
		$this->assertSame( Post_Types::STATE_EXPIRED, Post_Types::placement_state( $this->placement( 'publish', $area, '2000-01-01 00:00' ) ) );
		$this->assertSame( Post_Types::STATE_LIVE, Post_Types::placement_state( $this->placement( 'publish', $area, '2999-01-01' ) ) );
	}

	public function test_settings_are_checked_when_saved(): void {
		$saved = Settings::save(
			array(
				'canvas_w'        => 5000,
				'snap'            => 0,
				'grid_color'      => 'red',
				'expiry_mode'     => 'never',
				'price_per_pixel' => -3,
				'form_provider'   => 'fluent-forms',
				'currency'        => 'EUR',
				'logo_field'      => 'Not A Key!',
				'join_page'       => 999999,
				'reserved_label'  => 'Reserved',
			)
		);
		$this->assertSame( Settings::MAX_WIDTH, $saved['canvas_w'] );
		$this->assertSame( 1, $saved['snap'] );
		$this->assertSame( '#e6e6e6', $saved['grid_color'] );
		$this->assertSame( 'free', $saved['expiry_mode'] );
		$this->assertSame( 0.0, $saved['price_per_pixel'] );
		$this->assertArrayNotHasKey( 'form_provider', $saved, 'Requests come from members now: no form.' );
		$this->assertArrayNotHasKey( 'currency', $saved, 'Amounts use the store currency.' );
		$this->assertSame( 'notakey', $saved['logo_field'] );
		$this->assertSame( 'entry', $saved['link_field'] );
		$this->assertSame( 0, $saved['join_page'], 'Only a page.' );
		// Typing the default label back in means "the default", which follows the site language.
		$this->assertSame( '', $saved['reserved_label'] );
		$this->assertSame( 'Reserved', Settings::label( 'reserved_label' ) );
		$this->assertArrayNotHasKey( 'delete_data', $saved );
	}

	public function test_a_member_request_holds_its_area_and_a_colliding_one_is_refused(): void {
		$this->placement(
			'publish',
			array(
				'x' => 100,
				'y' => 100,
				'w' => 100,
				'h' => 50,
			)
		);
		$member = $this->user( 'subscriber' );
		$entry  = self::factory()->post->create(
			array(
				'post_type'   => 'flotille_mani_entry',
				'post_status' => 'publish',
				'post_author' => $member,
			)
		);
		$free   = Requests::create(
			$member,
			$entry,
			array(
				'x' => 500,
				'y' => 300,
				'w' => 55,
				'h' => 40,
			)
		);
		$this->assertIsInt( $free );
		$this->assertSame( '50', get_post_meta( $free, Post_Types::META_W, true ), 'Snapped to the grid.' );
		$this->assertContains( $free, wp_list_pluck( Post_Types::get_reserved_requests(), 'id' ) );

		// Another entry of the member (one open request per entry).
		$second = self::factory()->post->create(
			array(
				'post_type'   => 'flotille_mani_entry',
				'post_status' => 'publish',
				'post_author' => $member,
			)
		);
		$taken  = Requests::create(
			$member,
			$second,
			array(
				'x' => 150,
				'y' => 120,
				'w' => 40,
				'h' => 40,
			)
		);
		$this->assertWPError( $taken );
		$this->assertSame( 'flotille_manifest_wall_taken', $taken->get_error_code() );
	}

	public function test_the_wall_renders_logos_reserved_areas_and_its_store(): void {
		$this->placement(
			'publish',
			array(
				'x' => 100,
				'y' => 100,
				'w' => 100,
				'h' => 50,
			)
		);
		$this->placement(
			'pending',
			array(
				'x' => 400,
				'y' => 300,
				'w' => 100,
				'h' => 100,
			)
		);
		$html = do_blocks( '<!-- wp:flotille-manifest/pixel-wall /-->' );

		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'flotille-manifest-wall' ) ) );
		$this->assertSame( 'flotille-manifest/pixel-wall', $tags->get_attribute( 'data-wp-interactive' ) );
		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		$this->assertIsArray( $context );
		$this->assertSame( 1000, $context['canvasW'] );
		$this->assertFalse( $context['selectable'], 'A visitor only sees the sponsors.' );
		$this->assertStringContainsString( 'flotille-manifest-wall__invite', $html, 'And a line to sign in.' );
		$this->assertCount( 2, $context['occupied'] );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'flotille-manifest-wall__viewtabs' ) ) );
		$this->assertTrue( $tags->get_attribute( 'hidden' ), 'The view switch waits for the script.' );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'flotille-manifest-wall__tile' ) ) );
		$this->assertSame( 'a', strtolower( $tags->get_tag() ) );
		$this->assertSame( 'https://example.org/', $tags->get_attribute( 'href' ) );
		$this->assertSame( 'left:100px;top:100px;width:100px;height:50px', $tags->get_attribute( 'style' ) );

		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'flotille-manifest-wall__reserved' ) ) );
		$this->assertStringContainsString( 'left:400px', (string) $tags->get_attribute( 'style' ) );

		$this->assertStringNotContainsString( '<dialog', $html );
		$this->assertStringNotContainsString( 'flotille-manifest-wall__hint', $html );
	}

	public function test_the_request_box_names_the_order(): void {
		$request = self::factory()->post->create( array( 'post_type' => Post_Types::REQUEST ) );
		update_post_meta( $request, Post_Types::META_ORDER, 12 );
		$box = get_echo( array( \Flotille\Manifest\Wall\Admin::class, 'render_request_box' ), array( get_post( $request ) ) );
		$this->assertStringContainsString( '<th scope="row" style="width:30%">Order</th><td>FluentCart order #12</td>', $box );
	}

	public function test_the_placement_routes_need_the_capability_in_any_letter_case(): void {
		$id = $this->placement(
			'publish',
			array(
				'x' => 0,
				'y' => 0,
				'w' => 20,
				'h' => 20,
			)
		);
		update_post_meta( $id, Post_Types::META_PRICE_PAID, '120.00' );
		if ( false === has_filter( 'rest_request_before_callbacks', array( Post_Types::class, 'guard_rest' ) ) ) {
			add_filter( 'rest_request_before_callbacks', array( Post_Types::class, 'guard_rest' ), 10, 3 );
		}
		// A fresh REST server, so the placement routes exist.
		$GLOBALS['wp_rest_server'] = null;

		// WordPress matches routes in any letter case: every spelling must be refused to visitors.
		$routes = array(
			'/wp/v2/' . Post_Types::PLACEMENT,
			'/wp/v2/' . strtoupper( Post_Types::PLACEMENT ),
			'/wp/v2/Flotille_Mani_Spot',
			'/wp/v2/' . strtoupper( Post_Types::PLACEMENT ) . '/' . $id,
			'/WP/V2/flotille_MANI_spot/' . $id,
		);
		wp_set_current_user( 0 );
		foreach ( $routes as $route ) {
			$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );
			$this->assertSame( 401, $response->get_status(), $route );
			$this->assertStringNotContainsString( '120.00', (string) wp_json_encode( $response->get_data() ), $route );
		}

		// A request WordPress would answer with its own error (a bad parameter) is refused like any other: outsiders
		// are not told what was wrong with it.
		$bad = new WP_REST_Request( 'GET', '/wp/v2/' . Post_Types::PLACEMENT );
		$bad->set_query_params( array( 'per_page' => 'many' ) );
		$this->assertSame( 401, rest_do_request( $bad )->get_status() );
		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertSame( 403, rest_do_request( $bad )->get_status() );

		// The routes are real: an administrator reads the placement through the upper-case one.
		wp_set_current_user( $this->user( 'administrator', true ) );
		$this->assertSame( 400, rest_do_request( $bad )->get_status(), 'WordPress reports the bad parameter to those allowed in.' );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . strtoupper( Post_Types::PLACEMENT ) . '/' . $id ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $id, $response->get_data()['id'] );
		$GLOBALS['wp_rest_server'] = null;
	}
}

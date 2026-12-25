<?php
/**
 * The Pixel Wall for members: who may ask for an area (REST), the price rule (sponsor credit), approval (placement
 * from the entry), payment by hand, refund, expiry, release, and the wall offering the selection to members only.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Claims;
use Flotille\Manifest\Directory\Levels;
use Flotille\Manifest\Directory\Settings as Directory_Settings;
use Flotille\Manifest\Directory\Sponsors;
use Flotille\Manifest\Payments;
use Flotille\Manifest\Wall\Part;
use Flotille\Manifest\Wall\Post_Types;
use Flotille\Manifest\Wall\Requests;
use Flotille\Manifest\Wall\Settings;

/**
 * @covers \Flotille\Manifest\Wall\Requests
 * @covers \Flotille\Manifest\Wall\Block
 */
class WallMembersTest extends Manifest_TestCase {

	/** Whether the wall's classes were booted in this run (hooks are kept between tests). */
	private static bool $booted = false;

	/** A member. */
	private int $member = 0;

	/** Their published entry. */
	private int $entry = 0;

	public function set_up(): void {
		parent::set_up();
		$this->parts( true, true );
		if ( ! self::$booted ) {
			Part::boot();
			self::$booted = true;
			// The REST server may have been built by an earlier test, before the wall's route was hooked.
			$GLOBALS['wp_rest_server'] = null;
		}
		if ( ! post_type_exists( Post_Types::PLACEMENT ) ) {
			Post_Types::register();
		}
		foreach ( Part::render_callbacks() as $name => $callback ) {
			if ( ! WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
				register_block_type_from_metadata( FLOTILLE_MANIFEST_DIR . '/build/blocks/' . str_replace( 'flotille-manifest/', '', $name ), array( 'render_callback' => $callback ) );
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
				'price_per_pixel' => 0.5,
				'logo_field'      => 'featured',
				'link_field'      => 'entry',
			)
		);
		Directory_Settings::save(
			array(
				'sponsor_price' => 100,
				'period_months' => 12,
				'pay_days'      => 14,
			)
		);
		$this->member = $this->user( 'subscriber' );
		$this->entry  = self::factory()->post->create(
			array(
				'post_type'   => 'flotille_mani_entry',
				'post_status' => 'publish',
				'post_author' => $this->member,
				'post_title'  => 'Lallybroch',
			)
		);
	}

	/**
	 * A request of the member (asserted to succeed).
	 *
	 * @param array<string, int> $rect Area.
	 */
	private function ask( array $rect = array() ): int {
		$id = Requests::create(
			$this->member,
			$this->entry,
			array_merge(
				array(
					'x' => 500,
					'y' => 300,
					'w' => 40,
					'h' => 20,
				),
				$rect
			)
		);
		$this->assertIsInt( $id );
		return $id;
	}

	/**
	 * A REST request.
	 *
	 * @param array<string, int> $body Parameters.
	 */
	private function post( array $body ): WP_REST_Response {
		$request = new WP_REST_Request( 'POST', '/flotille-manifest/v1/wall/requests' );
		$request->set_body_params( $body );
		return rest_get_server()->dispatch( $request );
	}

	public function test_only_members_with_a_published_entry_may_ask(): void {
		$area = array(
			'x'     => 500,
			'y'     => 300,
			'w'     => 40,
			'h'     => 20,
			'entry' => $this->entry,
		);
		$this->assertSame( 401, $this->post( $area )->get_status() );

		wp_set_current_user( $this->user( 'subscriber' ) );
		$this->assertSame( 403, $this->post( $area )->get_status(), 'Signed in, but no entry.' );

		wp_set_current_user( $this->member );
		$other = self::factory()->post->create(
			array(
				'post_type'   => 'flotille_mani_entry',
				'post_status' => 'publish',
				'post_author' => $this->user( 'subscriber' ),
			)
		);
		$this->assertSame( 403, $this->post( array_merge( $area, array( 'entry' => $other ) ) )->get_status(), 'Not their entry.' );

		$response = $this->post( $area );
		$this->assertSame( 201, $response->get_status() );
		$id = $response->get_data()['id'];
		$this->assertSame( (string) $this->entry, get_post_meta( $id, Post_Types::META_ENTRY, true ) );
		$this->assertSame( (string) $this->member, get_post_meta( $id, Post_Types::META_USER, true ) );
		$this->assertSame( Post_Types::STATUS_RESERVED, Requests::status( $id ) );
		$this->assertSame( 409, $this->post( $area )->get_status(), 'The same area is taken now.' );
		$this->assertSame( 400, $this->post( array_merge( $area, array( 'x' => 990 ) ) )->get_status(), 'Outside the wall.' );
	}

	public function test_price_takes_off_the_sponsor_price_of_a_paid_sponsor(): void {
		$rect = array(
			'x' => 0,
			'y' => 0,
			'w' => 40,
			'h' => 20,
		);
		$this->assertSame( 400.0, Requests::price( $rect, $this->entry ), '800 pixels at 0.50.' );
		update_post_meta( $this->entry, Sponsors::UNTIL_META, time() + DAY_IN_SECONDS );
		$this->assertSame( 300.0, Requests::price( $rect, $this->entry ), 'Minus the 100 already paid.' );
		Directory_Settings::save( array( 'sponsor_price' => 1000 ) );
		$this->assertSame( 0.0, Requests::price( $rect, $this->entry ), 'Never below 0.' );
	}

	public function test_approval_makes_a_pending_placement_from_the_entry(): void {
		$logo = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $this->entry );
		set_post_thumbnail( $this->entry, $logo );
		$id        = $this->ask();
		$placement = Requests::approve( $id );
		$this->assertIsInt( $placement );
		$this->assertSame( 'pending', get_post_status( $placement ), 'It holds the area until paid.' );
		$this->assertSame( 'Lallybroch', get_the_title( $placement ) );
		$this->assertSame( $logo, (int) get_post_thumbnail_id( $placement ) );
		$this->assertSame( get_permalink( $this->entry ), get_post_meta( $placement, Post_Types::META_URL, true ) );
		$this->assertSame( Post_Types::STATUS_APPROVED, Requests::status( $id ) );
		$this->assertSame( '400', get_post_meta( $id, Post_Types::META_AMOUNT, true ) );
		$this->assertGreaterThan( time() + 13 * DAY_IN_SECONDS, (int) get_post_meta( $id, Post_Types::META_PAY_BY, true ) );
		$this->assertNotContains( $id, wp_list_pluck( Post_Types::get_reserved_requests(), 'id' ), 'The placement holds the area now.' );
		$this->assertCount( 1, Post_Types::occupied_rects() );
		$this->assertWPError( Requests::approve( $id ), 'Only once.' );
	}

	public function test_paid_by_hand_goes_live_and_makes_the_entry_a_sponsor_once(): void {
		$id        = $this->ask();
		$placement = Requests::approve( $id );
		$this->assertTrue( Requests::mark_paid( $id, 0 ) );
		$this->assertFalse( Requests::mark_paid( $id, 0 ), 'A second notice changes nothing.' );
		$this->assertSame( 'publish', get_post_status( $placement ) );
		$this->assertSame( Post_Types::STATE_LIVE, Post_Types::placement_state( $placement ) );
		$this->assertNotSame( '', get_post_meta( $placement, Post_Types::META_END, true ) );
		$this->assertSame( '400', get_post_meta( $placement, Post_Types::META_PRICE_PAID, true ) );
		$this->assertTrue( Levels::is_featured( $this->entry ) );
		$this->assertGreaterThan( time() + 360 * DAY_IN_SECONDS, Sponsors::until( $this->entry ) );

		Requests::unpay( $id, 77 );
		$this->assertSame( Post_Types::STATUS_PAID, Requests::status( $id ), 'An order that did not pay it changes nothing.' );
		$this->assertSame( 'publish', get_post_status( $placement ) );
	}

	/**
	 * A stand-in FluentCart order paying a wall request.
	 *
	 * @param int $request_id Request id.
	 * @param int $order_id   Order id.
	 */
	private function order( int $request_id, int $order_id ): object {
		return (object) array(
			'id'          => $order_id,
			'order_items' => array( array( 'object_id' => Payments::item_id( 'wall', $request_id ) ) ),
		);
	}

	public function test_paid_through_fluentcart_then_refunded(): void {
		$id        = $this->ask();
		$placement = Requests::approve( $id );
		Payments::on_created( array( 'order' => $this->order( $id, 88 ) ) );
		Payments::on_paid( array( 'order' => $this->order( $id, 88 ) ) );
		$this->assertSame( Post_Types::STATUS_PAID, Requests::status( $id ) );
		$this->assertSame( 88, Requests::paid_by( $id ) );
		$this->assertSame( 'publish', get_post_status( $placement ) );
		$this->assertTrue( Levels::is_featured( $this->entry ) );

		Payments::on_undone( array( 'order' => $this->order( $id, 88 ) ) );
		$this->assertSame( Post_Types::STATUS_REFUNDED, Requests::status( $id ) );
		$this->assertSame( 'draft', get_post_status( $placement ), 'Off the wall.' );
		$this->assertFalse( Levels::is_featured( $this->entry ), 'The sponsorship it brought goes.' );
		$this->assertSame( 0, Sponsors::until( $this->entry ) );
	}

	public function test_paid_by_hand_stays_when_an_old_order_is_cancelled(): void {
		$id        = $this->ask();
		$placement = Requests::approve( $id );
		Payments::on_created( array( 'order' => $this->order( $id, 88 ) ) );
		$this->assertTrue( Requests::mark_paid( $id, 0 ) );
		Payments::on_undone( array( 'order' => $this->order( $id, 88 ) ) );
		$this->assertSame( Post_Types::STATUS_PAID, Requests::status( $id ) );
		$this->assertSame( 'publish', get_post_status( $placement ) );
		$this->assertTrue( Levels::is_featured( $this->entry ) );
	}

	public function test_a_refund_keeps_a_later_sponsor_renewal(): void {
		$id = $this->ask();
		Requests::approve( $id );
		Payments::on_paid( array( 'order' => $this->order( $id, 88 ) ) );
		$wall_end = Sponsors::until( $this->entry );

		$renewal = Sponsors::request( $this->member, $this->entry );
		$this->assertIsInt( $renewal );
		$this->assertTrue( Claims::approve( $renewal, 1 ) );
		$this->assertTrue( Sponsors::mark_paid( $renewal, 0 ) );
		$renewed_end = Sponsors::until( $this->entry );
		$this->assertGreaterThan( $wall_end, $renewed_end );

		Payments::on_undone( array( 'order' => $this->order( $id, 88 ) ) );
		$this->assertSame( Post_Types::STATUS_REFUNDED, Requests::status( $id ) );
		$this->assertSame( $renewed_end, Sponsors::until( $this->entry ), 'The renewal paid later keeps its end.' );
		$this->assertTrue( Levels::is_featured( $this->entry ) );
	}

	public function test_a_payment_after_expiry_is_reported(): void {
		$id = $this->ask();
		Requests::approve( $id );
		update_post_meta( $id, Post_Types::META_PAY_BY, time() - 1 );
		Requests::daily();
		Payments::on_paid( array( 'order' => $this->order( $id, 99 ) ) );
		$this->assertSame( Post_Types::STATUS_EXPIRED, Requests::status( $id ), 'Nothing given silently.' );
		$this->assertSame( array( 99 ), Payments::unmatched( 'wall', $id ) );
	}

	public function test_one_open_request_per_entry(): void {
		$first = $this->ask();
		$again = Requests::create(
			$this->member,
			$this->entry,
			array(
				'x' => 100,
				'y' => 100,
				'w' => 40,
				'h' => 20,
			)
		);
		$this->assertWPError( $again, 'A reserved request counts.' );
		$this->assertSame( 409, $again->get_error_data()['status'] ?? 0 );
		$area = array(
			'x' => 100,
			'y' => 100,
			'w' => 40,
			'h' => 20,
		);
		Requests::approve( $first );
		$this->assertWPError( Requests::create( $this->member, $this->entry, $area ), 'An approved one too.' );
		Requests::release( $first );
		$this->assertIsInt( Requests::create( $this->member, $this->entry, $area ), 'Free again once released.' );
	}

	public function test_nothing_due_goes_live_at_approval(): void {
		Settings::save( array( 'price_per_pixel' => 0 ) );
		$id        = $this->ask();
		$placement = Requests::approve( $id );
		$this->assertSame( Post_Types::STATUS_PAID, Requests::status( $id ) );
		$this->assertSame( 'publish', get_post_status( $placement ) );
	}

	public function test_unpaid_approvals_expire_and_release_frees_the_area(): void {
		$late      = $this->ask();
		$placement = Requests::approve( $late );
		update_post_meta( $late, Post_Types::META_PAY_BY, time() - 1 );
		$this->assertFalse( Requests::payment( $late )['payable'], 'Too late to pay.' );
		Requests::daily();
		$this->assertSame( Post_Types::STATUS_EXPIRED, Requests::status( $late ) );
		$this->assertSame( 'draft', get_post_status( $placement ) );
		$this->assertSame( array(), Post_Types::occupied_rects(), 'The area is free.' );

		$waiting = $this->ask( array( 'x' => 100 ) );
		$this->assertTrue( Requests::release( $waiting ) );
		$this->assertSame( Post_Types::STATUS_RELEASED, Requests::status( $waiting ) );
		$this->assertFalse( Requests::release( $waiting ), 'Only once.' );
	}

	public function test_the_wall_offers_the_selection_to_members_with_their_entries(): void {
		wp_set_current_user( $this->member );
		$html = do_blocks( '<!-- wp:flotille-manifest/pixel-wall /-->' );
		$tags = new WP_HTML_Tag_Processor( $html );
		$this->assertTrue( $tags->next_tag( array( 'class_name' => 'flotille-manifest-wall' ) ) );
		$context = json_decode( (string) $tags->get_attribute( 'data-wp-context' ), true );
		$this->assertTrue( $context['selectable'] );
		$this->assertSame( $this->entry, $context['entry'] );
		$this->assertSame( 'Lallybroch', $context['entries'][0]['title'] );
		$this->assertStringContainsString( 'flotille-manifest-wall__confirm', $html );
		$this->assertStringNotContainsString( 'flotille-manifest-wall__invite', $html );
	}
}

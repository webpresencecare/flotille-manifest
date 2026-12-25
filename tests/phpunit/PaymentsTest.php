<?php
/**
 * Payments: item ids, the FluentCart custom item (price from the stored amount, refusals), orders recorded, paid
 * (idempotent), refunded or cancelled, checkout refusals, coupons; sponsor requests from asking to the end of the
 * period. FluentCart is not active in the tests: its hooks are called with stand-in orders shaped like FluentCart's.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Claims;
use Flotille\Manifest\Directory\Levels;
use Flotille\Manifest\Directory\Settings as Directory_Settings;
use Flotille\Manifest\Directory\Sponsors;
use Flotille\Manifest\Payments;

/**
 * @covers \Flotille\Manifest\Payments
 * @covers \Flotille\Manifest\Directory\Sponsors
 */
class PaymentsTest extends Manifest_TestCase {

	/** A member. */
	private int $member = 0;

	/** Their published entry. */
	private int $entry = 0;

	public function set_up(): void {
		parent::set_up();
		Directory_Settings::save(
			array(
				'sponsor_price' => 50,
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
				'post_title'  => 'Fraser Ridge',
			)
		);
	}

	/**
	 * An approved sponsor request of the member.
	 */
	private function approved(): int {
		$id = Sponsors::request( $this->member, $this->entry );
		$this->assertIsInt( $id );
		$this->assertTrue( Claims::approve( $id, 1 ) );
		return $id;
	}

	/**
	 * A stand-in FluentCart order holding one of our items.
	 *
	 * @param int $item_id  Our item id.
	 * @param int $order_id Order id.
	 */
	private function order( int $item_id, int $order_id = 77 ): object {
		return (object) array(
			'id'          => $order_id,
			'order_items' => array(
				array(
					'object_id'  => $item_id,
					'other_info' => array( 'is_custom' => true ),
				),
			),
		);
	}

	public function test_item_ids_round_trip_and_others_are_not_ours(): void {
		$this->assertSame(
			array(
				'kind' => 'wall',
				'id'   => 12,
			),
			Payments::parse( Payments::item_id( 'wall', 12 ) )
		);
		$this->assertSame( 'sponsor', Payments::parse( Payments::item_id( 'sponsor', 3 ) )['kind'] ?? '' );
		foreach ( array( 12, '12', 'abc', null, Payments::WALL_BASE, Payments::SPONSOR_BASE + Payments::RANGE ) as $other ) {
			$this->assertNull( Payments::parse( $other ) );
		}
		$this->assertSame( '', Payments::pay_url( 'wall', 12 ), 'No pay link without FluentCart.' );
		$this->assertSame( '1,250', Payments::amount_text( 1250 ) );
	}

	public function test_sponsor_request_rules(): void {
		$this->assertWPError( Sponsors::request( $this->user( 'subscriber' ), $this->entry ), 'Not their entry.' );
		$id = Sponsors::request( $this->member, $this->entry, 'Please' );
		$this->assertIsInt( $id );
		$this->assertWPError( Sponsors::request( $this->member, $this->entry ), 'One open request per entry.' );
		$this->assertSame( array( $id ), array_map( 'intval', wp_list_pluck( Claims::pending( 200, 'sponsor' ), 'id' ) ) );
		$this->assertSame( array(), Claims::pending(), 'Not a claim.' );
		$this->assertFalse( Claims::has_pending( $this->entry, $this->member ), 'Does not block a claim either.' );

		$request = new WP_REST_Request( 'POST', '/flotille-manifest/v1/sponsor-requests' );
		$request->set_body_params( array( 'entry' => $this->entry ) );
		$this->assertSame( 401, rest_get_server()->dispatch( $request )->get_status() );
	}

	public function test_custom_item_only_for_the_member_while_due(): void {
		$id      = $this->approved();
		$item_id = Payments::item_id( 'sponsor', $id );
		$args    = array(
			'item_id'   => $item_id,
			'quantity'  => 3,
			'is_custom' => true,
		);
		$this->assertNull( Payments::custom_item( null, $args ), 'A visitor gets nothing.' );

		wp_set_current_user( $this->member );
		$item = Payments::custom_item( null, $args );
		$this->assertIsObject( $item );
		$this->assertSame( $item_id, $item->object_id );
		$this->assertSame( $item_id, $item->post_id, 'A non-zero post id, for the "pay this order" link.' );
		$this->assertSame( 5000, $item->item_price, 'The stored amount, in cents.' );
		$this->assertSame( 1, $item->quantity );
		$this->assertSame( 'sponsor:' . $id, $item->other_info[ Payments::INFO_KEY ] );
		$this->assertSame( 'not ours', Payments::custom_item( 'not ours', array( 'item_id' => 42 ) ), 'Other items pass through.' );

		Payments::on_created( array( 'order' => $this->order( $item_id ) ) );
		$this->assertSame( 77, Sponsors::pay( $this->entry )['order'] );
		$this->assertNull( Payments::custom_item( null, $args ), 'One order per request.' );
		$this->assertTrue( Payments::skip_coupon( false, array( 'item' => array( 'object_id' => $item_id ) ) ) );
		$this->assertFalse( Payments::skip_coupon( false, array( 'item' => array( 'object_id' => 5 ) ) ) );
	}

	public function test_payment_records_of_no_entry_are_none(): void {
		// WordPress answers false, not an empty list, for an ID that is not a post's: nothing to walk through.
		$this->assertFalse( get_post_meta( 0, Sponsors::PAID_META, false ) );
		$this->assertNull( Sponsors::paid_record( 0, 1 ) );
		$this->assertNull( Sponsors::paid_meta_value( 0, 1 ) );
	}

	public function test_paid_once_then_refunded(): void {
		$id      = $this->approved();
		$item_id = Payments::item_id( 'sponsor', $id );
		Payments::on_paid( array( 'order' => $this->order( $item_id ) ) );
		$this->assertSame( Sponsors::STATUS_PAID, Claims::get( $id )->status );
		$this->assertTrue( Levels::is_featured( $this->entry ) );
		$until = Sponsors::until( $this->entry );
		$this->assertGreaterThan( time() + 360 * DAY_IN_SECONDS, $until );

		Payments::on_paid( array( 'order' => $this->order( $item_id ) ) );
		$this->assertSame( $until, Sponsors::until( $this->entry ), 'The safety-net notice adds nothing.' );

		Payments::on_undone( array( 'order' => $this->order( $item_id ) ) );
		$this->assertSame( Sponsors::STATUS_REFUNDED, Claims::get( $id )->status );
		$this->assertFalse( Levels::is_featured( $this->entry ) );
		$this->assertSame( 0, Sponsors::until( $this->entry ) );
	}

	public function test_a_second_period_extends_from_the_current_end(): void {
		$first = $this->approved();
		$this->assertTrue( Sponsors::mark_paid( $first, 0 ) );
		$end = Sponsors::until( $this->entry );
		$this->assertTrue( Sponsors::mark_paid( $this->approved(), 0 ) );
		$this->assertGreaterThan( $end + 360 * DAY_IN_SECONDS, Sponsors::until( $this->entry ) );
	}

	public function test_checkout_refuses_an_expired_approval(): void {
		$id      = $this->approved();
		$item_id = Payments::item_id( 'sponsor', $id );
		$cart    = (object) array( 'cart_data' => array( array( 'object_id' => $item_id ) ) );
		$this->assertSame( array(), Payments::validate_checkout( array(), array( 'cart' => $cart ) ) );

		update_post_meta( $this->entry, Sponsors::PAY_META, array_merge( Sponsors::pay( $this->entry ), array( 'pay_by' => time() - 1 ) ) );
		$errors = Payments::validate_checkout( array(), array( 'cart' => $cart ) );
		$this->assertArrayHasKey( 'flotille_manifest', $errors );
	}

	public function test_daily_expires_unpaid_approvals_and_ends_periods(): void {
		$id = $this->approved();
		update_post_meta( $this->entry, Sponsors::PAY_META, array_merge( Sponsors::pay( $this->entry ), array( 'pay_by' => time() - 1 ) ) );
		$other = self::factory()->post->create(
			array(
				'post_type'   => 'flotille_mani_entry',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $other, Sponsors::UNTIL_META, time() - 1 );
		Levels::set( $other, Levels::FEATURED );
		$hand = self::factory()->post->create(
			array(
				'post_type'   => 'flotille_mani_entry',
				'post_status' => 'publish',
			)
		);
		Levels::set( $hand, Levels::FEATURED );

		Sponsors::daily();
		$this->assertSame( Sponsors::STATUS_EXPIRED, Claims::get( $id )->status );
		$this->assertFalse( Levels::is_featured( $other ), 'The period is over.' );
		$this->assertTrue( Levels::is_featured( $hand ), 'Featured by hand: never touched.' );
	}

	public function test_nothing_to_pay_is_paid_at_approval(): void {
		Directory_Settings::save( array( 'sponsor_price' => 0 ) );
		$id = $this->approved();
		$this->assertSame( Sponsors::STATUS_PAID, Claims::get( $id )->status );
		$this->assertTrue( Sponsors::is_paid_sponsor( $this->entry ) );
	}

	public function test_the_same_order_may_be_retried_after_a_declined_card(): void {
		$id      = $this->approved();
		$item_id = Payments::item_id( 'sponsor', $id );
		Payments::on_created( array( 'order' => $this->order( $item_id ) ) );

		$retry = (object) array(
			'order_id'  => 77,
			'cart_data' => array( array( 'object_id' => $item_id ) ),
		);
		$this->assertSame( array(), Payments::validate_checkout( array(), array( 'cart' => $retry ) ), 'The order made first is tried again.' );
		$other = (object) array(
			'order_id'  => 0,
			'cart_data' => array( array( 'object_id' => $item_id ) ),
		);
		$this->assertArrayHasKey( 'flotille_manifest', Payments::validate_checkout( array(), array( 'cart' => $other ) ), 'A second order is refused.' );

		wp_set_current_user( $this->member );
		$pair = array( 'product', 'item' );
		$this->assertSame( $pair, Payments::payment_item( $pair, array( 'variation_id' => $item_id ) ), 'The receipt\'s "pay this order" link still works.' );
		$this->assertNull(
			Payments::custom_item(
				null,
				array(
					'item_id'   => $item_id,
					'is_custom' => true,
				)
			),
			'A second checkout link is refused.'
		);
	}

	public function test_paid_by_hand_stays_when_an_old_order_is_cancelled(): void {
		$id      = $this->approved();
		$item_id = Payments::item_id( 'sponsor', $id );
		Payments::on_created( array( 'order' => $this->order( $item_id ) ) );
		$this->assertTrue( Sponsors::mark_paid( $id, 0 ), 'Paid by bank transfer, marked by hand.' );
		$this->assertSame( 0, Payments::paid_by( 'sponsor', $id ) );

		Payments::on_undone( array( 'order' => $this->order( $item_id ) ) );
		$this->assertSame( Sponsors::STATUS_PAID, Claims::get( $id )->status, 'The stale order did not pay it.' );
		$this->assertTrue( Levels::is_featured( $this->entry ) );
	}

	public function test_a_refund_puts_back_only_its_own_end(): void {
		$first   = $this->approved();
		$item_id = Payments::item_id( 'sponsor', $first );
		Payments::on_paid( array( 'order' => $this->order( $item_id, 81 ) ) );
		$first_end = Sponsors::until( $this->entry );
		$second    = $this->approved();
		$this->assertTrue( Sponsors::mark_paid( $second, 0 ) );
		$second_end = Sponsors::until( $this->entry );
		$this->assertGreaterThan( $first_end, $second_end );

		Payments::on_undone( array( 'order' => $this->order( $item_id, 81 ) ) );
		$this->assertSame( Sponsors::STATUS_REFUNDED, Claims::get( $first )->status );
		$this->assertSame( $second_end, Sponsors::until( $this->entry ), 'The later renewal keeps its end.' );
		$this->assertTrue( Levels::is_featured( $this->entry ) );
	}

	public function test_a_payment_for_an_expired_request_is_reported_once(): void {
		$id = $this->approved();
		update_post_meta( $this->entry, Sponsors::PAY_META, array_merge( Sponsors::pay( $this->entry ), array( 'pay_by' => time() - 1 ) ) );
		Sponsors::daily();
		$this->assertSame( Sponsors::STATUS_EXPIRED, Claims::get( $id )->status );

		$fired = 0;
		$count = static function () use ( &$fired ): void {
			++$fired;
		};
		add_action( 'flotille_manifest_payment_unmatched', $count );
		$order = $this->order( Payments::item_id( 'sponsor', $id ), 90 );
		Payments::on_paid( array( 'order' => $order ) );
		Payments::on_paid( array( 'order' => $order ) );
		remove_action( 'flotille_manifest_payment_unmatched', $count );

		$this->assertSame( 1, $fired, 'Reported once, the safety-net notice included.' );
		$this->assertSame( array( 90 ), Payments::unmatched( 'sponsor', $id ) );
		$this->assertSame( Sponsors::STATUS_EXPIRED, Claims::get( $id )->status, 'Nothing given silently.' );

		$paid = $this->approved();
		Payments::on_paid( array( 'order' => $this->order( Payments::item_id( 'sponsor', $paid ), 91 ) ) );
		Payments::on_paid( array( 'order' => $this->order( Payments::item_id( 'sponsor', $paid ), 91 ) ) );
		$this->assertSame( array(), Payments::unmatched( 'sponsor', $paid ), 'A second notice of a payment that matched is not a problem.' );
	}
}

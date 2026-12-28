<?php
/**
 * Requests for an area of the wall, from members who own a published directory entry:
 *
 * - a member chooses an area and one of their entries: REST `flotille-manifest/v1/wall/requests` (create());
 *   the area is checked again here and reserved for everyone at once;
 * - a reviewer approves (approve()): a placement is made, pending (it holds the area), with the entry's logo, name and
 *   link; the amount due is the area's price, minus the sponsor price when the entry is a paid sponsor, never below 0;
 *   the member pays before the deadline (Payments), or the reviewer marks it paid; nothing due: live at once;
 * - paid (mark_paid()): the logo goes live until the end of the period, and the entry is a sponsor until then;
 * - a full refund or a cancelled order (unpay()) takes the logo off and puts the entry's sponsorship back as it was;
 * - daily(): approvals not paid in time expire, their area is freed.
 *
 * @package Flotille\Manifest\Wall
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Wall;

use Flotille\Manifest\Directory;
use Flotille\Manifest\Payments;
use Flotille\Manifest\Rest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Members' requests and their payment.
 */
class Requests {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * POST `flotille-manifest/v1/wall/requests`.
	 *
	 * @return void
	 */
	public static function register_route(): void {
		$integer = array(
			'type'     => 'integer',
			'required' => true,
		);
		register_rest_route(
			Rest::REST_NAMESPACE,
			'/wall/requests',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_create' ),
				'permission_callback' => array( __CLASS__, 'can_request' ),
				'args'                => array(
					'x'     => $integer,
					'y'     => $integer,
					'w'     => $integer,
					'h'     => $integer,
					'entry' => $integer,
				),
			)
		);
	}

	/**
	 * Permission callback: signed in, with at least one published entry of their own.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_request() {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( array() === self::member_entries( get_current_user_id() ) ) {
			return new WP_Error( 'flotille_manifest_wall_no_entry', __( 'You need a published directory entry of your own to choose an area.', 'flotille-manifest' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * REST: records a member's request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_create( WP_REST_Request $request ) {
		$id = self::create(
			get_current_user_id(),
			(int) $request->get_param( 'entry' ),
			array(
				'x' => (int) $request->get_param( 'x' ),
				'y' => (int) $request->get_param( 'y' ),
				'w' => (int) $request->get_param( 'w' ),
				'h' => (int) $request->get_param( 'h' ),
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return new WP_REST_Response(
			array(
				'id'   => $id,
				'rect' => self::rect( $id ),
			),
			201
		);
	}

	/**
	 * A member's published entries (id => title).
	 *
	 * @param int $user_id Member id.
	 * @return array<int, string>
	 */
	public static function member_entries( int $user_id ): array {
		if ( $user_id < 1 || ! Directory\Install::installed() ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => Directory\Post_Types::POST_TYPE,
				'post_status'    => 'publish',
				'author'         => $user_id,
				'fields'         => 'ids',
				'posts_per_page' => 50,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$out[ (int) $id ] = html_entity_decode( get_the_title( (int) $id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return $out;
	}

	/**
	 * Records a member's request for an area.
	 *
	 * @param int                $user_id  Member id.
	 * @param int                $entry_id One of their published entries.
	 * @param array<string, int> $rect     Area (snapped and checked here).
	 * @return int|WP_Error Request id.
	 */
	public static function create( int $user_id, int $entry_id, array $rect ) {
		if ( ! array_key_exists( $entry_id, self::member_entries( $user_id ) ) ) {
			return new WP_Error( 'flotille_manifest_wall_not_yours', __( 'Choose one of your own published entries.', 'flotille-manifest' ), array( 'status' => 403 ) );
		}
		$rect = Geometry::snap_rect(
			array(
				'x' => (int) ( $rect['x'] ?? 0 ),
				'y' => (int) ( $rect['y'] ?? 0 ),
				'w' => (int) ( $rect['w'] ?? 0 ),
				'h' => (int) ( $rect['h'] ?? 0 ),
			),
			(int) Settings::get( 'snap' )
		);
		$fits = Geometry::is_valid( $rect, (int) Settings::get( 'canvas_w' ), (int) Settings::get( 'canvas_h' ), (int) Settings::get( 'min_w' ), (int) Settings::get( 'min_h' ) );
		if ( ! $fits ) {
			return new WP_Error( 'flotille_manifest_wall_outside', __( 'That area is outside the wall or smaller than the smallest size.', 'flotille-manifest' ), array( 'status' => 400 ) );
		}
		if ( self::open_for_entry( $entry_id ) > 0 ) {
			return new WP_Error( 'flotille_manifest_wall_open', __( 'This entry already has a wall request in progress: wait for its review, or ask the site to release it.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}
		if ( Geometry::collides( $rect, Post_Types::occupied_rects(), (int) Settings::get( 'buffer' ) ) ) {
			return new WP_Error( 'flotille_manifest_wall_taken', __( 'That area overlaps a taken spot or its spacing: choose another one.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => Post_Types::REQUEST,
				'post_status' => 'publish',
				'post_author' => $user_id,
				'post_title'  => sprintf(
					/* translators: 1: directory entry title, 2: x, 3: y, 4: width, 5: height. */
					__( '%1$s: %2$d, %3$d (%4$d×%5$d)', 'flotille-manifest' ),
					get_the_title( $entry_id ),
					$rect['x'],
					$rect['y'],
					$rect['w'],
					$rect['h']
				),
			),
			true
		);
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return new WP_Error( 'flotille_manifest_wall_failed', __( 'Your request could not be saved. Please try again.', 'flotille-manifest' ), array( 'status' => 500 ) );
		}
		foreach ( array(
			Post_Types::META_X        => $rect['x'],
			Post_Types::META_Y        => $rect['y'],
			Post_Types::META_W        => $rect['w'],
			Post_Types::META_H        => $rect['h'],
			Post_Types::META_STATUS   => Post_Types::STATUS_RESERVED,
			Post_Types::META_ENTRY    => $entry_id,
			Post_Types::META_USER     => $user_id,
			Post_Types::META_CONFLICT => 0,
		) as $key => $value ) {
			update_post_meta( (int) $post_id, $key, $value );
		}
		update_post_meta( (int) $post_id, Post_Types::META_PRICE_QUOTE, Payments::amount_text( self::price( $rect, $entry_id ) ) );

		/**
		 * Fires after a member asked for an area of the wall.
		 *
		 * @param int                $post_id  Request id.
		 * @param array<string, int> $rect     Area.
		 * @param int                $entry_id Entry id.
		 * @param int                $user_id  Member id.
		 */
		do_action( 'flotille_manifest_wall_request_created', (int) $post_id, $rect, $entry_id, $user_id );
		return (int) $post_id;
	}

	/**
	 * The entry's open request (reserved or approved), if any: one at a time per entry.
	 *
	 * @param int $entry_id Entry id.
	 * @return int Request id, 0 for none.
	 */
	public static function open_for_entry( int $entry_id ): int {
		$ids = get_posts(
			array(
				'post_type'      => Post_Types::REQUEST,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- a member's request, a few rows per entry.
				'meta_query'     => array(
					array(
						'key'   => Post_Types::META_ENTRY,
						'value' => $entry_id,
					),
					array(
						'key'     => Post_Types::META_STATUS,
						'value'   => array( Post_Types::STATUS_RESERVED, Post_Types::STATUS_APPROVED ),
						'compare' => 'IN',
					),
				),
			)
		);
		return array() === $ids ? 0 : (int) $ids[0];
	}

	/**
	 * The price of an area for an entry: pixels × price per pixel, minus the sponsor price when the entry is a paid
	 * sponsor, never below 0.
	 *
	 * @param array<string, int> $rect     Area.
	 * @param int                $entry_id Entry id.
	 * @return float
	 */
	public static function price( array $rect, int $entry_id ): float {
		$full = (int) $rect['w'] * (int) $rect['h'] * (float) Settings::get( 'price_per_pixel' );
		return max( 0.0, round( $full - Directory\Sponsors::credit( $entry_id ), 2 ) );
	}

	/**
	 * A request's area.
	 *
	 * @param int $request_id Request id.
	 * @return array{x: int, y: int, w: int, h: int}
	 */
	public static function rect( int $request_id ): array {
		return array(
			'x' => (int) get_post_meta( $request_id, Post_Types::META_X, true ),
			'y' => (int) get_post_meta( $request_id, Post_Types::META_Y, true ),
			'w' => (int) get_post_meta( $request_id, Post_Types::META_W, true ),
			'h' => (int) get_post_meta( $request_id, Post_Types::META_H, true ),
		);
	}

	/**
	 * A request's status.
	 *
	 * @param int $request_id Request id.
	 * @return string
	 */
	public static function status( int $request_id ): string {
		return (string) get_post_meta( $request_id, Post_Types::META_STATUS, true );
	}

	/**
	 * Approves a request: makes its placement (pending, holding the area) from the entry, and the amount due.
	 *
	 * @param int $request_id Request id.
	 * @return int|WP_Error Placement id.
	 */
	public static function approve( int $request_id ) {
		$request = get_post( $request_id );
		if ( ! $request || Post_Types::REQUEST !== $request->post_type || Post_Types::STATUS_RESERVED !== self::status( $request_id ) ) {
			return new WP_Error( 'flotille_manifest_wall_not_waiting', __( 'That request is not waiting for review.', 'flotille-manifest' ) );
		}
		$entry_id = (int) get_post_meta( $request_id, Post_Types::META_ENTRY, true );
		$entry    = $entry_id > 0 ? get_post( $entry_id ) : null;
		if ( ! $entry ) {
			return new WP_Error( 'flotille_manifest_wall_no_entry', __( 'The directory entry of this request no longer exists: release it.', 'flotille-manifest' ) );
		}
		$rect  = self::rect( $request_id );
		$valid = Geometry::is_valid( $rect, (int) Settings::get( 'canvas_w' ), (int) Settings::get( 'canvas_h' ), (int) Settings::get( 'min_w' ), (int) Settings::get( 'min_h' ) );
		if ( ! $valid || Geometry::collides( $rect, Post_Types::occupied_rects( 0, $request_id ), (int) Settings::get( 'buffer' ) ) ) {
			return new WP_Error( 'flotille_manifest_wall_no_room', __( 'That area is now outside the wall or overlaps another placement or reservation (spacing included): release the request.', 'flotille-manifest' ) );
		}

		$title        = html_entity_decode( get_the_title( $entry ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$placement_id = wp_insert_post(
			array(
				'post_type'   => Post_Types::PLACEMENT,
				'post_status' => 'pending',
				'post_title'  => $title,
			),
			true
		);
		if ( is_wp_error( $placement_id ) || ! $placement_id ) {
			return new WP_Error( 'flotille_manifest_wall_failed', __( 'Could not create the placement.', 'flotille-manifest' ) );
		}
		$placement_id = (int) $placement_id;
		foreach ( array(
			Post_Types::META_X         => $rect['x'],
			Post_Types::META_Y         => $rect['y'],
			Post_Types::META_W         => $rect['w'],
			Post_Types::META_H         => $rect['h'],
			Post_Types::META_URL       => self::entry_link( $entry_id ),
			Post_Types::META_LINK_NAME => $title,
			Post_Types::META_ALT       => $title,
			Post_Types::META_CONFLICT  => 0,
			Post_Types::META_ENTRY     => $entry_id,
		) as $key => $value ) {
			update_post_meta( $placement_id, $key, $value );
		}
		$logo = self::entry_logo( $entry_id );
		if ( $logo > 0 ) {
			set_post_thumbnail( $placement_id, $logo );
		}

		$amount = self::price( $rect, $entry_id );
		update_post_meta( $request_id, Post_Types::META_PLACEMENT, $placement_id );
		update_post_meta( $request_id, Post_Types::META_AMOUNT, (string) $amount );
		update_post_meta( $request_id, Post_Types::META_PAY_BY, Directory\Sponsors::pay_by() );
		update_post_meta( $request_id, Post_Types::META_STATUS, Post_Types::STATUS_APPROVED );

		/**
		 * Fires when a wall request is approved (the member now pays, unless nothing is due).
		 *
		 * @param int   $request_id   Request id.
		 * @param int   $placement_id Placement id.
		 * @param float $amount       Amount due.
		 */
		do_action( 'flotille_manifest_wall_request_approved', $request_id, $placement_id, $amount );

		if ( $amount <= 0 ) {
			self::mark_paid( $request_id, 0 );
		}
		return $placement_id;
	}

	/**
	 * Refuses a request, or withdraws an approval not paid yet: the area is free again.
	 *
	 * @param int $request_id Request id.
	 * @return bool Whether it was released.
	 */
	public static function release( int $request_id ): bool {
		$status = self::status( $request_id );
		if ( ! in_array( $status, array( Post_Types::STATUS_RESERVED, Post_Types::STATUS_APPROVED ), true ) ) {
			return false;
		}
		self::take_down( $request_id );
		update_post_meta( $request_id, Post_Types::META_STATUS, Post_Types::STATUS_RELEASED );
		do_action( 'flotille_manifest_wall_request_released', $request_id );
		return true;
	}

	/**
	 * The request's placement goes back to draft: off the wall, its area free.
	 *
	 * @param int $request_id Request id.
	 * @return void
	 */
	private static function take_down( int $request_id ): void {
		$placement_id = (int) get_post_meta( $request_id, Post_Types::META_PLACEMENT, true );
		if ( $placement_id > 0 && get_post( $placement_id ) ) {
			wp_update_post(
				array(
					'ID'          => $placement_id,
					'post_status' => 'draft',
				)
			);
		}
	}

	/**
	 * Records the order a payment started with (one order per request).
	 *
	 * @param int $request_id Request id.
	 * @param int $order_id   Order id.
	 * @return void
	 */
	public static function set_order( int $request_id, int $order_id ): void {
		if ( Post_Types::REQUEST === get_post_type( $request_id ) ) {
			update_post_meta( $request_id, Post_Types::META_ORDER, $order_id );
		}
	}

	/**
	 * Marks a request paid (idempotent): its placement goes live until the end of the period, and the entry is a
	 * sponsor until then.
	 *
	 * @param int $request_id Request id.
	 * @param int $order_id   Order id (0: by hand, or nothing due).
	 * @return bool Whether this call marked it paid.
	 */
	public static function mark_paid( int $request_id, int $order_id ): bool {
		if ( Post_Types::STATUS_APPROVED !== self::status( $request_id ) ) {
			return false;
		}
		$placement_id = (int) get_post_meta( $request_id, Post_Types::META_PLACEMENT, true );
		$entry_id     = (int) get_post_meta( $request_id, Post_Types::META_ENTRY, true );
		$end          = Directory\Sponsors::period_end( time() );
		// Marked first, so a second notice of the same payment finds it done.
		update_post_meta( $request_id, Post_Types::META_STATUS, Post_Types::STATUS_PAID );
		update_post_meta( $request_id, Post_Types::META_PAID_AT, time() );
		update_post_meta( $request_id, Post_Types::META_PAID_BY, $order_id );
		if ( $order_id > 0 ) {
			update_post_meta( $request_id, Post_Types::META_ORDER, $order_id );
		}
		if ( $placement_id > 0 && get_post( $placement_id ) ) {
			update_post_meta( $placement_id, Post_Types::META_END, wp_date( 'Y-m-d H:i', $end ) );
			update_post_meta( $placement_id, Post_Types::META_PRICE_PAID, Post_Types::normalize_price( (string) get_post_meta( $request_id, Post_Types::META_AMOUNT, true ) ) );
			wp_update_post(
				array(
					'ID'          => $placement_id,
					'post_status' => 'publish',
				)
			);
		}
		if ( $entry_id > 0 && get_post( $entry_id ) ) {
			update_post_meta( $request_id, Post_Types::META_PREV_UNTIL, Directory\Sponsors::extend( $entry_id, $end ) );
			update_post_meta( $request_id, Post_Types::META_SET_UNTIL, Directory\Sponsors::until( $entry_id ) );
		}

		/**
		 * Fires when a wall request is paid and its logo is live.
		 *
		 * @param int $request_id   Request id.
		 * @param int $placement_id Placement id.
		 * @param int $end          End of the period (UTC timestamp).
		 */
		do_action( 'flotille_manifest_wall_request_paid', $request_id, $placement_id, $end );
		return true;
	}

	/**
	 * Undoes what an order paid (full refund or cancelled order): the logo goes off the wall and the entry's sponsorship
	 * end goes back, unless a later payment moved it. A request paid another way (by hand) is left alone. A cancelled
	 * order of a request not paid yet only frees the request for another payment.
	 *
	 * @param int $request_id Request id.
	 * @param int $order_id   The refunded or cancelled order.
	 * @return void
	 */
	public static function unpay( int $request_id, int $order_id ): void {
		$status = self::status( $request_id );
		if ( Post_Types::STATUS_APPROVED === $status ) {
			if ( $request_id > 0 && (int) get_post_meta( $request_id, Post_Types::META_ORDER, true ) === $order_id ) {
				delete_post_meta( $request_id, Post_Types::META_ORDER );
			}
			return;
		}
		if ( Post_Types::STATUS_PAID !== $status || self::paid_by( $request_id ) !== $order_id ) {
			return;
		}
		self::take_down( $request_id );
		$entry_id = (int) get_post_meta( $request_id, Post_Types::META_ENTRY, true );
		// The sponsorship end goes back only if it is still the one this payment set (a later payment keeps its own).
		if ( $entry_id > 0 && get_post( $entry_id ) && Directory\Sponsors::until( $entry_id ) === (int) get_post_meta( $request_id, Post_Types::META_SET_UNTIL, true ) ) {
			Directory\Sponsors::restore( $entry_id, (int) get_post_meta( $request_id, Post_Types::META_PREV_UNTIL, true ) );
		}
		update_post_meta( $request_id, Post_Types::META_STATUS, Post_Types::STATUS_REFUNDED );
		do_action( 'flotille_manifest_wall_request_refunded', $request_id );
	}

	/**
	 * The order that paid the request: its id, 0 when paid by hand (or nothing to pay), -1 when not paid.
	 *
	 * @param int $request_id Request id.
	 * @return int
	 */
	public static function paid_by( int $request_id ): int {
		if ( Post_Types::STATUS_PAID !== self::status( $request_id ) ) {
			return -1;
		}
		$by = get_post_meta( $request_id, Post_Types::META_PAID_BY, true );
		// Paid before the paying order was recorded: the request's order, if any.
		return '' === $by ? (int) get_post_meta( $request_id, Post_Types::META_ORDER, true ) : (int) $by;
	}

	/**
	 * The request as a payment (Payments::describe()): who may pay, how much, whether it can be paid now, its order.
	 *
	 * @param int $request_id Request id.
	 * @return array{owner: int, amount: float, title: string, url: string, payable: bool, ordered: bool, order: int}|null
	 */
	public static function payment( int $request_id ): ?array {
		if ( Post_Types::REQUEST !== get_post_type( $request_id ) ) {
			return null;
		}
		$entry_id = (int) get_post_meta( $request_id, Post_Types::META_ENTRY, true );
		$amount   = (float) get_post_meta( $request_id, Post_Types::META_AMOUNT, true );
		$pay_by   = (int) get_post_meta( $request_id, Post_Types::META_PAY_BY, true );
		return array(
			'owner'   => (int) get_post_meta( $request_id, Post_Types::META_USER, true ),
			'amount'  => $amount,
			'title'   => sprintf(
				/* translators: %s: directory entry title. */
				__( 'Pixel Wall area: %s', 'flotille-manifest' ),
				get_the_title( $entry_id )
			),
			'url'     => $entry_id > 0 ? (string) get_permalink( $entry_id ) : home_url( '/' ),
			'payable' => Post_Types::STATUS_APPROVED === self::status( $request_id ) && $pay_by > time() && $amount > 0,
			'ordered' => (int) get_post_meta( $request_id, Post_Types::META_ORDER, true ) > 0,
			'order'   => (int) get_post_meta( $request_id, Post_Types::META_ORDER, true ),
		);
	}

	/**
	 * Daily: approvals not paid in time expire, their area is freed.
	 *
	 * @return void
	 */
	public static function daily(): void {
		$ids = get_posts(
			array(
				'post_type'      => Post_Types::REQUEST,
				'post_status'    => 'publish',
				'fields'         => 'ids',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- once a day, a bounded set.
				'posts_per_page' => 500,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day, a few requests.
				'meta_query'     => array(
					array(
						'key'   => Post_Types::META_STATUS,
						'value' => Post_Types::STATUS_APPROVED,
					),
				),
			)
		);
		foreach ( $ids as $id ) {
			$pay_by = (int) get_post_meta( (int) $id, Post_Types::META_PAY_BY, true );
			if ( $pay_by > 0 && $pay_by <= time() ) {
				self::take_down( (int) $id );
				update_post_meta( (int) $id, Post_Types::META_STATUS, Post_Types::STATUS_EXPIRED );

				/**
				 * Fires when an approved wall request was not paid in time.
				 *
				 * @param int $request_id Request id.
				 */
				do_action( 'flotille_manifest_wall_request_expired', (int) $id );
			}
		}
	}

	/**
	 * The entry's logo for the wall: the picture field chosen in the settings (first picture of a gallery), or the
	 * featured image.
	 *
	 * @param int $entry_id Entry id.
	 * @return int Attachment id (0: none).
	 */
	public static function entry_logo( int $entry_id ): int {
		$key   = (string) Settings::get( 'logo_field' );
		$type  = Directory\Post_Types::entry_type( $entry_id );
		$field = 'featured' !== $key && '' !== $type ? Directory\Schema::field( $type, $key ) : null;
		if ( null !== $field && in_array( (string) ( $field['type'] ?? '' ), array( 'media', 'gallery' ), true ) ) {
			$value = get_post_meta( $entry_id, Directory\Schema::meta_key( $type, $key ), true );
			$first = is_array( $value ) ? reset( $value ) : $value;
			$id    = is_numeric( $first ) ? (int) $first : 0;
			if ( $id > 0 && wp_attachment_is_image( $id ) ) {
				return $id;
			}
		}
		return (int) get_post_thumbnail_id( $entry_id );
	}

	/**
	 * Where the entry's logo links: the URL field chosen in the settings, or the entry's page.
	 *
	 * @param int $entry_id Entry id.
	 * @return string
	 */
	public static function entry_link( int $entry_id ): string {
		$key   = (string) Settings::get( 'link_field' );
		$type  = Directory\Post_Types::entry_type( $entry_id );
		$field = 'entry' !== $key && '' !== $type ? Directory\Schema::field( $type, $key ) : null;
		if ( null !== $field && 'url' === (string) ( $field['type'] ?? '' ) ) {
			$value = get_post_meta( $entry_id, Directory\Schema::meta_key( $type, $key ), true );
			$url   = is_array( $value ) ? (string) reset( $value ) : (string) $value;
			if ( '' !== $url && wp_http_validate_url( $url ) ) {
				return esc_url_raw( $url );
			}
		}
		return (string) get_permalink( $entry_id );
	}
}

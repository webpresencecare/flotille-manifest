<?php
/**
 * Sponsors: a member asks for the sponsor status on one of their published entries; a reviewer approves; the member
 * pays (FluentCart, or arranged with the site and marked paid by hand); the entry is then featured for the period set
 * in the settings. A paid Pixel Wall area also makes its entry a sponsor for the same period (Wall\Requests).
 *
 * Storage:
 * - a request is a row of the claims table with `method = 'sponsor'` (statuses: pending, approved = awaiting payment,
 *   paid, rejected, expired, refunded);
 * - its payment details are post meta of the entry, PAY_META: `{ row, amount, pay_by, order, paid, prev_until }`
 *   (one open request per entry at a time);
 * - the sponsorship itself is UNTIL_META on the entry (UTC timestamp): the entry is featured until then. Featured
 *   entries without UNTIL_META (set by hand) are never touched here.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sponsor requests and periods.
 *
 * @phpstan-import-type ClaimRow from Claims
 */
final class Sponsors {

	/** Claims-table method of a sponsor request. */
	public const METHOD = 'sponsor';

	/** Statuses beyond the claims' own. */
	public const STATUS_PAID     = 'paid';
	public const STATUS_EXPIRED  = 'expired';
	public const STATUS_REFUNDED = 'refunded';

	/** Entry meta: end of the paid sponsorship (UTC timestamp). */
	public const UNTIL_META = '_flotille_manifest_sponsor_until';

	/** Entry meta: payment details of the entry's latest sponsor request. */
	public const PAY_META = '_flotille_manifest_sponsor_pay';

	/** Entry meta: the end date a "period ends soon" email was sent for. */
	public const REMINDED_META = '_flotille_manifest_sponsor_reminded';

	/**
	 * Entry meta, one value per paid request: `row` (request id), `order` (the order that paid it, 0 by hand), `prev`
	 * (the sponsorship end before) and `set` (the end it set). A refund reads its own request's record.
	 */
	public const PAID_META = '_flotille_manifest_sponsor_paid';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	/**
	 * POST `flotille-manifest/v1/sponsor-requests` (signed-in members, for one of their published entries).
	 *
	 * @return void
	 */
	public static function register_route(): void {
		register_rest_route(
			Rest::REST_NAMESPACE,
			'/sponsor-requests',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_request' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
				'args'                => array(
					'entry' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'note'  => array(
						'type'      => 'string',
						'maxLength' => Claims::NOTE_LENGTH,
					),
				),
			)
		);
	}

	/**
	 * REST: a member asks for the sponsor status.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function rest_request( \WP_REST_Request $request ) {
		$id = self::request( get_current_user_id(), (int) $request->get_param( 'entry' ), (string) $request->get_param( 'note' ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return new \WP_REST_Response(
			array(
				'id'      => $id,
				'message' => __( 'Your request was sent. You will get an email once it is reviewed.', 'flotille-manifest' ),
			),
			201
		);
	}

	/**
	 * Whether a claims row is a sponsor request.
	 *
	 * @param object $row Claims row.
	 * @phpstan-param ClaimRow $row
	 * @return bool
	 */
	public static function is_sponsor_row( object $row ): bool {
		return self::METHOD === (string) ( $row->method ?? '' );
	}

	/**
	 * End of the entry's paid sponsorship (0 = none).
	 *
	 * @param int $entry_id Entry id.
	 * @return int UTC timestamp.
	 */
	public static function until( int $entry_id ): int {
		return (int) get_post_meta( $entry_id, self::UNTIL_META, true );
	}

	/**
	 * Whether the entry is a paid sponsor right now.
	 *
	 * @param int $entry_id Entry id.
	 * @return bool
	 */
	public static function is_paid_sponsor( int $entry_id ): bool {
		return self::until( $entry_id ) > time();
	}

	/**
	 * What a paid sponsor has already paid, taken off the price of a wall area (0 when not a paid sponsor).
	 *
	 * @param int $entry_id Entry id.
	 * @return float
	 */
	public static function credit( int $entry_id ): float {
		return self::is_paid_sponsor( $entry_id ) ? (float) Settings::get()['sponsor_price'] : 0.0;
	}

	/**
	 * The sponsor period, in seconds from a start.
	 *
	 * @param int $from UTC timestamp.
	 * @return int UTC timestamp of the end.
	 */
	public static function period_end( int $from ): int {
		return (int) strtotime( '+' . (int) Settings::get()['period_months'] . ' months', $from );
	}

	/**
	 * Deadline to pay after an approval.
	 *
	 * @return int UTC timestamp.
	 */
	public static function pay_by(): int {
		return time() + (int) Settings::get()['pay_days'] * DAY_IN_SECONDS;
	}

	/**
	 * The entry's payment details.
	 *
	 * @param int $entry_id Entry id.
	 * @return array{row: int, amount: float, pay_by: int, order: int, paid: int, prev_until: int}
	 */
	public static function pay( int $entry_id ): array {
		$stored = get_post_meta( $entry_id, self::PAY_META, true );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'row'        => (int) ( $stored['row'] ?? 0 ),
			'amount'     => (float) ( $stored['amount'] ?? 0 ),
			'pay_by'     => (int) ( $stored['pay_by'] ?? 0 ),
			'order'      => (int) ( $stored['order'] ?? 0 ),
			'paid'       => (int) ( $stored['paid'] ?? 0 ),
			'prev_until' => (int) ( $stored['prev_until'] ?? 0 ),
		);
	}

	/**
	 * Saves payment details (merged).
	 *
	 * @param int                  $entry_id Entry id.
	 * @param array<string, mixed> $changes  Changes.
	 * @return void
	 */
	private static function set_pay( int $entry_id, array $changes ): void {
		update_post_meta( $entry_id, self::PAY_META, array_merge( self::pay( $entry_id ), $changes ) );
	}

	/**
	 * The entry's open request (pending or awaiting payment), if any.
	 *
	 * @param int $entry_id Entry id.
	 * @return ClaimRow|null Claims row.
	 */
	public static function open_row( int $entry_id ): ?object {
		foreach ( Claims::for_entry( $entry_id, null, self::METHOD ) as $row ) {
			if ( in_array( (string) $row->status, array( Claims::STATUS_PENDING, Claims::STATUS_APPROVED ), true ) ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * Asks for the sponsor status on an entry.
	 *
	 * @param int    $user_id  Member id.
	 * @param int    $entry_id Entry id.
	 * @param string $note     Optional note to the reviewers.
	 * @return int|WP_Error Request id.
	 */
	public static function request( int $user_id, int $entry_id, string $note = '' ) {
		$post = get_post( $entry_id );
		if ( $user_id < 1 ) {
			return new WP_Error( 'flotille_manifest_sponsor_no_user', __( 'Sign in to ask for the sponsor status.', 'flotille-manifest' ), array( 'status' => 401 ) );
		}
		if ( ! $post || Post_Types::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status || ! Ownership::is_owner( $user_id, $entry_id ) ) {
			return new WP_Error( 'flotille_manifest_sponsor_not_yours', __( 'You can ask for the sponsor status on your own published entries only.', 'flotille-manifest' ), array( 'status' => 403 ) );
		}
		if ( null !== self::open_row( $entry_id ) ) {
			return new WP_Error( 'flotille_manifest_sponsor_open', __( 'This entry already has a sponsor request in progress.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own claims table (no object cache).
		$inserted = $wpdb->insert(
			Install::claims_table(),
			array(
				'entry_id' => $entry_id,
				'user_id'  => $user_id,
				'status'   => Claims::STATUS_PENDING,
				'method'   => self::METHOD,
				'note'     => mb_substr( sanitize_textarea_field( $note ), 0, Claims::NOTE_LENGTH ),
				'created'  => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		if ( false === $inserted ) {
			return new WP_Error( 'flotille_manifest_sponsor_failed', __( 'Your request could not be saved. Please try again.', 'flotille-manifest' ), array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;

		/**
		 * Fires when a member asks for the sponsor status.
		 *
		 * @param int $id       Request id.
		 * @param int $entry_id Entry id.
		 * @param int $user_id  Member id.
		 */
		do_action( 'flotille_manifest_sponsor_requested', $id, $entry_id, $user_id );
		return $id;
	}

	/**
	 * Approves a request: the member now owes the sponsor price, to pay before the deadline (nothing to pay: paid at
	 * once).
	 *
	 * @param object $row        Claims row.
	 * @phpstan-param ClaimRow $row
	 * @param int    $decided_by Reviewer id.
	 * @return true|WP_Error
	 */
	public static function approve( object $row, int $decided_by ) {
		if ( Claims::STATUS_PENDING !== (string) $row->status ) {
			return new WP_Error( 'flotille_manifest_sponsor_not_pending', __( 'That request is no longer pending.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}
		$entry_id = (int) $row->entry_id;
		if ( ! get_post( $entry_id ) ) {
			Claims::set_status( (int) $row->id, Claims::STATUS_REJECTED, $decided_by );
			return new WP_Error( 'flotille_manifest_sponsor_stale', __( 'The entry no longer exists.', 'flotille-manifest' ), array( 'status' => 410 ) );
		}
		$amount = (float) Settings::get()['sponsor_price'];
		update_post_meta(
			$entry_id,
			self::PAY_META,
			array(
				'row'        => (int) $row->id,
				'amount'     => $amount,
				'pay_by'     => self::pay_by(),
				'order'      => 0,
				'paid'       => 0,
				'prev_until' => 0,
			)
		);
		Claims::set_status( (int) $row->id, Claims::STATUS_APPROVED, $decided_by );

		/**
		 * Fires when a sponsor request is approved (the member now pays, unless it costs nothing).
		 *
		 * @param int   $id       Request id.
		 * @param int   $entry_id Entry id.
		 * @param int   $user_id  Member id.
		 * @param float $amount   Amount due.
		 */
		do_action( 'flotille_manifest_sponsor_approved', (int) $row->id, $entry_id, (int) $row->user_id, $amount );

		if ( $amount <= 0 ) {
			self::mark_paid( (int) $row->id, 0 );
		}
		return true;
	}

	/**
	 * Rejects a request.
	 *
	 * @param object $row        Claims row.
	 * @phpstan-param ClaimRow $row
	 * @param int    $decided_by Reviewer id.
	 * @param string $reason     Optional reason, sent to the member.
	 * @return true
	 */
	public static function reject( object $row, int $decided_by, string $reason = '' ): bool {
		Claims::set_status( (int) $row->id, Claims::STATUS_REJECTED, $decided_by );

		/**
		 * Fires when a sponsor request is rejected.
		 *
		 * @param int    $id       Request id.
		 * @param int    $entry_id Entry id.
		 * @param int    $user_id  Member id.
		 * @param string $reason   Reason.
		 */
		do_action( 'flotille_manifest_sponsor_rejected', (int) $row->id, (int) $row->entry_id, (int) $row->user_id, sanitize_textarea_field( $reason ) );
		return true;
	}

	/**
	 * Whether a request can be paid now: approved, not past its deadline, something to pay. (A second order is refused
	 * where the link is opened; the order already made may be retried, Payments.)
	 *
	 * @param object $row Claims row.
	 * @phpstan-param ClaimRow $row
	 * @return bool
	 */
	public static function payable( object $row ): bool {
		if ( Claims::STATUS_APPROVED !== (string) $row->status ) {
			return false;
		}
		$pay = self::pay( (int) $row->entry_id );
		return $pay['row'] === (int) $row->id && $pay['pay_by'] > time() && $pay['amount'] > 0;
	}

	/**
	 * Records the order a payment started with (one order per request).
	 *
	 * @param int $row_id   Request id.
	 * @param int $order_id Order id.
	 * @return void
	 */
	public static function set_order( int $row_id, int $order_id ): void {
		$row = Claims::get( $row_id );
		if ( $row && self::is_sponsor_row( $row ) && self::pay( (int) $row->entry_id )['row'] === $row_id ) {
			self::set_pay( (int) $row->entry_id, array( 'order' => $order_id ) );
		}
	}

	/**
	 * Marks a request paid (idempotent): the entry is featured until the end of the period, counted from the end of a
	 * period still running.
	 *
	 * @param int $row_id   Request id.
	 * @param int $order_id Order id (0: arranged with the site, or nothing to pay).
	 * @return bool Whether this call marked it paid.
	 */
	public static function mark_paid( int $row_id, int $order_id ): bool {
		$row = Claims::get( $row_id );
		if ( ! $row || ! self::is_sponsor_row( $row ) || Claims::STATUS_APPROVED !== (string) $row->status ) {
			return false;
		}
		$entry_id = (int) $row->entry_id;
		$previous = self::extend( $entry_id );
		add_post_meta(
			$entry_id,
			self::PAID_META,
			array(
				'row'   => $row_id,
				'order' => $order_id,
				'prev'  => $previous,
				'set'   => self::until( $entry_id ),
			)
		);
		self::set_pay(
			$entry_id,
			array(
				'order'      => $order_id > 0 ? $order_id : self::pay( $entry_id )['order'],
				'paid'       => time(),
				'prev_until' => $previous,
			)
		);
		Claims::set_status( $row_id, self::STATUS_PAID, get_current_user_id() );

		/**
		 * Fires when a sponsor request is paid.
		 *
		 * @param int $id       Request id.
		 * @param int $entry_id Entry id.
		 * @param int $user_id  Member id.
		 * @param int $until    End of the sponsorship (UTC timestamp).
		 */
		do_action( 'flotille_manifest_sponsor_paid', $row_id, $entry_id, (int) $row->user_id, self::until( $entry_id ) );
		return true;
	}

	/**
	 * Undoes what an order paid (full refund or cancelled order): the period it added goes, and the featured mark with
	 * it when nothing else keeps the entry a sponsor, unless a later payment moved the end. A request paid another way
	 * (by hand) is left alone. A cancelled order of a request not paid yet only frees the request for another payment.
	 *
	 * @param int $row_id   Request id.
	 * @param int $order_id The refunded or cancelled order.
	 * @return void
	 */
	public static function unpay( int $row_id, int $order_id ): void {
		$row = Claims::get( $row_id );
		if ( ! $row || ! self::is_sponsor_row( $row ) ) {
			return;
		}
		$entry_id = (int) $row->entry_id;
		if ( Claims::STATUS_APPROVED === (string) $row->status ) {
			$pay = self::pay( $entry_id );
			if ( $pay['row'] === $row_id && $pay['order'] === $order_id ) {
				self::set_pay( $entry_id, array( 'order' => 0 ) );
			}
			return;
		}
		$record = self::paid_record( $entry_id, $row_id );
		if ( self::STATUS_PAID !== (string) $row->status || null === $record || $record['order'] !== $order_id ) {
			return;
		}
		// The end goes back only if it is still the one this payment set.
		if ( self::until( $entry_id ) === $record['set'] ) {
			self::restore( $entry_id, $record['prev'] );
		}
		Claims::set_status( $row_id, self::STATUS_REFUNDED, get_current_user_id() );

		/**
		 * Fires when a paid sponsor request is refunded or its order cancelled.
		 *
		 * @param int $id       Request id.
		 * @param int $entry_id Entry id.
		 */
		do_action( 'flotille_manifest_sponsor_refunded', $row_id, $entry_id );
	}

	/**
	 * The payment record of a paid request.
	 *
	 * @param int $entry_id Entry id.
	 * @param int $row_id   Request id.
	 * @return array{row: int, order: int, prev: int, set: int}|null
	 */
	public static function paid_record( int $entry_id, int $row_id ): ?array {
		$record = self::paid_meta_value( $entry_id, $row_id );
		if ( null === $record ) {
			return null;
		}
		return array(
			'row'   => $row_id,
			'order' => (int) ( $record['order'] ?? 0 ),
			'prev'  => (int) ( $record['prev'] ?? 0 ),
			'set'   => (int) ( $record['set'] ?? 0 ),
		);
	}

	/**
	 * The stored value of a paid request's record (to delete exactly it).
	 *
	 * @param int $entry_id Entry id.
	 * @param int $row_id   Request id.
	 * @return array<mixed>|null
	 */
	public static function paid_meta_value( int $entry_id, int $row_id ): ?array {
		// WordPress answers false, not an empty list, for an ID that is not a post's.
		$records = get_post_meta( $entry_id, self::PAID_META, false );
		foreach ( is_array( $records ) ? $records : array() as $record ) {
			if ( is_array( $record ) && (int) ( $record['row'] ?? 0 ) === $row_id ) {
				return $record;
			}
		}
		return null;
	}

	/**
	 * The order that paid a request: its id, 0 when paid by hand (or nothing to pay), -1 when not paid.
	 *
	 * @param int $row_id Request id.
	 * @return int
	 */
	public static function paid_by( int $row_id ): int {
		$row = Claims::get( $row_id );
		if ( ! $row || ! self::is_sponsor_row( $row ) || self::STATUS_PAID !== (string) $row->status ) {
			return -1;
		}
		$record = self::paid_record( (int) $row->entry_id, $row_id );
		return null === $record ? -1 : $record['order'];
	}

	/**
	 * Adds one period to the entry's sponsorship (from the end of a period still running, else from now) and features
	 * it. Also used by a paid wall area.
	 *
	 * @param int $entry_id Entry id.
	 * @param int $until    End to reach at least (0: one period).
	 * @return int The previous end (0: none), to restore on a refund.
	 */
	public static function extend( int $entry_id, int $until = 0 ): int {
		$previous = self::until( $entry_id );
		// A wall area brings its own end (its placement's); otherwise one period after the current end, or from now.
		$end = $until > 0 ? max( $previous, $until ) : self::period_end( max( time(), $previous ) );
		update_post_meta( $entry_id, self::UNTIL_META, $end );
		Levels::set( $entry_id, Levels::FEATURED );
		return $previous;
	}

	/**
	 * Puts back the end a payment replaced; past or none: the sponsorship (and its featured mark) ends now.
	 *
	 * @param int $entry_id Entry id.
	 * @param int $previous Previous end (UTC timestamp, 0 = none).
	 * @return void
	 */
	public static function restore( int $entry_id, int $previous ): void {
		if ( $previous > time() ) {
			update_post_meta( $entry_id, self::UNTIL_META, $previous );
			return;
		}
		self::end( $entry_id );
	}

	/**
	 * Ends an entry's sponsorship: no end date, not featured.
	 *
	 * @param int $entry_id Entry id.
	 * @return void
	 */
	public static function end( int $entry_id ): void {
		if ( $entry_id < 1 ) {
			return;
		}
		delete_post_meta( $entry_id, self::UNTIL_META );
		delete_post_meta( $entry_id, self::REMINDED_META );
		if ( Levels::is_featured( $entry_id ) ) {
			Levels::set( $entry_id, 'normal' );
		}
	}

	/**
	 * Daily: expires approvals not paid in time, ends sponsorships whose period is over, and reminds members a week
	 * before the end.
	 *
	 * @return void
	 */
	public static function daily(): void {
		if ( ! Install::installed() ) {
			return;
		}
		foreach ( Claims::by_status( Claims::STATUS_APPROVED, 500, self::METHOD ) as $row ) {
			$pay = self::pay( (int) $row->entry_id );
			if ( $pay['row'] === (int) $row->id && $pay['pay_by'] > 0 && $pay['pay_by'] <= time() ) {
				Claims::set_status( (int) $row->id, self::STATUS_EXPIRED, 0 );

				/**
				 * Fires when an approved sponsor request was not paid in time.
				 *
				 * @param int $id       Request id.
				 * @param int $entry_id Entry id.
				 * @param int $user_id  Member id.
				 */
				do_action( 'flotille_manifest_sponsor_expired', (int) $row->id, (int) $row->entry_id, (int) $row->user_id );
			}
		}

		$entries = get_posts(
			array(
				'post_type'      => Post_Types::POST_TYPE,
				'post_status'    => 'any',
				'fields'         => 'ids',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- once a day, a bounded set.
				'posts_per_page' => 500,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- once a day, entries with a sponsorship only.
				'meta_key'       => self::UNTIL_META,
			)
		);
		foreach ( $entries as $entry_id ) {
			$until = self::until( (int) $entry_id );
			if ( $until > 0 && $until <= time() ) {
				self::end( (int) $entry_id );
				do_action( 'flotille_manifest_sponsor_ended', (int) $entry_id );
			} elseif ( $until > 0 && $until - time() <= WEEK_IN_SECONDS && (int) get_post_meta( (int) $entry_id, self::REMINDED_META, true ) !== $until ) {
				update_post_meta( (int) $entry_id, self::REMINDED_META, $until );

				/**
				 * Fires a week before an entry's sponsorship ends.
				 *
				 * @param int $entry_id Entry id.
				 * @param int $until    End (UTC timestamp).
				 */
				do_action( 'flotille_manifest_sponsor_ends_soon', (int) $entry_id, $until );
			}
		}
	}
}

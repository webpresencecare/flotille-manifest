<?php
/**
 * Transactional emails for the claim workflow.
 *
 * Built on `wp_mail()` so it works with no dependency; every message is a single
 * filterable payload, and the whole feature can be switched off (per event in
 * Settings, or wholesale via `flotille_manifest_send_notifications`) when the site
 * drives these through FluentCRM automations off the same
 * `flotille_manifest_claim_*` action hooks instead.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Claim notification emails.
 */
class Notifications {

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'flotille_manifest_claim_approved', array( __CLASS__, 'on_approved' ), 10, 3 );
		add_action( 'flotille_manifest_claim_rejected', array( __CLASS__, 'on_rejected' ), 10, 5 );
		add_action( 'flotille_manifest_claim_requested', array( __CLASS__, 'on_requested' ), 10, 3 );
		add_action( 'flotille_manifest_join_requested', array( __CLASS__, 'on_join_requested' ), 10, 2 );
		add_action( 'flotille_manifest_join_approved', array( __CLASS__, 'on_join_approved' ), 10, 2 );
		add_action( 'flotille_manifest_join_rejected', array( __CLASS__, 'on_join_rejected' ), 10, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_entry_submitted' ), 10, 3 );
		// Sponsor requests and wall areas, and their payment.
		add_action( 'flotille_manifest_sponsor_requested', array( __CLASS__, 'on_sponsor_requested' ), 10, 3 );
		add_action( 'flotille_manifest_sponsor_approved', array( __CLASS__, 'on_sponsor_approved' ), 10, 4 );
		add_action( 'flotille_manifest_sponsor_rejected', array( __CLASS__, 'on_sponsor_rejected' ), 10, 4 );
		add_action( 'flotille_manifest_sponsor_paid', array( __CLASS__, 'on_sponsor_paid' ), 10, 4 );
		add_action( 'flotille_manifest_sponsor_expired', array( __CLASS__, 'on_sponsor_expired' ), 10, 3 );
		add_action( 'flotille_manifest_sponsor_ends_soon', array( __CLASS__, 'on_sponsor_ends_soon' ), 10, 2 );
		add_action( 'flotille_manifest_wall_request_created', array( __CLASS__, 'on_wall_requested' ), 10, 4 );
		add_action( 'flotille_manifest_wall_request_approved', array( __CLASS__, 'on_wall_approved' ), 10, 3 );
		add_action( 'flotille_manifest_wall_request_paid', array( __CLASS__, 'on_wall_paid' ), 10, 3 );
		add_action( 'flotille_manifest_wall_request_expired', array( __CLASS__, 'on_wall_expired' ) );
		add_action( 'flotille_manifest_payment_unmatched', array( __CLASS__, 'on_payment_unmatched' ), 10, 3 );
	}

	/**
	 * Tells the reviewers about a new sponsor request.
	 *
	 * @param int $id       Request id.
	 * @param int $entry_id Entry id.
	 * @param int $user_id  Member id.
	 * @return void
	 */
	public static function on_sponsor_requested( $id, $entry_id, $user_id ): void {
		self::to_reviewers(
			'sponsor_requested',
			/* translators: %s: site name. */
			__( '[%s] A member asks to be a sponsor', 'flotille-manifest' ),
			sprintf(
				/* translators: 1: member, 2: entry title. */
				__( '%1$s asks for the sponsor status of "%2$s".', 'flotille-manifest' ),
				self::who( (int) $user_id ),
				get_the_title( (int) $entry_id )
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Tells the member their sponsor request is approved, with what to pay and how.
	 *
	 * @param int   $id       Request id.
	 * @param int   $entry_id Entry id.
	 * @param int   $user_id  Member id.
	 * @param float $amount   Amount due.
	 * @return void
	 */
	public static function on_sponsor_approved( $id, $entry_id, $user_id, $amount ): void {
		if ( (float) $amount <= 0 ) {
			return;
			// Paid at once: the "paid" email follows.
		}
		self::to_member(
			'sponsor_approved',
			(int) $user_id,
			/* translators: %s: site name. */
			__( '[%s] Your sponsor request is approved', 'flotille-manifest' ),
			array_merge(
				array(
					sprintf(
						/* translators: %s: entry title. */
						__( 'Your request to make "%s" a sponsor is approved.', 'flotille-manifest' ),
						get_the_title( (int) $entry_id )
					),
				),
				self::payment_lines( 'sponsor', (int) $id, (float) $amount, Sponsors::pay( (int) $entry_id )['pay_by'] )
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Tells the member their sponsor request was not approved.
	 *
	 * @param int    $id       Request id.
	 * @param int    $entry_id Entry id.
	 * @param int    $user_id  Member id.
	 * @param string $reason   Reason.
	 * @return void
	 */
	public static function on_sponsor_rejected( $id, $entry_id, $user_id, $reason = '' ): void {
		$lines = array(
			sprintf(
				/* translators: %s: entry title. */
				__( 'Your request to make "%s" a sponsor was not approved.', 'flotille-manifest' ),
				get_the_title( (int) $entry_id )
			),
		);
		if ( '' !== (string) $reason ) {
			$lines[] = __( 'Reason:', 'flotille-manifest' ) . ' ' . (string) $reason;
		}
		/* translators: %s: site name. */
		self::to_member( 'sponsor_rejected', (int) $user_id, __( '[%s] Your sponsor request', 'flotille-manifest' ), $lines, array( 'id' => (int) $id ) );
	}

	/**
	 * Tells the member their entry is a sponsor, and until when.
	 *
	 * @param int $id       Request id.
	 * @param int $entry_id Entry id.
	 * @param int $user_id  Member id.
	 * @param int $until    End (UTC timestamp).
	 * @return void
	 */
	public static function on_sponsor_paid( $id, $entry_id, $user_id, $until ): void {
		self::to_member(
			'sponsor_paid',
			(int) $user_id,
			/* translators: %s: site name. */
			__( '[%s] Your entry is a sponsor', 'flotille-manifest' ),
			array(
				sprintf(
					/* translators: 1: entry title, 2: date. */
					__( 'Thank you: "%1$s" is a sponsor until %2$s.', 'flotille-manifest' ),
					get_the_title( (int) $entry_id ),
					wp_date( (string) get_option( 'date_format' ), (int) $until )
				),
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Tells the member an approval was not paid in time.
	 *
	 * @param int $id       Request id.
	 * @param int $entry_id Entry id.
	 * @param int $user_id  Member id.
	 * @return void
	 */
	public static function on_sponsor_expired( $id, $entry_id, $user_id ): void {
		self::to_member(
			'sponsor_expired',
			(int) $user_id,
			/* translators: %s: site name. */
			__( '[%s] Your sponsor request expired', 'flotille-manifest' ),
			array(
				sprintf(
					/* translators: %s: entry title. */
					__( 'The sponsor status of "%s" was not paid in time, so the approval expired. You can ask again from your listings.', 'flotille-manifest' ),
					get_the_title( (int) $entry_id )
				),
			),
			array( 'id' => (int) $id )
		);
	}

	/**
	 * Reminds the owner a week before their entry's sponsorship ends.
	 *
	 * @param int $entry_id Entry id.
	 * @param int $until    End (UTC timestamp).
	 * @return void
	 */
	public static function on_sponsor_ends_soon( $entry_id, $until ): void {
		self::to_member(
			'sponsor_ends_soon',
			Ownership::owner_id( (int) $entry_id ),
			/* translators: %s: site name. */
			__( '[%s] Your sponsorship ends soon', 'flotille-manifest' ),
			array(
				sprintf(
					/* translators: 1: entry title, 2: date. */
					__( 'The sponsorship of "%1$s" ends on %2$s. To go on, ask again from your listings (and choose a wall area again, if you had one).', 'flotille-manifest' ),
					get_the_title( (int) $entry_id ),
					wp_date( (string) get_option( 'date_format' ), (int) $until )
				),
			),
			array( 'entry_id' => (int) $entry_id )
		);
	}

	/**
	 * Tells the reviewers about a new wall request.
	 *
	 * @param int                $request_id Request id.
	 * @param array<string, int> $rect       Area.
	 * @param int                $entry_id   Entry id.
	 * @param int                $user_id    Member id.
	 * @return void
	 */
	public static function on_wall_requested( $request_id, $rect, $entry_id, $user_id ): void {
		unset( $rect );
		self::to_reviewers(
			'wall_requested',
			/* translators: %s: site name. */
			__( '[%s] A member asks for an area of the wall', 'flotille-manifest' ),
			sprintf(
				/* translators: 1: member, 2: entry title. */
				__( '%1$s asks for an area of the Pixel Wall for "%2$s".', 'flotille-manifest' ),
				self::who( (int) $user_id ),
				get_the_title( (int) $entry_id )
			),
			array( 'id' => (int) $request_id ),
			// Not get_edit_post_link(): it is empty for the member whose request sends this.
			admin_url( 'post.php?post=' . (int) $request_id . '&action=edit' )
		);
	}

	/**
	 * Tells the reviewers that an order paid a request no longer waiting for payment (expired, released, paid by hand):
	 * the money was taken and nothing given for it. Sent whatever the email settings say.
	 *
	 * @param string $kind     wall or sponsor.
	 * @param int    $id       Request id.
	 * @param int    $order_id FluentCart order id.
	 * @return void
	 */
	public static function on_payment_unmatched( $kind, $id, $order_id ): void {
		$recipients = self::moderator_emails();
		if ( empty( $recipients ) ) {
			return;
		}
		$review = 'wall' === $kind ? admin_url( 'post.php?post=' . (int) $id . '&action=edit' ) : self::queue_url();
		self::send(
			'payment_unmatched',
			array(
				'to'      => $recipients,
				/* translators: %s: site name. */
				'subject' => sprintf( __( '[%s] A payment needs your attention', 'flotille-manifest' ), self::blogname() ),
				'message' => implode(
					"\n",
					array(
						sprintf(
							/* translators: 1: FluentCart order number, 2: "wall area" or "sponsor status". */
							__( 'FluentCart order #%1$d paid for a %2$s that was no longer waiting for payment (its approval expired, it was released, or it was already marked paid). Nothing was given for this payment: give it by hand, or refund the order in FluentCart.', 'flotille-manifest' ),
							(int) $order_id,
							'wall' === $kind ? __( 'wall area', 'flotille-manifest' ) : __( 'sponsor status', 'flotille-manifest' )
						),
						'',
						__( 'Review it:', 'flotille-manifest' ) . ' ' . $review,
					)
				),
			),
			array(
				'kind'  => (string) $kind,
				'id'    => (int) $id,
				'order' => (int) $order_id,
			)
		);
	}

	/**
	 * Tells the member their wall request is approved, with what to pay and how.
	 *
	 * @param int   $request_id   Request id.
	 * @param int   $placement_id Placement id.
	 * @param float $amount       Amount due.
	 * @return void
	 */
	public static function on_wall_approved( $request_id, $placement_id, $amount ): void {
		unset( $placement_id );
		if ( (float) $amount <= 0 ) {
			return;
		}
		$request_id = (int) $request_id;
		self::to_member(
			'wall_approved',
			(int) get_post_meta( $request_id, \Flotille\Manifest\Wall\Post_Types::META_USER, true ),
			/* translators: %s: site name. */
			__( '[%s] Your wall area is approved', 'flotille-manifest' ),
			array_merge(
				array( __( 'Your request for an area of the Pixel Wall is approved. The area is held for you.', 'flotille-manifest' ) ),
				self::payment_lines( 'wall', $request_id, (float) $amount, (int) get_post_meta( $request_id, \Flotille\Manifest\Wall\Post_Types::META_PAY_BY, true ) )
			),
			array( 'id' => $request_id )
		);
	}

	/**
	 * Tells the member their logo is on the wall, and until when.
	 *
	 * @param int $request_id   Request id.
	 * @param int $placement_id Placement id.
	 * @param int $end          End (UTC timestamp).
	 * @return void
	 */
	public static function on_wall_paid( $request_id, $placement_id, $end ): void {
		unset( $placement_id );
		self::to_member(
			'wall_paid',
			(int) get_post_meta( (int) $request_id, \Flotille\Manifest\Wall\Post_Types::META_USER, true ),
			/* translators: %s: site name. */
			__( '[%s] Your logo is on the wall', 'flotille-manifest' ),
			array(
				sprintf(
					/* translators: %s: date. */
					__( 'Thank you: your logo is on the Pixel Wall until %s, and your entry is a sponsor until then.', 'flotille-manifest' ),
					wp_date( (string) get_option( 'date_format' ), (int) $end )
				),
			),
			array( 'id' => (int) $request_id )
		);
	}

	/**
	 * Tells the member a wall approval was not paid in time.
	 *
	 * @param int $request_id Request id.
	 * @return void
	 */
	public static function on_wall_expired( $request_id ): void {
		self::to_member(
			'wall_expired',
			(int) get_post_meta( (int) $request_id, \Flotille\Manifest\Wall\Post_Types::META_USER, true ),
			/* translators: %s: site name. */
			__( '[%s] Your wall area expired', 'flotille-manifest' ),
			array( __( 'Your approved area of the Pixel Wall was not paid in time, so it is free again. You can choose an area again on the wall.', 'flotille-manifest' ) ),
			array( 'id' => (int) $request_id )
		);
	}

	/**
	 * How to pay: the amount, the deadline and the link (FluentCart), or that the site arranges it.
	 *
	 * @param string $kind   wall or sponsor.
	 * @param int    $id     Request id.
	 * @param float  $amount Amount due.
	 * @param int    $pay_by Deadline (UTC timestamp).
	 * @return array<int, string>
	 */
	private static function payment_lines( string $kind, int $id, float $amount, int $pay_by ): array {
		$lines   = array(
			'',
			sprintf(
				/* translators: 1: amount, 2: date. */
				__( 'Amount due: %1$s, to pay by %2$s.', 'flotille-manifest' ),
				\Flotille\Manifest\Payments::amount_text( $amount ),
				wp_date( (string) get_option( 'date_format' ), $pay_by )
			),
		);
		$url     = \Flotille\Manifest\Payments::pay_url( $kind, $id );
		$lines[] = '' !== $url
			? __( 'Pay here (sign in first):', 'flotille-manifest' ) . ' ' . $url
			: __( 'The site will contact you to arrange the payment.', 'flotille-manifest' );
		return $lines;
	}

	/**
	 * A person as "Name <email>".
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	private static function who( int $user_id ): string {
		$user = get_userdata( $user_id );
		return $user ? $user->display_name . ' <' . $user->user_email . '>' : '#' . $user_id;
	}

	/**
	 * An email to the reviewers (the "notify on claims" setting covers it).
	 *
	 * @param string               $event   Event key.
	 * @param string               $subject Subject, with %s for the site name.
	 * @param string               $line    What happened.
	 * @param array<string, mixed> $context Context for the filter.
	 * @param string               $review  Where to review it (default: Claims & edits).
	 * @return void
	 */
	private static function to_reviewers( string $event, string $subject, string $line, array $context, string $review = '' ): void {
		$recipients = self::moderator_emails();
		if ( ! self::enabled( 'notify_admins_on_claim' ) || empty( $recipients ) ) {
			return;
		}
		self::send(
			$event,
			array(
				'to'      => $recipients,
				'subject' => sprintf( $subject, self::blogname() ),
				'message' => implode( "\n", array( $line, '', __( 'Review it:', 'flotille-manifest' ) . ' ' . ( '' !== $review ? $review : self::queue_url() ) ) ),
			),
			$context
		);
	}

	/**
	 * An email to a member (the "notify the person" setting covers it).
	 *
	 * @param string               $event   Event key.
	 * @param int                  $user_id Member id.
	 * @param string               $subject Subject, with %s for the site name.
	 * @param array<int, string>   $lines   Lines.
	 * @param array<string, mixed> $context Context for the filter.
	 * @return void
	 */
	private static function to_member( string $event, int $user_id, string $subject, array $lines, array $context ): void {
		$user = get_userdata( $user_id );
		if ( ! self::enabled( 'notify_claimant' ) || ! $user || ! is_email( $user->user_email ) ) {
			return;
		}
		self::send(
			$event,
			array(
				'to'      => $user->user_email,
				'subject' => sprintf( $subject, self::blogname() ),
				'message' => implode(
					"\n",
					array_merge(
						array(
							/* translators: %s: person's display name. */
							sprintf( __( 'Hi %s,', 'flotille-manifest' ), $user->display_name ),
							'',
						),
						$lines
					)
				),
			),
			array_merge( $context, array( 'user_id' => $user_id ) )
		);
	}

	/**
	 * Tells the reviewers that someone asked to join the directory (the "notify on claims" setting covers it).
	 *
	 * @param int $join_id Join request id.
	 * @param int $user_id Requester id.
	 * @return void
	 */
	public static function on_join_requested( $join_id, $user_id ): void {
		if ( ! self::enabled( 'notify_admins_on_claim' ) ) {
			return;
		}
		$recipients = self::moderator_emails();
		$user       = get_userdata( (int) $user_id );
		if ( empty( $recipients ) || ! $user ) {
			return;
		}
		self::send(
			'join_requested',
			array(
				'to'      => $recipients,
				'subject' => sprintf(
					/* translators: %s: site name. */
					__( '[%s] Someone asked to join the directory', 'flotille-manifest' ),
					self::blogname()
				),
				'message' => implode(
					"\n",
					array(
						sprintf(
							/* translators: %s: requester's name and email address. */
							__( '%s asked to join the directory.', 'flotille-manifest' ),
							$user->display_name . ' <' . $user->user_email . '>'
						),
						'',
						__( 'Review it:', 'flotille-manifest' ) . ' ' . self::queue_url(),
					)
				),
			),
			array(
				'join_id' => (int) $join_id,
				'user_id' => (int) $user_id,
			)
		);
	}

	/**
	 * Tells a new member they joined, and how to add or claim an entry.
	 *
	 * @param int $join_id Join request id.
	 * @param int $user_id New member id.
	 * @return void
	 */
	public static function on_join_approved( $join_id, $user_id ): void {
		$user = get_userdata( (int) $user_id );
		if ( ! self::enabled( 'notify_claimant' ) || ! $user || ! is_email( $user->user_email ) ) {
			return;
		}
		self::send(
			'join_approved',
			array(
				'to'      => $user->user_email,
				'subject' => sprintf(
					/* translators: %s: site name. */
					__( '[%s] Welcome to the directory', 'flotille-manifest' ),
					self::blogname()
				),
				'message' => implode(
					"\n",
					array(
						sprintf(
							/* translators: %s: person's display name. */
							__( 'Hi %s,', 'flotille-manifest' ),
							$user->display_name
						),
						'',
						__( 'Your request to join the directory has been approved. You can now add your entry (it is published after review), or claim an entry that is already listed.', 'flotille-manifest' ),
						'',
						__( 'Add your entry:', 'flotille-manifest' ) . ' ' . admin_url( 'post-new.php?post_type=' . Post_Types::POST_TYPE ),
						__( 'Your entries:', 'flotille-manifest' ) . ' ' . admin_url( 'edit.php?post_type=' . Post_Types::POST_TYPE ),
					)
				),
			),
			array(
				'join_id' => (int) $join_id,
				'user_id' => (int) $user_id,
			)
		);
	}

	/**
	 * Tells someone their request to join was not approved.
	 *
	 * @param int    $join_id Join request id.
	 * @param int    $user_id Requester id.
	 * @param string $reason  Optional reason.
	 * @return void
	 */
	public static function on_join_rejected( $join_id, $user_id, $reason = '' ): void {
		$user = get_userdata( (int) $user_id );
		if ( ! self::enabled( 'notify_claimant' ) || ! $user || ! is_email( $user->user_email ) ) {
			return;
		}
		$lines = array(
			sprintf(
				/* translators: %s: person's display name. */
				__( 'Hi %s,', 'flotille-manifest' ),
				$user->display_name
			),
			'',
			__( 'Your request to join the directory was not approved.', 'flotille-manifest' ),
		);
		if ( '' !== trim( (string) $reason ) ) {
			$lines[] = '';
			$lines[] = __( 'Reason:', 'flotille-manifest' ) . ' ' . trim( (string) $reason );
		}
		$lines[] = '';
		$lines[] = __( 'If you think this is a mistake, reply to this email to get in touch.', 'flotille-manifest' );
		self::send(
			'join_rejected',
			array(
				'to'      => $user->user_email,
				'subject' => sprintf(
					/* translators: %s: site name. */
					__( '[%s] Your request to join the directory was not approved', 'flotille-manifest' ),
					self::blogname()
				),
				'message' => implode( "\n", $lines ),
			),
			array(
				'join_id' => (int) $join_id,
				'user_id' => (int) $user_id,
				'reason'  => (string) $reason,
			)
		);
	}

	/**
	 * Tells the reviewers that a member submitted a new entry for review (the "notify on claims" setting covers it).
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       The entry.
	 * @return void
	 */
	public static function on_entry_submitted( $new_status, $old_status, $post ): void {
		if ( 'pending' !== $new_status || 'pending' === $old_status || ! $post instanceof \WP_Post || Post_Types::POST_TYPE !== $post->post_type ) {
			return;
		}
		if ( ! self::enabled( 'notify_admins_on_claim' ) || ! Ownership::is_member( (int) $post->post_author ) ) {
			return;
		}
		$recipients = self::moderator_emails();
		$user       = get_userdata( (int) $post->post_author );
		if ( empty( $recipients ) || ! $user ) {
			return;
		}
		self::send(
			'entry_submitted',
			array(
				'to'      => $recipients,
				'subject' => sprintf(
					/* translators: %s: site name. */
					__( '[%s] A new directory entry is waiting for review', 'flotille-manifest' ),
					self::blogname()
				),
				'message' => implode(
					"\n",
					array(
						sprintf(
							/* translators: 1: member's name and email address, 2: entry title. */
							__( '%1$s submitted the entry "%2$s".', 'flotille-manifest' ),
							$user->display_name . ' <' . $user->user_email . '>',
							get_the_title( $post )
						),
						'',
						__( 'Review it:', 'flotille-manifest' ) . ' ' . get_edit_post_link( $post->ID, 'raw' ),
					)
				),
			),
			array(
				'entry_id' => (int) $post->ID,
				'user_id'  => (int) $post->post_author,
			)
		);
	}

	/**
	 * The review screen's address.
	 *
	 * @return string
	 */
	private static function queue_url(): string {
		return admin_url( 'edit.php?post_type=' . Post_Types::POST_TYPE . '&page=' . Moderation::SLUG );
	}

	/**
	 * Notify the claimant that they now manage the listing.
	 *
	 * @param int $claim_id Claim id.
	 * @param int $entry_id Entry id.
	 * @param int $user_id  New owner id.
	 * @return void
	 */
	public static function on_approved( $claim_id, $entry_id, $user_id ): void {
		unset( $claim_id );
		if ( ! self::enabled( 'notify_claimant' ) ) {
			return;
		}

		$user = get_userdata( (int) $user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}

		$title     = get_the_title( (int) $entry_id );
		$edit_link = get_edit_post_link( (int) $entry_id, 'raw' );
		$view_link = get_permalink( (int) $entry_id );

		$lines = array(
			sprintf(
				/* translators: %s: person's display name. */
				__( 'Hi %s,', 'flotille-manifest' ),
				$user->display_name
			),
			'',
			sprintf(
				/* translators: %s: listing title. */
				__( 'Your request to manage the listing "%s" has been approved. You can now edit it.', 'flotille-manifest' ),
				$title
			),
		);
		if ( $edit_link ) {
			$lines[] = '';
			$lines[] = __( 'Edit your listing:', 'flotille-manifest' ) . ' ' . $edit_link;
		}
		if ( $view_link ) {
			$lines[] = __( 'View it on the site:', 'flotille-manifest' ) . ' ' . $view_link;
		}

		self::send(
			'claim_approved',
			array(
				'to'      => $user->user_email,
				'subject' => sprintf(
					/* translators: 1: site name, 2: listing title. */
					__( '[%1$s] Your claim for "%2$s" was approved', 'flotille-manifest' ),
					self::blogname(),
					$title
				),
				'message' => implode( "\n", $lines ),
			),
			array(
				'entry_id' => (int) $entry_id,
				'user_id'  => (int) $user_id,
			)
		);
	}

	/**
	 * Notify the claimant that their request was declined.
	 *
	 * @param int    $claim_id   Claim id.
	 * @param int    $entry_id   Entry id.
	 * @param int    $user_id    Requester id.
	 * @param int    $decided_by Reviewer id.
	 * @param string $reason     Optional reason.
	 * @return void
	 */
	public static function on_rejected( $claim_id, $entry_id, $user_id, $decided_by, $reason = '' ): void {
		unset( $claim_id, $decided_by );
		if ( ! self::enabled( 'notify_claimant' ) ) {
			return;
		}

		$user = get_userdata( (int) $user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			return;
		}

		$title = get_the_title( (int) $entry_id );

		$lines = array(
			sprintf(
				/* translators: %s: person's display name. */
				__( 'Hi %s,', 'flotille-manifest' ),
				$user->display_name
			),
			'',
			sprintf(
				/* translators: %s: listing title. */
				__( 'Your request to manage the listing "%s" was not approved.', 'flotille-manifest' ),
				$title
			),
		);
		if ( '' !== trim( (string) $reason ) ) {
			$lines[] = '';
			$lines[] = __( 'Reason:', 'flotille-manifest' ) . ' ' . trim( (string) $reason );
		}
		$lines[] = '';
		$lines[] = __( 'If you think this is a mistake, reply to this email to get in touch.', 'flotille-manifest' );

		self::send(
			'claim_rejected',
			array(
				'to'      => $user->user_email,
				'subject' => sprintf(
					/* translators: 1: site name, 2: listing title. */
					__( '[%1$s] Your claim for "%2$s" was not approved', 'flotille-manifest' ),
					self::blogname(),
					$title
				),
				'message' => implode( "\n", $lines ),
			),
			array(
				'entry_id' => (int) $entry_id,
				'user_id'  => (int) $user_id,
				'reason'   => (string) $reason,
			)
		);
	}

	/**
	 * Optionally tell the moderators a new claim is waiting.
	 *
	 * @param int $claim_id Claim id.
	 * @param int $entry_id Entry id.
	 * @param int $user_id  Requester id.
	 * @return void
	 */
	public static function on_requested( $claim_id, $entry_id, $user_id ): void {
		unset( $claim_id );
		if ( ! self::enabled( 'notify_admins_on_claim' ) ) {
			return;
		}

		$recipients = self::moderator_emails();
		if ( empty( $recipients ) ) {
			return;
		}

		$user  = get_userdata( (int) $user_id );
		$title = get_the_title( (int) $entry_id );
		$who   = $user ? $user->display_name . ' <' . $user->user_email . '>' : __( 'A member', 'flotille-manifest' );
		$queue = admin_url( 'edit.php?post_type=' . Post_Types::POST_TYPE . '&page=' . Moderation::SLUG );

		self::send(
			'claim_requested',
			array(
				'to'      => $recipients,
				'subject' => sprintf(
					/* translators: %s: site name. */
					__( '[%s] A directory listing claim is awaiting review', 'flotille-manifest' ),
					self::blogname()
				),
				'message' => implode(
					"\n",
					array(
						sprintf(
							/* translators: 1: requester, 2: listing title. */
							__( '%1$s asked to manage the listing "%2$s".', 'flotille-manifest' ),
							$who,
							$title
						),
						'',
						__( 'Review it:', 'flotille-manifest' ) . ' ' . $queue,
					)
				),
			),
			array(
				'entry_id' => (int) $entry_id,
				'user_id'  => (int) $user_id,
			)
		);
	}

	/**
	 * Send one notification, after giving filters a chance to rewrite or
	 * suppress it.
	 *
	 * @param string              $event   Event key.
	 * @param array<string,mixed> $email   `{ to, subject, message, headers? }`.
	 * @param array<string,mixed> $context Extra context for the filter.
	 * @return void
	 */
	private static function send( string $event, array $email, array $context ): void {
		/**
		 * Master switch for every plugin-sent notification email.
		 *
		 * @param bool   $send  Default true.
		 * @param string $event Event key.
		 */
		if ( ! apply_filters( 'flotille_manifest_send_notifications', true, $event ) ) {
			return;
		}

		$email = wp_parse_args(
			$email,
			array(
				'to'      => '',
				'subject' => '',
				'message' => '',
				'headers' => array(),
			)
		);

		/**
		 * Filter a claim notification email before it is sent. Return an empty
		 * `to` (or `false`) to skip it.
		 *
		 * @param array<string,mixed>|false $email   `{ to, subject, message, headers }`.
		 * @param string                    $event   Event key: claim_requested, claim_approved, claim_rejected,
		 *                                           join_requested, join_approved, join_rejected, entry_submitted,
		 *                                           sponsor_requested, sponsor_approved, sponsor_rejected, sponsor_paid,
		 *                                           sponsor_expired, sponsor_ends_soon, wall_requested, wall_approved,
		 *                                           wall_paid, wall_expired or payment_unmatched.
		 * @param array<string,mixed>       $context `{ entry_id, user_id, ... }`.
		 */
		$email = apply_filters( 'flotille_manifest_notification_email', $email, $event, $context );

		if ( ! is_array( $email ) || empty( $email['to'] ) || empty( $email['subject'] ) ) {
			return;
		}

		wp_mail( $email['to'], $email['subject'], (string) $email['message'], $email['headers'] ?? array() );
	}

	/**
	 * Whether an event's Settings toggle is on.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	private static function enabled( string $key ): bool {
		return ! empty( Settings::get()[ $key ] );
	}

	/**
	 * The site name, decoded for a plain-text subject line.
	 *
	 * @return string
	 */
	private static function blogname(): string {
		return wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Where moderator notices go: the configured address, else everyone who can
	 * review, else the site admin.
	 *
	 * @return string[]
	 */
	private static function moderator_emails(): array {
		$configured = trim( (string) ( Settings::get()['notify_admins_email'] ?? '' ) );
		if ( '' !== $configured ) {
			return array_values( array_filter( array_map( 'trim', explode( ',', $configured ) ), static fn( string $email ): bool => false !== is_email( $email ) ) );
		}

		$users  = get_users(
			array(
				'capability' => 'edit_others_' . Roles::CAP_PLURAL,
				'fields'     => array( 'user_email' ),
			)
		);
		$emails = array_filter( array_map( 'strval', wp_list_pluck( $users, 'user_email' ) ), static fn( string $email ): bool => false !== is_email( $email ) );

		return ! empty( $emails ) ? array_values( $emails ) : array( get_bloginfo( 'admin_email' ) );
	}
}

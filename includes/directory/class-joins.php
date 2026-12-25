<?php
/**
 * Requests to join the directory: a signed-in person asks to become a Directory Member of the site; a reviewer
 * approves (the person gets the member role on this site and may then add entries and claim existing ones) or
 * rejects, with a reason. Kept in the claims table: a row with entry 0 and method METHOD.
 *
 * Joining follows the claims settings: off when "Let members claim & manage listings" is off; approved automatically
 * when the claim mode says so and the person is entitled (the same FluentCRM rule as claims, when it is on).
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
 * Join requests.
 *
 * @phpstan-import-type ClaimRow from Claims
 */
final class Joins {

	/** The claims table's method of a join request. */
	public const METHOD = 'join';

	/**
	 * Whether a claims-table row is a join request.
	 *
	 * @param object $row Claims-table row.
	 * @return bool
	 */
	public static function is_join( object $row ): bool {
		return 0 === (int) ( $row->entry_id ?? -1 ) && self::METHOD === (string) ( $row->method ?? '' );
	}

	/**
	 * Whether joining is open on this site (the claims switch).
	 *
	 * @return bool
	 */
	public static function open(): bool {
		return ! empty( Settings::get()['claim_enabled'] );
	}

	/**
	 * Whether a user is already a member of the directory on this site: the member role, or anyone who edits
	 * entries (editors and administrators).
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function is_member( int $user_id ): bool {
		if ( $user_id < 1 || ! get_userdata( $user_id ) ) {
			return false;
		}
		if ( is_multisite() && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
			return false;
		}
		return user_can( $user_id, 'edit_' . Roles::CAP_PLURAL );
	}

	/**
	 * The pending join request of a user, if any.
	 *
	 * @param int $user_id User id.
	 * @return ClaimRow|null
	 */
	public static function pending_for( int $user_id ): ?object {
		if ( $user_id < 1 || ! Install::installed() ) {
			return null;
		}
		$rows = Claims::for_user( $user_id, Claims::STATUS_PENDING, 'join' );
		return $rows[0] ?? null;
	}

	/**
	 * What applies to a user: anon (not signed in), closed (joining is off), member, pending or can_join.
	 *
	 * @param int $user_id User id (0: not signed in).
	 * @return string
	 */
	public static function state_for( int $user_id ): string {
		if ( $user_id < 1 ) {
			return 'anon';
		}
		if ( self::is_member( $user_id ) ) {
			return 'member';
		}
		if ( ! self::open() ) {
			return 'closed';
		}
		return null !== self::pending_for( $user_id ) ? 'pending' : 'can_join';
	}

	/**
	 * Whether a user may ask to join (the claim rule without an entry: FluentCRM tags when that integration is on).
	 *
	 * @param int $user_id User id.
	 * @return bool
	 */
	public static function can_join( int $user_id ): bool {
		$resolved = Entitlement::check( $user_id, array( 'channel' => 'join' ) );

		/**
		 * Filters whether a signed-in user may ask to join the directory.
		 *
		 * @param bool $allowed Whether the user may ask.
		 * @param int  $user_id User id.
		 */
		return (bool) apply_filters( 'flotille_manifest_can_join', self::open() && $resolved['allowed'], $user_id );
	}

	/**
	 * Files a join request (approved at once when the claim mode approves entitled people automatically).
	 *
	 * @param int    $user_id User id.
	 * @param string $note    Optional note for the reviewer.
	 * @return int|WP_Error The request's id, or an error.
	 */
	public static function request( int $user_id, string $note = '' ) {
		if ( $user_id < 1 || ! get_userdata( $user_id ) ) {
			return new WP_Error( 'flotille_manifest_join_no_user', __( 'Sign in to ask to join the directory.', 'flotille-manifest' ), array( 'status' => 401 ) );
		}
		if ( self::is_member( $user_id ) ) {
			return new WP_Error( 'flotille_manifest_join_member', __( 'You are already a member of this directory.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}
		if ( ! self::open() ) {
			return new WP_Error( 'flotille_manifest_join_closed', __( 'This directory does not take new members.', 'flotille-manifest' ), array( 'status' => 403 ) );
		}
		if ( null !== self::pending_for( $user_id ) ) {
			return new WP_Error( 'flotille_manifest_join_pending', __( 'Your request to join is already waiting for review.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}
		if ( ! self::can_join( $user_id ) ) {
			return new WP_Error( 'flotille_manifest_join_not_entitled', __( 'Your account cannot join this directory.', 'flotille-manifest' ), array( 'status' => 403 ) );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own claims table (no object cache).
		$inserted = $wpdb->insert(
			Install::claims_table(),
			array(
				'entry_id' => 0,
				'user_id'  => $user_id,
				'status'   => Claims::STATUS_PENDING,
				'method'   => self::METHOD,
				'note'     => mb_substr( sanitize_textarea_field( $note ), 0, Claims::NOTE_LENGTH ),
				'created'  => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);
		if ( false === $inserted ) {
			return new WP_Error( 'flotille_manifest_join_failed', __( 'Your request could not be saved. Please try again.', 'flotille-manifest' ), array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;

		/**
		 * Fires when someone asks to join the directory.
		 *
		 * @param int $id      Join request id.
		 * @param int $user_id Requester id.
		 */
		do_action( 'flotille_manifest_join_requested', $id, $user_id );

		/**
		 * Filters whether a join request is approved at once (by default: the claim mode approves entitled people).
		 *
		 * @param bool $auto    Approve now.
		 * @param int  $user_id Requester id.
		 */
		$auto = (bool) apply_filters( 'flotille_manifest_join_auto_approve', 'auto_if_entitled' === ( Settings::get()['claim_mode'] ?? 'manual' ), $user_id );
		if ( $auto ) {
			$row = Claims::get( $id );
			if ( $row ) {
				self::approve( $row, 0 );
			}
		}
		return $id;
	}

	/**
	 * Approves a pending join request (called by Claims::approve()): the person becomes a Directory Member of this
	 * site.
	 *
	 * @param object $row        The request (a claims-table row).
	 * @param int    $decided_by Reviewer id (0: automatic).
	 * @phpstan-param ClaimRow $row
	 * @return true|WP_Error
	 */
	public static function approve( object $row, int $decided_by ) {
		$user_id = (int) $row->user_id;
		$user    = get_userdata( $user_id );
		if ( ! $user ) {
			Claims::set_status( (int) $row->id, Claims::STATUS_REJECTED, $decided_by );
			return new WP_Error( 'flotille_manifest_join_stale', __( 'That person no longer has an account.', 'flotille-manifest' ), array( 'status' => 410 ) );
		}
		if ( is_multisite() && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
			add_user_to_blog( get_current_blog_id(), $user_id, Roles::MEMBER_ROLE );
		} elseif ( ! user_can( $user, 'edit_' . Roles::CAP_PLURAL ) ) {
			$user->add_role( Roles::MEMBER_ROLE );
		}
		Claims::set_status( (int) $row->id, Claims::STATUS_APPROVED, $decided_by );

		/**
		 * Fires after a join request is approved and the person is a Directory Member of the site.
		 *
		 * @param int $id      Join request id.
		 * @param int $user_id New member id.
		 */
		do_action( 'flotille_manifest_join_approved', (int) $row->id, $user_id );
		return true;
	}

	/**
	 * Rejects a pending join request (called by Claims::reject()).
	 *
	 * @param object $row        The request (a claims-table row).
	 * @param int    $decided_by Reviewer id.
	 * @param string $reason     Optional reason, emailed.
	 * @phpstan-param ClaimRow $row
	 * @return true
	 */
	public static function reject( object $row, int $decided_by, string $reason = '' ): bool {
		Claims::set_status( (int) $row->id, Claims::STATUS_REJECTED, $decided_by );

		/**
		 * Fires after a join request is rejected.
		 *
		 * @param int    $id      Join request id.
		 * @param int    $user_id Requester id.
		 * @param string $reason  Optional reason for the requester.
		 */
		do_action( 'flotille_manifest_join_rejected', (int) $row->id, (int) $row->user_id, sanitize_textarea_field( $reason ) );
		return true;
	}
}

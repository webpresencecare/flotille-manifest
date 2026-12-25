<?php
/**
 * "Claim this listing" — a member asks to own/manage an existing entry; an
 * editor approves; the member becomes the entry's `post_author`.
 *
 * Rows live in `{prefix}flotille_manifest_claims` (the workflow / audit trail);
 * ownership itself is native `post_author` (see {@see Ownership}). A claim is
 * only offered for entries of a **claimable** type ({@see Schema::type_is_claimable()})
 * that are not already owned by a real user.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Claim workflow + storage.
 *
 * @phpstan-type ClaimRow object{id: string, entry_id: string, user_id: string, status: string, method: string, note: string, decided_by: string, created: string, decided: string|null}
 */
class Claims {

	public const STATUS_PENDING  = 'pending';
	public const STATUS_APPROVED = 'approved';
	public const STATUS_REJECTED = 'rejected';
	public const STATUS_RELEASED = 'released';

	/** Most characters kept of a requester's note: claims, requests to join and sponsor requests (one table, one note column). */
	public const NOTE_LENGTH = 1000;

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'deleted_post', array( __CLASS__, 'on_deleted_post' ), 10, 2 );
	}

	/**
	 * Drop an entry's claims when it is permanently deleted.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public static function on_deleted_post( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || Post_Types::POST_TYPE !== $post->post_type ) {
			return;
		}

		self::purge_entry( (int) $post_id );
	}

	/**
	 * The claim state of an entry for a given user, for the front-end button.
	 *
	 * @param int $entry_id Entry id.
	 * @param int $user_id  User id (0 → not logged in).
	 * @return string One of: anon, owner, pending, claimable, unavailable.
	 */
	public static function state_for( int $entry_id, int $user_id ): string {
		$post = get_post( $entry_id );
		if ( ! $post || Post_Types::POST_TYPE !== $post->post_type ) {
			return 'unavailable';
		}

		if ( empty( Settings::get()['claim_enabled'] ) ) {
			return 'unavailable';
		}

		if ( ! Schema::type_is_claimable( Post_Types::entry_type( $entry_id ) ) ) {
			return 'unavailable';
		}

		if ( $user_id < 1 ) {
			return 'anon';
		}

		if ( Ownership::is_owner( $user_id, $entry_id ) ) {
			return 'owner';
		}

		if ( self::has_pending( $entry_id, $user_id ) ) {
			return 'pending';
		}

		// Owners and pending claimants keep their state above; a NEW claim needs a
		// published listing (same rule as request()).
		if ( 'publish' !== $post->post_status || Ownership::is_owned( $entry_id ) ) {
			return 'unavailable';
		}

		return 'claimable';
	}

	/**
	 * File a claim request.
	 *
	 * @param int    $entry_id Entry id.
	 * @param int    $user_id  Requesting user id.
	 * @param string $method   How the claim was made (e.g. 'button', 'admin').
	 * @param string $note     Optional free-text note from the requester.
	 * @return int|\WP_Error New claim id, or an error.
	 */
	public static function request( int $entry_id, int $user_id, string $method = 'button', string $note = '' ) {
		$post = get_post( $entry_id );
		// Only published listings can be claimed: the REST route takes any id, and a
		// draft/private entry is nobody's public listing yet (and with auto-approve,
		// claiming it would hand ownership of unpublished content to whoever guessed the id).
		if ( ! $post || Post_Types::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return new \WP_Error( 'flotille_manifest_claim_no_entry', __( 'That entry does not exist.', 'flotille-manifest' ), array( 'status' => 404 ) );
		}
		if ( $user_id < 1 || ! get_userdata( $user_id ) ) {
			return new \WP_Error( 'flotille_manifest_claim_no_user', __( 'You must be signed in to claim a listing.', 'flotille-manifest' ), array( 'status' => 401 ) );
		}
		if ( ! Schema::type_is_claimable( Post_Types::entry_type( $entry_id ) ) ) {
			return new \WP_Error( 'flotille_manifest_claim_not_claimable', __( 'This kind of listing cannot be claimed.', 'flotille-manifest' ), array( 'status' => 403 ) );
		}
		if ( Ownership::is_owner( $user_id, $entry_id ) ) {
			return new \WP_Error( 'flotille_manifest_claim_already_owner', __( 'You already manage this listing.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}
		if ( Ownership::is_owned( $entry_id ) ) {
			return new \WP_Error( 'flotille_manifest_claim_taken', __( 'This listing is already managed by someone else.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}
		if ( self::has_pending( $entry_id, $user_id ) ) {
			return new \WP_Error( 'flotille_manifest_claim_pending', __( 'Your claim for this listing is already awaiting review.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}
		if ( ! Entitlement::can_claim( $user_id, $entry_id ) ) {
			return new \WP_Error( 'flotille_manifest_claim_not_entitled', __( 'Your account is not eligible to claim a listing.', 'flotille-manifest' ), array( 'status' => 403 ) );
		}

		global $wpdb;
		$table = Install::claims_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom workflow table, no object cache.
		$wpdb->insert(
			$table,
			array(
				'entry_id' => $entry_id,
				'user_id'  => $user_id,
				'status'   => self::STATUS_PENDING,
				'method'   => substr( sanitize_key( $method ), 0, 40 ),
				'note'     => mb_substr( sanitize_textarea_field( $note ), 0, self::NOTE_LENGTH ),
				'created'  => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s' )
		);

		$claim_id = (int) $wpdb->insert_id;

		/**
		 * Fires when a member requests a claim.
		 *
		 * @param int $claim_id Claim id.
		 * @param int $entry_id Entry id.
		 * @param int $user_id  Requester id.
		 */
		do_action( 'flotille_manifest_claim_requested', $claim_id, $entry_id, $user_id );

		if ( Entitlement::should_auto_approve( $user_id, $entry_id ) ) {
			self::approve( $claim_id, 0 );
		}

		return $claim_id;
	}

	/**
	 * Approve a pending claim: bind the user as owner, grant the member role,
	 * reject any competing pending claims.
	 *
	 * @param int $claim_id   Claim id.
	 * @param int $decided_by Reviewer user id (0 = system / auto).
	 * @return true|\WP_Error
	 */
	public static function approve( int $claim_id, int $decided_by = 0 ) {
		$claim = self::get( $claim_id );
		if ( ! $claim ) {
			return new \WP_Error( 'flotille_manifest_claim_missing', __( 'Claim not found.', 'flotille-manifest' ), array( 'status' => 404 ) );
		}
		if ( self::STATUS_PENDING !== $claim->status ) {
			return new \WP_Error( 'flotille_manifest_claim_not_pending', __( 'That claim is no longer pending.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}
		if ( Joins::is_join( $claim ) ) {
			return Joins::approve( $claim, $decided_by );
		}
		if ( Sponsors::is_sponsor_row( $claim ) ) {
			return Sponsors::approve( $claim, $decided_by );
		}

		$entry_id = (int) $claim->entry_id;
		$user_id  = (int) $claim->user_id;

		if ( ! get_userdata( $user_id ) || ! get_post( $entry_id ) ) {
			self::set_status( $claim_id, self::STATUS_REJECTED, $decided_by );
			return new \WP_Error( 'flotille_manifest_claim_stale', __( 'The user or entry no longer exists.', 'flotille-manifest' ), array( 'status' => 410 ) );
		}

		// Make sure the user can actually reach this site's admin + hold the role.
		$user = new \WP_User( $user_id );
		if ( is_multisite() && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
			add_user_to_blog( get_current_blog_id(), $user_id, Roles::MEMBER_ROLE );
		} elseif ( ! in_array( Roles::MEMBER_ROLE, (array) $user->roles, true ) ) {
			$user->add_role( Roles::MEMBER_ROLE );
		}

		Ownership::set_owner( $entry_id, $user_id );
		self::set_status( $claim_id, self::STATUS_APPROVED, $decided_by );

		// Any other pending claims on the same entry lose.
		foreach ( self::for_entry( $entry_id, self::STATUS_PENDING ) as $other ) {
			if ( (int) $other->id !== $claim_id ) {
				self::set_status( (int) $other->id, self::STATUS_REJECTED, $decided_by );
			}
		}

		/**
		 * Fires after a claim is approved and the user is bound as owner.
		 *
		 * @param int $claim_id Claim id.
		 * @param int $entry_id Entry id.
		 * @param int $user_id  New owner id.
		 */
		do_action( 'flotille_manifest_claim_approved', $claim_id, $entry_id, $user_id );

		return true;
	}

	/**
	 * Reject a pending claim.
	 *
	 * @param int    $claim_id   Claim id.
	 * @param int    $decided_by Reviewer user id.
	 * @param string $reason     Optional reason shown to the requester.
	 * @return true|\WP_Error
	 */
	public static function reject( int $claim_id, int $decided_by = 0, string $reason = '' ) {
		$claim = self::get( $claim_id );
		if ( ! $claim ) {
			return new \WP_Error( 'flotille_manifest_claim_missing', __( 'Claim not found.', 'flotille-manifest' ), array( 'status' => 404 ) );
		}
		if ( self::STATUS_PENDING !== $claim->status ) {
			return new \WP_Error( 'flotille_manifest_claim_not_pending', __( 'That claim is no longer pending.', 'flotille-manifest' ), array( 'status' => 409 ) );
		}

		if ( Joins::is_join( $claim ) ) {
			return Joins::reject( $claim, $decided_by, $reason );
		}
		if ( Sponsors::is_sponsor_row( $claim ) ) {
			return Sponsors::reject( $claim, $decided_by, $reason );
		}

		self::set_status( $claim_id, self::STATUS_REJECTED, $decided_by );

		/**
		 * Fires after a claim is rejected.
		 *
		 * @param int    $claim_id   Claim id.
		 * @param int    $entry_id   Entry id.
		 * @param int    $user_id    Requester id.
		 * @param int    $decided_by Reviewer id.
		 * @param string $reason     Optional reason for the requester.
		 */
		do_action( 'flotille_manifest_claim_rejected', $claim_id, (int) $claim->entry_id, (int) $claim->user_id, $decided_by, sanitize_textarea_field( $reason ) );

		return true;
	}

	/**
	 * An owner voluntarily releases a listing they manage.
	 *
	 * @param int $entry_id Entry id.
	 * @param int $user_id  Current owner id.
	 * @return true|\WP_Error
	 */
	public static function release( int $entry_id, int $user_id ) {
		if ( $entry_id < 1 || ! Ownership::is_owner( $user_id, $entry_id ) ) {
			return new \WP_Error( 'flotille_manifest_claim_not_owner', __( 'You do not manage this listing.', 'flotille-manifest' ), array( 'status' => 403 ) );
		}

		Ownership::set_owner( $entry_id, 0 );
		// Drop any unreviewed member edit (see {@see Member_Edits}).
		delete_post_meta( $entry_id, 'flotille_manifest_pending_changes' );

		foreach ( self::for_entry( $entry_id, self::STATUS_APPROVED ) as $row ) {
			if ( (int) $row->user_id === $user_id ) {
				self::set_status( (int) $row->id, self::STATUS_RELEASED, $user_id );
			}
		}

		/**
		 * Fires after an owner releases a listing.
		 *
		 * @param int $entry_id Entry id.
		 * @param int $user_id  Former owner id.
		 */
		do_action( 'flotille_manifest_claim_released', $entry_id, $user_id );

		return true;
	}

	/**
	 * Load one claim row.
	 *
	 * @param int $claim_id Claim id.
	 * @return ClaimRow|null
	 */
	public static function get( int $claim_id ): ?object {
		global $wpdb;
		$table = Install::claims_table();

		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is $wpdb->prefix + a fixed literal.
			"SELECT * FROM {$table} WHERE id = %d",
			$claim_id
		);
		/**
		 * One row of the claims table, or none.
		 *
		 * @var ClaimRow|null $row
		 */
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- $sql is a $wpdb->prepare() result.
		$row = $wpdb->get_row( $sql );

		return is_object( $row ) ? $row : null;
	}

	/**
	 * Whether a user has a pending claim on an entry.
	 *
	 * @param int $entry_id Entry id.
	 * @param int $user_id  User id.
	 * @return bool
	 */
	public static function has_pending( int $entry_id, int $user_id ): bool {
		global $wpdb;
		$table = Install::claims_table();

		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is $wpdb->prefix + a fixed literal.
			"SELECT id FROM {$table} WHERE entry_id = %d AND user_id = %d AND status = %s AND method <> %s LIMIT 1",
			$entry_id,
			$user_id,
			self::STATUS_PENDING,
			Sponsors::METHOD
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- $sql is a $wpdb->prepare() result.
		$found = $wpdb->get_var( $sql );

		return null !== $found;
	}

	/**
	 * Claims for an entry, newest first, optionally filtered by status.
	 *
	 * @param int         $entry_id Entry id.
	 * @param string|null $status   Status filter.
	 * @param string      $kind     claim (default), sponsor, or empty for all.
	 * @return list<ClaimRow>
	 */
	public static function for_entry( int $entry_id, ?string $status = null, string $kind = 'claim' ): array {
		return self::query(
			array(
				'entry_id' => $entry_id,
				'status'   => $status,
				'kind'     => $kind,
			)
		);
	}

	/**
	 * Claims and join requests by a user, newest first, optionally filtered by status and kind.
	 *
	 * @param int         $user_id User id.
	 * @param string|null $status  Status filter.
	 * @param string      $kind    claim, join, sponsor, or empty for all.
	 * @return list<ClaimRow>
	 */
	public static function for_user( int $user_id, ?string $status = null, string $kind = '' ): array {
		return self::query(
			array(
				'user_id' => $user_id,
				'status'  => $status,
				'kind'    => $kind,
			)
		);
	}

	/**
	 * Pending claims (or join requests) across the directory, newest first.
	 *
	 * @param int    $limit Max rows.
	 * @param string $kind  claim (default), join or sponsor.
	 * @return list<ClaimRow>
	 */
	public static function pending( int $limit = 200, string $kind = 'claim' ): array {
		return self::query(
			array(
				'status' => self::STATUS_PENDING,
				'kind'   => $kind,
				'limit'  => $limit,
			)
		);
	}

	/**
	 * Claims of one status across the directory, newest first.
	 *
	 * @param string $status Status.
	 * @param int    $limit  Max rows.
	 * @param string $kind   claim, join, sponsor, or empty for all.
	 * @return list<ClaimRow>
	 */
	public static function by_status( string $status, int $limit = 200, string $kind = '' ): array {
		return self::query(
			array(
				'status' => $status,
				'limit'  => $limit,
				'kind'   => $kind,
			)
		);
	}

	/**
	 * Delete every claim for an entry.
	 *
	 * @param int $entry_id Entry id.
	 * @return void
	 */
	public static function purge_entry( int $entry_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- $wpdb->delete() parameterises every value.
		$wpdb->delete( Install::claims_table(), array( 'entry_id' => $entry_id ), array( '%d' ) );
	}

	/**
	 * Shared SELECT for the accessors above.
	 *
	 * @param array<string,mixed> $args entry_id, user_id, status, kind (claim, join, sponsor or empty for all), limit.
	 * @return list<ClaimRow>
	 */
	private static function query( array $args ): array {
		global $wpdb;
		$table = Install::claims_table();

		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $args['entry_id'] ) ) {
			$where[]  = 'entry_id = %d';
			$params[] = (int) $args['entry_id'];
		}
		if ( ! empty( $args['user_id'] ) ) {
			$where[]  = 'user_id = %d';
			$params[] = (int) $args['user_id'];
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $args['status'];
		}
		// Kinds: claims of an entry, sponsor requests (method sponsor), or requests to join the directory (entry 0, method join).
		$kind = (string) ( $args['kind'] ?? '' );
		if ( 'claim' === $kind ) {
			$where[]  = 'entry_id > 0 AND method <> %s';
			$params[] = Sponsors::METHOD;
		} elseif ( 'sponsor' === $kind ) {
			$where[]  = 'entry_id > 0 AND method = %s';
			$params[] = Sponsors::METHOD;
		} elseif ( 'join' === $kind ) {
			$where[]  = 'entry_id = 0 AND method = %s';
			$params[] = Joins::METHOD;
		}

		$limit    = (int) ( $args['limit'] ?? 200 );
		$params[] = $limit > 0 ? $limit : 200;

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is $wpdb->prefix + a fixed literal; the WHERE fragments are fixed strings with %d/%s placeholders.
		$sql = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY created DESC, id DESC LIMIT %d';

		/**
		 * Rows of the claims table.
		 *
		 * @var list<ClaimRow> $rows
		 */
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- $sql is assembled from fixed fragments; every value is bound through prepare().
		$rows = array_values( (array) $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) );
		return $rows;
	}

	/**
	 * Set a claim's status + decision metadata.
	 *
	 * @param int    $claim_id   Claim id.
	 * @param string $status     New status.
	 * @param int    $decided_by Reviewer id.
	 * @return void
	 */
	public static function set_status( int $claim_id, string $status, int $decided_by ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- $wpdb->update() parameterises every value.
		$wpdb->update(
			Install::claims_table(),
			array(
				'status'     => $status,
				'decided_by' => $decided_by,
				'decided'    => current_time( 'mysql', true ),
			),
			array( 'id' => $claim_id ),
			array( '%s', '%d', '%s' ),
			array( '%d' )
		);
	}
}

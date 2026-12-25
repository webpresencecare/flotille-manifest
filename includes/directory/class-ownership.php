<?php
/**
 * Who owns a directory entry.
 *
 * Ownership is native `post_author` — a single user. That is the field the
 * capability system already keys off, so an owner editing their own entry
 * passes `map_meta_cap` with no custom code. An owner is bound to an entry by:
 *
 * - adding it as a member (it is published after review), or
 * - having a claim approved ({@see Claims::approve()}).
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ownership helpers for `flotille_mani_entry`.
 */
class Ownership {

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'flotille_manifest_system_user_ids', array( __CLASS__, 'add_main_user' ) );
	}

	/**
	 * The configured "directory owner" (Settings → the main-user picker)
	 * counts as a system account by default — entries still authored by
	 * them (i.e. never claimed) stay claimable. A site can still add
	 * further system accounts via the same `flotille_manifest_system_user_ids`
	 * filter; this only ever adds one id, never removes what another
	 * filter callback contributed.
	 *
	 * @param int[] $ids Ids contributed so far.
	 * @return int[]
	 */
	public static function add_main_user( array $ids ): array {
		$main = (int) Settings::get()['main_user_id'];
		if ( $main > 0 && ! in_array( $main, $ids, true ) ) {
			$ids[] = $main;
		}
		return $ids;
	}

	/**
	 * The owner (author) id of an entry, or 0.
	 *
	 * @param int|\WP_Post $entry Entry id or object.
	 * @return int
	 */
	public static function owner_id( $entry ): int {
		$post = get_post( $entry );
		if ( ! $post || Post_Types::POST_TYPE !== $post->post_type ) {
			return 0;
		}

		return (int) $post->post_author;
	}

	/**
	 * Whether a user is the owner of an entry.
	 *
	 * @param int          $user_id User id (0 → current user).
	 * @param int|\WP_Post $entry   Entry id or object.
	 * @return bool
	 */
	public static function is_owner( int $user_id, $entry ): bool {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();

		return $user_id > 0 && self::owner_id( $entry ) === $user_id;
	}

	/**
	 * Whether an entry has a "real" owner — a user other than the system
	 * account(s) that created seeded / imported / admin-entered entries.
	 * Such entries are the ones a member may claim.
	 *
	 * @param int|\WP_Post $entry Entry id or object.
	 * @return bool
	 */
	public static function is_owned( $entry ): bool {
		$owner = self::owner_id( $entry );
		if ( $owner < 1 ) {
			return false;
		}

		/**
		 * User ids that count as "unowned" for claiming purposes (e.g. the
		 * account bulk-import or seeding ran as).
		 *
		 * @param int[] $ids Default: empty.
		 */
		$system_ids = (array) apply_filters( 'flotille_manifest_system_user_ids', array() );

		return ! in_array( $owner, array_map( 'intval', $system_ids ), true );
	}

	/**
	 * Set (or clear) the owner of an entry.
	 *
	 * @param int $entry_id Entry id.
	 * @param int $user_id  New owner id, or 0 to clear.
	 * @return bool True on a successful update.
	 */
	public static function set_owner( int $entry_id, int $user_id ): bool {
		$post = get_post( $entry_id );
		if ( ! $post || Post_Types::POST_TYPE !== $post->post_type ) {
			return false;
		}

		$result = wp_update_post(
			array(
				'ID'          => $entry_id,
				'post_author' => max( 0, $user_id ),
			),
			true
		);

		return ! is_wp_error( $result );
	}

	/**
	 * Whether a user is a plain directory member — someone who may manage their
	 * own listing but is not an editor/administrator of the directory.
	 *
	 * @param int $user_id User id (0 → current user).
	 * @return bool
	 */
	public static function is_member( int $user_id = 0 ): bool {
		$user_id = $user_id > 0 ? $user_id : get_current_user_id();
		if ( $user_id < 1 ) {
			return false;
		}

		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return false;
		}

		// An editor/admin who also happens to hold the member role is not a
		// "member" for stripped-admin / moderation purposes.
		if ( user_can( $user, 'edit_others_' . Roles::CAP_PLURAL ) ) {
			return false;
		}

		return user_can( $user, 'edit_' . Roles::CAP_PLURAL );
	}
}

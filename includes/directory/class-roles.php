<?php
/**
 * Capabilities for `flotille_mani_entry` and the `flotille_manifest_member` role.
 *
 * The entry post type uses its **own** capability set (`flotille_mani_entry` /
 * `flotille_mani_entries`, `map_meta_cap => true`) rather than the shared `post`
 * caps, so "can manage directory entries" is independent of "can write blog
 * posts" on the subsite. {@see Post_Types::register()} passes the matching
 * `capability_type` / `capabilities`.
 *
 * - `administrator` + `editor` get the full set.
 * - `flotille_manifest_member` (label "Directory Member", given when a join
 *   request or a claim is approved) may add entries, which wait for review (no
 *   publish), and edit its **own** entries: no delete, no editing others'.
 *   Members own an entry as its `post_author` (they wrote it, or a claim made
 *   them its author; see {@see Ownership}, {@see Claims} and {@see Joins}).
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers/updates the directory capabilities and the member role.
 */
class Roles {

	/**
	 * Role slug for a directory participant who can manage their own listing.
	 */
	public const MEMBER_ROLE = 'flotille_manifest_member';

	/**
	 * The two halves of the entry `capability_type`.
	 */
	public const CAP_SINGULAR = 'flotille_mani_entry';
	public const CAP_PLURAL   = 'flotille_mani_entries';

	/**
	 * Option tracking the last-synced capability layout, so {@see self::sync()}
	 * only rewrites roles when this bumps.
	 */
	private const VERSION_OPTION = 'flotille_manifest_caps_version';

	/**
	 * Bump when {@see self::admin_caps()} or {@see self::member_caps()} change.
	 */
	private const VERSION = 2;

	/**
	 * The custom `capabilities` map for {@see register_post_type()}. Mirrors
	 * what core would auto-derive from the `capability_type`, but pins
	 * `create_posts` to its own cap (`create_flotille_mani_entries`), so adding
	 * entries is a right of its own, apart from editing them. Administrators,
	 * editors and members all hold it ({@see self::admin_caps()},
	 * {@see self::member_caps()}); a member's new entry waits for review, because
	 * members have no publish capability.
	 *
	 * @return array<string,string>
	 */
	public static function post_type_caps(): array {
		$s = self::CAP_SINGULAR;
		$p = self::CAP_PLURAL;

		return array(
			'edit_post'              => 'edit_' . $s,
			'read_post'              => 'read_' . $s,
			'delete_post'            => 'delete_' . $s,
			'edit_posts'             => 'edit_' . $p,
			'edit_others_posts'      => 'edit_others_' . $p,
			'publish_posts'          => 'publish_' . $p,
			'read_private_posts'     => 'read_private_' . $p,
			'delete_posts'           => 'delete_' . $p,
			'delete_private_posts'   => 'delete_private_' . $p,
			'delete_published_posts' => 'delete_published_' . $p,
			'delete_others_posts'    => 'delete_others_' . $p,
			'edit_private_posts'     => 'edit_private_' . $p,
			'edit_published_posts'   => 'edit_published_' . $p,
			'create_posts'           => 'create_' . $p,
		);
	}

	/**
	 * Every primitive cap an owner/editor of the directory needs.
	 *
	 * @return string[]
	 */
	public static function admin_caps(): array {
		$p = self::CAP_PLURAL;

		return array(
			'edit_' . $p,
			'edit_others_' . $p,
			'edit_private_' . $p,
			'edit_published_' . $p,
			'publish_' . $p,
			'read_private_' . $p,
			'delete_' . $p,
			'delete_private_' . $p,
			'delete_published_' . $p,
			'delete_others_' . $p,
			'create_' . $p,
		);
	}

	/**
	 * Caps for the member role: add entries (they wait for review: no publish
	 * capability), edit your own, upload media for them. Nothing else.
	 *
	 * @return array<string,bool>
	 */
	public static function member_caps(): array {
		$p = self::CAP_PLURAL;

		return array(
			'read'                 => true,
			'upload_files'         => true,
			'edit_' . $p           => true,
			'edit_published_' . $p => true,
			'create_' . $p         => true,
		);
	}

	/**
	 * Run {@see self::sync()} when the stored layout version is behind.
	 *
	 * @return void
	 */
	public static function maybe_sync(): void {
		if ( (int) get_option( self::VERSION_OPTION, 0 ) === self::VERSION ) {
			return;
		}

		self::sync();
	}

	/**
	 * Grant the admin caps to `administrator` + `editor`, (re)create the member
	 * role, and record the version. Idempotent.
	 *
	 * @return void
	 */
	public static function sync(): void {
		foreach ( array( 'administrator', 'editor' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( self::admin_caps() as $cap ) {
				$role->add_cap( $cap );
			}
		}

		remove_role( self::MEMBER_ROLE );
		add_role(
			self::MEMBER_ROLE,
			__( 'Directory Member', 'flotille-manifest' ),
			self::member_caps()
		);

		update_option( self::VERSION_OPTION, self::VERSION, true );
	}
}

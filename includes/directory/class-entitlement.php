<?php
/**
 * "Is this person entitled to claim / manage a listing, and at what level?"
 *
 * One resolver consulted by the claim flow ({@see Claims}) and by requests to
 * join the directory ({@see Joins}). The shipped implementation keys off a
 * **FluentCRM tag** (configured in Flotille Manifest → Settings (Directory tab)) — buying a slot in
 * FluentCart or joining a FluentCommunity space is expected to apply that tag
 * via a CRM automation, so this plugin never imports a FluentCart /
 * FluentCommunity class. Everything is still overridable through filters.
 *
 * With the FluentCRM integration off (or FluentCRM inactive), every logged-in
 * user is entitled, at the normal level.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entitlement resolver.
 */
class Entitlement {

	/**
	 * Keep the configured edit tag(s) in step with ownership on release;
	 * deny the entry-edit capability outright when an owning member fails
	 * the edit-tag gate.
	 *
	 * There is no separate "grant tag" setting — the tag(s) a reviewer can
	 * offer to add on approval are the SAME `claim_edit_tags` that gate
	 * editing in the first place, so approving with the box checked directly
	 * unlocks the editing it is meant to grant.
	 * Granting is opt-in per claim via checkboxes on the Moderation screen
	 * (`Moderation::handle_claim()` calls `set_edit_tag()` directly per
	 * checked box), not an unconditional side effect of every approval.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'flotille_manifest_claim_released', array( __CLASS__, 'on_claim_released' ), 10, 2 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'restrict_edit_without_tag' ), 10, 4 );
	}

	/**
	 * Remove every configured edit tag when a user releases their last
	 * listing (mirrors what approval can grant).
	 *
	 * @param int $entry_id Entry id.
	 * @param int $user_id  Former owner id.
	 * @return void
	 */
	public static function on_claim_released( $entry_id, $user_id ): void {
		unset( $entry_id );
		$still_owns = get_posts(
			array(
				'post_type'      => Post_Types::POST_TYPE,
				'author'         => (int) $user_id,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( empty( $still_owns ) ) {
			foreach ( self::edit_required_tags() as $tag_id ) {
				self::set_edit_tag( (int) $user_id, (int) $tag_id, false );
			}
		}
	}

	/**
	 * Whether the Moderation screen has any edit tag(s) it could offer to
	 * grant on approval — FluentCRM active and at least one configured.
	 *
	 * @return bool
	 */
	public static function grant_tag_available(): bool {
		return function_exists( 'FluentCrmApi' ) && ! empty( self::edit_required_tags() );
	}

	/**
	 * Every configured edit tag as `{id, label}`, resolved against
	 * FluentCRM's real tag list — one checkbox per entry on the Moderation
	 * screen, each labelled with its real tag name rather than a bare id.
	 *
	 * @return array<int,array{id:int,label:string}>
	 */
	public static function edit_tag_options(): array {
		if ( ! function_exists( 'FluentCrmApi' ) ) {
			return array();
		}

		$wanted = array_map( 'intval', self::edit_required_tags() );
		if ( empty( $wanted ) ) {
			return array();
		}

		$labels = array();
		// NOT `(array) FluentCrmApi('tags')->all()` — that Collection object
		// cast converts its own properties, not its items (as in
		// `Rest::fluentcrm_tags()`); a plain
		// `foreach` over the Collection needs no cast, it's iterable itself.
		foreach ( FluentCrmApi( 'tags' )->all() as $tag ) {
			$id = is_object( $tag ) ? (int) ( $tag->id ?? 0 ) : (int) ( $tag['id'] ?? 0 );
			if ( in_array( $id, $wanted, true ) ) {
				$labels[ $id ] = is_object( $tag ) ? (string) ( $tag->title ?? '' ) : (string) ( $tag['title'] ?? '' );
			}
		}

		$out = array();
		foreach ( $wanted as $id ) {
			if ( isset( $labels[ $id ] ) ) {
				$out[] = array(
					'id'    => $id,
					'label' => $labels[ $id ],
				);
			}
		}

		return $out;
	}

	/**
	 * Attach or detach one specific tag on a user's FluentCRM contact.
	 * Public — the Moderation screen calls this directly, per checked box,
	 * when a claim is approved (see the class doc block above).
	 *
	 * @param int  $user_id User id.
	 * @param int  $tag_id  FluentCRM tag id.
	 * @param bool $attach  True to attach, false to detach.
	 * @return void
	 */
	public static function set_edit_tag( int $user_id, int $tag_id, bool $attach ): void {
		if ( $tag_id < 1 || ! function_exists( 'FluentCrmApi' ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! $user || ! $user->user_email ) {
			return;
		}

		// 'contacts' (plural): FluentCRM's Api/config.php registers no
		// 'contact' (singular) key, which throws an exception.
		$contact = FluentCrmApi( 'contacts' )->getContact( $user->user_email );
		if ( ! $contact ) {
			return;
		}

		if ( ! is_object( $contact ) ) {
			return;
		}
		if ( $attach && method_exists( $contact, 'attachTags' ) ) {
			$contact->attachTags( array( $tag_id ) );
		} elseif ( ! $attach && method_exists( $contact, 'detachTags' ) ) {
			$contact->detachTags( array( $tag_id ) );
		}
	}

	/**
	 * Resolve a user's entitlement in a context.
	 *
	 * @param int                 $user_id User id.
	 * @param array<string,mixed> $context Free-form context (e.g. `entry_id`,
	 *                                     `type`, `channel`).
	 * @return array{allowed:bool,level:string} `level` is 'normal' or 'featured'.
	 */
	public static function check( int $user_id, array $context = array() ): array {
		$allowed = $user_id > 0;
		$level   = 'normal';

		// Master toggle: with FluentCRM integration off, no tag is ever
		// consulted — every logged-in user is entitled, normal level (same
		// fallback as "FluentCRM isn't active at all").
		if ( $allowed && self::setting( 'fluentcrm_integration_enabled', false ) ) {
			if ( self::has_tag( $user_id, self::featured_tags() ) ) {
				$level = Levels::FEATURED;
			}

			$channel = (string) ( $context['channel'] ?? '' );
			$require = 'edit' === $channel ? self::edit_required_tags() : self::required_tags();
			if ( ! empty( $require ) ) {
				$allowed = self::has_tag( $user_id, $require );
			}
		}

		/**
		 * Final say on whether a user is entitled in this context.
		 *
		 * @param bool                $allowed Resolved so far.
		 * @param int                 $user_id User id.
		 * @param array<string,mixed> $context Context.
		 */
		$allowed = (bool) apply_filters( 'flotille_manifest_entitlement_allowed', $allowed, $user_id, $context );

		/**
		 * Final say on the entitlement level ('normal' | 'featured').
		 *
		 * @param string              $level   Resolved so far.
		 * @param int                 $user_id User id.
		 * @param array<string,mixed> $context Context.
		 */
		$level = (string) apply_filters( 'flotille_manifest_entitlement_level', $level, $user_id, $context );

		return array(
			'allowed' => $allowed,
			'level'   => Levels::FEATURED === $level ? Levels::FEATURED : 'normal',
		);
	}

	/**
	 * Whether a user may claim a specific entry.
	 *
	 * @param int $user_id  User id.
	 * @param int $entry_id Entry id.
	 * @return bool
	 */
	public static function can_claim( int $user_id, int $entry_id ): bool {
		$resolved = self::check(
			$user_id,
			array(
				'entry_id' => $entry_id,
				'channel'  => 'claim',
			)
		);

		// A global master switch on top of the per-type `claimable` flag.
		if ( empty( self::setting( 'claim_enabled', false ) ) ) {
			$resolved['allowed'] = false;
		}

		/**
		 * Gate a claim request. Defaults to the resolver's `allowed`.
		 *
		 * @param bool $allowed  Resolved entitlement.
		 * @param int  $user_id  User id.
		 * @param int  $entry_id Entry id.
		 */
		return (bool) apply_filters( 'flotille_manifest_can_claim', $resolved['allowed'], $user_id, $entry_id );
	}

	/**
	 * Whether a user may edit an entry they already own — a separate gate
	 * from `can_claim()` (its own `claim_edit_tags` setting, no
	 * `claim_enabled` master-switch check: that switch is about being
	 * allowed to claim NEW entries, not about editing ones already owned).
	 *
	 * @param int $user_id  User id.
	 * @param int $entry_id Entry id.
	 * @return bool
	 */
	public static function can_edit_entry( int $user_id, int $entry_id ): bool {
		$resolved = self::check(
			$user_id,
			array(
				'entry_id' => $entry_id,
				'channel'  => 'edit',
			)
		);

		/**
		 * Gate a member's edit of their own entry. Defaults to the
		 * resolver's `allowed`.
		 *
		 * @param bool $allowed  Resolved entitlement.
		 * @param int  $user_id  User id.
		 * @param int  $entry_id Entry id.
		 */
		return (bool) apply_filters( 'flotille_manifest_can_edit_entry', $resolved['allowed'], $user_id, $entry_id );
	}

	/**
	 * Deny the `edit_post` capability outright for a plain member on their
	 * own owned entry when they fail `can_edit_entry()` — a real capability
	 * denial (blocks opening the editor at all, standard WP "Sorry, you are
	 * not allowed" behavior) rather than a silent no-op somewhere in the
	 * save path. Editors/administrators are never touched: they reach
	 * `edit_others_*` through a completely separate primitive cap.
	 *
	 * @param string[]         $caps    Primitive caps `edit_post` maps to so far.
	 * @param string           $cap     The meta capability being checked.
	 * @param int              $user_id User id.
	 * @param array<int,mixed> $args    `$args[0]` is the post id for `edit_post`.
	 * @return string[]
	 */
	public static function restrict_edit_without_tag( array $caps, string $cap, int $user_id, array $args ): array {
		if ( 'edit_post' !== $cap || empty( $args[0] ) ) {
			return $caps;
		}

		$post_id = (int) $args[0];
		$post    = get_post( $post_id );
		if ( ! $post || Post_Types::POST_TYPE !== $post->post_type ) {
			return $caps;
		}

		if ( ! Ownership::is_member( $user_id ) || ! Ownership::is_owner( $user_id, $post_id ) ) {
			return $caps;
		}

		if ( ! self::can_edit_entry( $user_id, $post_id ) ) {
			$caps[] = 'do_not_allow';
		}

		return $caps;
	}

	/**
	 * Whether an approved claim should skip the manual review queue.
	 *
	 * @param int $user_id  User id.
	 * @param int $entry_id Entry id.
	 * @return bool
	 */
	public static function should_auto_approve( int $user_id, int $entry_id ): bool {
		$mode = self::setting( 'claim_mode', 'manual' );
		$auto = 'auto_if_entitled' === $mode && self::can_claim( $user_id, $entry_id );

		/**
		 * Whether to auto-approve this claim rather than queue it.
		 *
		 * @param bool $auto     Resolved from the `claim_mode` setting.
		 * @param int  $user_id  User id.
		 * @param int  $entry_id Entry id.
		 */
		return (bool) apply_filters( 'flotille_manifest_claim_auto_approve', $auto, $user_id, $entry_id );
	}

	/**
	 * A settings value (Flotille Manifest → Settings (Directory tab)).
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default_value Fallback.
	 * @return mixed
	 */
	private static function setting( string $key, $default_value ) {
		$all = Settings::get();

		return $all[ $key ] ?? $default_value;
	}

	/**
	 * Tag ids/slugs a user must hold to be entitled (empty → no tag gate).
	 *
	 * @return array<int|string>
	 */
	private static function required_tags(): array {
		return array_values( (array) self::setting( 'claim_required_tags', array() ) );
	}

	/**
	 * Tag ids/slugs a user must hold to edit an entry they own (empty → any
	 * owner may edit).
	 *
	 * @return array<int|string>
	 */
	private static function edit_required_tags(): array {
		return array_values( (array) self::setting( 'claim_edit_tags', array() ) );
	}

	/**
	 * Tag ids/slugs that make a user's claimed entry featured.
	 *
	 * @return array<int|string>
	 */
	private static function featured_tags(): array {
		return array_values( (array) self::setting( 'claim_featured_tags', array() ) );
	}

	/**
	 * Whether a WP user's FluentCRM contact holds any of the given tags.
	 * Returns false (never blocks) when FluentCRM is not active.
	 *
	 * @param int               $user_id User id.
	 * @param array<int|string> $tags   Tag ids or slugs.
	 * @return bool
	 */
	private static function has_tag( int $user_id, array $tags ): bool {
		if ( empty( $tags ) || ! function_exists( 'FluentCrmApi' ) ) {
			return false;
		}

		$user = get_userdata( $user_id );
		if ( ! $user || ! $user->user_email ) {
			return false;
		}

		// 'contacts' (plural) — see the identical fix + explanation in
		// set_grant_tag() above.
		$contact = FluentCrmApi( 'contacts' )->getContact( $user->user_email );
		if ( ! $contact ) {
			return false;
		}

		$ids   = array_filter( array_map( 'intval', $tags ) );
		$slugs = array_filter(
			$tags,
			static function ( $t ) {
				return ! is_numeric( $t );
			}
		);

		if ( ! is_object( $contact ) ) {
			return false;
		}
		if ( ! empty( $ids ) && method_exists( $contact, 'hasAnyTagId' ) && $contact->hasAnyTagId( $ids ) ) {
			return true;
		}

		if ( ! empty( $slugs ) && method_exists( $contact, 'hasAnyTag' ) && $contact->hasAnyTag( array_values( $slugs ) ) ) {
			return true;
		}

		return false;
	}
}

<?php
/**
 * A stripped-down wp-admin for directory members.
 *
 * A member ({@see Ownership::is_member()}) gets wp-admin only to manage their
 * own entries: the entry list, "Add New" for an entry (it waits for review: members
 * cannot publish) and the block editor for their entries. Everything else (other
 * menus, the dashboard, the plugin's settings screens, most of the admin bar) is
 * removed, and direct hits on those URLs bounce back to the entry list. A member
 * cannot change the type or tags of a published entry (other changes to it wait
 * for review, see {@see Member_Edits}).
 *
 * Editors and administrators are never affected.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Locks members into a minimal admin.
 */
class Member_Admin {

	/**
	 * Wire hooks — all no-ops unless the current user is a plain member.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_init', array( __CLASS__, 'guard' ) );
		add_action( 'admin_menu', array( __CLASS__, 'strip_menu' ), 999 );
		add_action( 'wp_before_admin_bar_render', array( __CLASS__, 'strip_admin_bar' ) );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'keep_live_terms' ), 10, 3 );
		// Every other way of saving (Quick Edit, Bulk Edit, the classic screens, code): the terms go back.
		add_action( 'set_object_terms', array( __CLASS__, 'restore_live_terms' ), 10, 6 );
		add_filter( 'quick_edit_enabled_for_post_type', array( __CLASS__, 'no_quick_edit' ), 10, 2 );
		add_filter( 'bulk_actions-edit-' . Post_Types::POST_TYPE, array( __CLASS__, 'no_bulk_edit' ) );
	}

	/**
	 * A member saving their published entry through REST keeps its type and tags: those are not reviewed changes, so
	 * the request's terms are dropped (a new or pending entry takes them).
	 *
	 * @param mixed            $response Response so far (a WP_Error or null to go on).
	 * @param array<mixed>     $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function keep_live_terms( $response, $handler, $request ) {
		unset( $handler );
		if ( ! $request instanceof \WP_REST_Request || 'GET' === $request->get_method() || ! Ownership::is_member() ) {
			return $response;
		}
		// Core matches routes in any letter case, so this pattern does too.
		if ( 1 !== preg_match( '#^/wp/v2/' . preg_quote( Post_Types::POST_TYPE, '#' ) . '/(\d+)$#i', $request->get_route(), $match ) ) {
			return $response;
		}
		if ( 'publish' === get_post_status( (int) $match[1] ) ) {
			foreach ( array( Post_Types::TAXONOMY, Post_Types::TAG_TAXONOMY ) as $taxonomy ) {
				$base = get_taxonomy( $taxonomy )->rest_base ?? $taxonomy;
				$request->offsetUnset( is_string( $base ) ? $base : $taxonomy );
			}
		}
		return $response;
	}

	/**
	 * A member's change to the type or tags of a published entry, through any way of saving, is put back: those are not
	 * reviewed changes (REST requests drop them before saving, keep_live_terms()).
	 *
	 * @param int               $object_id  Post id.
	 * @param array<mixed>      $terms      Terms given.
	 * @param array<int, mixed> $tt_ids     Term taxonomy ids now.
	 * @param string            $taxonomy   Taxonomy.
	 * @param bool              $append     Whether they were added.
	 * @param array<int, mixed> $old_tt_ids Term taxonomy ids before.
	 * @return void
	 */
	public static function restore_live_terms( $object_id, $terms, $tt_ids, $taxonomy, $append, $old_tt_ids ): void {
		static $restoring = false;
		unset( $terms, $append );
		if ( $restoring || ! in_array( $taxonomy, array( Post_Types::TAXONOMY, Post_Types::TAG_TAXONOMY ), true ) || ! Ownership::is_member() ) {
			return;
		}
		if ( Post_Types::POST_TYPE !== get_post_type( (int) $object_id ) || 'publish' !== get_post_status( (int) $object_id ) ) {
			return;
		}
		$now    = array_map( 'intval', (array) $tt_ids );
		$before = array_map( 'intval', (array) $old_tt_ids );
		sort( $now );
		sort( $before );
		if ( $now === $before ) {
			return;
		}
		$term_ids = array();
		foreach ( $before as $tt_id ) {
			$term = get_term_by( 'term_taxonomy_id', $tt_id, (string) $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$term_ids[] = (int) $term->term_id;
			}
		}
		$restoring = true;
		wp_set_object_terms( (int) $object_id, $term_ids, (string) $taxonomy );
		$restoring = false;
	}

	/**
	 * No Quick Edit of entries for members (it would show the type and tags).
	 *
	 * @param bool   $enabled   Whether Quick Edit is on.
	 * @param string $post_type Post type.
	 * @return bool
	 */
	public static function no_quick_edit( $enabled, $post_type ): bool {
		return Post_Types::POST_TYPE === $post_type && Ownership::is_member() ? false : (bool) $enabled;
	}

	/**
	 * No Bulk Edit of entries for members.
	 *
	 * @param array<string, string> $actions Bulk actions.
	 * @return array<string, string>
	 */
	public static function no_bulk_edit( $actions ): array {
		$actions = (array) $actions;
		if ( Ownership::is_member() ) {
			unset( $actions['edit'] );
		}
		return $actions;
	}

	/**
	 * The one admin URL a member is allowed to land on (their entry list).
	 *
	 * @return string
	 */
	private static function home_url(): string {
		return admin_url( 'edit.php?post_type=' . Post_Types::POST_TYPE );
	}

	/**
	 * Redirect members away from any admin screen other than the entry list,
	 * the entry editor, media uploads and their own profile.
	 *
	 * @return void
	 */
	public static function guard(): void {
		if ( ! Ownership::is_member() || wp_doing_ajax() ) {
			return;
		}

		global $pagenow;

		$allowed = array( 'edit.php', 'post.php', 'media-upload.php', 'async-upload.php', 'profile.php', 'user-edit.php' );

		// Uploading media for an entry.
		if ( 'upload.php' === $pagenow ) {
			return;
		}

		if ( 'post-new.php' === $pagenow ) {
			// Only a new directory entry.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen routing.
			$new_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post';
			if ( Post_Types::POST_TYPE !== $new_type ) {
				wp_safe_redirect( self::home_url() );
				exit;
			}
			return;
		}

		if ( 'edit.php' === $pagenow ) {
			// Only their own CPT's list.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen routing.
			$list_type = isset( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : 'post';
			if ( Post_Types::POST_TYPE !== $list_type ) {
				wp_safe_redirect( self::home_url() );
				exit;
			}
			return;
		}

		if ( in_array( $pagenow, $allowed, true ) ) {
			return;
		}

		// Everything else — dashboard, tools, our settings pages, other menus.
		wp_safe_redirect( self::home_url() );
		exit;
	}

	/**
	 * Remove every admin-menu entry except the directory entry list.
	 *
	 * @return void
	 */
	public static function strip_menu(): void {
		if ( ! Ownership::is_member() ) {
			return;
		}

		global $menu, $submenu;

		$keep = 'edit.php?post_type=' . Post_Types::POST_TYPE;

		foreach ( (array) $menu as $item ) {
			$slug = $item[2] ?? '';
			if ( $slug && $slug !== $keep ) {
				remove_menu_page( $slug );
			}
		}

		// Drop the directory's own sub-pages (Types & Fields, Settings, …) but keep
		// the list and "Add New": the others are manage_options-gated anyway.
		if ( isset( $submenu[ $keep ] ) ) {
			foreach ( $submenu[ $keep ] as $sub ) {
				if ( isset( $sub[2] ) && $sub[2] !== $keep && ! str_starts_with( (string) $sub[2], 'edit.php' ) && ! str_starts_with( (string) $sub[2], 'post-new.php' ) ) {
					remove_submenu_page( $keep, $sub[2] );
				}
			}
		}
	}

	/**
	 * Reduce the admin bar to site name + account.
	 *
	 * @return void
	 */
	public static function strip_admin_bar(): void {
		if ( ! Ownership::is_member() ) {
			return;
		}

		global $wp_admin_bar;

		foreach ( array( 'wp-logo', 'comments', 'new-content', 'updates', 'search', 'customize' ) as $node ) {
			$wp_admin_bar->remove_node( $node );
		}
	}
}

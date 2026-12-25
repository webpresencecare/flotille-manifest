<?php
/**
 * Uninstall (called by uninstall.php): keeps everything unless "Delete data on uninstall" is on. The network's setting
 * (when the plugin ran network-wide) covers every site; otherwise each site's own setting covers that site, for both
 * parts (even one switched off). Pictures stay in the Media Library, and orders in FluentCart.
 *
 * The plugin's other classes are not loaded during uninstall: names are written out here.
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Removes the plugin's data where its owner opted in.
 */
final class Uninstall {

	/** The Directory's templates, as copies saved in the Site Editor are named. */
	private const TEMPLATES = array( 'single-flotille_mani_entry', 'archive-flotille_mani_entry', 'taxonomy-flotille_manifest_type' );

	/** Entry capabilities given to administrators and editors (`<action>_flotille_mani_entries`). */
	private const CAPS = array( 'edit', 'edit_others', 'edit_private', 'edit_published', 'publish', 'read_private', 'delete', 'delete_private', 'delete_published', 'delete_others', 'create' );

	/**
	 * Runs on every site.
	 *
	 * @return void
	 */
	public static function run(): void {
		$everywhere = is_multisite() && Settings::network_values()['delete_data'];
		$sites      = is_multisite() ? array_map(
			'intval',
			get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			)
		) : array( get_current_blog_id() );
		foreach ( $sites as $site_id ) {
			if ( is_multisite() ) {
				switch_to_blog( $site_id );
			}
			if ( $everywhere || Settings::site_values()['delete_data'] ) {
				self::site();
			}
			if ( is_multisite() ) {
				restore_current_blog();
			}
		}
		if ( $everywhere ) {
			delete_site_option( Settings::NETWORK_OPTION );
		}
	}

	/**
	 * Deletes both parts' data and the plugin's settings on the current site.
	 *
	 * @return void
	 */
	public static function site(): void {
		self::directory();
		self::wall();
		delete_option( Settings::OPTION );
		delete_option( 'flotille_manifest_unmatched' );
		wp_clear_scheduled_hook( 'flotille_manifest_daily' );
		// The parts' addresses go with them: WordPress rebuilds its rewrite rules on the next request.
		delete_option( 'rewrite_rules' );
		// No cache flush: with a shared object cache it would empty every site's cache, once per site. Entries and
		// terms go through WordPress or have their cached copies deleted below.
	}

	/**
	 * The Directory: entries (with their fields, terms, comments and revisions), Site Editor copies of its templates,
	 * types and tags, its two tables, options, address-search cache, the member role and the entry capabilities.
	 *
	 * @return void
	 */
	private static function directory(): void {
		global $wpdb;
		self::posts( 'flotille_mani_entry' );
		self::posts( 'wp_template', self::TEMPLATES );
		self::terms( array( 'flotille_manifest_type', 'flotille_manifest_tag' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- uninstall: fixed queries; table names are the prefix and fixed names.
		foreach ( array( 'flotille_manifest_relations', 'flotille_manifest_claims' ) as $table ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- uninstall removes the plugin's own tables.
		}
		// Address searches kept in a persistent object cache instead expire there within 15 minutes.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_flotille\\_manifest\\_geo\\_%' OR option_name LIKE '\\_transient\\_timeout\\_flotille\\_manifest\\_geo\\_%'" );
		// phpcs:enable
		foreach ( array( 'flotille_manifest_schema', 'flotille_manifest_directory', 'flotille_manifest_db_version', 'flotille_manifest_caps_version', 'flotille_manifest_facets_changed' ) as $option ) {
			delete_option( $option );
		}
		delete_transient( 'flotille_manifest_facets' );

		remove_role( 'flotille_manifest_member' );
		foreach ( array( 'administrator', 'editor' ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( self::CAPS as $cap ) {
				$role->remove_cap( $cap . '_flotille_mani_entries' );
			}
		}
	}

	/**
	 * The Pixel Wall: placements and requests (with their meta and revisions), its categories and settings. Logos stay
	 * in the Media Library.
	 *
	 * @return void
	 */
	private static function wall(): void {
		self::posts( 'flotille_mani_spot' );
		self::posts( 'flotille_mani_req' );
		self::terms( array( 'flotille_manifest_wall_cat' ) );
		delete_option( 'flotille_manifest_wall' );
	}

	/**
	 * Deletes every post of a type through WordPress (meta, comments, revisions and cached copies go with them), in
	 * batches; the post type does not need to be registered.
	 *
	 * @param string             $post_type Post type.
	 * @param array<int, string> $names     Only posts with these slugs (empty: all).
	 * @return void
	 */
	private static function posts( string $post_type, array $names = array() ): void {
		$args = array(
			'post_type'      => $post_type,
			// Every status, trash and auto-drafts included ('any' leaves them out).
			'post_status'    => array_keys( get_post_stati() ),
			'fields'         => 'ids',
			'posts_per_page' => 100,
		);
		if ( $names ) {
			$args['post_name__in'] = $names;
		}
		$kept = array();
		do {
			$ids = get_posts( $args + array( 'post__not_in' => $kept ) );
			foreach ( $ids as $id ) {
				// A post another plugin refuses to delete is left, and not asked for again.
				if ( ! wp_delete_post( (int) $id, true ) ) {
					$kept[] = (int) $id;
				}
			}
		} while ( array() !== $ids );
	}

	/**
	 * Deletes the terms of some taxonomies, and the term rows nothing else uses any more, with their cached copies
	 * (the taxonomies are not registered during uninstall, so core's term functions cannot be used).
	 *
	 * @param array<int, string> $taxonomies Taxonomy names (fixed names only).
	 * @return void
	 */
	private static function terms( array $taxonomies ): void {
		global $wpdb;
		$names = "'" . implode( "','", $taxonomies ) . "'";
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- uninstall: fixed names; id lists are integers.
		$tt_ids   = array_map( 'intval', $wpdb->get_col( "SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ($names)" ) );
		$term_ids = array_map( 'intval', $wpdb->get_col( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ($names)" ) );
		if ( $tt_ids ) {
			$list    = implode( ',', $tt_ids );
			$objects = array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT object_id FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ($list)" ) );
			$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ($list)" );
			foreach ( $taxonomies as $taxonomy ) {
				wp_cache_delete_multiple( $objects, $taxonomy . '_relationships' );
			}
			$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ($list)" );
		}
		if ( $term_ids ) {
			$list   = implode( ',', $term_ids );
			$orphan = array_map( 'intval', $wpdb->get_col( "SELECT t.term_id FROM {$wpdb->terms} t LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.term_id IN ($list) AND tt.term_id IS NULL" ) );
			if ( $orphan ) {
				$list = implode( ',', $orphan );
				$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE term_id IN ($list)" );
				$wpdb->query( "DELETE FROM {$wpdb->terms} WHERE term_id IN ($list)" );
			}
		}
		// phpcs:enable
		wp_cache_delete_multiple( $term_ids, 'terms' );
		wp_cache_delete_multiple( $term_ids, 'term_meta' );
		foreach ( $taxonomies as $taxonomy ) {
			delete_option( $taxonomy . '_children' );
		}
		wp_cache_set_terms_last_changed();
	}
}

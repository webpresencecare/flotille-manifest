<?php
/**
 * Custom table creation and schema upgrades.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the plugin's custom database tables.
 *
 * Tables (per site — `$wpdb->prefix` is blog-specific on multisite):
 *
 * - `{prefix}flotille_manifest_relations` — one row per directed edge of a
 *   many-to-many relationship between two entries.
 * - `{prefix}flotille_manifest_claims` — one row per member request to own/manage
 *   an entry, with its moderation state.
 */
class Install {

	/**
	 * Bumped whenever a table's structure changes. Compared against the
	 * `flotille_manifest_db_version` option to decide if {@see self::install()}
	 * needs to run again on load.
	 *
	 * Version 2 added `{prefix}flotille_manifest_claims`. Version 3 added a `meta`
	 * column to `{prefix}flotille_manifest_relations` (edge attributes, e.g. a
	 * membership's from/to dates). Version 4 added `to_sort` to the same table: the
	 * order of the link on the "to" entry's page.
	 */
	public const DB_VERSION = 4;

	/**
	 * Option holding the installed DB structure version.
	 */
	public const DB_VERSION_OPTION = 'flotille_manifest_db_version';

	/**
	 * Unqualified name of the relations table for the current site.
	 *
	 * @return string
	 */
	public static function relations_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'flotille_manifest_relations';
	}

	/**
	 * Unqualified name of the claims table for the current site.
	 *
	 * @return string
	 */
	public static function claims_table(): string {
		global $wpdb;

		return $wpdb->prefix . 'flotille_manifest_claims';
	}

	/**
	 * When a network site is deleted for good, WordPress drops the tables it knows; this adds that site's two tables
	 * of this plugin to the list (`wpmu_drop_tables`). The filter runs in the request that deletes the site, usually
	 * in the network admin: the plugin must be loaded there (active for the network, or on the main site).
	 *
	 * @param mixed $tables  Full names of the tables WordPress is about to drop.
	 * @param mixed $site_id The site being deleted.
	 * @return array<int|string, mixed>
	 */
	public static function drop_with_site( $tables, $site_id = 0 ): array {
		global $wpdb;

		$tables  = (array) $tables;
		$site_id = is_numeric( $site_id ) ? (int) $site_id : 0;
		if ( $site_id < 1 ) {
			return $tables;
		}
		$prefix = $wpdb->get_blog_prefix( $site_id );
		foreach ( array( 'flotille_manifest_relations', 'flotille_manifest_claims' ) as $name ) {
			$tables[ $name ] = $prefix . $name;
		}

		return $tables;
	}

	/**
	 * Whether this site's tables exist (the Directory ran on it at least once).
	 *
	 * @return bool
	 */
	public static function installed(): bool {
		return (int) get_option( self::DB_VERSION_OPTION, 0 ) > 0;
	}

	/**
	 * Run the installer if the stored DB version is behind.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( (int) get_option( self::DB_VERSION_OPTION, 0 ) === self::DB_VERSION ) {
			return;
		}

		self::install();
	}

	/**
	 * Create or update every custom table via dbDelta.
	 *
	 * @return void
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$relations       = self::relations_table();
		$claims          = self::claims_table();

		$sql = "CREATE TABLE {$relations} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	relation_key varchar(64) NOT NULL DEFAULT '',
	from_id bigint(20) unsigned NOT NULL DEFAULT 0,
	to_id bigint(20) unsigned NOT NULL DEFAULT 0,
	sort int(11) NOT NULL DEFAULT 0,
	to_sort int(11) NULL DEFAULT NULL,
	meta longtext NULL,
	created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	PRIMARY KEY  (id),
	UNIQUE KEY edge (relation_key,from_id,to_id),
	KEY relation_from (relation_key,from_id,sort),
	KEY relation_to (relation_key,to_id,sort)
) {$charset_collate};";

		dbDelta( $sql );

		$claims_sql = "CREATE TABLE {$claims} (
	id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
	entry_id bigint(20) unsigned NOT NULL DEFAULT 0,
	user_id bigint(20) unsigned NOT NULL DEFAULT 0,
	status varchar(20) NOT NULL DEFAULT 'pending',
	method varchar(40) NOT NULL DEFAULT '',
	note text NOT NULL,
	decided_by bigint(20) unsigned NOT NULL DEFAULT 0,
	created datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
	decided datetime NULL DEFAULT NULL,
	PRIMARY KEY  (id),
	KEY entry_status (entry_id,status),
	KEY user_status (user_id,status),
	KEY status (status)
) {$charset_collate};";

		dbDelta( $claims_sql );

		// dbDelta() does not say whether it worked: without the newest column the upgrade is tried again on the next load.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $wpdb->prefix + a fixed literal.
		if ( 'to_sort' === $wpdb->get_var( "SHOW COLUMNS FROM {$relations} LIKE 'to_sort'" ) ) {
			update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
		}
	}
}

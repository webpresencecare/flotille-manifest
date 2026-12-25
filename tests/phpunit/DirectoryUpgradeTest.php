<?php
/**
 * The links table's upgrade from version 3 (no `to_sort` column), on a temporary copy of the table (the test library
 * makes every table a test creates temporary, which hides the real one until it is dropped).
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Install;
use Flotille\Manifest\Directory\Relations;

/**
 * @covers \Flotille\Manifest\Directory\Install
 */
class DirectoryUpgradeTest extends Manifest_TestCase {

	public function tear_down(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB -- the temporary table only (the test library's filter on queries).
		$wpdb->query( 'DROP TEMPORARY TABLE IF EXISTS ' . Install::relations_table() );
		update_option( Install::DB_VERSION_OPTION, Install::DB_VERSION );
		parent::tear_down();
	}

	public function test_a_failed_upgrade_is_tried_again_and_keeps_the_links(): void {
		global $wpdb;
		$table = Install::relations_table();
		// phpcs:disable WordPress.DB -- a version 3 table with one link.
		$wpdb->query( "CREATE TABLE {$table} ( id bigint(20) unsigned NOT NULL AUTO_INCREMENT, relation_key varchar(64) NOT NULL DEFAULT '', from_id bigint(20) unsigned NOT NULL DEFAULT 0, to_id bigint(20) unsigned NOT NULL DEFAULT 0, sort int(11) NOT NULL DEFAULT 0, meta longtext NULL, created datetime NOT NULL DEFAULT '0000-00-00 00:00:00', PRIMARY KEY  (id), UNIQUE KEY edge (relation_key,from_id,to_id), KEY relation_from (relation_key,from_id,sort), KEY relation_to (relation_key,to_id,sort) )" );
		$wpdb->insert(
			$table,
			array(
				'relation_key' => 'related',
				'from_id'      => 901,
				'to_id'        => 902,
				'meta'         => '{"note":"Kept"}',
			)
		);
		// phpcs:enable
		update_option( Install::DB_VERSION_OPTION, 3 );

		$refuse = static fn( string $query ): string => str_starts_with( ltrim( $query ), 'ALTER TABLE' ) ? 'SELECT 1' : $query;
		add_filter( 'query', $refuse );
		Install::maybe_upgrade();
		remove_filter( 'query', $refuse );
		$this->assertSame( 3, (int) get_option( Install::DB_VERSION_OPTION ), 'A failed upgrade is not taken for done.' );

		Install::maybe_upgrade();
		$this->assertSame( Install::DB_VERSION, (int) get_option( Install::DB_VERSION_OPTION ) );
		$this->assertSame(
			array(
				array(
					'id'   => 902,
					'meta' => array( 'note' => 'Kept' ),
				),
			),
			Relations::links( 'related', 901, 'to' )
		);
		$this->assertSame( array( 901 ), Relations::get_from( 'related', 902 ) );
	}
}

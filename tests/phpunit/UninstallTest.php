<?php
/**
 * Uninstall: keeps everything unless the owner opted in: the network for every site, or a site for itself. Both parts'
 * data goes, even a part switched off.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Install;
use Flotille\Manifest\Settings;
use Flotille\Manifest\Uninstall;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- checks the tables directly.

/**
 * @covers \Flotille\Manifest\Uninstall
 */
class UninstallTest extends Manifest_TestCase {

	/**
	 * Some data of both parts on the current site: an entry, a placement, a request, the directory's tables.
	 *
	 * @return array<int, int> Post IDs.
	 */
	private function data(): array {
		Install::install();
		update_option( 'flotille_manifest_schema', array( 'types' => array() ) );
		update_option( 'flotille_manifest_wall', array( 'canvas_w' => 800 ) );
		return array(
			self::factory()->post->create( array( 'post_type' => 'flotille_mani_entry' ) ),
			self::factory()->post->create(
				array(
					'post_type'   => 'flotille_mani_spot',
					'post_status' => 'trash',
				)
			),
			self::factory()->post->create( array( 'post_type' => 'flotille_mani_req' ) ),
		);
	}

	/**
	 * Whether a table can be read (a count, as the test library's tables are temporary ones, which SHOW TABLES does
	 * not list).
	 *
	 * @param string $table Full table name.
	 */
	private function table_exists( string $table ): bool {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$rows     = $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		$wpdb->suppress_errors( $suppress );
		return null !== $rows;
	}

	/**
	 * Whether the current site's links table exists.
	 */
	private function links_table_exists(): bool {
		return $this->table_exists( Install::relations_table() );
	}

	public function test_a_deleted_network_site_takes_its_two_tables_with_it(): void {
		global $wpdb;
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Networks only.' );
		}
		$this->assertNotFalse( has_filter( 'wpmu_drop_tables', array( Install::class, 'drop_with_site' ) ), 'Hooked when the plugin loads, whichever parts are on.' );
		Install::install();
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		Install::install();
		$tables = array( Install::relations_table(), Install::claims_table() );
		$wpdb->insert(
			Install::claims_table(),
			array(
				'entry_id' => 1,
				'user_id'  => 1,
				'note'     => 'A note about a person.',
				'created'  => current_time( 'mysql', true ),
			)
		);
		restore_current_blog();
		$this->assertSame( array( $wpdb->get_blog_prefix( $site ) . 'flotille_manifest_relations', $wpdb->get_blog_prefix( $site ) . 'flotille_manifest_claims' ), $tables );
		foreach ( $tables as $table ) {
			$this->assertTrue( $this->table_exists( $table ), $table );
		}

		// As Network Admin, Sites, Delete does.
		wpmu_delete_blog( $site, true );

		$this->assertNull( get_site( $site ) );
		foreach ( $tables as $table ) {
			$this->assertFalse( $this->table_exists( $table ), "$table went with its site." );
		}
		$this->assertTrue( $this->links_table_exists(), 'The other sites keep theirs.' );
		$this->assertTrue( $this->table_exists( Install::claims_table() ) );
	}

	public function test_the_table_list_of_a_deleted_site_is_only_added_to(): void {
		global $wpdb;
		$core = array( 'posts' => 'wp_7_posts' );
		$this->assertSame( $core, Install::drop_with_site( $core, 0 ), 'No site, nothing added.' );
		$this->assertSame( $core, Install::drop_with_site( $core, 'x' ) );
		$this->assertSame(
			$core + array(
				'flotille_manifest_relations' => $wpdb->get_blog_prefix( 7 ) . 'flotille_manifest_relations',
				'flotille_manifest_claims'    => $wpdb->get_blog_prefix( 7 ) . 'flotille_manifest_claims',
			),
			Install::drop_with_site( $core, 7 )
		);
	}

	public function test_keeps_data_by_default(): void {
		$ids = $this->data();
		Uninstall::run();
		foreach ( $ids as $id ) {
			$this->assertNotNull( get_post( $id ) );
		}
		$this->assertTrue( $this->links_table_exists() );
		$this->assertIsArray( get_option( 'flotille_manifest_wall' ) );
	}

	public function test_a_site_opting_in_deletes_its_own_data_only(): void {
		$here  = $this->data();
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		$there = $this->data();
		Settings::update_site(
			array(
				'wall'        => false,
				'delete_data' => true,
			)
		);
		restore_current_blog();

		Uninstall::run();

		$this->assertNotNull( get_post( $here[0] ) );
		$this->assertTrue( $this->links_table_exists() );
		switch_to_blog( $other );
		foreach ( $there as $id ) {
			$this->assertNull( get_post( $id ), 'Deleted, the switched-off wall included.' );
		}
		$this->assertFalse( $this->links_table_exists() );
		$this->assertFalse( get_option( Settings::OPTION ) );
		$this->assertFalse( get_option( 'flotille_manifest_schema' ) );
		$this->assertFalse( get_option( 'flotille_manifest_wall' ) );
		restore_current_blog();
	}

	public function test_the_network_opting_in_deletes_data_on_every_site(): void {
		$here  = $this->data();
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		$there = $this->data();
		restore_current_blog();

		Settings::update_network( array( 'delete_data' => true ) );
		Uninstall::run();

		$this->assertNull( get_post( $here[0] ) );
		$this->assertFalse( get_site_option( Settings::NETWORK_OPTION ) );
		switch_to_blog( $other );
		$this->assertNull( get_post( $there[0] ) );
		$this->assertFalse( $this->links_table_exists() );
		restore_current_blog();
	}

	public function test_uninstall_keeps_the_rest_of_the_object_cache(): void {
		$ids  = $this->data();
		$type = (int) self::factory()->term->create( array( 'taxonomy' => 'flotille_manifest_type' ) );
		wp_set_object_terms( $ids[0], array( $type ), 'flotille_manifest_type' );
		$this->assertInstanceOf( WP_Term::class, get_term( $type ), 'Cached now.' );
		get_the_terms( $ids[0], 'flotille_manifest_type' );
		wp_cache_set( 'kept', 'yes', 'someone_elses_group' );
		Settings::update_site( array( 'delete_data' => true ) );

		Uninstall::run();

		$this->assertSame( 'yes', wp_cache_get( 'kept', 'someone_elses_group' ), 'No flush of the whole cache.' );
		foreach ( $ids as $id ) {
			$this->assertNull( get_post( $id ), 'Not served from the cache.' );
		}
		$this->assertNull( get_term( $type ) );
		$this->assertFalse( wp_cache_get( $ids[0], 'flotille_manifest_type_relationships' ) );
	}
}

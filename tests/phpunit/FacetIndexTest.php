<?php
/**
 * The facet index: the directory filters' options and matches come from it, it is kept between requests, and every
 * change that matters (an entry's fields, status, type, a renamed type, the schema's filters) makes it stale.
 *
 * A "request end" is Facet_Index::on_shutdown() (WordPress runs it on shutdown).
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Facet_Index;
use Flotille\Manifest\Directory\Meta;
use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Schema;

/**
 * @covers \Flotille\Manifest\Directory\Facet_Index
 * @covers \Flotille\Manifest\Directory\Post_Types::matching_entry_ids
 */
class FacetIndexTest extends Manifest_TestCase {

	public function set_up(): void {
		parent::set_up();
		Schema::flush_cache();
		Schema::save( self::schema() );
		Meta::register();
		Facet_Index::on_shutdown();
	}

	public function tear_down(): void {
		Facet_Index::on_shutdown();
		Schema::flush_cache();
		parent::tear_down();
	}

	/**
	 * Shops (a kind with a parent option, a city, an address) and events (a kind).
	 *
	 * @param bool $city_filter Whether the city is a filter.
	 * @return array<string, mixed>
	 */
	private static function schema( bool $city_filter = true ): array {
		return array(
			'types' => array(
				'shop'  => array(
					'label'  => 'Shop',
					'fields' => array(
						array(
							'key'        => 'kind',
							'label'      => 'Kind',
							'type'       => 'select',
							'filterable' => true,
							'options'    => array(
								array(
									'value' => 'media',
									'label' => 'Media',
								),
								array(
									'value'  => 'podcast',
									'label'  => 'Podcast show',
									'parent' => 'media',
								),
								array(
									'value' => 'agency',
									'label' => 'Agency',
								),
							),
						),
						array(
							'key'        => 'city',
							'label'      => 'City',
							'type'       => 'text',
							'filterable' => $city_filter,
						),
						array(
							'key'        => 'place',
							'label'      => 'Place',
							'type'       => 'address',
							'filterable' => true,
						),
					),
				),
				'event' => array(
					'label'  => 'Event',
					'fields' => array(
						array(
							'key'        => 'kind',
							'label'      => 'Kind',
							'type'       => 'text',
							'filterable' => true,
						),
					),
				),
			),
		);
	}

	/**
	 * A published entry of a type with some field values.
	 *
	 * @param string               $type  Type.
	 * @param string               $title Title.
	 * @param array<string, mixed> $meta  Field values.
	 * @return int
	 */
	private function entry( string $type, string $title, array $meta = array() ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => Post_Types::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		wp_set_object_terms( $id, $type, Post_Types::TAXONOMY );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, Schema::meta_key( $type, $key ), $value );
		}
		return $id;
	}

	/**
	 * Forgets the index kept in this request (as a new request would), keeping the stored one.
	 */
	private function new_request(): void {
		Facet_Index::on_shutdown();
		$memo = new ReflectionProperty( Facet_Index::class, 'memo' );
		$memo->setValue( null, array() );
	}

	/**
	 * Three shops and an event.
	 *
	 * @return array<string, int>
	 */
	private function directory(): array {
		$ids = array(
			'radio'  => $this->entry(
				'shop',
				'Radio Geneva',
				array(
					'kind'  => 'podcast',
					'city'  => 'Geneva',
					'place' => array( 'country' => 'CH' ),
				)
			),
			'studio' => $this->entry(
				'shop',
				'Studio Lyon',
				array(
					'kind' => 'agency',
					'city' => 'Lyon',
				)
			),
			'press'  => $this->entry(
				'shop',
				'Press Lyon',
				array(
					'kind' => 'media',
					'city' => 'Lyon',
				)
			),
			'fair'   => $this->entry( 'event', 'Fair', array( 'kind' => 'Meetup' ) ),
		);
		$this->new_request();
		return $ids;
	}

	/**
	 * A vocabulary in key order (the index keeps values in the order it met them).
	 *
	 * @param array<string, array<string, mixed>> $vocab Vocabulary.
	 * @return array<string, array<string, mixed>>
	 */
	private static function sorted( array $vocab ): array {
		ksort( $vocab );
		foreach ( $vocab as &$values ) {
			ksort( $values );
		}
		return $vocab;
	}

	public function test_options_and_matches_come_from_the_fields(): void {
		$ids = $this->directory();

		$this->assertSame(
			array(
				'city'  => array(
					'geneva' => array(
						'label'  => 'Geneva',
						'parent' => '',
					),
					'lyon'   => array(
						'label'  => 'Lyon',
						'parent' => '',
					),
				),
				'kind'  => array(
					'agency'  => array(
						'label'  => 'Agency',
						'parent' => '',
					),
					'media'   => array(
						'label'  => 'Media',
						'parent' => '',
					),
					'podcast' => array(
						'label'  => 'Podcast show',
						'parent' => 'media',
					),
				),
				'place' => array(
					'ch' => array(
						'label'  => 'CH',
						'parent' => '',
					),
				),
			),
			self::sorted( Facet_Index::vocab( array( 'shop' ) ) ),
			'Labels from the schema for select fields, as written for the others.'
		);
		$this->assertSame(
			array(
				'kind' => array(
					'meetup' => array(
						'label'  => 'Meetup',
						'parent' => '',
					),
				),
			),
			Facet_Index::vocab( array( 'event' ) ),
			'Only the values of the types in scope.'
		);

		$this->assertEqualsCanonicalizing( array( $ids['studio'], $ids['press'] ), Post_Types::matching_entry_ids( array( 'shop' ), '', array( 'city' => array( 'lyon' ) ) ) );
		$this->assertEqualsCanonicalizing(
			array( $ids['radio'], $ids['press'] ),
			Post_Types::matching_entry_ids( array( 'shop' ), '', array( 'kind' => array( 'podcast', 'media' ) ) ),
			'OR within a filter.'
		);
		$this->assertSame(
			array( $ids['press'] ),
			Post_Types::matching_entry_ids(
				array( 'shop' ),
				'',
				array(
					'kind' => array( 'podcast', 'media' ),
					'city' => array( 'lyon' ),
				)
			),
			'AND across filters.'
		);
		$this->assertSame( array( $ids['press'] ), Post_Types::matching_entry_ids( array( 'shop' ), 'Press', array( 'city' => array( 'lyon' ) ) ) );
		$this->assertSame( array( $ids['fair'] ), Post_Types::matching_entry_ids( array( 'shop', 'event' ), '', array( 'kind' => array( 'meetup' ) ) ) );
		$this->assertSame( array(), Post_Types::matching_entry_ids( array( 'event' ), '', array( 'city' => array( 'lyon' ) ) ) );
		$this->assertEqualsCanonicalizing( array( $ids['radio'], $ids['studio'], $ids['press'] ), Facet_Index::ids( array( 'shop' ) ) );
	}

	public function test_a_later_request_reads_the_stored_index(): void {
		global $wpdb;
		$ids = $this->directory();
		$this->assertArrayHasKey( 'geneva', Facet_Index::vocab( array( 'shop' ) )['city'] );

		// Changed behind WordPress's back: a stored index does not see it.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery -- the test bypasses WordPress on purpose.
		$wpdb->update(
			$wpdb->postmeta,
			array( 'meta_value' => 'Basel' ),
			array(
				'post_id'  => $ids['radio'],
				'meta_key' => Schema::meta_key( 'shop', 'city' ),
			)
		);
		// phpcs:enable
		wp_cache_delete( $ids['radio'], 'post_meta' );
		$this->new_request();
		$queries = $wpdb->num_queries;
		$this->assertArrayHasKey( 'geneva', Facet_Index::vocab( array( 'shop' ) )['city'], 'From the stored index.' );
		$this->assertLessThanOrEqual( 2, $wpdb->num_queries - $queries, 'No entry is read again.' );

		Facet_Index::changed();
		$this->assertArrayHasKey( 'basel', Facet_Index::vocab( array( 'shop' ) )['city'], 'Rebuilt after a change.' );
	}

	public function test_changes_to_an_entry_are_seen_at_once_and_in_later_requests(): void {
		$ids = $this->directory();
		Facet_Index::vocab( array( 'shop' ) );

		update_post_meta( $ids['radio'], Schema::meta_key( 'shop', 'city' ), 'Basel' );
		$this->assertArrayHasKey( 'basel', Facet_Index::vocab( array( 'shop' ) )['city'], 'In the same request.' );
		$this->new_request();
		$this->assertArrayNotHasKey( 'geneva', Facet_Index::vocab( array( 'shop' ) )['city'], 'In the next request.' );

		wp_update_post(
			array(
				'ID'          => $ids['studio'],
				'post_status' => 'draft',
			)
		);
		$this->new_request();
		$this->assertSame( array( $ids['press'] ), Post_Types::matching_entry_ids( array( 'shop' ), '', array( 'city' => array( 'lyon' ) ) ), 'Unpublished.' );

		wp_trash_post( $ids['press'] );
		$this->new_request();
		$this->assertSame( array(), Post_Types::matching_entry_ids( array( 'shop' ), '', array( 'city' => array( 'lyon' ) ) ), 'Trashed.' );

		delete_post_meta( $ids['radio'], Schema::meta_key( 'shop', 'kind' ) );
		$this->new_request();
		$this->assertArrayNotHasKey( 'kind', Facet_Index::vocab( array( 'shop' ) ), 'A value removed.' );

		$id = $this->entry( 'shop', 'New', array( 'kind' => 'agency' ) );
		$this->new_request();
		$this->assertSame( array( $id ), Post_Types::matching_entry_ids( array( 'shop' ), '', array( 'kind' => array( 'agency' ) ) ), 'Added.' );

		wp_delete_post( $id, true );
		$this->new_request();
		$this->assertSame( array(), Post_Types::matching_entry_ids( array( 'shop' ), '', array( 'kind' => array( 'agency' ) ) ), 'Deleted.' );
	}

	public function test_a_new_type_a_renamed_type_and_new_filters_rebuild_it(): void {
		$ids = $this->directory();
		Facet_Index::vocab( array( 'shop' ) );

		wp_set_object_terms( $ids['fair'], 'shop', Post_Types::TAXONOMY );
		$this->new_request();
		$this->assertContains( $ids['fair'], Facet_Index::ids( array( 'shop' ) ), 'Another type.' );
		$this->assertSame( array(), Facet_Index::ids( array( 'event' ) ) );

		$term = get_term_by( 'slug', 'shop', Post_Types::TAXONOMY );
		$this->assertInstanceOf( WP_Term::class, $term );
		wp_update_term( $term->term_id, Post_Types::TAXONOMY, array( 'slug' => 'store' ) );
		$this->new_request();
		$this->assertSame( array(), Facet_Index::ids( array( 'shop' ) ), 'A type renamed.' );
		$this->assertCount( 4, Facet_Index::ids( array( 'store' ) ) );
		wp_update_term( $term->term_id, Post_Types::TAXONOMY, array( 'slug' => 'shop' ) );

		Schema::save( self::schema( false ) );
		$this->new_request();
		$this->assertArrayNotHasKey( 'city', Facet_Index::vocab( array( 'shop' ) ), 'The city is no longer a filter.' );
	}

	public function test_a_request_that_changes_entries_stores_nothing_and_changes_the_stamp_twice(): void {
		$ids = $this->directory();
		Facet_Index::vocab( array( 'shop' ) );
		$stamp  = get_option( Facet_Index::STAMP );
		$stored = get_transient( Facet_Index::TRANSIENT );

		update_post_meta( $ids['radio'], Schema::meta_key( 'shop', 'city' ), 'Basel' );
		$first = get_option( Facet_Index::STAMP );
		$this->assertNotSame( $stamp, $first, 'At the first change.' );
		update_post_meta( $ids['studio'], Schema::meta_key( 'shop', 'city' ), 'Bern' );
		$this->assertSame( $first, get_option( Facet_Index::STAMP ), 'Once per request.' );
		Facet_Index::vocab( array( 'shop' ) );
		$this->assertSame( $stored, get_transient( Facet_Index::TRANSIENT ), 'Not stored while the request changes entries.' );

		Facet_Index::on_shutdown();
		$this->assertNotSame( $first, get_option( Facet_Index::STAMP ), 'Again at the end of the request.' );

		// Fields of other plugins and other post types do not count.
		$post = self::factory()->post->create();
		update_post_meta( $post, 'flotille_manifest_shop_city', 'Bern' );
		update_post_meta( $ids['radio'], 'another_plugin_key', 'x' );
		$this->assertSame( array(), array_filter( (array) ( new ReflectionProperty( Facet_Index::class, 'dirty' ) )->getValue() ) );
	}

	public function test_the_end_of_a_request_skips_a_site_deleted_since_its_change(): void {
		global $wpdb;
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Networks only.' );
		}
		$site = self::factory()->blog->create();
		switch_to_blog( $site );
		$this->entry( 'shop', 'Elsewhere' );
		restore_current_blog();
		wp_delete_site( $site );

		$wpdb->last_error = '';
		$suppress         = $wpdb->suppress_errors( true );
		Facet_Index::on_shutdown();
		$wpdb->suppress_errors( $suppress );
		$this->assertSame( '', $wpdb->last_error, 'Nothing written to the deleted site\'s tables.' );
	}
}

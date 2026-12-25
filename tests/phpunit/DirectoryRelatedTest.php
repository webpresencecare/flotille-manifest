<?php
/**
 * Links as lists: the Related directory entries block's steps and cap, the order each end keeps, and symmetric
 * relationships as one list (storage, REST routes, member edits, export then import).
 *
 * The schema: people linked to people under one label ("Related", with a note on each link), people to people under two
 * labels ("Owns" / "Owned by"), a one-to-one "Twin", and people to places.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Member_Edits;
use Flotille\Manifest\Directory\Meta;
use Flotille\Manifest\Directory\Porter;
use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Relations;
use Flotille\Manifest\Directory\Roles;
use Flotille\Manifest\Directory\Schema;
use Flotille\Manifest\Directory\Settings;

/**
 * @covers \Flotille\Manifest\Directory\Relations
 * @covers \Flotille\Manifest\Directory\Rest
 * @covers \Flotille\Manifest\Directory\Member_Edits
 * @covers \Flotille\Manifest\Directory\Porter
 */
class DirectoryRelatedTest extends Manifest_TestCase {

	/** Editor of the directory (the directory owner). */
	private int $owner = 0;

	public function set_up(): void {
		parent::set_up();
		Schema::flush_cache();
		Settings::flush_cache();
		Schema::save( self::schema() );
		Meta::register();
		Roles::sync();
		$this->owner = $this->user( 'administrator' );
		Settings::save( array_merge( Settings::get(), array( 'main_user_id' => $this->owner ) ) );
		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down(): void {
		Schema::flush_cache();
		Settings::flush_cache();
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * The test schema.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(): array {
		return array(
			'types'     => array(
				'person' => array(
					'label'  => 'Person',
					'fields' => array(),
				),
				'place'  => array(
					'label'  => 'Place',
					'fields' => array(),
				),
			),
			'relations' => array(
				array(
					'key'         => 'related',
					'from'        => 'person',
					'to'          => 'person',
					'from_label'  => 'Related',
					'to_label'    => 'Related',
					'cardinality' => 'many_to_many',
					'edge_fields' => array(
						array(
							'key'   => 'note',
							'label' => 'Note',
							'type'  => 'text',
						),
					),
				),
				array(
					'key'         => 'owns',
					'from'        => 'person',
					'to'          => 'person',
					'from_label'  => 'Owns',
					'to_label'    => 'Owned by',
					'cardinality' => 'many_to_many',
				),
				array(
					'key'         => 'twin',
					'from'        => 'person',
					'to'          => 'person',
					'from_label'  => 'Twin',
					'to_label'    => 'Twin',
					'cardinality' => 'one_to_one',
				),
				array(
					'key'         => 'places',
					'from'        => 'person',
					'to'          => 'place',
					'from_label'  => 'Places',
					'to_label'    => 'People',
					'cardinality' => 'many_to_many',
				),
			),
		);
	}

	/**
	 * An entry.
	 *
	 * @param string $title  Title.
	 * @param string $status Post status.
	 * @param string $type   Type slug.
	 * @param int    $author Author (0: the directory owner).
	 * @return int Entry ID.
	 */
	private function entry( string $title, string $status = 'publish', string $type = 'person', int $author = 0 ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => Post_Types::POST_TYPE,
				'post_status' => $status,
				'post_title'  => $title,
				'post_author' => $author > 0 ? $author : $this->owner,
			)
		);
		wp_set_object_terms( $id, $type, Post_Types::TAXONOMY );
		return $id;
	}

	/**
	 * The titles the block lists for an entry, in order, as a visitor sees them.
	 *
	 * @param int                  $entry_id   Entry ID.
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string[]
	 */
	private function listed( int $entry_id, array $attributes = array() ): array {
		return $this->texts( $this->html( $entry_id, $attributes ), 'flotille-manifest-related__title' );
	}

	/**
	 * The block's HTML for an entry, as a visitor sees it.
	 *
	 * @param int                  $entry_id   Entry ID.
	 * @param array<string, mixed> $attributes Block attributes.
	 * @return string
	 */
	private function html( int $entry_id, array $attributes = array() ): string {
		wp_set_current_user( 0 );
		$block = new WP_Block(
			array(
				'blockName'    => 'flotille-manifest/related',
				'attrs'        => $attributes + array( 'relationKey' => 'related' ),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			),
			array(
				'postId'   => $entry_id,
				'postType' => Post_Types::POST_TYPE,
			)
		);
		return (string) $block->render();
	}

	/**
	 * The text of every element with a class.
	 *
	 * @param string $html       HTML.
	 * @param string $class_name Class.
	 * @return string[]
	 */
	private function texts( string $html, string $class_name ): array {
		$out  = array();
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( array( 'class_name' => $class_name ) ) ) {
			$tags->next_token();
			$out[] = $tags->get_modifiable_text();
		}
		return $out;
	}

	/**
	 * A REST request as a user.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Parameters.
	 * @param int                  $user   User ID.
	 * @return WP_REST_Response
	 */
	private function rest( string $method, string $route, array $params, int $user ): WP_REST_Response {
		wp_set_current_user( $user );
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	/**
	 * The stored edges of a relationship as "from>to" titles, sorted.
	 *
	 * @param string $key Relationship key.
	 * @return string[]
	 */
	private function stored( string $key = 'related' ): array {
		global $wpdb;
		$table = $wpdb->prefix . 'flotille_manifest_relations';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT from_id, to_id FROM {$table} WHERE relation_key = %s", $key ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = get_the_title( (int) $row->from_id ) . '>' . get_the_title( (int) $row->to_id );
		}
		sort( $out );
		return $out;
	}

	/**
	 * A family: the company linked to three products, one of them to an add-on.
	 *
	 * @return array<string, int> Entry IDs by title.
	 */
	private function family(): array {
		$ids = array();
		foreach ( array( 'Company', 'Alpha', 'Beta', 'Gamma', 'Addon' ) as $title ) {
			$ids[ $title ] = $this->entry( $title );
		}
		// Stored in both directions, on purpose.
		Relations::set_targets( 'related', $ids['Company'], array( $ids['Gamma'], $ids['Alpha'] ) );
		Relations::set_targets( 'related', $ids['Beta'], array( $ids['Company'] ) );
		Relations::set_targets( 'related', $ids['Gamma'], array( $ids['Addon'] ) );
		return $ids;
	}

	public function test_symmetric_means_one_type_one_label_and_not_one_to_many(): void {
		$related = (array) Schema::relation( 'related' );
		$this->assertTrue( Schema::is_symmetric( $related ) );
		$this->assertTrue( Schema::is_symmetric( (array) Schema::relation( 'twin' ) ) );
		$this->assertFalse( Schema::is_symmetric( (array) Schema::relation( 'owns' ) ) );
		$this->assertFalse( Schema::is_symmetric( (array) Schema::relation( 'places' ) ) );
		$this->assertFalse( Schema::is_symmetric( array_merge( $related, array( 'cardinality' => 'one_to_many' ) ) ) );
	}

	public function test_one_step_lists_the_linked_entries_only(): void {
		$ids = $this->family();
		$this->assertSame( array( 'Company' ), $this->listed( $ids['Alpha'] ) );
		$this->assertSame( array( 'Gamma', 'Alpha', 'Beta' ), $this->listed( $ids['Company'] ), 'Own links in their order, then the others by title.' );
	}

	public function test_two_steps_add_the_entries_linked_to_those_by_title(): void {
		$ids = $this->family();
		$this->assertSame( array( 'Company', 'Beta', 'Gamma' ), $this->listed( $ids['Alpha'], array( 'steps' => 2 ) ) );
		$this->assertSame( array( 'Gamma', 'Alpha', 'Beta', 'Addon' ), $this->listed( $ids['Company'], array( 'steps' => 2 ) ) );
	}

	public function test_three_steps_go_one_further(): void {
		$ids = $this->family();
		$this->assertSame( array( 'Company', 'Beta', 'Gamma', 'Addon' ), $this->listed( $ids['Alpha'], array( 'steps' => 3 ) ) );
		$this->assertSame( array( 'Gamma', 'Company', 'Alpha', 'Beta' ), $this->listed( $ids['Addon'], array( 'steps' => 3 ) ) );
	}

	public function test_three_steps_is_the_furthest(): void {
		$ids = array();
		foreach ( array( 'A', 'B', 'C', 'D', 'E' ) as $title ) {
			$ids[] = $this->entry( $title );
		}
		for ( $i = 0; $i < 4; $i++ ) {
			Relations::set_targets( 'related', $ids[ $i ], array( $ids[ $i + 1 ] ) );
		}
		$this->assertSame( array( 'B', 'C', 'D' ), $this->listed( $ids[0], array( 'steps' => 3 ) ) );
		$this->assertSame( array( 'B', 'C', 'D' ), array_map( 'get_the_title', array_column( Relations::related( 'related', $ids[0], 9 ), 'id' ) ) );
	}

	public function test_a_cycle_lists_each_entry_once_and_never_the_current_one(): void {
		$a = $this->entry( 'A' );
		$b = $this->entry( 'B' );
		$c = $this->entry( 'C' );
		Relations::set_targets( 'related', $a, array( $b ) );
		Relations::set_targets( 'related', $b, array( $c ) );
		Relations::set_targets( 'related', $c, array( $a ) );
		foreach ( array( 1, 2, 3 ) as $steps ) {
			$this->assertSame( array( 'B', 'C' ), $this->listed( $a, array( 'steps' => $steps ) ), "Steps: $steps" );
		}
	}

	public function test_a_draft_in_the_middle_is_neither_listed_nor_followed(): void {
		$a = $this->entry( 'A' );
		$b = $this->entry( 'B', 'draft' );
		$c = $this->entry( 'C' );
		Relations::set_targets( 'related', $a, array( $b ) );
		Relations::set_targets( 'related', $b, array( $c ) );
		$this->assertSame( '', trim( $this->html( $a, array( 'steps' => 3 ) ) ), 'No heading above an empty list.' );
		$this->assertSame( '', trim( $this->html( $a ) ) );

		wp_update_post(
			array(
				'ID'          => $b,
				'post_status' => 'publish',
			)
		);
		$this->assertSame( array( 'B', 'C' ), $this->listed( $a, array( 'steps' => 3 ) ) );

		// One step further away.
		$d = $this->entry( 'D', 'private' );
		$e = $this->entry( 'E' );
		Relations::set_targets( 'related', $c, array( $d ) );
		Relations::set_targets( 'related', $d, array( $e ) );
		$this->assertSame( array( 'C', 'A' ), $this->listed( $b, array( 'steps' => 3 ) ), 'Own link first; the private entry and what is behind it stay out.' );
	}

	public function test_the_cap_keeps_the_nearest_and_leaves_one_step_alone(): void {
		$ids = $this->family();
		$this->assertSame(
			array( 'Company', 'Beta' ),
			$this->listed(
				$ids['Alpha'],
				array(
					'steps'      => 3,
					'maxEntries' => 2,
				)
			)
		);
		$this->assertSame(
			array( 'Company' ),
			$this->listed(
				$ids['Alpha'],
				array(
					'steps'      => 3,
					'maxEntries' => 1,
				)
			)
		);
		$this->assertCount( 3, $this->listed( $ids['Company'], array( 'maxEntries' => 1 ) ) );

		$hub  = $this->entry( 'Hub' );
		$many = array();
		for ( $i = 1; $i <= 55; $i++ ) {
			$many[] = $this->entry( sprintf( 'Member %02d', $i ) );
		}
		Relations::set_targets( 'related', $hub, $many );
		$this->assertCount( 50, $this->listed( $hub, array( 'steps' => 2 ) ), 'The default cap.' );
		$this->assertCount( 55, $this->listed( $hub ) );
	}

	public function test_other_relationships_and_a_forced_direction_show_linked_entries_only(): void {
		$a     = $this->entry( 'A' );
		$b     = $this->entry( 'B' );
		$c     = $this->entry( 'C' );
		$place = $this->entry( 'Place', 'publish', 'place' );
		foreach ( array( 'owns', 'related' ) as $key ) {
			Relations::set_targets( $key, $a, array( $b ) );
			Relations::set_targets( $key, $b, array( $c ) );
		}
		Relations::set_targets( 'places', $a, array( $place ) );
		Relations::set_targets( 'places', $b, array( $place ) );
		$steps = array( 'steps' => 3 );
		$this->assertSame( array( 'B' ), $this->listed( $a, $steps + array( 'relationKey' => 'owns' ) ) );
		$this->assertSame( array( 'Place' ), $this->listed( $a, $steps + array( 'relationKey' => 'places' ) ) );
		$this->assertSame( array( 'B' ), $this->listed( $a, $steps + array( 'direction' => 'to' ) ) );
		$this->assertSame( array( 'B', 'C' ), $this->listed( $a, $steps ) );
		// Two labels: still two sections.
		$this->assertSame( array( 'Owns', 'Owned by' ), $this->texts( $this->html( $b, array( 'relationKey' => 'owns' ) ), 'flotille-manifest-related__heading' ) );
	}

	public function test_link_attributes_show_on_linked_entries_only(): void {
		$a = $this->entry( 'A' );
		$b = $this->entry( 'B' );
		$c = $this->entry( 'C' );
		foreach ( array( array( $a, $b ), array( $b, $c ) ) as list( $from, $to ) ) {
			Relations::set_targets(
				'related',
				$from,
				array(
					array(
						'id'   => $to,
						'meta' => array( 'note' => "Note $from" ),
					),
				)
			);
		}
		$notes = $this->texts( $this->html( $a, array( 'steps' => 2 ) ), 'flotille-manifest-related__edge' );
		$this->assertCount( 1, $notes );
		$this->assertStringContainsString( "Note $a", $notes[0] );
	}

	public function test_each_end_keeps_its_own_order(): void {
		$season = $this->entry( 'Paris', 'publish', 'place' );
		$a      = $this->entry( 'A' );
		$b      = $this->entry( 'B' );
		$other  = $this->entry( 'Lyon', 'publish', 'place' );
		Relations::set_targets( 'places', $a, array( $other, $season ) );
		Relations::set_targets( 'places', $b, array( $season ) );
		$this->assertSame( array( $a, $b ), Relations::get_from( 'places', $season ), 'By title until it is ordered.' );

		Relations::set_sources( 'places', $season, array( $b, $a ) );
		$this->assertSame( array( $b, $a ), Relations::get_from( 'places', $season ) );
		$this->assertSame( array( $other, $season ), Relations::get_to( 'places', $a ), 'The other page keeps its order.' );

		Relations::set_targets( 'places', $a, array( $season, $other ) );
		$this->assertSame( array( $season, $other ), Relations::get_to( 'places', $a ) );
		$this->assertSame( array( $b, $a ), Relations::get_from( 'places', $season ), 'And the other way round.' );

		// A new link comes last on the other page.
		$c = $this->entry( '0 first by title' );
		Relations::set_targets( 'places', $c, array( $season ) );
		$this->assertSame( array( $b, $a, $c ), Relations::get_from( 'places', $season ) );
		Relations::set_sources( 'places', $this->entry( 'Nice', 'publish', 'place' ), array( $a ) );
		$this->assertSame( array( 'Paris', 'Lyon', 'Nice' ), array_map( 'get_the_title', Relations::get_to( 'places', $a ) ) );
	}

	public function test_a_symmetric_list_is_saved_whichever_way_its_links_are_stored(): void {
		$ids = $this->family();
		// Beta first (stored the other way), Gamma second with a note, Alpha removed, Addon new.
		Relations::set_links(
			'related',
			$ids['Company'],
			'both',
			array(
				$ids['Beta'],
				array(
					'id'   => $ids['Gamma'],
					'meta' => array( 'note' => 'Close' ),
				),
				$ids['Addon'],
				$ids['Company'],
			)
		);
		$this->assertSame( array( 'Beta>Company', 'Company>Addon', 'Company>Gamma', 'Gamma>Addon' ), $this->stored(), 'Kept links keep their direction.' );
		$this->assertSame( array( 'Beta', 'Gamma', 'Addon' ), $this->listed( $ids['Company'] ) );
		$this->assertSame( array( 'note' => 'Close' ), Relations::edge_meta( 'related', $ids['Company'], $ids['Gamma'] ) );

		// The other page's order is its own.
		$this->assertSame( array( 'Company' ), $this->listed( $ids['Beta'] ) );
		Relations::set_links( 'related', $ids['Gamma'], 'both', array( $ids['Company'], $ids['Addon'] ) );
		$this->assertSame( array( 'Company', 'Addon' ), $this->listed( $ids['Gamma'] ) );
		$this->assertSame( array( 'Beta', 'Gamma', 'Addon' ), $this->listed( $ids['Company'] ) );

		Relations::set_links( 'related', $ids['Company'], 'both', array() );
		$this->assertSame( array( 'Gamma>Addon' ), $this->stored(), 'Removed whichever way they are stored.' );
	}

	public function test_a_pair_stored_both_ways_is_listed_once_and_becomes_one_link(): void {
		$a = $this->entry( 'A' );
		$b = $this->entry( 'B' );
		Relations::set_targets( 'related', $a, array( $b ) );
		Relations::set_targets( 'related', $b, array( $a ) );
		$this->assertSame( array( 'B' ), $this->listed( $a ) );
		$this->assertSame( array( 'A' ), $this->listed( $b, array( 'steps' => 2 ) ) );
		Relations::set_links( 'related', $a, 'both', array( $b ) );
		$this->assertSame( array( 'A>B' ), $this->stored() );

		// The attributes of the edge that goes are not lost: they fill what the other one lacks.
		Relations::set_targets(
			'related',
			$b,
			array(
				array(
					'id'   => $a,
					'meta' => array( 'note' => 'Kept' ),
				),
			)
		);
		$links = Relations::links( 'related', $a, 'both' );
		$this->assertSame( array( 'note' => 'Kept' ), $links[0]['meta'] );
		Relations::set_links( 'related', $a, 'both', $links );
		$this->assertSame( array( 'A>B' ), $this->stored() );
		$this->assertSame( array( 'note' => 'Kept' ), Relations::edge_meta( 'related', $a, $b ) );
	}

	public function test_merging_a_pair_stored_both_ways_keeps_the_other_entrys_order(): void {
		$ids = array();
		foreach ( array( 'A', 'B', 'C', 'D' ) as $title ) {
			$ids[ $title ] = $this->entry( $title );
		}
		Relations::set_targets( 'related', $ids['B'], array( $ids['C'], $ids['A'], $ids['D'] ) );
		Relations::set_targets( 'related', $ids['A'], array( $ids['B'] ) );
		$this->assertSame( array( 'C', 'A', 'D' ), $this->listed( $ids['B'] ) );
		Relations::set_links( 'related', $ids['A'], 'both', array( $ids['B'] ) );
		$this->assertSame( array( 'A>B', 'B>C', 'B>D' ), $this->stored() );
		$this->assertSame( array( 'C', 'A', 'D' ), $this->listed( $ids['B'] ) );
	}

	public function test_one_to_many_under_one_label_lists_children_then_parent(): void {
		$schema                                = Schema::get();
		$schema['relations'][0]['cardinality'] = 'one_to_many';
		Schema::save( $schema );
		$entry  = $this->entry( 'Entry' );
		$parent = $this->entry( 'P' );
		Relations::set_targets( 'related', $entry, array( $this->entry( 'A' ), $this->entry( 'B' ) ) );
		Relations::set_sources( 'related', $entry, array( $parent ) );
		$this->assertSame( array( 'A', 'B', 'P' ), $this->listed( $entry, array( 'steps' => 3 ) ) );
	}

	public function test_a_required_attribute_is_asked_once_for_a_pair_stored_both_ways(): void {
		$schema = Schema::get();
		$schema['relations'][0]['edge_fields'][0]['required'] = true;
		Schema::save( $schema );
		$a    = $this->entry( 'A', 'draft' );
		$b    = $this->entry( 'B' );
		$note = array( 'note' => 'Filled in' );
		Relations::add( 'related', $a, $b, 0, $note );
		Relations::add( 'related', $b, $a );
		$publish = fn(): int => $this->rest( 'POST', '/wp/v2/' . Post_Types::POST_TYPE . '/' . $a, array( 'status' => 'publish' ), $this->owner )->get_status();
		$this->assertSame( 200, $publish(), 'The one link the editor shows has its note.' );

		wp_update_post(
			array(
				'ID'          => $a,
				'post_status' => 'draft',
			)
		);
		Relations::set_links( 'related', $a, 'both', array( $b ) );
		$this->assertSame( 400, $publish() );
	}

	public function test_route_reads_and_writes_a_symmetric_list_as_one(): void {
		$ids   = $this->family();
		$route = '/flotille-manifest/v1/relations/related';
		$args  = array(
			'entry'     => $ids['Company'],
			'direction' => 'both',
		);
		$read  = $this->rest( 'GET', $route, $args, $this->owner );
		$this->assertSame( 200, $read->get_status() );
		$this->assertSame( array( 'Gamma', 'Alpha', 'Beta' ), wp_list_pluck( $read->get_data()['items'], 'title' ) );
		$this->assertSame( 'both', $read->get_data()['direction'] );

		$write = $this->rest( 'POST', $route, $args + array( 'targets' => array( $ids['Beta'], $ids['Company'], $ids['Alpha'] ) ), $this->owner );
		$this->assertSame( array( 'Beta', 'Alpha' ), wp_list_pluck( $write->get_data()['items'], 'title' ), 'Never the entry itself.' );
		$this->assertSame( array( 'Beta>Company', 'Company>Alpha', 'Gamma>Addon' ), $this->stored() );

		// One side at a time still works.
		$side = $this->rest( 'GET', $route, array( 'direction' => 'from' ) + $args, $this->owner );
		$this->assertSame( array( 'Beta' ), wp_list_pluck( $side->get_data()['items'], 'title' ) );

		$refused = $this->rest( 'GET', '/flotille-manifest/v1/relations/owns', $args, $this->owner );
		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( 'flotille_manifest_not_symmetric', $refused->as_error()->get_error_code() );
		$this->assertSame( 403, $this->rest( 'GET', $route, $args, $this->user( 'subscriber' ) )->get_status() );
	}

	public function test_one_to_one_holds_one_link_in_either_direction(): void {
		$a     = $this->entry( 'A' );
		$b     = $this->entry( 'B' );
		$c     = $this->entry( 'C' );
		$route = '/flotille-manifest/v1/relations/twin';
		Relations::set_targets( 'twin', $a, array( $b ) );
		$taken = $this->rest(
			'POST',
			$route,
			array(
				'entry'     => $c,
				'direction' => 'both',
				'targets'   => array( $a ),
			),
			$this->owner
		);
		$this->assertSame( 400, $taken->get_status(), 'A already has its twin, though C would be the first in that direction.' );
		$free = $this->rest(
			'POST',
			$route,
			array(
				'entry'     => $c,
				'direction' => 'both',
				'targets'   => array( $b ),
			),
			$this->owner
		);
		$this->assertSame( 400, $free->get_status(), 'Neither may B, the other end of that link.' );
		foreach ( array( 'to', 'from' ) as $side ) {
			$one_side = $this->rest(
				'POST',
				$route,
				array(
					'entry'     => $b,
					'direction' => $side,
					'targets'   => array( $c ),
				),
				$this->owner
			);
			$this->assertSame( 'to' === $side ? 400 : 200, $one_side->get_status(), "One side at a time: $side." );
			Relations::set_links( 'twin', $b, 'both', array() );
			Relations::set_targets( 'twin', $a, array( $b ) );
		}
		$two = $this->rest(
			'POST',
			$route,
			array(
				'entry'     => $b,
				'direction' => 'both',
				'targets'   => array( $a, $c ),
			),
			$this->owner
		);
		$this->assertSame( 400, $two->get_status() );
		$same = $this->rest(
			'POST',
			$route,
			array(
				'entry'     => $b,
				'direction' => 'both',
				'targets'   => array( $a ),
			),
			$this->owner
		);
		$this->assertSame( 200, $same->get_status() );
		$this->assertSame( 1, $same->get_data()['max'] );
		$this->assertSame( array( 'A>B' ), $this->stored( 'twin' ) );
	}

	public function test_entry_rest_response_has_one_item_for_a_symmetric_relationship(): void {
		$ids   = $this->family();
		$links = $this->rest( 'GET', '/wp/v2/' . Post_Types::POST_TYPE . '/' . $ids['Company'], array(), 0 )->get_data()['flotille_manifest_links'];
		$items = array_values( wp_list_filter( $links, array( 'relation' => 'related' ) ) );
		$this->assertCount( 1, $items );
		$this->assertSame( 'both', $items[0]['direction'] );
		$this->assertSame( array( $ids['Gamma'], $ids['Alpha'], $ids['Beta'] ), wp_list_pluck( $items[0]['entries'], 'id' ) );
		$this->assertCount( 2, wp_list_filter( $links, array( 'relation' => 'owns' ) ) );
	}

	public function test_members_see_and_link_only_entries_they_may_read(): void {
		$member    = $this->user( Roles::MEMBER_ROLE );
		$mine      = $this->entry( 'Mine', 'draft', 'person', $member );
		$published = $this->entry( 'Mine too', 'publish', 'person', $member );
		$public    = $this->entry( 'Public' );
		$draft     = $this->entry( 'Draft', 'draft' );
		$pending   = $this->entry( 'Pending', 'pending' );
		$secret    = $this->entry( 'Secret', 'private' );
		$own       = $this->entry( 'Own draft', 'draft', 'person', $member );
		$route     = '/flotille-manifest/v1/relations/related';
		$args      = array(
			'entry'     => $mine,
			'direction' => 'both',
		);

		// Others' draft, pending and private entries are neither linked nor shown, by ID or otherwise.
		$written = $this->rest( 'POST', $route, $args + array( 'targets' => array( $public, $draft, $pending, $secret, $own ) ), $member );
		$this->assertSame( 200, $written->get_status() );
		$this->assertEqualsCanonicalizing( array( 'Public', 'Own draft' ), wp_list_pluck( $written->get_data()['items'], 'title' ) );
		$this->assertSame( array( 'Mine>Own draft', 'Mine>Public' ), $this->stored() );

		// A link the owner made to a draft stays hidden from the member, and stays when the member saves the list.
		Relations::set_targets( 'related', $draft, array( $mine ) );
		$read = $this->rest( 'GET', $route, $args, $member );
		$this->assertEqualsCanonicalizing( array( 'Public', 'Own draft' ), wp_list_pluck( $read->get_data()['items'], 'title' ) );
		$this->assertNotContains( $draft, wp_list_pluck( $read->get_data()['items'], 'id' ) );
		$this->assertContains( 'Draft', wp_list_pluck( $this->rest( 'GET', $route, $args, $this->owner )->get_data()['items'], 'title' ), 'The owner sees it.' );
		$this->rest(
			'POST',
			$route,
			$args + array(
				'targets' => array( $public ),
				'seen'    => wp_list_pluck( $read->get_data()['items'], 'id' ),
			),
			$member
		);
		$this->assertSame( array( 'Draft>Mine', 'Mine>Public' ), $this->stored() );

		// A proposal for a published entry, waiting for review, drops them too.
		$proposed = $this->rest(
			'POST',
			$route,
			array(
				'entry'     => $published,
				'direction' => 'both',
				'targets'   => array( $public, $secret ),
			),
			$member
		);
		$this->assertTrue( $proposed->get_data()['pending'] );
		$this->assertSame( array( 'Public' ), wp_list_pluck( $proposed->get_data()['items'], 'title' ) );
	}

	public function test_one_link_sides_never_name_or_replace_a_hidden_entry(): void {
		$schema                                = Schema::get();
		$schema['relations'][1]['cardinality'] = 'one_to_many';
		Schema::save( $schema );
		$member = $this->user( Roles::MEMBER_ROLE );
		$mine   = $this->entry( 'Mine', 'draft', 'person', $member );
		$owner  = $this->entry( 'Owner draft', 'draft' );
		$target = $this->entry( 'Target' );
		$public = $this->entry( 'Public' );
		$route  = '/flotille-manifest/v1/relations/owns';

		// Target already has its one owner, a draft the member may not read: refused, without naming it.
		Relations::set_targets( 'owns', $owner, array( $target ) );
		$refused = $this->rest(
			'POST',
			$route,
			array(
				'entry'     => $mine,
				'direction' => 'to',
				'targets'   => array( $target ),
			),
			$member
		);
		$this->assertSame( 400, $refused->get_status() );
		$this->assertStringNotContainsString( 'Owner draft', (string) wp_json_encode( $refused->get_data() ) );
		$this->assertStringContainsString( 'another entry', (string) wp_json_encode( $refused->get_data() ) );

		// The member's entry has one owner they cannot see: their save is refused instead of replacing it.
		Relations::set_targets( 'owns', $owner, array( $target, $mine ) );
		$kept = $this->rest(
			'POST',
			$route,
			array(
				'entry'     => $mine,
				'direction' => 'from',
				'targets'   => array( $public ),
				'seen'      => array(),
			),
			$member
		);
		$this->assertSame( 400, $kept->get_status() );
		$this->assertStringNotContainsString( 'Owner draft', (string) wp_json_encode( $kept->get_data() ) );
		$this->assertContains( 'Owner draft>Mine', $this->stored( 'owns' ) );
		$this->assertNotContains( 'Public>Mine', $this->stored( 'owns' ) );
	}

	public function test_a_members_change_to_a_symmetric_list_waits_for_review(): void {
		$member = $this->user( Roles::MEMBER_ROLE );
		$mine   = $this->entry( 'Mine', 'publish', 'person', $member );
		$a      = $this->entry( 'A' );
		$b      = $this->entry( 'B' );
		Relations::set_targets( 'related', $a, array( $mine ) );
		Relations::set_targets( 'related', $mine, array( $b ) );
		wp_set_current_user( $member );
		Member_Edits::queue_relation( $mine, 'related', 'from', array() );

		$route = '/flotille-manifest/v1/relations/related';
		$args  = array(
			'entry'     => $mine,
			'direction' => 'both',
		);
		$sent  = $this->rest( 'POST', $route, $args + array( 'targets' => array( $a, $mine ) ), $member );
		$this->assertTrue( $sent->get_data()['pending'] );
		$this->assertSame( array( 'A' ), wp_list_pluck( $sent->get_data()['items'], 'title' ) );
		$this->assertSame( array( 'A>Mine', 'Mine>B' ), $this->stored(), 'Nothing changes before the review.' );

		$diff = Member_Edits::diff( $mine );
		$this->assertCount( 1, $diff, 'The older proposal for one side is replaced.' );
		$this->assertSame( 'Related', $diff[0]['label'] );
		$this->assertSame( 'B, A', $diff[0]['old'] );
		$this->assertSame( 'A', $diff[0]['new'] );

		wp_set_current_user( $this->owner );
		$this->assertTrue( Member_Edits::apply( $mine, $this->owner ) );
		$this->assertSame( array( 'A>Mine' ), $this->stored() );
	}

	public function test_approving_a_proposal_keeps_links_others_made_in_the_meantime(): void {
		$member = $this->user( Roles::MEMBER_ROLE );
		$mine   = $this->entry( 'Mine', 'publish', 'person', $member );
		$a      = $this->entry( 'A' );
		$b      = $this->entry( 'B' );
		$c      = $this->entry( 'C' );
		$gone   = $this->entry( 'Gone' );
		Relations::set_targets( 'related', $mine, array( $a, $c, $gone ) );
		$propose = fn( array $targets ): WP_REST_Response => $this->rest(
			'POST',
			'/flotille-manifest/v1/relations/related',
			array(
				'entry'     => $mine,
				'direction' => 'both',
				'targets'   => $targets,
			),
			$member
		);
		$propose( array( $gone, $c, $a ) );
		Relations::set_targets( 'related', $b, array( $mine ) );
		Relations::remove( 'related', $mine, $gone );
		// Saved again later, from the proposed list: C removed, B never seen.
		$propose( array( $gone, $a ) );
		$diff = Member_Edits::diff( $mine );
		$this->assertSame( 'A, C, B', $diff[0]['old'] );
		$this->assertSame( 'A, B', $diff[0]['new'], 'The reviewer does not see B as removed.' );
		wp_set_current_user( $this->owner );
		Member_Edits::apply( $mine, $this->owner );
		$this->assertSame( array( 'B>Mine', 'Mine>A' ), $this->stored(), 'Nor does a link removed in the meantime come back.' );
	}

	public function test_a_list_saved_from_an_older_page_keeps_links_made_since(): void {
		$hub  = $this->entry( 'Hub' );
		$a    = $this->entry( 'A' );
		$b    = $this->entry( 'B' );
		$two  = $this->entry( 'Two' );
		$save = fn( array $params ): array => wp_list_pluck(
			$this->rest(
				'POST',
				'/flotille-manifest/v1/relations/related',
				$params + array(
					'entry'     => $hub,
					'direction' => 'both',
				),
				$this->owner
			)->get_data()['items'],
			'title'
		);
		Relations::set_targets( 'related', $hub, array( $a, $b ) );
		// Another page links Two to Hub; this one still shows A and B, removes A.
		Relations::set_targets( 'related', $two, array( $hub ) );
		$seen = array( $a, $b );
		$this->assertSame(
			array( 'B', 'Two' ),
			$save(
				array(
					'targets' => array( $b ),
					'seen'    => $seen,
				)
			)
		);
		// Seen, then left out: removed. Without `seen`, the list is the whole list.
		$this->assertSame(
			array( 'B' ),
			$save(
				array(
					'targets' => array( $b ),
					'seen'    => array( $b, $two ),
				)
			)
		);
		Relations::set_targets( 'related', $two, array( $hub ) );
		$this->assertSame( array( 'B' ), $save( array( 'targets' => array( $b ) ) ) );
	}

	public function test_approving_a_proposal_on_one_side_keeps_links_others_made_in_the_meantime(): void {
		$member = $this->user( Roles::MEMBER_ROLE );
		$place  = $this->entry( 'Place', 'publish', 'place', $member );
		$a      = $this->entry( 'A' );
		$b      = $this->entry( 'B' );
		$new    = $this->entry( 'New' );
		$gone   = $this->entry( 'Gone' );
		Relations::set_sources( 'places', $place, array( $a, $b, $gone ) );
		$propose = fn( array $targets ): WP_REST_Response => $this->rest(
			'POST',
			'/flotille-manifest/v1/relations/places',
			array(
				'entry'     => $place,
				'direction' => 'from',
				'targets'   => $targets,
				'seen'      => array( $a, $b, $gone ),
			),
			$member
		);
		// Linked before the member's first save, but after their page loaded.
		Relations::set_targets( 'places', $new, array( $place ) );
		$propose( array( $gone, $b, $a ) );
		Relations::remove( 'places', $gone, $place );
		$diff = Member_Edits::diff( $place );
		$this->assertSame( 'B, A, New', $diff[0]['new'] );
		wp_set_current_user( $this->owner );
		Member_Edits::apply( $place, $this->owner );
		$this->assertSame( array( 'B', 'A', 'New' ), array_map( 'get_the_title', Relations::get_from( 'places', $place ) ) );
	}

	public function test_a_proposal_made_again_after_a_discard_is_whole(): void {
		$member = $this->user( Roles::MEMBER_ROLE );
		$mine   = $this->entry( 'Mine', 'publish', 'person', $member );
		$a      = $this->entry( 'A' );
		$b      = $this->entry( 'B' );
		Relations::set_targets( 'related', $mine, array( $a ) );
		foreach ( array( array( $a ), array( $a, $b ) ) as $seen ) {
			$this->rest(
				'POST',
				'/flotille-manifest/v1/relations/related',
				array(
					'entry'     => $mine,
					'direction' => 'both',
					'targets'   => array( $a, $b ),
					'seen'      => $seen,
				),
				$member
			);
			$this->assertSame( 'A, B', Member_Edits::diff( $mine )[0]['new'] );
			wp_set_current_user( $this->owner );
			Member_Edits::discard( $mine, $this->owner );
		}
	}

	public function test_a_proposal_without_a_base_is_applied_as_it_is(): void {
		$member = $this->user( Roles::MEMBER_ROLE );
		$place  = $this->entry( 'Place', 'publish', 'place', $member );
		$a      = $this->entry( 'A' );
		$b      = $this->entry( 'B' );
		wp_set_current_user( $member );
		Member_Edits::queue_relation(
			$place,
			'places',
			'from',
			array(
				array(
					'id'   => $a,
					'meta' => array(),
				),
			)
		);
		$blob = get_post_meta( $place, Member_Edits::PENDING_META, true );
		unset( $blob['relations_base'] );
		update_post_meta( $place, Member_Edits::PENDING_META, $blob );
		Relations::set_targets( 'places', $b, array( $place ) );
		wp_set_current_user( $this->owner );
		Member_Edits::apply( $place, $this->owner );
		$this->assertSame( array( $a ), Relations::get_from( 'places', $place ) );
	}

	public function test_approving_a_one_to_one_proposal_replaces_the_one_link(): void {
		$member = $this->user( Roles::MEMBER_ROLE );
		$mine   = $this->entry( 'Mine', 'publish', 'person', $member );
		$a      = $this->entry( 'A' );
		$b      = $this->entry( 'B' );
		$this->rest(
			'POST',
			'/flotille-manifest/v1/relations/twin',
			array(
				'entry'     => $mine,
				'direction' => 'both',
				'targets'   => array( $a ),
			),
			$member
		);
		Relations::set_targets( 'twin', $b, array( $mine ) );
		wp_set_current_user( $this->owner );
		Member_Edits::apply( $mine, $this->owner );
		$this->assertSame( array( 'Mine>A' ), $this->stored( 'twin' ) );
	}

	public function test_export_then_import_keeps_both_orders_of_an_ordinary_relationship(): void {
		$paris = $this->entry( 'Paris', 'publish', 'place' );
		$a     = $this->entry( 'A' );
		$b     = $this->entry( 'B' );
		Relations::set_targets( 'places', $a, array( $paris ) );
		Relations::set_targets( 'places', $b, array( $paris ) );
		Relations::set_sources( 'places', $paris, array( $b, $a ) );
		$bundle = json_decode( (string) wp_json_encode( Porter::export() ), true );
		foreach ( array( $paris, $a, $b ) as $id ) {
			wp_delete_post( $id, true );
		}
		Porter::import( $bundle );
		$new = get_posts(
			array(
				'post_type' => Post_Types::POST_TYPE,
				'title'     => 'Paris',
			)
		)[0]->ID;
		$this->assertSame( array( 'B', 'A' ), array_map( 'get_the_title', Relations::get_from( 'places', $new ) ) );
	}

	public function test_a_proposal_for_one_side_shows_in_the_whole_list(): void {
		$member = $this->user( Roles::MEMBER_ROLE );
		$mine   = $this->entry( 'Mine', 'publish', 'person', $member );
		$a      = $this->entry( 'A' );
		$b      = $this->entry( 'B' );
		Relations::set_targets( 'related', $a, array( $mine ) );
		wp_set_current_user( $member );
		Member_Edits::queue_relation(
			$mine,
			'related',
			'to',
			array(
				array(
					'id'   => $b,
					'meta' => array(),
				),
			)
		);
		$read = $this->rest(
			'GET',
			'/flotille-manifest/v1/relations/related',
			array(
				'entry'     => $mine,
				'direction' => 'both',
			),
			$member
		);
		$this->assertTrue( $read->get_data()['pending'] );
		$this->assertSame( array( 'B', 'A' ), wp_list_pluck( $read->get_data()['items'], 'title' ) );
	}

	public function test_export_then_import_keeps_the_order_of_both_ends(): void {
		$ids = $this->family();
		Relations::set_links( 'related', $ids['Company'], 'both', array( $ids['Beta'], $ids['Gamma'], $ids['Alpha'] ) );
		$bundle = json_decode( (string) wp_json_encode( Porter::export() ), true );
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		$this->assertSame( array(), $this->stored() );
		Porter::import( $bundle );
		$company = get_posts(
			array(
				'post_type' => Post_Types::POST_TYPE,
				'title'     => 'Company',
			)
		)[0]->ID;
		$this->assertSame( array( 'Beta', 'Gamma', 'Alpha' ), $this->listed( $company ) );
		$this->assertSame( array( 'Beta>Company', 'Company>Alpha', 'Company>Gamma', 'Gamma>Addon' ), $this->stored() );
	}

	public function test_export_then_import_keeps_an_order_that_mixes_both_directions(): void {
		$hub   = $this->entry( 'Hub' );
		$alpha = $this->entry( 'Alpha' );
		$zeta  = $this->entry( 'Zeta' );
		Relations::set_targets( 'related', $zeta, array( $hub ) );
		Relations::set_links( 'related', $hub, 'both', array( $zeta, $alpha ) );
		$this->assertSame( array( 'Zeta', 'Alpha' ), $this->listed( $hub ) );
		$bundle = json_decode( (string) wp_json_encode( Porter::export() ), true );
		foreach ( array( $hub, $alpha, $zeta ) as $id ) {
			wp_delete_post( $id, true );
		}
		Porter::import( $bundle );
		$new = get_posts(
			array(
				'post_type' => Post_Types::POST_TYPE,
				'title'     => 'Hub',
			)
		)[0]->ID;
		$this->assertSame( array( 'Zeta', 'Alpha' ), $this->listed( $new ) );
	}
}

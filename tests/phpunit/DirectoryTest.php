<?php
/**
 * The Directory part: schema, field meta, required fields, links and their REST field, the binding source, query
 * filters, claims, privacy tools, and export then import.
 *
 * Every test starts from a small schema: characters (an era select offered as a filter, a required nickname with a
 * length rule, a born year) and seasons, linked many-to-many with a role on each link, plus a one-to-one "partner"
 * link between characters.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Bindings;
use Flotille\Manifest\Directory\Claims;
use Flotille\Manifest\Directory\Install;
use Flotille\Manifest\Directory\Meta;
use Flotille\Manifest\Directory\Porter;
use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Privacy;
use Flotille\Manifest\Directory\Relations;
use Flotille\Manifest\Directory\Roles;
use Flotille\Manifest\Directory\Schema;
use Flotille\Manifest\Directory\Settings;

/**
 * @covers \Flotille\Manifest\Directory\Schema
 * @covers \Flotille\Manifest\Directory\Meta
 * @covers \Flotille\Manifest\Directory\Relations
 * @covers \Flotille\Manifest\Directory\Claims
 * @covers \Flotille\Manifest\Directory\Privacy
 * @covers \Flotille\Manifest\Directory\Porter
 * @covers \Flotille\Manifest\Directory\Bindings
 */
class DirectoryTest extends Manifest_TestCase {

	/** Editor of the directory (the directory owner). */
	private int $owner = 0;

	public function set_up(): void {
		parent::set_up();
		Schema::flush_cache();
		Settings::flush_cache();
		Schema::save( self::schema() );
		// The test library unregisters every meta key after each test.
		Meta::register();
		$this->owner = $this->user( 'administrator' );
		Settings::save( array_merge( Settings::get(), array( 'main_user_id' => $this->owner ) ) );
		// REST routes and fields of this request.
		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down(): void {
		Schema::flush_cache();
		Settings::flush_cache();
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * The test schema, as an editor would send it.
	 *
	 * @return array<string, mixed>
	 */
	private static function schema(): array {
		return array(
			'types'     => array(
				'character' => array(
					'label'     => 'Character',
					'plural'    => 'Characters',
					'claimable' => true,
					'fields'    => array(
						array(
							'key'        => 'era',
							'label'      => 'Era',
							'type'       => 'select',
							'filterable' => true,
							'options'    => array(
								array(
									'value' => 'jacobite',
									'label' => 'Jacobite rising',
								),
								array(
									'value' => 'modern',
									'label' => 'Modern',
								),
							),
						),
						array(
							'key'        => 'nickname',
							'label'      => 'Nickname',
							'type'       => 'text',
							'required'   => true,
							'validation' => array( 'maxLength' => 12 ),
						),
						array(
							'key'   => 'born',
							'label' => 'Born',
							'type'  => 'year',
						),
						array(
							'key'   => 'secret',
							'label' => 'Bad type',
							'type'  => 'no-such-type',
						),
					),
				),
				'season'    => array(
					'label'  => 'Season',
					'fields' => array(),
				),
			),
			'relations' => array(
				array(
					'key'         => 'character_seasons',
					'from'        => 'character',
					'to'          => 'season',
					'from_label'  => 'Seasons',
					'to_label'    => 'Characters',
					'cardinality' => 'many_to_many',
					'edge_fields' => array(
						array(
							'key'     => 'role',
							'label'   => 'Role',
							'type'    => 'select',
							'options' => array(
								array(
									'value' => 'main',
									'label' => 'Main',
								),
							),
						),
					),
				),
				array(
					'key'         => 'partner',
					'from'        => 'character',
					'to'          => 'character',
					'from_label'  => 'Partner',
					'to_label'    => 'Partner of',
					'cardinality' => 'one_to_one',
				),
			),
		);
	}

	/**
	 * A published entry of a type, by the directory owner.
	 *
	 * @param string               $type  Type slug.
	 * @param string               $title Title.
	 * @param array<string, mixed> $meta  Field values by field key.
	 * @param string               $status Post status.
	 * @return int Entry ID.
	 */
	private function entry( string $type, string $title, array $meta = array(), string $status = 'publish' ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => Post_Types::POST_TYPE,
				'post_status' => $status,
				'post_title'  => $title,
				'post_author' => $this->owner,
			)
		);
		wp_set_object_terms( $id, $type, Post_Types::TAXONOMY );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, Schema::meta_key( $type, $key ), $value );
		}
		return $id;
	}

	/**
	 * A REST request as a user.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Body.
	 * @param int                  $user   User ID (0: a visitor).
	 * @return WP_REST_Response
	 */
	private function rest( string $method, string $route, array $params = array(), int $user = 0 ): WP_REST_Response {
		wp_set_current_user( $user );
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	public function test_schema_is_normalised_and_unknown_field_types_become_text(): void {
		$schema = Schema::get();
		$this->assertSame( array( 'character', 'season' ), array_keys( $schema['types'] ) );
		$this->assertSame( 'Character', $schema['types']['character']['label'] );
		$this->assertSame( 'text', Schema::field( 'character', 'secret' )['type'] ?? null );
		$this->assertSame( 'many_to_many', Schema::relation( 'character_seasons' )['cardinality'] ?? null );
		$this->assertSame( 'role', Schema::relation_edge_fields( 'character_seasons' )[0]['key'] ?? null );
		$this->assertSame( 'flotille_manifest_character_era', Schema::meta_key( 'character', 'era' ) );
	}

	public function test_saving_the_schema_makes_one_type_term_per_type(): void {
		$this->assertInstanceOf( WP_Term::class, get_term_by( 'slug', 'character', Post_Types::TAXONOMY ) );
		$this->assertInstanceOf( WP_Term::class, get_term_by( 'slug', 'season', Post_Types::TAXONOMY ) );
	}

	public function test_field_meta_is_registered_for_rest_with_its_rules(): void {
		$registered = get_registered_meta_keys( 'post', Post_Types::POST_TYPE );
		$key        = Schema::meta_key( 'character', 'nickname' );
		$this->assertArrayHasKey( $key, $registered );
		$this->assertNotEmpty( $registered[ $key ]['show_in_rest'] );
		$this->assertTrue( $registered[ $key ]['single'] );

		// The field's length rule is in its REST schema, so core refuses a value that breaks it.
		$schema = $registered[ $key ]['show_in_rest']['schema'] ?? array();
		$this->assertArrayHasKey( 'maxLength', $schema );
	}

	public function test_publishing_through_rest_without_a_required_field_is_refused(): void {
		$term     = get_term_by( 'slug', 'character', Post_Types::TAXONOMY );
		$response = $this->rest(
			'POST',
			'/wp/v2/' . Post_Types::POST_TYPE,
			array(
				'title'              => 'Claire',
				'status'             => 'publish',
				Post_Types::TAXONOMY => array( $term instanceof WP_Term ? $term->term_id : 0 ),
			),
			$this->owner
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'flotille_manifest_required_fields', $response->as_error()->get_error_code() );

		$response = $this->rest(
			'POST',
			'/wp/v2/' . Post_Types::POST_TYPE,
			array(
				'title'              => 'Claire',
				'status'             => 'publish',
				Post_Types::TAXONOMY => array( $term instanceof WP_Term ? $term->term_id : 0 ),
				'meta'               => array( Schema::meta_key( 'character', 'nickname' ) => 'Sassenach' ),
			),
			$this->owner
		);
		$this->assertSame( 201, $response->get_status() );

		// The field's rule (at most 12 characters) holds through REST too.
		$too_long = $this->rest(
			'POST',
			'/wp/v2/' . Post_Types::POST_TYPE . '/' . $response->get_data()['id'],
			array( 'meta' => array( Schema::meta_key( 'character', 'nickname' ) => 'A far too long nickname' ) ),
			$this->owner
		);
		$this->assertSame( 400, $too_long->get_status() );
		$this->assertSame( 'Sassenach', get_post_meta( $response->get_data()['id'], Schema::meta_key( 'character', 'nickname' ), true ) );
	}

	public function test_links_keep_their_order_and_attributes_and_cardinality_is_checked(): void {
		$claire = $this->entry( 'character', 'Claire' );
		$jamie  = $this->entry( 'character', 'Jamie' );
		$frank  = $this->entry( 'character', 'Frank' );
		$one    = $this->entry( 'season', 'Season 1' );
		$two    = $this->entry( 'season', 'Season 2' );

		$response = $this->rest(
			'POST',
			'/flotille-manifest/v1/relations/character_seasons',
			array(
				'entry'     => $claire,
				'direction' => 'to',
				'targets'   => array(
					array(
						'id'   => $two,
						'meta' => array( 'role' => 'main' ),
					),
					$one,
					$jamie,
				),
			),
			$this->owner
		);
		$this->assertSame( 200, $response->get_status() );
		// A character is not a season: Jamie is dropped; the chosen order stays.
		$this->assertSame( array( $two, $one ), Relations::get_to( 'character_seasons', $claire ) );
		$this->assertSame( array( 'role' => 'main' ), Relations::edge_meta( 'character_seasons', $claire, $two ) );
		$this->assertSame( array( $claire ), Relations::get_from( 'character_seasons', $one ) );

		// One to one: one partner on this side, and Jamie cannot be Frank's partner while he is Claire's.
		$too_many = $this->rest(
			'POST',
			'/flotille-manifest/v1/relations/partner',
			array(
				'entry'     => $claire,
				'direction' => 'to',
				'targets'   => array( $jamie, $frank ),
			),
			$this->owner
		);
		$this->assertSame( 'flotille_manifest_cardinality', $too_many->as_error()->get_error_code() );
		Relations::set_targets( 'partner', $claire, array( $jamie ) );
		$taken = Relations::check_cardinality( (array) Schema::relation( 'partner' ), 'to', $frank, array( $jamie ) );
		$this->assertInstanceOf( WP_Error::class, $taken );
	}

	public function test_relations_route_is_closed_to_visitors_and_subscribers(): void {
		$claire = $this->entry( 'character', 'Claire' );
		$route  = '/flotille-manifest/v1/relations/character_seasons';
		$params = array(
			'entry'     => $claire,
			'direction' => 'to',
			'targets'   => array(),
		);
		$this->assertSame( 401, $this->rest( 'POST', $route, $params )->get_status() );
		$subscriber = $this->user( 'subscriber' );
		$this->assertSame( 403, $this->rest( 'POST', $route, $params, $subscriber )->get_status() );
	}

	public function test_entry_rest_response_holds_its_links_without_unreadable_entries(): void {
		$claire = $this->entry( 'character', 'Claire' );
		$one    = $this->entry( 'season', 'Season 1' );
		$draft  = $this->entry( 'season', 'Season 9', array(), 'draft' );
		Relations::set_targets(
			'character_seasons',
			$claire,
			array(
				array(
					'id'   => $one,
					'meta' => array( 'role' => 'main' ),
				),
				$draft,
			)
		);

		$visitor = $this->rest( 'GET', '/wp/v2/' . Post_Types::POST_TYPE . '/' . $claire );
		$this->assertSame( 200, $visitor->get_status() );
		$links = $visitor->get_data()['flotille_manifest_links'] ?? null;
		$this->assertIsArray( $links );
		$seasons = array_values( wp_list_filter( $links, array( 'relation' => 'character_seasons' ) ) )[0] ?? array();
		$this->assertSame( 'to', $seasons['direction'] ?? '' );
		$this->assertSame( 'Seasons', $seasons['label'] ?? '' );
		// As a client reads it (JSON): link attributes are an object.
		$this->assertSame(
			wp_json_encode(
				array(
					array(
						'id'    => $one,
						'order' => 1,
						'meta'  => array( 'role' => 'main' ),
					),
				)
			),
			wp_json_encode( $seasons['entries'] ?? null ),
			'A visitor never sees the draft season.'
		);

		$editor  = $this->rest( 'GET', '/wp/v2/' . Post_Types::POST_TYPE . '/' . $claire, array(), $this->owner );
		$seasons = array_values( wp_list_filter( $editor->get_data()['flotille_manifest_links'], array( 'relation' => 'character_seasons' ) ) )[0];
		$this->assertSame( array( $one, $draft ), wp_list_pluck( $seasons['entries'], 'id' ) );

		$season = $this->rest( 'GET', '/wp/v2/' . Post_Types::POST_TYPE . '/' . $one );
		$back   = array_values( wp_list_filter( $season->get_data()['flotille_manifest_links'], array( 'relation' => 'character_seasons' ) ) )[0];
		$this->assertSame( 'from', $back['direction'] );
		$this->assertSame( array( $claire ), wp_list_pluck( $back['entries'], 'id' ) );

		$this->assertSame( 401, $this->rest( 'GET', '/wp/v2/' . Post_Types::POST_TYPE . '/' . $draft )->get_status(), 'An unreadable entry is not shown at all.' );
	}

	public function test_binding_source_formats_the_field_of_the_block_post(): void {
		$claire = $this->entry(
			'character',
			'Claire',
			array(
				'era'  => 'jacobite',
				'born' => '1918',
			)
		);
		$this->assertTrue( get_block_bindings_source( 'flotille-manifest/field' ) instanceof WP_Block_Bindings_Source );

		$block          = new WP_Block(
			array(
				'blockName' => 'core/paragraph',
				'attrs'     => array(),
			)
		);
		$block->context = array( 'postId' => $claire );
		$this->assertSame( 'Jacobite rising', Bindings::get_value( array( 'key' => 'era' ), $block ) );
		$this->assertSame( '1918', Bindings::get_value( array( 'key' => 'born' ), $block ) );
		$this->assertSame(
			'(none)',
			Bindings::get_value(
				array(
					'key'       => 'nickname',
					'emptyText' => '(none)',
				),
				$block
			)
		);

		// As a page renders it: a paragraph bound to the field, in the entry's loop.
		$GLOBALS['post'] = get_post( $claire ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the entry's loop, as a page sets it.
		$html            = do_blocks( '<!-- wp:paragraph {"metadata":{"bindings":{"content":{"source":"flotille-manifest/field","args":{"key":"era"}}}}} --><p>Placeholder</p><!-- /wp:paragraph -->' );
		unset( $GLOBALS['post'] );
		$this->assertStringContainsString( '>Jacobite rising</p>', $html );
		$this->assertNull( Bindings::get_value( array(), $block ) );
	}

	public function test_query_filters_match_search_and_facets(): void {
		$claire  = $this->entry( 'character', 'Claire Fraser', array( 'era' => 'jacobite' ) );
		$brianna = $this->entry( 'character', 'Brianna Fraser', array( 'era' => 'modern' ) );
		$this->entry( 'character', 'Frank Randall', array( 'era' => 'modern' ) );

		$this->assertNull( Post_Types::matching_entry_ids( array( 'character' ), '', array() ), 'No filter: no restriction.' );
		$this->assertEqualsCanonicalizing( array( $claire, $brianna ), Post_Types::matching_entry_ids( array( 'character' ), 'Fraser', array() ) );
		$this->assertSame( array( $brianna ), Post_Types::matching_entry_ids( array( 'character' ), 'Fraser', array( 'era' => array( 'modern' ) ) ) );
		$this->assertSame( array(), Post_Types::matching_entry_ids( array( 'season' ), 'Fraser', array() ) );
	}

	/**
	 * A claimable entry and a user allowed to claim it.
	 *
	 * @return array{0: int, 1: int} Entry ID, user ID.
	 */
	private function claimable(): array {
		Settings::save( array_merge( Settings::get(), array( 'claim_enabled' => true ) ) );
		return array(
			$this->entry( 'character', 'Claire' ),
			self::factory()->user->create(
				array(
					'role'       => 'subscriber',
					'user_email' => 'claire@example.org',
				)
			),
		);
	}

	public function test_claims_request_then_approve_makes_the_member_the_owner(): void {
		list( $entry, $user ) = $this->claimable();
		$draft                = $this->entry( 'character', 'Hidden', array(), 'draft' );
		$this->assertSame( 'flotille_manifest_claim_no_entry', Claims::request( $draft, $user )->get_error_code() );

		$claim_id = Claims::request( $entry, $user, 'button', 'It is me.' );
		$this->assertIsInt( $claim_id );
		$this->assertTrue( Claims::has_pending( $entry, $user ) );
		$this->assertSame( 'flotille_manifest_claim_pending', Claims::request( $entry, $user )->get_error_code() );

		$this->assertTrue( Claims::approve( $claim_id, $this->owner ) );
		$this->assertSame( Claims::STATUS_APPROVED, Claims::get( $claim_id )->status ?? '' );
		$this->assertSame( $user, (int) get_post_field( 'post_author', $entry ) );
		$member = get_userdata( $user );
		$this->assertInstanceOf( WP_User::class, $member );
		$this->assertContains( Roles::MEMBER_ROLE, $member->roles );
		$this->assertTrue( user_can( $user, 'edit_post', $entry ), 'A member edits their own entry.' );
		$other = $this->entry( 'character', 'Someone else' );
		$this->assertFalse( user_can( $user, 'edit_post', $other ), 'And no other.' );
		$this->assertSame( 'flotille_manifest_claim_not_pending', Claims::approve( $claim_id )->get_error_code() );
	}

	public function test_claims_reject_keeps_the_owner_and_types_must_be_claimable(): void {
		list( $entry, $user ) = $this->claimable();
		$claim_id             = Claims::request( $entry, $user );
		$this->assertIsInt( $claim_id );
		$this->assertTrue( Claims::reject( $claim_id, $this->owner, 'Not you.' ) );
		$this->assertSame( Claims::STATUS_REJECTED, Claims::get( $claim_id )->status ?? '' );
		$this->assertSame( $this->owner, (int) get_post_field( 'post_author', $entry ) );

		$season = $this->entry( 'season', 'Season 1' );
		$this->assertSame( 'flotille_manifest_claim_not_claimable', Claims::request( $season, $user )->get_error_code() );

		Settings::save( array_merge( Settings::get(), array( 'claim_enabled' => false ) ) );
		$this->assertSame( 'flotille_manifest_claim_not_entitled', Claims::request( $entry, $user )->get_error_code() );
	}

	public function test_a_claim_note_is_capped_like_a_join_note(): void {
		list( $entry, $user ) = $this->claimable();
		$this->assertSame( 1000, Claims::NOTE_LENGTH );

		// Through REST: a longer note is refused, and nothing is kept.
		$long = $this->rest(
			'POST',
			'/flotille-manifest/v1/claims',
			array(
				'entry' => $entry,
				'note'  => str_repeat( 'é', Claims::NOTE_LENGTH + 1 ),
			),
			$user
		);
		$this->assertSame( 400, $long->get_status() );
		$this->assertFalse( Claims::has_pending( $entry, $user ) );

		// A note of the full length is taken (characters, not bytes).
		$full = $this->rest(
			'POST',
			'/flotille-manifest/v1/claims',
			array(
				'entry' => $entry,
				'note'  => str_repeat( 'é', Claims::NOTE_LENGTH ),
			),
			$user
		);
		$this->assertSame( 200, $full->get_status() );
		$this->assertSame( str_repeat( 'é', Claims::NOTE_LENGTH ), Claims::get( (int) $full->get_data()['claimId'] )->note ?? '' );

		// From code (another caller of Claims::request()): cut to the same length.
		$other    = $this->entry( 'character', 'Jamie' );
		$claim_id = Claims::request( $other, $user, 'button', str_repeat( 'n', 5000 ) );
		$this->assertIsInt( $claim_id );
		$this->assertSame( Claims::NOTE_LENGTH, mb_strlen( Claims::get( $claim_id )->note ?? '' ) );
	}

	public function test_claims_rest_list_is_for_reviewers_only(): void {
		list( $entry, $user ) = $this->claimable();
		Claims::request( $entry, $user );
		$this->assertSame( 403, $this->rest( 'GET', '/flotille-manifest/v1/claims', array(), $user )->get_status() );
		$list = $this->rest( 'GET', '/flotille-manifest/v1/claims', array( 'status' => 'pending' ), $this->owner );
		$this->assertSame( 200, $list->get_status() );
		$this->assertCount( 1, $list->get_data() );
	}

	public function test_privacy_exports_and_erases_claims_under_their_own_keys(): void {
		list( $entry, $user ) = $this->claimable();
		Claims::request( $entry, $user, 'button', 'My note' );

		$exporters = apply_filters( 'wp_privacy_personal_data_exporters', array() );
		$erasers   = apply_filters( 'wp_privacy_personal_data_erasers', array() );
		$this->assertArrayHasKey( 'flotille-manifest-directory', $exporters );
		$this->assertArrayHasKey( 'flotille-manifest-directory', $erasers );

		$export = Privacy::export( 'claire@example.org' );
		$claims = wp_list_filter( $export['data'], array( 'group_id' => 'flotille-manifest-claims' ) );
		$this->assertCount( 1, $claims );
		$this->assertContains( 'My note', wp_list_pluck( array_values( $claims )[0]['data'], 'value' ) );

		$erased = Privacy::erase( 'claire@example.org' );
		$this->assertTrue( $erased['items_removed'] );
		$this->assertSame( array(), Claims::for_user( $user ) );
		$this->assertSame( array(), Privacy::export( 'nobody@example.org' )['data'] );
	}

	public function test_tables_are_installed(): void {
		global $wpdb;
		$this->assertTrue( Install::installed() );
		foreach ( array( Install::relations_table(), Install::claims_table() ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the test checks the table itself.
			$this->assertSame( $table, $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) );
		}
	}

	public function test_export_then_import_into_an_empty_directory_round_trips(): void {
		$claire = $this->entry( 'character', 'Claire', array( 'era' => 'jacobite' ) );
		$one    = $this->entry( 'season', 'Season 1' );
		Relations::set_targets(
			'character_seasons',
			$claire,
			array(
				array(
					'id'   => $one,
					'meta' => array( 'role' => 'main' ),
				),
			)
		);
		$bundle = Porter::export();
		$this->assertSame( Porter::FORMAT, $bundle['format'] );
		$this->assertSame( 'flotille-manifest', $bundle['format'] );

		// An empty directory: no entries, no links, no schema.
		wp_delete_post( $claire, true );
		wp_delete_post( $one, true );
		Schema::save( array() );
		$this->assertSame( array(), Schema::types() );

		$summary = Porter::import( json_decode( (string) wp_json_encode( $bundle ), true ) );
		$this->assertIsArray( $summary );
		$this->assertArrayHasKey( 'character', Schema::types() );

		$found = get_posts(
			array(
				'post_type'   => Post_Types::POST_TYPE,
				'post_status' => 'any',
				'title'       => 'Claire',
			)
		);
		$this->assertCount( 1, $found );
		$new_claire = $found[0]->ID;
		$this->assertSame( 'character', Post_Types::entry_type( $new_claire ) );
		$this->assertSame( 'jacobite', get_post_meta( $new_claire, Schema::meta_key( 'character', 'era' ), true ) );
		$seasons = Relations::get_to_with_meta( 'character_seasons', $new_claire );
		$this->assertCount( 1, $seasons );
		$this->assertSame( 'Season 1', get_the_title( $seasons[0]['id'] ) );
		$this->assertSame( array( 'role' => 'main' ), $seasons[0]['meta'] );

		$this->assertSame( 'flotille_manifest_bad_bundle', Porter::import( array( 'format' => 'other' ) )->get_error_code() );
	}
}

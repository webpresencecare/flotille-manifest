<?php
/**
 * Joining the directory: requests, approval and rejection, automatic approval, the REST route, the Join block's
 * states; members adding entries (pending until published), owning them, keeping a live entry's type.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Claims;
use Flotille\Manifest\Directory\Install;
use Flotille\Manifest\Directory\Joins;
use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Roles;
use Flotille\Manifest\Directory\Schema;
use Flotille\Manifest\Directory\Settings;

/**
 * @covers \Flotille\Manifest\Directory\Joins
 * @covers \Flotille\Manifest\Directory\Claims
 * @covers \Flotille\Manifest\Directory\Member_Admin
 */
class DirectoryJoinTest extends Manifest_TestCase {

	public function set_up(): void {
		parent::set_up();
		Schema::flush_cache();
		Settings::flush_cache();
		Roles::sync();
		Schema::save(
			array(
				'groups'    => array(),
				'types'     => array(
					'company' => array(
						'slug'      => 'company',
						'label'     => 'Company',
						'plural'    => 'Companies',
						'claimable' => true,
						'fields'    => array(),
					),
				),
				'relations' => array(),
			)
		);
		$this->open_joining( true );
		$GLOBALS['wp_rest_server'] = null;
	}

	public function tear_down(): void {
		Schema::flush_cache();
		Settings::flush_cache();
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Members (claims and joining) on or off, with an approval mode.
	 *
	 * @param bool   $open Joining on.
	 * @param string $mode manual or auto_if_entitled.
	 */
	private function open_joining( bool $open, string $mode = 'manual' ): void {
		Settings::save(
			array_merge(
				Settings::get(),
				array(
					'claim_enabled'   => $open,
					'claim_mode'      => $mode,
					'notify_claimant' => false,
				)
			)
		);
	}

	/**
	 * A signed-in person who is not a member of the site (multisite: an account without a role here).
	 */
	private function stranger(): int {
		$id = self::factory()->user->create();
		if ( is_multisite() ) {
			remove_user_from_blog( $id, get_current_blog_id() );
		} else {
			( new WP_User( $id ) )->set_role( '' );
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
	 */
	private function rest( string $method, string $route, array $params = array(), int $user = 0 ): WP_REST_Response {
		wp_set_current_user( $user );
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return rest_get_server()->dispatch( $request );
	}

	public function test_request_then_approve_makes_a_member_of_this_site(): void {
		$user = $this->stranger();
		$this->assertSame( 'can_join', Joins::state_for( $user ) );

		$id = Joins::request( $user, 'We make sails.' );
		$this->assertIsInt( $id );
		$this->assertSame( 'pending', Joins::state_for( $user ) );
		$this->assertWPError( Joins::request( $user ), 'A second request while one waits.' );

		$row = Claims::get( $id );
		$this->assertNotNull( $row );
		$this->assertTrue( Joins::is_join( $row ) );
		$this->assertSame( 'We make sails.', $row->note );
		$this->assertSame( array(), Claims::pending(), 'Joins are not listed as claims.' );
		$this->assertCount( 1, Claims::pending( 200, 'join' ) );

		$this->assertTrue( Claims::approve( $id, 1 ) );
		$this->assertSame( 'member', Joins::state_for( $user ) );
		$this->assertTrue( user_can( $user, 'create_' . Roles::CAP_PLURAL ) );
		$this->assertFalse( user_can( $user, 'publish_' . Roles::CAP_PLURAL ) );
		$this->assertWPError( Joins::request( $user ), 'Already a member.' );
	}

	public function test_reject_keeps_the_person_out_and_tells_them(): void {
		$user   = $this->stranger();
		$id     = Joins::request( $user );
		$reason = '';
		add_action(
			'flotille_manifest_join_rejected',
			static function ( $join_id, $user_id, $why ) use ( &$reason ) {
				unset( $join_id, $user_id );
				$reason = $why;
			},
			10,
			3
		);
		$this->assertIsInt( $id );
		$this->assertTrue( Claims::reject( $id, 1, 'Not a company' ) );
		$this->assertSame( 'Not a company', $reason );
		$this->assertSame( 'rejected', Claims::get( $id )->status ?? '' );
		$this->assertSame( 'can_join', Joins::state_for( $user ), 'May ask again later.' );
		$this->assertFalse( user_can( $user, 'edit_' . Roles::CAP_PLURAL ) );
	}

	public function test_closed_joining_and_automatic_approval(): void {
		$this->open_joining( false );
		$user = $this->stranger();
		$this->assertSame( 'closed', Joins::state_for( $user ) );
		$this->assertWPError( Joins::request( $user ) );

		// Automatic without a tag rule would let any account in: it stays manual.
		$this->open_joining( true, 'auto_if_entitled' );
		$this->assertSame( 'manual', Settings::get()['claim_mode'] );
		$this->assertIsInt( Joins::request( $user ) );
		$this->assertSame( 'pending', Joins::state_for( $user ), 'Waits for review.' );

		// With a rule (a FluentCRM tag a contact needs, held here through the entitlement filter): approved at once.
		Settings::save(
			array_merge(
				Settings::get(),
				array(
					'claim_mode'                    => 'auto_if_entitled',
					'fluentcrm_integration_enabled' => true,
					'claim_required_tags'           => array( 7 ),
				)
			)
		);
		$this->assertSame( 'auto_if_entitled', Settings::get()['claim_mode'] );
		add_filter( 'flotille_manifest_entitlement_allowed', '__return_true' );
		$tagged = $this->stranger();
		$this->assertIsInt( Joins::request( $tagged ) );
		$this->assertSame( 'member', Joins::state_for( $tagged ), 'Approved at once.' );
		remove_filter( 'flotille_manifest_entitlement_allowed', '__return_true' );

		// A rule of another plugin (the filter) can refuse someone.
		add_filter( 'flotille_manifest_can_join', '__return_false' );
		$other = $this->stranger();
		$this->assertWPError( Joins::request( $other ) );
	}

	public function test_approval_on_another_site_of_the_network(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$user  = $this->stranger();
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		Install::install();
		Roles::sync();
		$this->open_joining( true );
		$id = Joins::request( $user );
		$this->assertIsInt( $id );
		$this->assertTrue( Claims::approve( $id, 1 ) );
		$this->assertTrue( is_user_member_of_blog( $user, $other ) );
		$this->assertTrue( user_can( $user, 'edit_' . Roles::CAP_PLURAL ) );
		restore_current_blog();

		$this->assertSame( 'can_join', Joins::state_for( $user ), 'Still not a member of the first site.' );
	}

	public function test_rest_join_route(): void {
		$this->assertSame( 401, $this->rest( 'POST', '/flotille-manifest/v1/join' )->get_status() );
		$user     = $this->stranger();
		$response = $this->rest( 'POST', '/flotille-manifest/v1/join', array( 'note' => 'Hello' ), $user );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'pending', $response->get_data()['state'] );
		$this->assertSame( 409, $this->rest( 'POST', '/flotille-manifest/v1/join', array(), $user )->get_status() );

		// Reviewers see it in the claims list, as a join.
		$admin = $this->user( 'administrator', true );
		$list  = $this->rest( 'GET', '/flotille-manifest/v1/claims', array(), $admin )->get_data();
		$this->assertSame( 'join', $list['claims'][0]['kind'] );
		$this->assertNull( $list['claims'][0]['entry'] );
	}

	public function test_join_block_shows_what_applies(): void {
		$markup = '<!-- wp:flotille-manifest/join /-->';

		wp_set_current_user( 0 );
		$this->assertStringContainsString( 'is-state-anon', do_blocks( $markup ) );

		$user = $this->stranger();
		wp_set_current_user( $user );
		$html = do_blocks( $markup );
		$this->assertStringContainsString( 'is-state-can_join', $html );
		$this->assertStringContainsString( 'data-wp-on--click="actions.join"', $html );

		Joins::request( $user );
		$this->assertStringContainsString( 'is-state-pending', do_blocks( $markup ) );

		$member = $this->user( Roles::MEMBER_ROLE );
		wp_set_current_user( $member );
		$html = do_blocks( $markup );
		$this->assertStringContainsString( 'is-state-member', $html );
		$this->assertStringContainsString( 'post-new.php?post_type=' . Post_Types::POST_TYPE, $html );
	}

	public function test_members_add_entries_that_wait_for_review(): void {
		$member = $this->user( Roles::MEMBER_ROLE );
		$type   = get_term_by( 'slug', 'company', Post_Types::TAXONOMY );
		$this->assertInstanceOf( WP_Term::class, $type );
		$route = '/wp/v2/' . Post_Types::POST_TYPE;

		$this->assertSame(
			403,
			$this->rest(
				'POST',
				$route,
				array(
					'title'  => 'Sails Ltd',
					'status' => 'publish',
				),
				$member
			)->get_status(),
			'Members cannot publish.'
		);

		$response = $this->rest(
			'POST',
			$route,
			array(
				'title'              => 'Sails Ltd',
				'status'             => 'pending',
				Post_Types::TAXONOMY => array( $type->term_id ),
			),
			$member
		);
		$this->assertSame( 201, $response->get_status() );
		$id = (int) $response->get_data()['id'];
		$this->assertSame( 'pending', get_post_status( $id ) );
		$this->assertSame( $member, (int) get_post_field( 'post_author', $id ), 'The member owns it.' );
		$this->assertSame( array( 'company' ), wp_get_post_terms( $id, Post_Types::TAXONOMY, array( 'fields' => 'slugs' ) ) );

		// Editing their own pending entry changes it directly.
		$this->rest( 'POST', $route . '/' . $id, array( 'title' => 'Sails and Co' ), $member );
		$this->assertSame( 'Sails and Co', get_post_field( 'post_title', $id ) );

		$someone = self::factory()->post->create(
			array(
				'post_type'   => Post_Types::POST_TYPE,
				'post_status' => 'pending',
				'post_author' => $this->user( 'editor' ),
			)
		);
		$this->assertSame( 403, $this->rest( 'POST', $route . '/' . $someone, array( 'title' => 'Mine now' ), $member )->get_status() );
	}

	public function test_a_member_keeps_the_type_of_a_published_entry(): void {
		$member = $this->user( Roles::MEMBER_ROLE );
		$id     = self::factory()->post->create(
			array(
				'post_type'   => Post_Types::POST_TYPE,
				'post_status' => 'publish',
				'post_author' => $member,
			)
		);
		wp_set_object_terms( $id, 'company', Post_Types::TAXONOMY );
		$other = wp_insert_term( 'Band', Post_Types::TAXONOMY, array( 'slug' => 'band' ) );
		$this->assertIsArray( $other );

		$this->rest( 'POST', '/wp/v2/' . Post_Types::POST_TYPE . '/' . $id, array( Post_Types::TAXONOMY => array( $other['term_id'] ) ), $member );
		$this->assertSame( array( 'company' ), wp_get_post_terms( $id, Post_Types::TAXONOMY, array( 'fields' => 'slugs' ) ) );
	}
}

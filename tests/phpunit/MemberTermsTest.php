<?php
/**
 * Members cannot change the type or tags of a published entry by any way of saving (Quick Edit, Bulk Edit, code):
 * those are not reviewed changes. New and pending entries take them; reviewers change them freely.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Member_Admin;
use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Roles;

/**
 * @covers \Flotille\Manifest\Directory\Member_Admin
 */
class MemberTermsTest extends Manifest_TestCase {

	/** A member. */
	private int $member = 0;

	/** Their published entry. */
	private int $entry = 0;

	/** Type terms. */
	private int $company = 0;

	/** Another type. */
	private int $person = 0;

	public function set_up(): void {
		parent::set_up();
		$this->member  = $this->user( Roles::MEMBER_ROLE );
		$this->company = (int) self::factory()->term->create(
			array(
				'taxonomy' => Post_Types::TAXONOMY,
				'name'     => 'Company',
			)
		);
		$this->person  = (int) self::factory()->term->create(
			array(
				'taxonomy' => Post_Types::TAXONOMY,
				'name'     => 'Person',
			)
		);
		$this->entry   = self::factory()->post->create(
			array(
				'post_type'   => Post_Types::POST_TYPE,
				'post_status' => 'publish',
				'post_author' => $this->member,
			)
		);
		wp_set_object_terms( $this->entry, array( $this->company ), Post_Types::TAXONOMY );
	}

	/**
	 * The entry's type term ids.
	 *
	 * @param int $post_id Entry.
	 * @return array<int, int>
	 */
	private function types( int $post_id ): array {
		return array_map( 'intval', wp_get_object_terms( $post_id, Post_Types::TAXONOMY, array( 'fields' => 'ids' ) ) );
	}

	public function test_a_member_cannot_change_the_type_of_a_published_entry(): void {
		wp_set_current_user( $this->member );
		// What Quick Edit, Bulk Edit and the classic screens end with.
		wp_set_object_terms( $this->entry, array( $this->person ), Post_Types::TAXONOMY );
		$this->assertSame( array( $this->company ), $this->types( $this->entry ) );
		wp_set_object_terms( $this->entry, array( 'Brand new tag' ), Post_Types::TAG_TAXONOMY );
		$this->assertSame( array(), wp_get_object_terms( $this->entry, Post_Types::TAG_TAXONOMY, array( 'fields' => 'ids' ) ) );
	}

	public function test_a_pending_entry_and_a_reviewer_change_types_freely(): void {
		wp_set_current_user( $this->member );
		$pending = self::factory()->post->create(
			array(
				'post_type'   => Post_Types::POST_TYPE,
				'post_status' => 'pending',
				'post_author' => $this->member,
			)
		);
		wp_set_object_terms( $pending, array( $this->person ), Post_Types::TAXONOMY );
		$this->assertSame( array( $this->person ), $this->types( $pending ) );

		wp_set_current_user( $this->user( 'editor' ) );
		wp_set_object_terms( $this->entry, array( $this->person ), Post_Types::TAXONOMY );
		$this->assertSame( array( $this->person ), $this->types( $this->entry ) );
	}

	public function test_no_quick_edit_or_bulk_edit_for_members(): void {
		wp_set_current_user( $this->member );
		$this->assertFalse( Member_Admin::no_quick_edit( true, Post_Types::POST_TYPE ) );
		$this->assertTrue( Member_Admin::no_quick_edit( true, 'post' ) );
		$this->assertArrayNotHasKey( 'edit', Member_Admin::no_bulk_edit( array( 'edit' => 'Edit' ) ) );

		wp_set_current_user( $this->user( 'editor' ) );
		$this->assertTrue( Member_Admin::no_quick_edit( true, Post_Types::POST_TYPE ) );
		$this->assertArrayHasKey( 'edit', Member_Admin::no_bulk_edit( array( 'edit' => 'Edit' ) ) );
	}
}

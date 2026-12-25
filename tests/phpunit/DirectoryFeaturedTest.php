<?php
/**
 * "Featured entry" (and its position) is for administrators and editors only, never for the entry's owner.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Directory\Levels;
use Flotille\Manifest\Directory\Ownership;
use Flotille\Manifest\Directory\Roles;

/**
 * @covers \Flotille\Manifest\Directory\Levels
 */
class DirectoryFeaturedTest extends Manifest_TestCase {

	/**
	 * Tries to set the entry's level and position through the block editor's REST route.
	 *
	 * @param int $entry   Entry.
	 * @param int $user_id User.
	 */
	private function set_featured( int $entry, int $user_id ): int {
		wp_set_current_user( $user_id );
		$request = new WP_REST_Request( 'POST', '/wp/v2/flotille_mani_entry/' . $entry );
		$request->set_param(
			'meta',
			array(
				Levels::META       => Levels::FEATURED,
				Levels::ORDER_META => 1,
			)
		);
		return rest_do_request( $request )->get_status();
	}

	public function test_only_administrators_and_editors_set_featured(): void {
		$owner = $this->user( Roles::MEMBER_ROLE );
		$entry = self::factory()->post->create(
			array(
				'post_type'   => 'flotille_mani_entry',
				'post_status' => 'publish',
				'post_author' => $owner,
			)
		);
		Ownership::set_owner( $entry, $owner );

		wp_set_current_user( $owner );
		$this->assertTrue( current_user_can( 'edit_post', $entry ), 'The owner edits the entry.' );
		$this->assertSame( 403, $this->set_featured( $entry, $owner ) );
		$this->assertSame( '', get_post_meta( $entry, Levels::META, true ) );

		foreach ( array( 'editor', 'administrator' ) as $role ) {
			delete_post_meta( $entry, Levels::META );
			$this->assertSame( 200, $this->set_featured( $entry, $this->user( $role ) ), $role );
			$this->assertSame( Levels::FEATURED, get_post_meta( $entry, Levels::META, true ), $role );
		}
	}
}

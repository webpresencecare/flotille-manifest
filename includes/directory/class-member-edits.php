<?php
/**
 * Moderated editing for bound members.
 *
 * A directory member editing their own **published** listing (in the stripped
 * block editor or via the front-end form) does not change the live entry.
 * Their title / content / excerpt and their schema field values are captured
 * into one `flotille_manifest_pending_changes` meta blob; an editor reviews the
 * diff on the *Flotille Manifest → Claims & edits* screen and applies or discards it.
 *
 * Trusted adjuncts — the featured image and tags — are left to save live; only
 * the entry text and structured field data are held for review.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captures, diffs and applies a member's pending changes to an entry.
 */
class Member_Edits {

	/**
	 * Post-meta key holding the unreviewed change set for an entry.
	 */
	public const PENDING_META = 'flotille_manifest_pending_changes';

	/**
	 * Per-request buffer of captured values, keyed by entry id.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private static $buffer = array();

	/**
	 * True while {@see self::apply()} is writing, so the capture hooks stand
	 * down and let the real save through.
	 *
	 * @var bool
	 */
	private static $applying = false;

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_filter( 'wp_insert_post_data', array( __CLASS__, 'capture_post_fields' ), 99, 2 );
		add_filter( 'update_post_metadata', array( __CLASS__, 'capture_meta' ), 99, 4 );
		// `add_post_meta()` and `delete_post_meta()` skip the update filter: the
		// REST API turns `meta: { field: null }` into a delete, which would
		// otherwise wipe a live field with no review.
		add_filter( 'add_post_metadata', array( __CLASS__, 'capture_meta' ), 99, 4 );
		add_filter( 'delete_post_metadata', array( __CLASS__, 'capture_meta_delete' ), 99, 3 );
		// The block editor saves via REST: `save_post` fires before meta is
		// written, `rest_after_insert_*` after — flush on both and merge, so the
		// blob ends up with the post fields *and* the field values.
		add_action( 'save_post_' . Post_Types::POST_TYPE, array( __CLASS__, 'flush_from_save' ), 99, 2 );
		add_action( 'rest_after_insert_' . Post_Types::POST_TYPE, array( __CLASS__, 'flush_from_rest' ), 99 );
		add_action( 'shutdown', array( __CLASS__, 'flush_pending_buffers' ) );
	}

	/**
	 * Whether the current save is a member moderated-editing their own live
	 * entry.
	 *
	 * @param int $entry_id Entry id.
	 * @return bool
	 */
	public static function is_moderated_edit( int $entry_id ): bool {
		if ( self::$applying || $entry_id < 1 || wp_is_post_autosave( $entry_id ) || wp_is_post_revision( $entry_id ) ) {
			return false;
		}

		$post = get_post( $entry_id );
		if ( ! $post || Post_Types::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return false;
		}

		return Ownership::is_member() && Ownership::is_owner( 0, $entry_id );
	}

	/**
	 * Divert title / content / excerpt of a member's save into the buffer and
	 * keep the stored row unchanged.
	 *
	 * @param array<string,mixed> $data    Slashed row about to be written.
	 * @param array<string,mixed> $postarr Raw incoming values.
	 * @return array<string,mixed>
	 */
	public static function capture_post_fields( array $data, array $postarr ): array {
		$entry_id = (int) ( $postarr['ID'] ?? 0 );
		if ( ! self::is_moderated_edit( $entry_id ) ) {
			return $data;
		}

		$current = get_post( $entry_id );
		if ( ! $current ) {
			return $data;
		}
		$fields  = array( 'post_title', 'post_content', 'post_excerpt' );
		$changed = array();

		foreach ( $fields as $field ) {
			$incoming = wp_unslash( (string) ( $data[ $field ] ?? '' ) );
			if ( $incoming !== (string) $current->$field ) {
				$changed[ $field ] = $incoming;
			}
			// Keep the live row as-is.
			$data[ $field ] = wp_slash( (string) $current->$field );
		}

		// Everything else about the live entry stays as it is: the block editor's button for anyone without
		// publish rights is "Submit for Review", which would otherwise set the live entry to pending.
		foreach ( array( 'post_status', 'post_name', 'post_password', 'post_date', 'post_date_gmt', 'post_parent', 'menu_order', 'comment_status', 'ping_status' ) as $field ) {
			$data[ $field ] = wp_slash( (string) $current->$field );
		}

		if ( ! empty( $changed ) ) {
			self::$buffer[ $entry_id ] = array_merge(
				self::$buffer[ $entry_id ] ?? array(),
				$changed
			);
		}

		return $data;
	}

	/**
	 * Divert schema field meta of a member's save into the buffer; block the
	 * live write. Non-member-editable fields are silently dropped. Hooked to
	 * both `update_post_metadata` and `add_post_metadata`.
	 *
	 * The block is reported as success (`true`), not `false`: the REST meta
	 * handler turns a `false` from `update_metadata()` into a 500
	 * `rest_meta_database_error`, which would fail the member's whole save.
	 *
	 * @param mixed  $check      Short-circuit value (null = proceed).
	 * @param int    $object_id  Entry id.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Incoming value.
	 * @return mixed Null to proceed, true to skip the write.
	 */
	public static function capture_meta( $check, $object_id, $meta_key, $meta_value ) {
		if ( null !== $check ) {
			return $check;
		}

		$field = self::moderated_field( (int) $object_id, (string) $meta_key );
		if ( null === $field ) {
			return $check;
		}

		self::record_meta_change( (int) $object_id, (string) $meta_key, $field, $meta_value );

		// Block the live write either way.
		return true;
	}

	/**
	 * Same as {@see self::capture_meta()} for deletes: a member clearing a
	 * field is recorded as an empty proposed value, and the live value stays.
	 *
	 * @param mixed  $check     Short-circuit value (null = proceed).
	 * @param int    $object_id Entry id.
	 * @param string $meta_key  Meta key.
	 * @return mixed Null to proceed, true to skip the delete.
	 */
	public static function capture_meta_delete( $check, $object_id, $meta_key ) {
		if ( null !== $check ) {
			return $check;
		}

		$field = self::moderated_field( (int) $object_id, (string) $meta_key );
		if ( null === $field ) {
			return $check;
		}

		$existing = get_post_meta( (int) $object_id, (string) $meta_key, true );
		self::record_meta_change( (int) $object_id, (string) $meta_key, $field, is_array( $existing ) ? array() : '' );

		return true;
	}

	/**
	 * The schema field behind a meta write, when that write is a member's
	 * moderated edit; null when the write should go through untouched.
	 *
	 * @param int    $entry_id Entry id.
	 * @param string $meta_key Meta key.
	 * @return array<string,mixed>|null
	 */
	private static function moderated_field( int $entry_id, string $meta_key ): ?array {
		if ( 0 !== strpos( $meta_key, 'flotille_manifest_' ) || ! self::is_moderated_edit( $entry_id ) ) {
			return null;
		}

		return self::field_for_meta_key( Post_Types::entry_type( $entry_id ), $meta_key );
	}

	/**
	 * Buffer a proposed field value, if the member may edit that field and it
	 * actually differs from the live one.
	 *
	 * @param int                 $entry_id   Entry id.
	 * @param string              $meta_key   Meta key.
	 * @param array<string,mixed> $field      Schema field.
	 * @param mixed               $meta_value Proposed value.
	 * @return void
	 */
	private static function record_meta_change( int $entry_id, string $meta_key, array $field, $meta_value ): void {
		if ( empty( $field['member_editable'] ) ) {
			return;
		}

		$existing = get_post_meta( $entry_id, $meta_key, true );
		if ( wp_json_encode( $existing ) !== wp_json_encode( $meta_value ) ) {
			self::$buffer[ $entry_id ]['meta'][ $field['key'] ] = $meta_value;
		}
	}

	/**
	 * Flush from `save_post_{type}`.
	 *
	 * @param int      $entry_id Entry id.
	 * @param \WP_Post $post     Entry.
	 * @return void
	 */
	public static function flush_from_save( $entry_id, $post ): void {
		unset( $post );
		self::flush( (int) $entry_id );
	}

	/**
	 * Flush from `rest_after_insert_{type}`.
	 *
	 * @param \WP_Post $post Entry.
	 * @return void
	 */
	public static function flush_from_rest( $post ): void {
		if ( $post instanceof \WP_Post ) {
			self::flush( (int) $post->ID );
		}
	}

	/**
	 * Last-resort flush for any buffer left at end of request.
	 *
	 * @return void
	 */
	public static function flush_pending_buffers(): void {
		foreach ( array_keys( self::$buffer ) as $entry_id ) {
			self::flush( (int) $entry_id );
		}
	}

	/**
	 * Merge the request buffer for an entry into its pending-changes blob.
	 * Idempotent — clears the buffer, so extra calls are no-ops.
	 *
	 * @param int $entry_id Entry id.
	 * @return void
	 */
	public static function flush( int $entry_id ): void {
		if ( empty( self::$buffer[ $entry_id ] ) ) {
			return;
		}

		$captured = self::$buffer[ $entry_id ];
		unset( self::$buffer[ $entry_id ] );

		$blob = get_post_meta( $entry_id, self::PENDING_META, true );
		if ( ! is_array( $blob ) ) {
			$blob = array(
				'fields'  => array(),
				'title'   => null,
				'content' => null,
				'excerpt' => null,
			);
		}

		if ( ! empty( $captured['meta'] ) ) {
			$blob['fields'] = array_merge( (array) ( $blob['fields'] ?? array() ), $captured['meta'] );
		}
		foreach ( array(
			'post_title'   => 'title',
			'post_content' => 'content',
			'post_excerpt' => 'excerpt',
		) as $src => $dest ) {
			if ( array_key_exists( $src, $captured ) ) {
				$blob[ $dest ] = $captured[ $src ];
			}
		}

		$blob['submitted_by'] = get_current_user_id();
		$blob['submitted_at'] = current_time( 'mysql', true );

		update_post_meta( $entry_id, self::PENDING_META, $blob );

		/**
		 * Fires when a member's edit is stored for review.
		 *
		 * @param int                 $entry_id Entry id.
		 * @param array<string,mixed> $blob     The pending-changes blob.
		 */
		do_action( 'flotille_manifest_member_edit_submitted', $entry_id, $blob );
	}

	/**
	 * Keep a member's new list for one side of a relationship for review, instead of saving it.
	 *
	 * @param int                                        $entry_id     Entry id.
	 * @param string                                     $relation_key Relationship key.
	 * @param string                                     $direction    'to', 'from' or 'both'.
	 * @param array<int,array{id:int,meta:array<mixed>}> $targets      The proposed links, in order.
	 * @param int[]|null                                 $seen         The links the member's page showed (null: those stored now).
	 * @return void
	 */
	public static function queue_relation( int $entry_id, string $relation_key, string $direction, array $targets, ?array $seen = null ): void {
		$blob = get_post_meta( $entry_id, self::PENDING_META, true );
		if ( ! is_array( $blob ) ) {
			$blob = array(
				'fields'  => array(),
				'title'   => null,
				'content' => null,
				'excerpt' => null,
			);
		}
		$blob['relations'] = (array) ( $blob['relations'] ?? array() );
		// The newest proposal wins: one for the whole list replaces those for its sides, and the other way round.
		foreach ( 'both' === $direction ? array( 'to', 'from' ) : array( 'both' ) as $replaced ) {
			unset( $blob['relations'][ $relation_key . '|' . $replaced ] );
		}
		$side = $relation_key . '|' . $direction;
		foreach ( array( 'to', 'from', 'both' ) as $other ) {
			if ( ! isset( $blob['relations'][ $relation_key . '|' . $other ] ) ) {
				unset( $blob['relations_base'][ $relation_key . '|' . $other ] );
			}
		}
		// What the list held when the member first changed it: links made by others since then are not theirs to remove.
		// Of those the page showed, only the stored ones: it may still show a proposal that was discarded.
		$stored = array_column( Relations::links( $relation_key, $entry_id, $direction ), 'id' );
		if ( ! isset( $blob['relations_base'][ $side ] ) ) {
			$blob['relations_base'][ $side ] = null === $seen ? $stored : array_values( array_intersect( $seen, $stored ) );
		}
		$blob['relations'][ $side ] = array_values( $targets );
		$blob['submitted_by']       = get_current_user_id();
		$blob['submitted_at']       = current_time( 'mysql', true );

		update_post_meta( $entry_id, self::PENDING_META, $blob );

		/** This action is documented in includes/directory/class-member-edits.php */
		do_action( 'flotille_manifest_member_edit_submitted', $entry_id, $blob );
	}

	/**
	 * A member's proposed list for one side of a relationship, waiting for review, or null.
	 *
	 * @param int    $entry_id     Entry id.
	 * @param string $relation_key Relationship key.
	 * @param string $direction    'to', 'from' or 'both'.
	 * @return array<int,array{id:int,meta:array<mixed>}>|null
	 */
	public static function pending_relation( int $entry_id, string $relation_key, string $direction ): ?array {
		$sides = (array) ( self::pending( $entry_id )['relations'] ?? array() );
		$side  = $relation_key . '|' . $direction;
		if ( 'both' === $direction && ! isset( $sides[ $side ] ) && ( isset( $sides[ $relation_key . '|to' ] ) || isset( $sides[ $relation_key . '|from' ] ) ) ) {
			// A proposal for one side: the whole list with it.
			$to   = (array) ( $sides[ $relation_key . '|to' ] ?? Relations::links( $relation_key, $entry_id, 'to' ) );
			$from = (array) ( $sides[ $relation_key . '|from' ] ?? Relations::links( $relation_key, $entry_id, 'from' ) );
			return array_values( array_column( $to, null, 'id' ) + array_column( $from, null, 'id' ) );
		}
		return isset( $sides[ $side ] ) ? (array) $sides[ $side ] : null;
	}

	/**
	 * A member's proposed list as it would be applied: with the links others made since the member first changed it, and
	 * without those others removed. A list of one link is the member's choice alone.
	 *
	 * @param array<string,mixed> $blob         Pending-changes blob.
	 * @param int                 $entry_id     Entry id.
	 * @param string              $relation_key Relationship key.
	 * @param string              $direction    'to', 'from' or 'both'.
	 * @param array<int,mixed>    $targets      The proposed links, in order.
	 * @return array<int,mixed>
	 */
	private static function with_links_since( array $blob, int $entry_id, string $relation_key, string $direction, array $targets ): array {
		$base = $blob['relations_base'][ $relation_key . '|' . $direction ] ?? null;
		if ( ! is_array( $base ) || Relations::side_limit( Schema::relation( $relation_key ) ?? array(), $direction ) > 0 ) {
			return $targets;
		}
		$gone    = array_diff( $base, array_column( Relations::links( $relation_key, $entry_id, $direction ), 'id' ) );
		$targets = array_values( array_filter( $targets, static fn( $target ): bool => ! in_array( $target['id'], $gone, true ) ) );
		return Relations::with_unseen( $relation_key, $entry_id, $direction, $targets, $base );
	}

	/**
	 * The pending-changes blob for an entry, or null.
	 *
	 * @param int $entry_id Entry id.
	 * @return array<string,mixed>|null
	 */
	public static function pending( int $entry_id ): ?array {
		$blob = get_post_meta( $entry_id, self::PENDING_META, true );

		return is_array( $blob ) && ( ! empty( $blob['fields'] ) || ! empty( $blob['relations'] ) || null !== ( $blob['title'] ?? null ) || null !== ( $blob['content'] ?? null ) || null !== ( $blob['excerpt'] ?? null ) )
			? $blob
			: null;
	}

	/**
	 * A reviewer-facing diff of the pending changes: rows of
	 * `{ key, label, old, new }`.
	 *
	 * @param int $entry_id Entry id.
	 * @return array<int,array<string,string>>
	 */
	public static function diff( int $entry_id ): array {
		$blob = self::pending( $entry_id );
		if ( null === $blob ) {
			return array();
		}

		$post = get_post( $entry_id );
		if ( ! $post ) {
			return array();
		}
		$type = Post_Types::entry_type( $entry_id );
		$rows = array();

		foreach ( array(
			'title'   => array( __( 'Title', 'flotille-manifest' ), (string) $post->post_title ),
			'content' => array( __( 'Description', 'flotille-manifest' ), (string) $post->post_content ),
			'excerpt' => array( __( 'Excerpt', 'flotille-manifest' ), (string) $post->post_excerpt ),
		) as $key => $meta ) {
			if ( null !== ( $blob[ $key ] ?? null ) ) {
				$rows[] = array(
					'key'   => $key,
					'label' => $meta[0],
					'old'   => $meta[1],
					'new'   => (string) $blob[ $key ],
				);
			}
		}

		foreach ( (array) ( $blob['fields'] ?? array() ) as $field_key => $new_value ) {
			$field  = Schema::field( $type, (string) $field_key );
			$rows[] = array(
				'key'   => 'field:' . $field_key,
				'label' => $field ? (string) $field['label'] : (string) $field_key,
				'old'   => self::display( get_post_meta( $entry_id, Schema::meta_key( $type, (string) $field_key ), true ), $field, $type ),
				'new'   => self::display( $new_value, $field, $type ),
			);
		}

		foreach ( (array) ( $blob['relations'] ?? array() ) as $side => $targets ) {
			list( $relation_key, $direction ) = array_pad( explode( '|', (string) $side, 2 ), 2, 'to' );
			$relation                         = null;
			foreach ( Schema::relations() as $candidate ) {
				if ( $candidate['key'] === $relation_key ) {
					$relation = $candidate;
				}
			}
			$label   = $relation ? (string) ( 'from' === $direction ? $relation['to_label'] : $relation['from_label'] ) : $relation_key;
			$current = Relations::links( $relation_key, $entry_id, $direction );
			$edge    = Schema::relation_edge_fields( $relation_key );
			$rows[]  = array(
				'key'   => 'relation:' . $side,
				'label' => '' !== $label ? $label : $relation_key,
				'old'   => self::links_line( $current, $edge ),
				'new'   => self::links_line( self::with_links_since( $blob, $entry_id, $relation_key, $direction, (array) $targets ), $edge ),
			);
		}

		return $rows;
	}

	/**
	 * A list of links as one line for the diff view: "Season 1 (Role: Main), Season 2".
	 *
	 * @param array<int,array{id:int,meta?:array<mixed>}> $links      Links.
	 * @param array<int,array<mixed>>                     $edge_fields The relationship's edge fields.
	 * @return string
	 */
	private static function links_line( array $links, array $edge_fields ): string {
		$parts = array();
		foreach ( $links as $link ) {
			$id = (int) ( $link['id'] ?? 0 );
			if ( $id < 1 ) {
				continue;
			}
			$summary = Format::edge_summary( (array) ( $link['meta'] ?? array() ), $edge_fields );
			$parts[] = get_the_title( $id ) . ( '' !== $summary ? ' (' . $summary . ')' : '' );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Apply the pending changes to the live entry and clear the blob.
	 *
	 * @param int $entry_id   Entry id.
	 * @param int $decided_by Reviewer id.
	 * @return bool
	 */
	public static function apply( int $entry_id, int $decided_by = 0 ): bool {
		$blob = $entry_id > 0 ? self::pending( $entry_id ) : null;
		if ( null === $blob ) {
			return false;
		}

		$type = Post_Types::entry_type( $entry_id );

		self::$applying = true;

		$update = array( 'ID' => $entry_id );
		if ( null !== ( $blob['title'] ?? null ) ) {
			$update['post_title'] = (string) $blob['title'];
		}
		if ( null !== ( $blob['content'] ?? null ) ) {
			$update['post_content'] = (string) $blob['content'];
		}
		if ( null !== ( $blob['excerpt'] ?? null ) ) {
			$update['post_excerpt'] = (string) $blob['excerpt'];
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( $update );
		}

		foreach ( (array) ( $blob['fields'] ?? array() ) as $field_key => $value ) {
			if ( Schema::field_member_editable( $type, (string) $field_key ) ) {
				update_post_meta( $entry_id, Schema::meta_key( $type, (string) $field_key ), $value );
			}
		}

		// Relationship lists the member changed: each replaces that side, minus entries deleted in the meantime.
		foreach ( (array) ( $blob['relations'] ?? array() ) as $side => $targets ) {
			list( $relation_key, $direction ) = array_pad( explode( '|', (string) $side, 2 ), 2, 'to' );
			$targets                          = array_values(
				array_filter(
					(array) $targets,
					static function ( $target ) {
						return Post_Types::POST_TYPE === get_post_type( (int) ( $target['id'] ?? 0 ) );
					}
				)
			);
			Relations::set_links( $relation_key, $entry_id, $direction, self::with_links_since( $blob, $entry_id, $relation_key, $direction, $targets ) );
		}

		self::$applying = false;

		delete_post_meta( $entry_id, self::PENDING_META );

		$saved = get_post( $entry_id );
		if ( $saved ) {
			Geocoding::geocode_on_save( $entry_id, $saved );
		}

		/**
		 * Fires after a member's pending edit is applied.
		 *
		 * @param int $entry_id   Entry id.
		 * @param int $decided_by Reviewer id.
		 */
		do_action( 'flotille_manifest_member_edit_applied', $entry_id, $decided_by );

		return true;
	}

	/**
	 * Discard the pending changes for an entry.
	 *
	 * @param int $entry_id   Entry id.
	 * @param int $decided_by Reviewer id.
	 * @return void
	 */
	public static function discard( int $entry_id, int $decided_by = 0 ): void {
		if ( $entry_id > 0 ) {
			delete_post_meta( $entry_id, self::PENDING_META );
		}

		/**
		 * Fires after a member's pending edit is discarded.
		 *
		 * @param int $entry_id   Entry id.
		 * @param int $decided_by Reviewer id.
		 */
		do_action( 'flotille_manifest_member_edit_discarded', $entry_id, $decided_by );
	}

	/**
	 * Every entry id that currently has an unreviewed change set.
	 *
	 * @return int[]
	 */
	public static function entries_with_pending(): array {
		$ids = get_posts(
			array(
				'post_type'      => Post_Types::POST_TYPE,
				'post_status'    => 'publish',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- bounded moderation queue, one meta_key lookup.
				'posts_per_page' => 200,
				'fields'         => 'ids',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- indexed EXISTS check for the review screen.
				'meta_key'       => self::PENDING_META,
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Resolve a full meta key to the schema field of a type.
	 *
	 * @param string $type     Type slug.
	 * @param string $meta_key Full meta key.
	 * @return array<string,mixed>|null
	 */
	private static function field_for_meta_key( string $type, string $meta_key ): ?array {
		if ( '' === $type ) {
			return null;
		}
		$prefix = 'flotille_manifest_' . $type . '_';
		if ( 0 !== strpos( $meta_key, $prefix ) ) {
			return null;
		}

		return Schema::field( $type, substr( $meta_key, strlen( $prefix ) ) );
	}

	/**
	 * A value as people read it (an address line, a select's label…), for the diff view.
	 *
	 * @param mixed                    $value Stored value.
	 * @param array<string,mixed>|null $field The schema field, if it still exists.
	 * @param string                   $type  Type slug.
	 * @return string
	 */
	private static function display( $value, ?array $field, string $type ): string {
		return $field ? Format::value( $value, $field, $type ) : self::stringify( $value );
	}

	/**
	 * Flatten a stored value for the diff view.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function stringify( $value ): string {
		if ( is_array( $value ) ) {
			return (string) wp_json_encode( $value );
		}

		return (string) $value;
	}
}

<?php
/**
 * The many-to-many relationship store.
 *
 * Edges live in `{prefix}flotille_manifest_relations` as directed rows
 * (`relation_key`, `from_id`, `to_id`, `sort`, `to_sort`, `meta`). A relationship is
 * queried from either end: {@see self::get_to()} follows an edge in its
 * defined direction, {@see self::get_from()} follows it in reverse, so editing
 * either entry shows the other side. Each end has its own order: `sort` on the
 * from-entry's page, `to_sort` on the to-entry's (null until it is ordered there:
 * last, by title).
 *
 * A symmetric relationship ({@see Schema::is_symmetric()}) is one list on both
 * ends: direction `both` in {@see self::links()} and {@see self::set_links()}.
 *
 * `meta` carries attributes of the *link itself* — not either endpoint — e.g. a
 * `band_musician` edge's `from_year`/`to_year`. It's a JSON object keyed by the
 * relation's `edge_fields` (see {@see Schema::relation_edge_fields()}), stored
 * as `longtext`. The `_with_meta()` accessors return it; the plain
 * {@see self::get_to()} / {@see self::get_from()} stay ID-only for callers that
 * never cared about it.
 *
 * The entry sidebar and the REST routes build on this storage API. Every query interpolates only `$table`, which is
 * `$wpdb->prefix` + a fixed literal (never user input); all values go through
 * `$wpdb->prepare()` or `$wpdb->delete()`.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD for directory relationship edges.
 */
class Relations {

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'deleted_post', array( __CLASS__, 'on_deleted_post' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_field' ) );
	}

	/**
	 * Each entry's links in its core REST response (`/wp/v2/<entry post type>`), read only: one item per relationship
	 * and side the entry's type takes part in, with the linked entries in their order and each link's attributes. Core
	 * only returns the entry where it is readable; linked entries the reader cannot read are left out.
	 *
	 * @return void
	 */
	public static function register_rest_field(): void {
		register_rest_field(
			Post_Types::POST_TYPE,
			'flotille_manifest_links',
			array(
				'get_callback' => static fn( array $post ): array => self::rest_links( (int) ( $post['id'] ?? 0 ) ),
				'schema'       => array(
					'description' => __( 'Links to other directory entries, per relationship and side.', 'flotille-manifest' ),
					'type'        => 'array',
					'context'     => array( 'view', 'edit', 'embed' ),
					'readonly'    => true,
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'relation'  => array( 'type' => 'string' ),
							'direction' => array(
								'type' => 'string',
								'enum' => array( 'to', 'from', 'both' ),
							),
							'label'     => array( 'type' => 'string' ),
							'entries'   => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array(
										'id'    => array( 'type' => 'integer' ),
										'order' => array( 'type' => 'integer' ),
										'meta'  => array( 'type' => 'object' ),
									),
								),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * The links of one entry, as the REST field shows them. `to`: the relationship's own direction (this entry is its
	 * "from" side); `from`: the reverse side; `both`: a symmetric relationship.
	 *
	 * @param int $entry_id Entry ID.
	 * @return list<array{relation: string, direction: string, label: string, entries: list<array{id: int, order: int, meta: \stdClass}>}>
	 */
	public static function rest_links( int $entry_id ): array {
		$type = Post_Types::entry_type( $entry_id );
		if ( '' === $type || ! Install::installed() ) {
			return array();
		}
		$out = array();
		foreach ( Schema::relations_for_type( $type ) as $relation ) {
			$key = (string) $relation['key'];
			foreach ( Schema::is_symmetric( $relation ) ? array( 'both' ) : array( 'to', 'from' ) as $direction ) {
				if ( ( 'from' === $direction ? $relation['to'] : $relation['from'] ) !== $type ) {
					continue;
				}
				$rows    = self::links( $key, $entry_id, $direction );
				$entries = array();
				// One query for every linked entry instead of one each.
				_prime_post_caches( array_column( $rows, 'id' ), false, false );
				foreach ( $rows as $row ) {
					if ( 'publish' === get_post_status( $row['id'] ) || current_user_can( 'edit_post', $row['id'] ) ) {
						$entries[] = array(
							'id'    => $row['id'],
							'order' => count( $entries ) + 1,
							// An object even without attributes ({} rather than []), as the schema says.
							'meta'  => (object) $row['meta'],
						);
					}
				}
				$out[] = array(
					'relation'  => $key,
					'direction' => $direction,
					'label'     => (string) ( 'from' === $direction ? ( $relation['to_label'] ?? '' ) : ( $relation['from_label'] ?? '' ) ),
					'entries'   => $entries,
				);
			}//end foreach
		}//end foreach
		return $out;
	}

	/**
	 * Drop every edge for an entry when it is permanently deleted. Trashing is
	 * left alone so a restore keeps its relationships.
	 *
	 * @param int      $post_id Deleted post ID.
	 * @param \WP_Post $post    Deleted post object.
	 * @return void
	 */
	public static function on_deleted_post( $post_id, $post ): void {
		if ( ! $post instanceof \WP_Post || Post_Types::POST_TYPE !== $post->post_type ) {
			return;
		}

		self::purge_entry( (int) $post_id );
	}

	/**
	 * Add an edge. No-op if it already exists (UNIQUE KEY on the triple):
	 * {@see self::set_links()} updates an existing edge instead.
	 *
	 * @param string              $relation_key Relation key from the schema.
	 * @param int                 $from_id      Source entry ID.
	 * @param int                 $to_id        Target entry ID.
	 * @param int                 $sort         Sort index within the from-side list.
	 * @param array<string,mixed> $meta         Edge attributes (e.g. from/to dates).
	 * @param int|null            $to_sort      Sort index within the to-side list (null: not ordered there).
	 * @return void
	 */
	public static function add( string $relation_key, int $from_id, int $to_id, int $sort = 0, array $meta = array(), ?int $to_sort = null ): void {
		global $wpdb;

		if ( '' === $relation_key || $from_id < 1 || $to_id < 1 ) {
			return;
		}

		$table = Install::relations_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom edge table, no object cache.
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is $wpdb->prefix + a fixed literal, never user input.
				"INSERT IGNORE INTO {$table} (relation_key, from_id, to_id, sort, to_sort, meta, created) VALUES (%s, %d, %d, %d, NULLIF(%d, -1), %s, %s)",
				$relation_key,
				$from_id,
				$to_id,
				$sort,
				$to_sort ?? -1,
				empty( $meta ) ? null : wp_json_encode( $meta ),
				current_time( 'mysql' )
			)
		);
	}

	/**
	 * Coerce a target list into `[ [ 'id' => int, 'meta' => array ], … ]`, each
	 * entry once, sanitizing each `meta` object against the relation's
	 * `edge_fields`. Accepts plain IDs (`meta` = `[]`) or `{ id, meta }` objects.
	 *
	 * @param string           $relation_key Relation key (for edge-field sanitisation).
	 * @param array<int,mixed> $targets      Raw target list.
	 * @return array<int,array{id:int,meta:array<string,mixed>}>
	 */
	private static function normalize_targets( string $relation_key, array $targets ): array {
		$out = array();
		foreach ( $targets as $target ) {
			if ( is_array( $target ) ) {
				$id   = (int) ( $target['id'] ?? 0 );
				$meta = is_array( $target['meta'] ?? null ) ? $target['meta'] : array();
			} else {
				$id   = (int) $target;
				$meta = array();
			}
			if ( $id > 0 ) {
				$out[ $id ] ??= array(
					'id'   => $id,
					'meta' => self::sanitize_meta( $relation_key, $meta ),
				);
			}
		}
		return array_values( $out );
	}

	/**
	 * Sanitize an edge's `meta` against its relation's `edge_fields` — unknown
	 * keys dropped, each value coerced by its declared scalar type.
	 *
	 * @param string $relation_key Relation key.
	 * @param mixed  $raw          Raw edge meta.
	 * @return array<string,mixed>
	 */
	public static function sanitize_meta( string $relation_key, $raw ): array {
		$fields = Schema::relation_edge_fields( $relation_key );
		if ( empty( $fields ) || ! is_array( $raw ) ) {
			return array();
		}

		$out = array();
		foreach ( $fields as $field ) {
			$key = (string) $field['key'];
			if ( array_key_exists( $key, $raw ) ) {
				$out[ $key ] = Meta::sanitize_scalar( $raw[ $key ], (string) $field['type'] );
			}
		}
		return $out;
	}

	/**
	 * Remove a single edge.
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $from_id      Source entry ID.
	 * @param int    $to_id        Target entry ID.
	 * @return void
	 */
	public static function remove( string $relation_key, int $from_id, int $to_id ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- $wpdb->delete() parameterises every value.
		$wpdb->delete(
			Install::relations_table(),
			array(
				'relation_key' => $relation_key,
				'from_id'      => $from_id,
				'to_id'        => $to_id,
			),
			array( '%s', '%d', '%d' )
		);
	}

	/**
	 * How many links one entry may hold on a side of a relationship (0 = no limit), from its cardinality:
	 * one_to_one = 1 on both sides; one_to_many = many targets, but each target has one source; many_to_many = no limit.
	 *
	 * @param array<string,mixed> $relation  Relation definition.
	 * @param string              $direction 'to' (the entry is on the "from" side and lists its targets), 'from', or 'both' (symmetric).
	 * @return int
	 */
	public static function side_limit( array $relation, string $direction ): int {
		$cardinality = (string) ( $relation['cardinality'] ?? 'many_to_many' );
		if ( 'one_to_one' === $cardinality ) {
			return 1;
		}
		if ( 'one_to_many' === $cardinality ) {
			return 'from' === $direction ? 1 : 0;
		}
		return 0;
	}

	/**
	 * Check a new list of links against the relationship's cardinality: the number on this side, and that no linked
	 * entry already uses up its own side with another entry. Entries the current user may not read are never named in
	 * the error.
	 *
	 * @param array<string,mixed> $relation   Relation definition.
	 * @param string              $direction  'to', 'from' or 'both' (see {@see self::side_limit()}).
	 * @param int                 $entry_id   The entry whose side is being replaced.
	 * @param int[]               $target_ids The linked entries, in order.
	 * @param int[]               $hidden_ids Stored links the person may not read: they count on this side (a save
	 *                                        never drops a link the person could not see).
	 * @return true|\WP_Error
	 */
	public static function check_cardinality( array $relation, string $direction, int $entry_id, array $target_ids, array $hidden_ids = array() ) {
		// A symmetric list is one list: the links a save of one side leaves in place count too.
		if ( 'both' !== $direction && Schema::is_symmetric( $relation ) ) {
			$other      = self::links( (string) $relation['key'], $entry_id, 'to' === $direction ? 'from' : 'to' );
			$target_ids = array_values( array_unique( array_merge( $target_ids, array_column( $other, 'id' ) ) ) );
			$direction  = 'both';
		}

		$limit = self::side_limit( $relation, $direction );
		if ( $limit > 0 && count( array_unique( array_merge( $target_ids, $hidden_ids ) ) ) > $limit ) {
			return new \WP_Error( 'flotille_manifest_cardinality', __( 'This relationship allows only one linked entry here.', 'flotille-manifest' ), array( 'status' => 400 ) );
		}

		$other_side  = array(
			'to'   => 'from',
			'from' => 'to',
			'both' => 'both',
		)[ $direction ];
		$other_limit = self::side_limit( $relation, $other_side );
		if ( $other_limit > 0 ) {
			foreach ( $target_ids as $target_id ) {
				$linked = array_column( self::links( (string) $relation['key'], (int) $target_id, $other_side ), 'id' );
				$others = array_values( array_diff( $linked, array( $entry_id ) ) );
				if ( count( $others ) >= $other_limit ) {
					if ( ! self::can_read_entry( (int) $others[0] ) ) {
						return new \WP_Error(
							'flotille_manifest_cardinality',
							sprintf(
								/* translators: %s: entry being linked. */
								__( '"%s" is already linked to another entry, and this relationship allows only one link for it.', 'flotille-manifest' ),
								get_the_title( (int) $target_id )
							),
							array( 'status' => 400 )
						);
					}
					return new \WP_Error(
						'flotille_manifest_cardinality',
						sprintf(
							/* translators: 1: entry being linked, 2: the entry it is already linked to. */
							__( '"%1$s" is already linked to "%2$s", and this relationship allows only one link for it.', 'flotille-manifest' ),
							get_the_title( (int) $target_id ),
							get_the_title( (int) $others[0] )
						),
						array( 'status' => 400 )
					);
				}//end if
			}//end foreach
		}//end if

		return true;
	}

	/**
	 * Whether the current user may read an entry: published, or `read_post` (others' drafts, pending and private
	 * entries stay hidden in the relationship editor and its errors).
	 *
	 * @param int $post_id Entry ID.
	 * @return bool
	 */
	public static function can_read_entry( int $post_id ): bool {
		return 'publish' === get_post_status( $post_id ) || current_user_can( 'read_post', $post_id );
	}

	/**
	 * Replace the entire ordered target list for one from-entry on one
	 * relation.
	 *
	 * @param string           $relation_key Relation key.
	 * @param int              $from_id      Source entry ID.
	 * @param array<int,mixed> $targets      Ordered target entry IDs, or
	 *                                       `{ id, meta }` objects to also set
	 *                                       each edge's attributes.
	 * @return void
	 */
	public static function set_targets( string $relation_key, int $from_id, array $targets ): void {
		self::set_links( $relation_key, $from_id, 'to', $targets );
	}

	/**
	 * Replace the ordered set of from-entries that point at one to-entry
	 * (editing the relationship from its reverse side).
	 *
	 * @param string           $relation_key Relation key.
	 * @param int              $to_id        Target entry ID.
	 * @param array<int,mixed> $sources      Ordered source entry IDs, or
	 *                                       `{ id, meta }` objects to also set
	 *                                       each edge's attributes.
	 * @return void
	 */
	public static function set_sources( string $relation_key, int $to_id, array $sources ): void {
		self::set_links( $relation_key, $to_id, 'from', $sources );
	}

	/**
	 * Replace one entry's ordered list of links on one relation. An edge that stays keeps its stored direction and its
	 * order on the other entry's page; a new one comes last there. In direction `both`, an edge dropped from the list
	 * goes whichever way it is stored, and a pair stored both ways becomes one edge.
	 *
	 * @param string           $relation_key Relation key.
	 * @param int              $entry_id     Entry whose list is replaced.
	 * @param string           $direction    'to' (the entry is the edges' source), 'from' (their target) or 'both'.
	 * @param array<int,mixed> $targets      Ordered linked entry IDs, or `{ id, meta }` objects.
	 * @return void
	 */
	public static function set_links( string $relation_key, int $entry_id, string $direction, array $targets ): void {
		global $wpdb;

		$table    = Install::relations_table();
		$existing = array();
		$row_ids  = array();
		foreach ( self::rows( $relation_key, $entry_id, $direction ) as $row ) {
			$row_ids[] = $row['row'];
			// A pair stored both ways: the edge the list shows is the one that stays, with the other's place on the
			// other entry's page if it has none there.
			$existing[ $row['id'] ]        ??= $row;
			$existing[ $row['id'] ]['far'] ??= $row['far'];
		}

		$kept     = array();
		$position = 0;
		foreach ( self::normalize_targets( $relation_key, $targets ) as $target ) {
			if ( 'both' === $direction && $target['id'] === $entry_id ) {
				continue;
			}
			$row = $existing[ $target['id'] ] ?? null;
			if ( null !== $row ) {
				$kept[] = $row['row'];
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- $wpdb->update() parameterises every value.
				$wpdb->update(
					$table,
					array(
						$row['own'] ? 'sort' : 'to_sort' => $position,
						$row['own'] ? 'to_sort' : 'sort' => $row['far'],
						'meta'                           => empty( $target['meta'] ) ? null : wp_json_encode( $target['meta'] ),
					),
					array( 'id' => $row['row'] ),
					array( '%d', '%d', '%s' ),
					array( '%d' )
				);
			} elseif ( 'from' === $direction ) {
				self::add( $relation_key, $target['id'], $entry_id, self::next_sort( $relation_key, $target['id'] ), $target['meta'], $position );
			} else {
				self::add( $relation_key, $entry_id, $target['id'], $position, $target['meta'] );
			}
			++$position;
		}//end foreach

		foreach ( array_diff( $row_ids, $kept ) as $row_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- $wpdb->delete() parameterises every value.
			$wpdb->delete( $table, array( 'id' => $row_id ), array( '%d' ) );
		}
	}

	/**
	 * A new list of links with the stored ones it could not know of: those that were not on the page it comes from. Not
	 * for a list of one link, which the new one replaces.
	 *
	 * @param string           $relation_key Relation key.
	 * @param int              $entry_id     Entry ID.
	 * @param string           $direction    'to', 'from' or 'both'.
	 * @param array<int,mixed> $targets      The new list, `{ id, meta }` each.
	 * @param int[]            $seen         The linked entries that page showed.
	 * @return array<int,mixed>
	 */
	public static function with_unseen( string $relation_key, int $entry_id, string $direction, array $targets, array $seen ): array {
		if ( self::side_limit( Schema::relation( $relation_key ) ?? array(), $direction ) > 0 ) {
			return $targets;
		}
		$known = array_merge( $seen, array_column( $targets, 'id' ) );
		foreach ( self::links( $relation_key, $entry_id, $direction ) as $link ) {
			if ( ! in_array( $link['id'], $known, true ) ) {
				$targets[] = $link;
			}
		}
		return $targets;
	}

	/**
	 * The position after the last one of a from-entry's list.
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $from_id      Source entry ID.
	 * @return int
	 */
	private static function next_sort( string $relation_key, int $from_id ): int {
		global $wpdb;

		$table = Install::relations_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom edge table, no object cache.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is $wpdb->prefix + a fixed literal, never user input.
				"SELECT COALESCE(MAX(sort) + 1, 0) FROM {$table} WHERE relation_key = %s AND from_id = %d",
				$relation_key,
				$from_id
			)
		);
	}

	/**
	 * Set an edge's positions (an import restoring them).
	 *
	 * @param string                        $relation_key Relation key.
	 * @param int                           $from_id      Source entry ID.
	 * @param int                           $to_id        Target entry ID.
	 * @param array{sort?:int,to_sort?:int} $positions    Sort index on the from-entry's page, on the to-entry's page.
	 * @return void
	 */
	public static function set_positions( string $relation_key, int $from_id, int $to_id, array $positions ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- $wpdb->update() parameterises every value.
		$wpdb->update(
			Install::relations_table(),
			$positions,
			array(
				'relation_key' => $relation_key,
				'from_id'      => $from_id,
				'to_id'        => $to_id,
			),
			'%d',
			array( '%s', '%d', '%d' )
		);
	}

	/**
	 * Target entry IDs for a from-entry, in stored order (follows the edge in
	 * its defined direction).
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $from_id      Source entry ID.
	 * @return array<int,int>
	 */
	public static function get_to( string $relation_key, int $from_id ): array {
		return array_column( self::links( $relation_key, $from_id, 'to' ), 'id' );
	}

	/**
	 * Source entry IDs pointing at a to-entry (follows the edge in reverse), in
	 * the order chosen on that entry, those not ordered there last, by title.
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $to_id        Target entry ID.
	 * @return array<int,int>
	 */
	public static function get_from( string $relation_key, int $to_id ): array {
		return array_column( self::links( $relation_key, $to_id, 'from' ), 'id' );
	}

	/**
	 * Like {@see self::get_to()}, but each row also carries its edge `meta`.
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $from_id      Source entry ID.
	 * @return list<array{id:int,meta:array<string,mixed>}>
	 */
	public static function get_to_with_meta( string $relation_key, int $from_id ): array {
		return self::links( $relation_key, $from_id, 'to' );
	}

	/**
	 * Like {@see self::get_from()}, but each row also carries its edge `meta`.
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $to_id        Target entry ID.
	 * @return list<array{id:int,meta:array<string,mixed>}>
	 */
	public static function get_from_with_meta( string $relation_key, int $to_id ): array {
		return self::links( $relation_key, $to_id, 'from' );
	}

	/**
	 * One entry's links on one relation, in the order chosen on that entry. Direction `both` lists the entry's edges
	 * stored either way as one list, each linked entry once.
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $entry_id     Entry ID.
	 * @param string $direction    'to' (the entry is the edges' source), 'from' (their target) or 'both'.
	 * @return list<array{id:int,meta:array<string,mixed>}>
	 */
	public static function links( string $relation_key, int $entry_id, string $direction ): array {
		$links = array();
		foreach ( self::rows( $relation_key, $entry_id, $direction ) as $row ) {
			if ( 'both' === $direction && $row['id'] === $entry_id ) {
				continue;
			}
			$links[ $row['id'] ] ??= array(
				'id'   => $row['id'],
				'meta' => array(),
			);
			// A pair stored both ways: the first edge's attributes, completed with the other's.
			$links[ $row['id'] ]['meta'] += array_filter( $row['meta'], static fn( $value ): bool => ! in_array( $value, array( null, '' ), true ) );
		}
		return array_values( $links );
	}

	/**
	 * The stored edges of one entry on one relation, in order: by position on this entry, those without one last; by
	 * title where positions do not decide (by age in the relation's own direction).
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $entry_id     Entry ID.
	 * @param string $direction    'to', 'from' or 'both'.
	 * @return list<array{row:int,id:int,own:bool,far:int|null,meta:array<string,mixed>}> `own`: the entry is the edge's source; `far`: the edge's position on the other entry.
	 */
	private static function rows( string $relation_key, int $entry_id, string $direction ): array {
		global $wpdb;

		$table = Install::relations_table();
		$sides = array(
			'to'   => array( 'r.from_id = %d', array( $entry_id ), 'r.sort ASC, r.id ASC' ),
			'from' => array( 'r.to_id = %d', array( $entry_id ), 'r.to_sort IS NULL, r.to_sort ASC, p.post_title ASC, r.id ASC' ),
			'both' => array( '( r.from_id = %d OR r.to_id = %d )', array( $entry_id, $entry_id ), 'pos IS NULL, pos ASC, p.post_title ASC, own DESC, r.id ASC' ),
		);

		list( $where, $values, $order ) = $sides[ $direction ] ?? $sides['to'];
		// Whether the entry is the edge's source; in direction `from` it is the target, even of an edge to itself.
		$own = 'from' === $direction ? '0' : 'r.from_id = ' . $entry_id;

		$sql = $wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one or two %d in {$where}, as many in $values.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- {$table} is the prefix + a fixed literal; {$where}/{$order} are the literals above; {$own} holds an integer; never user input.
			"SELECT r.id, IF( {$own}, r.to_id, r.from_id ) AS other_id, ( {$own} ) AS own, IF( {$own}, r.sort, r.to_sort ) AS pos, IF( {$own}, r.to_sort, r.sort ) AS far, r.meta FROM {$table} r LEFT JOIN {$wpdb->posts} p ON p.ID = IF( {$own}, r.to_id, r.from_id ) WHERE r.relation_key = %s AND {$where} ORDER BY {$order}",
			$relation_key,
			...$values
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- $sql is a $wpdb->prepare() result.
		$rows = (array) $wpdb->get_results( $sql );

		return array_values(
			array_map(
				static function ( $row ): array {
					$meta = $row->meta ? json_decode( (string) $row->meta, true ) : array();
					return array(
						'row'  => (int) $row->id,
						'id'   => (int) $row->other_id,
						'own'  => (bool) (int) $row->own,
						'far'  => null === $row->far ? null : (int) $row->far,
						'meta' => is_array( $meta ) ? $meta : array(),
					);
				},
				$rows
			)
		);
	}

	/**
	 * The published entries a symmetric relation leads to from one entry, in at most `$steps` steps: first the linked
	 * entries in their order, then step by step the entries linked to those, by title. Never the entry itself, each
	 * entry once; an unpublished entry is neither listed nor followed.
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $entry_id     Entry ID.
	 * @param int    $steps        1 to 3.
	 * @param int    $max          At most this many entries, the nearest first (0: all).
	 * @return list<array{id:int,meta:array<string,mixed>}> `meta`: the link's attributes, for linked entries only.
	 */
	public static function related( string $relation_key, int $entry_id, int $steps, int $max = 0 ): array {
		global $wpdb;

		$links = self::links( $relation_key, $entry_id, 'both' );
		_prime_post_caches( array_column( $links, 'id' ), false, false );
		$found = array();
		foreach ( $links as $link ) {
			if ( Post_Types::POST_TYPE === get_post_type( $link['id'] ) && 'publish' === get_post_status( $link['id'] ) ) {
				$found[ $link['id'] ] = $link;
			}
		}

		$table   = Install::relations_table();
		$current = array_keys( $found );
		$steps   = min( 3, $steps );
		for ( $step = 2; $step <= $steps; $step++ ) {
			if ( empty( $current ) || ( $max > 0 && count( $found ) >= $max ) ) {
				break;
			}
			$in = implode( ',', array_fill( 0, count( $current ), '%d' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom edge table, no object cache.
			$ids = $wpdb->get_col(
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- as many values as %d in {$in}, twice, and three %s.
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- {$table} is the prefix + a fixed literal, {$in} is %d placeholders; never user input.
					"SELECT p.ID FROM ( SELECT to_id AS id FROM {$table} WHERE relation_key = %s AND from_id IN ({$in}) UNION SELECT from_id FROM {$table} WHERE relation_key = %s AND to_id IN ({$in}) ) r JOIN {$wpdb->posts} p ON p.ID = r.id WHERE p.post_type = %s AND p.post_status = 'publish' ORDER BY p.post_title ASC, p.ID ASC",
					$relation_key,
					...array_merge( $current, array( $relation_key ), $current, array( Post_Types::POST_TYPE ) )
				)
			);

			$current = array();
			foreach ( array_map( 'intval', $ids ) as $id ) {
				if ( $id !== $entry_id && ! isset( $found[ $id ] ) ) {
					$current[]    = $id;
					$found[ $id ] = array(
						'id'   => $id,
						'meta' => array(),
					);
				}
			}
		}//end for

		return array_slice( array_values( $found ), 0, $max > 0 ? $max : null );
	}

	/**
	 * The stored positions of one from-entry's edges, on both ends.
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $from_id      Source entry ID.
	 * @return array<int,array{sort:int,to_sort:int|null}> By to-entry ID.
	 */
	public static function positions( string $relation_key, int $from_id ): array {
		global $wpdb;

		$table = Install::relations_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom edge table, no object cache.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is $wpdb->prefix + a fixed literal, never user input.
				"SELECT to_id, sort, to_sort FROM {$table} WHERE relation_key = %s AND from_id = %d",
				$relation_key,
				$from_id
			)
		);

		$out = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->to_id ] = array(
				'sort'    => (int) $row->sort,
				'to_sort' => null === $row->to_sort ? null : (int) $row->to_sort,
			);
		}
		return $out;
	}

	/**
	 * The `meta` of one specific edge, or `[]` if it doesn't exist.
	 *
	 * @param string $relation_key Relation key.
	 * @param int    $from_id      Source entry ID.
	 * @param int    $to_id        Target entry ID.
	 * @return array<string,mixed>
	 */
	public static function edge_meta( string $relation_key, int $from_id, int $to_id ): array {
		global $wpdb;

		$table = Install::relations_table();

		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is $wpdb->prefix + a fixed literal, never user input.
			"SELECT meta FROM {$table} WHERE relation_key = %s AND from_id = %d AND to_id = %d",
			$relation_key,
			$from_id,
			$to_id
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- $sql is a $wpdb->prepare() result.
		$raw = $wpdb->get_var( $sql );

		$meta = $raw ? json_decode( (string) $raw, true ) : array();
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Delete every edge that references an entry, in either position. Called
	 * when an entry is permanently deleted.
	 *
	 * @param int $entry_id Entry ID.
	 * @return void
	 */
	public static function purge_entry( int $entry_id ): void {
		global $wpdb;

		$table = Install::relations_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom edge table, no object cache.
		$wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is $wpdb->prefix + a fixed literal, never user input.
				"DELETE FROM {$table} WHERE from_id = %d OR to_id = %d",
				$entry_id,
				$entry_id
			)
		);
	}
}

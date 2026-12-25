<?php
/**
 * The facet index: every published entry's type and facet values ({@see Format::entry_facets()}), built once and kept
 * until an entry, its fields or its type change, or the schema changes.
 *
 * The directory filters (their options, and which entries match) used to read every entry's fields on each view. They
 * read this index instead: one transient per site, `flotille_manifest_facets`, checked against a change stamp (option
 * `flotille_manifest_facets_changed`) and a hash of the schema's filterable fields. The stamp is a plain option, not
 * the object cache's `last_changed`, so the index also lasts between requests on sites without a persistent cache.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cached facet values of all published entries.
 */
final class Facet_Index {

	/** Transient holding the index. */
	public const TRANSIENT = 'flotille_manifest_facets';

	/** Option holding the change stamp. */
	public const STAMP = 'flotille_manifest_facets_changed';

	/**
	 * The index built in this request, per site.
	 *
	 * @var array<int, array{stamp: string, index: array{types: array<string, int[]>, values: array<string, array<string, int[]>>, labels: array<string, array<string, string>>}}>
	 */
	private static array $memo = array();

	/**
	 * Whether this request changed an entry (then the index is rebuilt for each read and never stored, and the stamp is
	 * changed again when the request ends).
	 *
	 * @var array<int, bool>
	 */
	private static array $dirty = array();

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'clean_post_cache', array( __CLASS__, 'on_post' ), 10, 2 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_meta' ), 10, 3 );
		}
		add_action( 'set_object_terms', array( __CLASS__, 'on_terms' ), 10, 4 );
		foreach ( array( 'edited_term', 'delete_term' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'on_type' ), 10, 3 );
		}
		add_action( 'shutdown', array( __CLASS__, 'on_shutdown' ) );
	}

	/**
	 * The published entries of some types.
	 *
	 * @param string[] $types Type slugs.
	 * @return int[]
	 */
	public static function ids( array $types ): array {
		$by_type = self::all()['types'];
		$ids     = array();
		foreach ( $types as $type ) {
			$ids += array_flip( $by_type[ $type ] ?? array() );
		}
		return array_keys( $ids );
	}

	/**
	 * The entries of some types with, for every facet, at least one of its wanted values (OR within a facet, AND
	 * across facets).
	 *
	 * @param string[]                $types  Type slugs.
	 * @param array<string, string[]> $facets `{ key: [lowercased values] }`.
	 * @return int[]
	 */
	public static function matching( array $types, array $facets ): array {
		$values = self::all()['values'];
		$ids    = array_flip( self::ids( $types ) );
		foreach ( $facets as $key => $wanted ) {
			$with = array();
			foreach ( (array) $wanted as $low ) {
				$with += array_flip( $values[ $key ][ $low ] ?? array() );
			}
			$ids = array_intersect_key( $ids, $with );
		}
		return array_keys( $ids );
	}

	/**
	 * The facet vocabulary of the published entries of some types, as {@see Format::entry_facets()} builds it:
	 * `{ key: { lowered value: { label, parent } } }`.
	 *
	 * @param string[] $types Type slugs.
	 * @return array<string, array<string, array{label: string, parent: string}>>
	 */
	public static function vocab( array $types ): array {
		$index       = self::all();
		$scope       = array_flip( self::ids( $types ) );
		$select_opts = Format::facet_schema( $types )['select_opts'];
		$vocab       = array();
		foreach ( $index['values'] as $key => $by_value ) {
			foreach ( $by_value as $low => $ids ) {
				$low = (string) $low;
				if ( array() === array_intersect_key( array_flip( $ids ), $scope ) ) {
					continue;
				}
				$option                = $select_opts[ $key ][ $low ] ?? null;
				$vocab[ $key ][ $low ] = array(
					'label'  => (string) ( $option['label'] ?? $index['labels'][ $key ][ $low ] ?? $low ),
					'parent' => (string) ( $option['parent'] ?? '' ),
				);
			}
		}
		return $vocab;
	}

	/**
	 * The whole index of the current site: from this request, the transient, or built.
	 *
	 * @return array{types: array<string, int[]>, values: array<string, array<string, int[]>>, labels: array<string, array<string, string>>}
	 */
	public static function all(): array {
		$site  = get_current_blog_id();
		$clean = empty( self::$dirty[ $site ] );
		$stamp = self::stamp();
		if ( $clean && ( self::$memo[ $site ]['stamp'] ?? null ) === $stamp ) {
			return self::$memo[ $site ]['index'];
		}

		$stored = $clean ? get_transient( self::TRANSIENT ) : false;
		if ( is_array( $stored ) && ( $stored['stamp'] ?? null ) === $stamp && is_array( $stored['index'] ?? null ) ) {
			$index               = self::read( $stored['index'] );
			self::$memo[ $site ] = array(
				'stamp' => $stamp,
				'index' => $index,
			);
			return $index;
		}

		$index = self::build();
		if ( $clean ) {
			self::$memo[ $site ] = array(
				'stamp' => $stamp,
				'index' => $index,
			);
			set_transient( self::TRANSIENT, self::$memo[ $site ], WEEK_IN_SECONDS );
		}
		return $index;
	}

	/**
	 * A stored index, read back with its types checked (a transient can hold anything another plugin or an old version
	 * wrote).
	 *
	 * @param array<mixed> $stored Stored index.
	 * @return array{types: array<string, int[]>, values: array<string, array<string, int[]>>, labels: array<string, array<string, string>>}
	 */
	private static function read( array $stored ): array {
		$index = array(
			'types'  => array(),
			'values' => array(),
			'labels' => array(),
		);
		foreach ( (array) ( $stored['types'] ?? array() ) as $type => $ids ) {
			$index['types'][ (string) $type ] = array_map( 'intval', (array) $ids );
		}
		foreach ( (array) ( $stored['values'] ?? array() ) as $key => $by_value ) {
			foreach ( (array) $by_value as $low => $ids ) {
				$index['values'][ (string) $key ][ (string) $low ] = array_map( 'intval', (array) $ids );
			}
		}
		foreach ( (array) ( $stored['labels'] ?? array() ) as $key => $by_value ) {
			foreach ( (array) $by_value as $low => $label ) {
				$index['labels'][ (string) $key ][ (string) $low ] = is_scalar( $label ) ? (string) $label : '';
			}
		}
		return $index;
	}

	/**
	 * Reads every published entry's types and facet values, kept by type and by value: `types` (type slug => entry
	 * IDs), `values` (facet key => lowered value => entry IDs) and `labels` (facet key => lowered value => the value as
	 * written).
	 *
	 * @return array{types: array<string, int[]>, values: array<string, array<string, int[]>>, labels: array<string, array<string, string>>}
	 */
	private static function build(): array {
		$ids = array_map(
			'intval',
			get_posts(
				array(
					'post_type'              => Post_Types::POST_TYPE,
					'post_status'            => 'publish',
					'posts_per_page'         => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- ids only, built once per change.
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
				)
			)
		);

		$schema = Format::facet_schema( array_keys( Schema::types() ) );
		$types  = array();
		$values = array();
		$labels = array();
		// Fields and types of 500 entries at a time: a few queries per batch instead of two per entry.
		foreach ( array_chunk( $ids, 500 ) as $batch ) {
			update_meta_cache( 'post', $batch );
			update_object_term_cache( $batch, Post_Types::POST_TYPE );
			foreach ( $batch as $id ) {
				// From the term cache filled above (get_the_terms() would also load each post).
				$terms = get_object_term_cache( $id, Post_Types::TAXONOMY );
				if ( ! is_array( $terms ) || array() === $terms ) {
					continue;
				}
				foreach ( $terms as $term ) {
					$types[ (string) $term->slug ][] = $id;
				}
				// The fields of the entry's first type, as everywhere else ({@see Post_Types::entry_type()}).
				$type  = (string) $terms[0]->slug;
				$found = array();
				$tags  = Format::entry_facets( $id, $type, $schema['filterable'][ $type ] ?? array(), array(), $found );
				foreach ( $tags as $key => $lows ) {
					foreach ( array_unique( $lows ) as $low ) {
						$values[ $key ][ $low ][] = $id;
						$labels[ $key ][ $low ]   = (string) ( $found[ $key ][ $low ]['label'] ?? $low );
					}
				}
			}
		}//end foreach

		return array(
			'types'  => $types,
			'values' => $values,
			'labels' => $labels,
		);
	}

	/**
	 * The change stamp of the entries, plus a hash of the filterable fields (a schema change rebuilds the index).
	 *
	 * @return string
	 */
	private static function stamp(): string {
		$changed = (string) get_option( self::STAMP, '' );
		return $changed . ':' . md5( (string) wp_json_encode( Format::facet_schema( array_keys( Schema::types() ) )['filterable'] ) );
	}

	/**
	 * An entry changed: the index is stale from now on.
	 *
	 * @return void
	 */
	public static function changed(): void {
		$site = get_current_blog_id();
		unset( self::$memo[ $site ] );
		if ( empty( self::$dirty[ $site ] ) ) {
			self::$dirty[ $site ] = true;
			self::bump();
		}
	}

	/**
	 * When a request changed entries, the stamp changes again at its end: an index another request built in between
	 * (with only part of the changes) is not used.
	 *
	 * @return void
	 */
	public static function on_shutdown(): void {
		foreach ( array_keys( array_filter( self::$dirty ) ) as $site ) {
			if ( get_current_blog_id() === $site ) {
				self::bump();
				// A site deleted since its change has no tables left to write to.
			} elseif ( get_site( $site ) instanceof \WP_Site ) {
				switch_to_blog( $site );
				self::bump();
				restore_current_blog();
			}
		}
		self::$dirty = array();
	}

	/**
	 * A post's cache was cleaned (saved, published, trashed, deleted).
	 *
	 * @param int           $post_id Post ID.
	 * @param \WP_Post|null $post    Post.
	 * @return void
	 */
	public static function on_post( $post_id, $post = null ): void {
		if ( $post instanceof \WP_Post && Post_Types::POST_TYPE === $post->post_type ) {
			self::changed();
		}
	}

	/**
	 * A field of an entry changed.
	 *
	 * @param int|int[] $meta_id   Meta ID(s).
	 * @param int       $object_id Post ID.
	 * @param string    $meta_key  Meta key.
	 * @return void
	 */
	public static function on_meta( $meta_id, $object_id, $meta_key ): void {
		if ( ! str_starts_with( (string) $meta_key, 'flotille_manifest_' ) ) {
			return;
		}
		if ( ! $object_id || get_post_type( (int) $object_id ) === Post_Types::POST_TYPE ) {
			self::changed();
		}
	}

	/**
	 * An entry's type changed.
	 *
	 * @param int    $object_id Object ID.
	 * @param mixed  $terms     Terms.
	 * @param mixed  $tt_ids    Term taxonomy IDs.
	 * @param string $taxonomy  Taxonomy.
	 * @return void
	 */
	public static function on_terms( $object_id, $terms, $tt_ids, $taxonomy ): void {
		if ( Post_Types::TAXONOMY === $taxonomy ) {
			self::changed();
		}
	}

	/**
	 * A type term was renamed or deleted.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy.
	 * @return void
	 */
	public static function on_type( $term_id, $tt_id, $taxonomy ): void {
		if ( Post_Types::TAXONOMY === $taxonomy ) {
			self::changed();
		}
	}

	/**
	 * Writes a new change stamp.
	 *
	 * @return void
	 */
	private static function bump(): void {
		update_option( self::STAMP, uniqid( '', true ), true );
	}
}

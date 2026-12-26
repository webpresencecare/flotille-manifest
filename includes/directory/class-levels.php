<?php
/**
 * Featured entries: they come first in directory lists, in an order editors can choose.
 *
 * "Featured" covers paid placements (sponsors, premium listings) as well as entries an editor simply wants to highlight.
 *
 * One private field per entry, `_flotille_manifest_level` (`featured` or `normal`), set by:
 * - an approved claim, when the member has one of the FluentCRM "featured" tags (see {@see Entitlement});
 * - editors, with the "Featured entry" checkbox of the entry sidebar (members cannot change it).
 *
 * A second field, `_flotille_manifest_featured_order` (1, 2, 3…), orders featured entries among themselves: lower numbers
 * first, entries without a number after the numbered ones. It is set in the entry sidebar or on the Flotille Manifest →
 * Featured entries screen.
 *
 * Lists that put featured entries first: directory archives (all entries, a type, a group, a tag), every Query Loop of
 * directory entries, and the Directory list block. After the featured entries, the list keeps its own order. Featured
 * entries also get the `is-featured` class on their entry card, for styling.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Entry levels, featured order and featured-first ordering.
 */
class Levels {

	/** Post meta holding the level. */
	public const META = '_flotille_manifest_level';

	/** Post meta holding a featured entry's position (1 = first). */
	public const ORDER_META = '_flotille_manifest_featured_order';

	/** The level value of a featured entry. */
	public const FEATURED = 'featured';

	/** Query var that turns featured-first ordering on for a WP_Query. */
	public const QUERY_VAR = 'flotille_manifest_featured_first';

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 11 );
		add_action( 'pre_get_posts', array( __CLASS__, 'flag_main_query' ) );
		add_filter( 'query_loop_block_query_vars', array( __CLASS__, 'flag_query_loop' ), 20 );
		add_filter( 'posts_clauses', array( __CLASS__, 'featured_first_clauses' ), 10, 2 );
		add_action( 'flotille_manifest_claim_approved', array( __CLASS__, 'on_claim_approved' ), 10, 3 );
	}

	/**
	 * Register the level and the featured order for the REST API (the editor's sidebar); only people who review entries
	 * may change them.
	 *
	 * @return void
	 */
	public static function register_meta(): void {
		$auth = static function () {
			return current_user_can( 'edit_others_' . Roles::CAP_PLURAL );
		};
		register_post_meta(
			Post_Types::POST_TYPE,
			self::META,
			array(
				'type'              => 'string',
				'single'            => true,
				'default'           => '',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'auth_callback'     => $auth,
				'show_in_rest'      => array(
					'schema' => array(
						'type' => 'string',
						'enum' => array( '', 'normal', self::FEATURED ),
					),
				),
			)
		);
		register_post_meta(
			Post_Types::POST_TYPE,
			self::ORDER_META,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'sanitize_callback' => array( __CLASS__, 'sanitize_order' ),
				'auth_callback'     => $auth,
				'show_in_rest'      => array(
					'schema' => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
				),
			)
		);
	}

	/**
	 * Keep only the known levels.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize( $value ): string {
		return in_array( $value, array( 'normal', self::FEATURED ), true ) ? (string) $value : '';
	}

	/**
	 * A position: a whole number from 0 (no position) up.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public static function sanitize_order( $value ): int {
		return is_numeric( $value ) ? max( 0, (int) $value ) : 0;
	}

	/**
	 * An entry's level ('featured', 'normal', or '' when never set).
	 *
	 * @param int $entry_id Entry id.
	 * @return string
	 */
	public static function get( int $entry_id ): string {
		return self::sanitize( get_post_meta( $entry_id, self::META, true ) );
	}

	/**
	 * Whether an entry is featured.
	 *
	 * @param int $entry_id Entry id.
	 * @return bool
	 */
	public static function is_featured( int $entry_id ): bool {
		return self::FEATURED === self::get( $entry_id );
	}

	/**
	 * Set an entry's level.
	 *
	 * @param int    $entry_id Entry id.
	 * @param string $level    'featured' or 'normal'.
	 * @return void
	 */
	public static function set( int $entry_id, string $level ): void {
		update_post_meta( $entry_id, self::META, self::sanitize( $level ) );
	}

	/**
	 * A featured entry's position (0 = none).
	 *
	 * @param int $entry_id Entry id.
	 * @return int
	 */
	public static function get_order( int $entry_id ): int {
		return self::sanitize_order( get_post_meta( $entry_id, self::ORDER_META, true ) );
	}

	/**
	 * Set a featured entry's position (0 removes it).
	 *
	 * @param int $entry_id Entry id.
	 * @param int $position Position, 1 = first.
	 * @return void
	 */
	public static function set_order( int $entry_id, int $position ): void {
		$position = self::sanitize_order( $position );
		if ( $position > 0 ) {
			update_post_meta( $entry_id, self::ORDER_META, $position );
		} elseif ( $entry_id > 0 ) {
			delete_post_meta( $entry_id, self::ORDER_META );
		}
	}

	/**
	 * Every featured entry (any status but trash), in featured order: numbered ones by number, then the others by title.
	 *
	 * @return \WP_Post[]
	 */
	public static function featured_entries(): array {
		$posts = get_posts(
			array(
				'post_type'        => Post_Types::POST_TYPE,
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'   => -1,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Editors' screen, featured entries only.
					array(
						'key'   => self::META,
						'value' => self::FEATURED,
					),
				),
				self::QUERY_VAR    => true,
			)
		);
		return array_values( $posts );
	}

	/**
	 * Save a whole featured order: the given entries get positions 1, 2, 3… in that order.
	 *
	 * @param int[] $entry_ids Featured entry ids, first to last.
	 * @return int Number of entries numbered.
	 */
	public static function save_featured_order( array $entry_ids ): int {
		$position = 0;
		foreach ( array_values( array_unique( array_map( 'intval', $entry_ids ) ) ) as $entry_id ) {
			if ( $entry_id > 0 && self::is_featured( $entry_id ) ) {
				self::set_order( $entry_id, ++$position );
			}
		}
		return $position;
	}

	/**
	 * Featured entries first on the directory's own archives (all entries, a type, a group, a tag).
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function flag_main_query( $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( $query->is_post_type_archive( Post_Types::POST_TYPE )
			|| $query->is_tax( array( Post_Types::TAXONOMY, Post_Types::TAG_TAXONOMY ) )
			|| '' !== (string) $query->get( Post_Types::GROUP_QUERY_VAR ) ) {
			$query->set( self::QUERY_VAR, true );
		}
	}

	/**
	 * Featured entries first in every Query Loop of directory entries.
	 *
	 * @param array<string,mixed> $query Query vars built from the block.
	 * @return array<string,mixed>
	 */
	public static function flag_query_loop( array $query ): array {
		if ( in_array( Post_Types::POST_TYPE, (array) ( $query['post_type'] ?? array() ), true ) ) {
			$query[ self::QUERY_VAR ] = true;
		}
		return $query;
	}

	/**
	 * Put featured entries first, by their position (entries without one after the numbered ones), then keep the
	 * query's own order.
	 *
	 * @param array<string,string> $clauses SQL clauses.
	 * @param \WP_Query            $query   Query.
	 * @return array<string,string>
	 */
	public static function featured_first_clauses( $clauses, $query ) {
		if ( ! ( $query instanceof \WP_Query ) || ! $query->get( self::QUERY_VAR ) ) {
			return $clauses;
		}
		global $wpdb;

		$clauses['join'] .= $wpdb->prepare(
			" LEFT JOIN {$wpdb->postmeta} AS flotille_manifest_level ON ( flotille_manifest_level.post_id = {$wpdb->posts}.ID AND flotille_manifest_level.meta_key = %s )"
			. " LEFT JOIN {$wpdb->postmeta} AS flotille_manifest_forder ON ( flotille_manifest_forder.post_id = {$wpdb->posts}.ID AND flotille_manifest_forder.meta_key = %s )",
			self::META,
			self::ORDER_META
		);
		$first            = $wpdb->prepare(
			'( flotille_manifest_level.meta_value = %s ) DESC, CASE WHEN flotille_manifest_level.meta_value = %s AND CAST( flotille_manifest_forder.meta_value AS UNSIGNED ) > 0 THEN CAST( flotille_manifest_forder.meta_value AS UNSIGNED ) ELSE 4294967295 END ASC',
			self::FEATURED,
			self::FEATURED
		);

		$clauses['orderby'] = '' !== trim( (string) $clauses['orderby'] ) ? $first . ', ' . $clauses['orderby'] : $first;

		return $clauses;
	}

	/**
	 * A member with a "featured" tag who gets a claim approved makes the entry featured.
	 *
	 * @param int $claim_id Claim id.
	 * @param int $entry_id Entry id.
	 * @param int $user_id  Member id.
	 * @return void
	 */
	public static function on_claim_approved( $claim_id, $entry_id, $user_id ): void {
		unset( $claim_id );
		$resolved = Entitlement::check(
			(int) $user_id,
			array(
				'entry_id' => (int) $entry_id,
				'channel'  => 'claim',
			)
		);
		if ( self::FEATURED === ( $resolved['level'] ?? '' ) ) {
			self::set( (int) $entry_id, self::FEATURED );
		}
	}
}

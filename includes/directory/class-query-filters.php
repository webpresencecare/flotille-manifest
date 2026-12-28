<?php
/**
 * Filters set in the editor on a Query Loop of directory entries ("Directory entries" variation): show only the entries
 * whose fields have some values (any field marked "Filter"), and/or only featured entries.
 *
 * Stored in the Query block's own `query` attribute, as `flotilleManifest`:
 * `{ "facets": { "<field key>": [ "<value>", … ] }, "featuredOnly": true }` (values as the directory filters use them:
 * lower-case option values). Applied on the site through `query_loop_block_query_vars` (before the visitors' own filters,
 * which then narrow further), and in the editor preview through `rest_flotille_mani_entry_query` (the Query Loop editor
 * passes extra `query` keys on to the REST API).
 *
 * `GET /flotille-manifest/v1/facets?types[]=…` gives the editor the values to choose from.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Editor-set Query Loop filters.
 */
class Query_Filters {

	/** Key inside the Query block's `query` attribute (and the REST parameter of the editor preview). */
	public const KEY = 'flotilleManifest';

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		// Priority 9: before Blocks::filter_query_loop_vars() (the visitors' filters, priority 10) intersects with it.
		add_filter( 'query_loop_block_query_vars', array( __CLASS__, 'front_query' ), 9, 2 );
		add_filter( 'rest_' . Post_Types::POST_TYPE . '_query', array( __CLASS__, 'rest_query' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * The filters of a Query block's `query` attribute, cleaned.
	 *
	 * @param mixed $raw Raw value.
	 * @return array{facets:array<string,string[]>,featuredOnly:bool}
	 */
	public static function sanitize( $raw ): array {
		$raw    = is_array( $raw ) ? $raw : array();
		$facets = array();
		foreach ( (array) ( $raw['facets'] ?? array() ) as $key => $values ) {
			$key    = sanitize_key( (string) $key );
			$values = array_values(
				array_filter(
					array_map(
						static function ( $value ) {
							return is_scalar( $value ) ? strtolower( trim( sanitize_text_field( (string) $value ) ) ) : '';
						},
						(array) $values
					),
					static fn( string $value ): bool => '' !== $value
				)
			);
			if ( '' !== $key && ! empty( $values ) ) {
				$facets[ $key ] = $values;
			}
		}
		return array(
			'facets'       => $facets,
			'featuredOnly' => ! empty( $raw['featuredOnly'] ) && 'false' !== $raw['featuredOnly'],
		);
	}

	/**
	 * Narrow WP_Query arguments to the filters.
	 *
	 * @param array<string,mixed>                                    $args    Query arguments.
	 * @param array{facets:array<string,string[]>,featuredOnly:bool} $filters Filters.
	 * @param string[]                                               $types   Type slugs in scope (empty = all).
	 * @return array<string,mixed>
	 */
	public static function apply( array $args, array $filters, array $types ): array {
		if ( ! empty( $filters['facets'] ) ) {
			$types = ! empty( $types ) ? $types : array_keys( Schema::types() );
			$ids   = (array) Post_Types::matching_entry_ids( $types, '', $filters['facets'] );
			$in    = array_map( 'intval', (array) ( $args['post__in'] ?? array() ) );
			if ( ! empty( $in ) && array( 0 ) !== $in ) {
				$ids = array_values( array_intersect( $in, $ids ) );
			}
			$args['post__in'] = ! empty( $ids ) ? $ids : array( 0 );
		}
		if ( ! empty( $filters['featuredOnly'] ) ) {
			$args['meta_query']   = (array) ( $args['meta_query'] ?? array() ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one indexed key.
			$args['meta_query'][] = array(
				'key'   => Levels::META,
				'value' => Levels::FEATURED,
			);
		}
		return $args;
	}

	/**
	 * On the site: the Query block's filters, from its `query` attribute.
	 *
	 * @param array<string,mixed> $query Query vars built from the block.
	 * @param \WP_Block|null      $block The Post Template block (its context holds the Query block's `query`).
	 * @return array<string,mixed>
	 */
	public static function front_query( array $query, $block = null ): array {
		if ( ! in_array( Post_Types::POST_TYPE, (array) ( $query['post_type'] ?? array() ), true ) || ! ( $block instanceof \WP_Block ) ) {
			return $query;
		}
		$filters = self::sanitize( $block->context['query'][ self::KEY ] ?? array() );
		if ( empty( $filters['facets'] ) && ! $filters['featuredOnly'] ) {
			return $query;
		}

		$types = array();
		foreach ( (array) ( $query['tax_query'] ?? array() ) as $clause ) {
			if ( is_array( $clause ) && Post_Types::TAXONOMY === ( $clause['taxonomy'] ?? '' ) ) {
				foreach ( (array) ( $clause['terms'] ?? array() ) as $term_id ) {
					$term = get_term( (int) $term_id, Post_Types::TAXONOMY );
					if ( $term instanceof \WP_Term ) {
						$types[] = $term->slug;
					}
				}
			}
		}

		return self::apply( $query, $filters, $types );
	}

	/**
	 * In the editor preview: the same filters, sent by the Query Loop editor as the `flotilleManifest` REST parameter.
	 *
	 * @param array<string,mixed> $args    Query arguments.
	 * @param \WP_REST_Request    $request Request.
	 * @return array<string,mixed>
	 */
	public static function rest_query( $args, $request ) {
		$raw = $request->get_param( self::KEY );
		if ( empty( $raw ) ) {
			return $args;
		}
		if ( is_string( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		$filters = self::sanitize( $raw );
		if ( empty( $filters['facets'] ) && ! $filters['featuredOnly'] ) {
			return $args;
		}

		$types = array();
		foreach ( (array) $request->get_param( Post_Types::TAXONOMY ) as $term_id ) {
			$term = get_term( (int) $term_id, Post_Types::TAXONOMY );
			if ( $term instanceof \WP_Term ) {
				$types[] = $term->slug;
			}
		}

		return self::apply( (array) $args, $filters, $types );
	}

	/**
	 * Register `GET /flotille-manifest/v1/facets`.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			Rest::REST_NAMESPACE,
			'/facets',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get_facets' ),
				'permission_callback' => array( Rest::class, 'can_edit_entries' ),
				'args'                => array(
					'types' => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'string' ),
						'default' => array(),
					),
				),
			)
		);
	}

	/**
	 * The filterable fields of some types, with the values their published entries use (as a flat, indented list).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function get_facets( \WP_REST_Request $request ): \WP_REST_Response {
		$types = array_values( array_intersect( array_map( 'sanitize_key', (array) $request->get_param( 'types' ) ), array_keys( Schema::types() ) ) );
		$types = ! empty( $types ) ? $types : array_keys( Schema::types() );

		$schema = Format::facet_schema( $types );
		$vocab  = Facet_Index::vocab( $types );
		$groups = Format::facet_groups( $vocab, $schema['select_opts'] );

		$out = array();
		foreach ( $groups as $key => $nodes ) {
			$options = array();
			self::flatten( (array) $nodes, $options, 0 );
			$out[] = array(
				'key'     => (string) $key,
				'label'   => (string) ( $schema['labels'][ $key ] ?? $key ),
				'options' => $options,
			);
		}

		return rest_ensure_response( array( 'facets' => $out ) );
	}

	/**
	 * Flatten a facet tree into `{ value, label, depth, selectable }` rows.
	 *
	 * @param array<int,array<mixed>> $nodes Nodes (`value`, `label`, `has_own`, `children`).
	 * @param array<int,array<mixed>> $out   Output rows.
	 * @param int                     $depth Depth.
	 * @return void
	 */
	private static function flatten( array $nodes, array &$out, int $depth ): void {
		foreach ( $nodes as $node ) {
			$out[] = array(
				'value'      => (string) ( $node['value'] ?? '' ),
				'label'      => (string) ( $node['label'] ?? '' ),
				'depth'      => $depth,
				'selectable' => ! empty( $node['has_own'] ) || empty( $node['children'] ),
			);
			if ( ! empty( $node['children'] ) ) {
				self::flatten( (array) $node['children'], $out, $depth + 1 );
			}
		}
	}
}

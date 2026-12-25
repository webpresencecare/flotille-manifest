<?php
/**
 * Registers the plugin's blocks from their build output.
 *
 * Every block in build/blocks/ (list, list-map, filters, entry-card, map,
 * related, fields, repeater, claim, my-listings), plus the "Directory
 * entries" Query Loop variation.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block registration.
 */
class Blocks {

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_variations' ) );
		add_filter( 'query_loop_block_query_vars', array( __CLASS__, 'filter_query_loop_vars' ) );
		// Priority 9 — strictly before core's own
		// block_core_query_disable_enhanced_pagination() (priority 10), so a
		// forced `true` here is still in place when core checks it (and core
		// can still legitimately turn it back off if an inner block genuinely
		// lacks interactivity support).
		add_filter( 'render_block_data', array( __CLASS__, 'force_enhanced_pagination' ), 9 );
	}

	/**
	 * Force `enhancedPagination` on for any `core/query` Loop targeting our
	 * CPT, regardless of when/how it was inserted.
	 *
	 * Why: `src/variations/index.js` defaulting
	 * `enhancedPagination: true` only affects a *new* block inserted from the
	 * "Directory entries" variation — it does nothing for a Query Loop
	 * already saved into a page's `post_content` before this default existed.
	 * Without
	 * enhanced pagination active, core never sets up the Interactivity Router
	 * region on the Query block at all, so `flotille-manifest/filters`' requery
	 * navigate() has nothing to morph into: the visitor is silently left with
	 * only the old, page-scoped optimistic client-side hide/show — which is
	 * exactly the bug this whole feature exists to fix — and pagination links
	 * become plain full-page-reload `<a href>`s, silently discarding all
	 * client filter state on click. Forcing this here fixes every existing
	 * and future page carrying our CPT in a Query Loop, no content edits
	 * needed. An explicit `false` already set on the block is respected
	 * (only an *absent* key is forced to `true`).
	 *
	 * @param array<string,mixed> $parsed_block A block, as returned by `parse_blocks()`.
	 * @return array<string,mixed>
	 */
	public static function force_enhanced_pagination( array $parsed_block ): array {
		if ( 'core/query' !== ( $parsed_block['blockName'] ?? '' ) ) {
			return $parsed_block;
		}

		if ( ( $parsed_block['attrs']['query']['postType'] ?? '' ) !== Post_Types::POST_TYPE ) {
			return $parsed_block;
		}

		if ( ! array_key_exists( 'enhancedPagination', $parsed_block['attrs'] ) ) {
			$parsed_block['attrs']['enhancedPagination'] = true;
		}

		return $parsed_block;
	}

	/**
	 * Narrow a `core/query` Loop's own query by the request's search/type/
	 * facet filters (the composable `flotille-manifest/filters` +
	 * `flotille-manifest/entry-card` stack) — the same requery mechanism
	 * `Post_Types::archive_query()` applies to the `inherit:true` archive
	 * templates. Only touches Query Loops whose own `postType` is our CPT;
	 * every other Query Loop on the page is untouched.
	 *
	 * @param array<string,mixed> $query WP_Query args built from the block.
	 * @return array<string,mixed>
	 */
	public static function filter_query_loop_vars( array $query ): array {
		if ( ( $query['post_type'] ?? '' ) !== Post_Types::POST_TYPE ) {
			return $query;
		}

		$filters = Post_Types::filters_from_request();
		if ( '' === $filters['search'] && empty( $filters['types'] ) && empty( $filters['facets'] ) ) {
			return $query;
		}

		// The block's own already-configured type scope, if it has one (a
		// `flotille_manifest_type` taxQuery clause added via the Query Loop's own
		// "Taxonomy" filter UI) — by this point in core's own
		// build_query_vars_from_query_block(), `tax_query` clauses carry term
		// IDs, not slugs.
		$base_types = array();
		foreach ( (array) ( $query['tax_query'] ?? array() ) as $clause ) {
			if ( Post_Types::TAXONOMY !== ( $clause['taxonomy'] ?? '' ) ) {
				continue;
			}
			foreach ( (array) ( $clause['terms'] ?? array() ) as $term_id ) {
				$term = get_term( (int) $term_id, Post_Types::TAXONOMY );
				if ( $term instanceof \WP_Term ) {
					$base_types[] = $term->slug;
				}
			}
		}
		if ( empty( $base_types ) ) {
			$base_types = array_keys( Schema::types() );
		}

		$types = ! empty( $filters['types'] )
			? array_values( array_intersect( $base_types, $filters['types'] ) )
			: $base_types;

		if ( empty( $types ) ) {
			$query['post__in'] = array( 0 );
			return $query;
		}

		if ( ! empty( $filters['types'] ) ) {
			$query['tax_query'][] = array(
				'taxonomy' => Post_Types::TAXONOMY,
				'field'    => 'slug',
				'terms'    => $types,
			);
		}

		$ids = Post_Types::matching_entry_ids( $types, $filters['search'], $filters['facets'] );
		if ( null !== $ids ) {
			$existing_in = array_map( 'intval', (array) ( $query['post__in'] ?? array() ) );
			if ( ! empty( $existing_in ) ) {
				$ids = ! empty( $ids ) ? array_values( array_intersect( $existing_in, $ids ) ) : array();
			}
			$query['post__in'] = ! empty( $ids ) ? $ids : array( 0 );
		}

		return $query;
	}

	/**
	 * Load the `core/query` "Directory entries" variation into every block
	 * editor (it can be used on any page or template).
	 *
	 * @return void
	 */
	public static function enqueue_variations(): void {
		$asset_path = FLOTILLE_MANIFEST_PATH . 'build/directory/variations.asset.php';
		if ( ! file_exists( $asset_path ) || ! file_exists( FLOTILLE_MANIFEST_PATH . 'build/directory/variations.js' ) ) {
			return;
		}

		$asset = include $asset_path;

		wp_enqueue_script(
			'flotille-manifest-variations',
			plugins_url( 'build/directory/variations.js', FLOTILLE_MANIFEST_FILE ),
			$asset['dependencies'],
			$asset['version'],
			true
		);

		wp_set_script_translations( 'flotille-manifest-variations', 'flotille-manifest', FLOTILLE_MANIFEST_PATH . 'languages' );
	}
}

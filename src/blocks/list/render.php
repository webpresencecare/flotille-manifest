<?php
/**
 * Server render for `flotille-manifest/list`.
 *
 * Renders every matching published entry once, server-side, then the
 * Interactivity API (`view.js`) shows/hides cards as the visitor searches,
 * picks type chips or ticks field facets. Must **echo** (core buffers it).
 *
 * @package Flotille\Manifest\Directory
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Inner content (unused).
 * @var WP_Block $block      Block instance.
 */

declare( strict_types=1 );

use Flotille\Manifest\Directory\Schema;
use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Levels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_types = Post_Types::resolve_block_type_scope( $attributes );
if ( empty( $flotille_manifest_types ) ) {
	return;
}

$flotille_manifest_columns   = max( 1, min( 6, (int) ( $attributes['columns'] ?? 3 ) ) );
$flotille_manifest_max       = max( 1, min( 500, (int) ( $attributes['maxEntries'] ?? 100 ) ) );
$flotille_manifest_show_img  = ! isset( $attributes['showImage'] ) || ! empty( $attributes['showImage'] );
$flotille_manifest_show_type = ! isset( $attributes['showType'] ) || ! empty( $attributes['showType'] );
$flotille_manifest_show_exc  = ! empty( $attributes['showExcerpt'] );
// A schema field shown on the card instead of (or alongside) the type badge
// — e.g. a person's `bio`, a company's `tagline`. Same key is looked up on
// every type in scope; a type without that field just shows nothing.
$flotille_manifest_desc_key  = isset( $attributes['descriptionField'] ) ? sanitize_key( (string) $attributes['descriptionField'] ) : '';
$flotille_manifest_orderby   = in_array( $attributes['orderby'] ?? 'title', array( 'title', 'date', 'menu_order' ), true ) ? $attributes['orderby'] : 'title';
$flotille_manifest_order     = 'desc' === strtolower( (string) ( $attributes['order'] ?? 'asc' ) ) ? 'DESC' : 'ASC';
$flotille_manifest_search_on = ! isset( $attributes['enableSearch'] ) || ! empty( $attributes['enableSearch'] );
$flotille_manifest_types_on  = ( ! isset( $attributes['enableTypeFilter'] ) || ! empty( $attributes['enableTypeFilter'] ) ) && count( $flotille_manifest_types ) > 1;
$flotille_manifest_facets_on = ! isset( $attributes['enableFacets'] ) || ! empty( $attributes['enableFacets'] );

// Search/type/facet filters from the URL (the query-var + Interactivity
// Router requery mechanism — see class-post-types.php's
// filters_from_request()/matching_entry_ids()) — narrows the card query
// below via `post__in`, so filtering covers the FULL matching set, not just
// whatever fits under `maxEntries`. Never widens past this block's own
// configured `$flotille_manifest_types` scope.
$flotille_manifest_filters      = Post_Types::filters_from_request();
$flotille_manifest_effect_types = ! empty( $flotille_manifest_filters['types'] )
	? array_values( array_intersect( $flotille_manifest_types, $flotille_manifest_filters['types'] ) )
	: $flotille_manifest_types;

/**
 * Facet schema — shared with `flotille-manifest/filters` ({@see Format::facet_schema()}
 * and friends) so the two blocks facet identically.
 */
$flotille_manifest_facet_schema = \Flotille\Manifest\Directory\Format::facet_schema( $flotille_manifest_types );
$flotille_manifest_labels       = $flotille_manifest_facet_schema['labels'];
$flotille_manifest_select_opts  = $flotille_manifest_facet_schema['select_opts'];

// Vocabulary over the block's own static scope (unaffected by the current request filters: the available facet
// OPTIONS don't shrink as you narrow, only the results do), from the facet index: every value, read once until an
// entry changes.
$flotille_manifest_vocab = \Flotille\Manifest\Directory\Facet_Index::vocab( $flotille_manifest_types );

// Total entries in the block's own (unfiltered) scope — if it fits under
// `maxEntries` already, every entry is always on the page and the client's
// existing instant optimistic filtering alone is already 100% correct;
// no need to ever requery the server for this block instance.
$flotille_manifest_total_in_scope = count( \Flotille\Manifest\Directory\Facet_Index::ids( $flotille_manifest_types ) );
$flotille_manifest_requery_needed = $flotille_manifest_total_in_scope > $flotille_manifest_max;

$flotille_manifest_card_args = array(
	'post_type'              => Post_Types::POST_TYPE,
	'post_status'            => 'publish',
	'posts_per_page'         => $flotille_manifest_max,
	'orderby'                => $flotille_manifest_orderby,
	'order'                  => $flotille_manifest_order,
	'no_found_rows'          => true,
	'update_post_term_cache' => true,
	Levels::QUERY_VAR        => true,
	// Featured entries first.
		'tax_query'          => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded list.
			array(
				'taxonomy' => Post_Types::TAXONOMY,
				'field'    => 'slug',
				'terms'    => $flotille_manifest_effect_types,
			),
		),
);

$flotille_manifest_matching_ids = Post_Types::matching_entry_ids( $flotille_manifest_effect_types, $flotille_manifest_filters['search'], $flotille_manifest_filters['facets'] );
if ( null !== $flotille_manifest_matching_ids ) {
	$flotille_manifest_card_args['post__in'] = ! empty( $flotille_manifest_matching_ids ) ? $flotille_manifest_matching_ids : array( 0 );
}

$flotille_manifest_query = new WP_Query( $flotille_manifest_card_args );

if ( ! $flotille_manifest_query->have_posts() ) {
	return;
}

$flotille_manifest_cards         = array();
$flotille_manifest_ignored_vocab = array();
// Card facet tags feed nothing here — vocab was already built above, uncapped.

foreach ( $flotille_manifest_query->posts as $flotille_manifest_post ) {
	$flotille_manifest_type   = Post_Types::entry_type( $flotille_manifest_post->ID );
	$flotille_manifest_ifacet = \Flotille\Manifest\Directory\Format::entry_facets(
		$flotille_manifest_post->ID,
		$flotille_manifest_type,
		$flotille_manifest_facet_schema['filterable'][ $flotille_manifest_type ] ?? array(),
		$flotille_manifest_select_opts,
		$flotille_manifest_ignored_vocab
	);

	$flotille_manifest_description = '';
	if ( '' !== $flotille_manifest_desc_key ) {
		foreach ( Schema::fields( $flotille_manifest_type ) as $flotille_manifest_desc_field ) {
			if ( $flotille_manifest_desc_field['key'] === $flotille_manifest_desc_key ) {
				$flotille_manifest_desc_raw    = get_post_meta( $flotille_manifest_post->ID, Schema::meta_key( $flotille_manifest_type, $flotille_manifest_desc_key ), true );
				$flotille_manifest_description = wp_trim_words( \Flotille\Manifest\Directory\Format::value( $flotille_manifest_desc_raw, $flotille_manifest_desc_field, $flotille_manifest_type ), 25 );
				break;
			}
		}
	}

	$flotille_manifest_cards[] = array(
		'post'        => $flotille_manifest_post,
		'type'        => $flotille_manifest_type,
		'facets'      => $flotille_manifest_ifacet,
		'description' => $flotille_manifest_description,
	);
}//end foreach

$flotille_manifest_groups = \Flotille\Manifest\Directory\Format::facet_groups( $flotille_manifest_vocab, $flotille_manifest_select_opts );

$flotille_manifest_type_labels = array();
foreach ( $flotille_manifest_types as $flotille_manifest_t ) {
	$flotille_manifest_type_labels[ $flotille_manifest_t ] = (string) ( Schema::type( $flotille_manifest_t )['label'] ?? $flotille_manifest_t );
}

$flotille_manifest_wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'flotille-manifest-list',
		'style' => '--flotille-manifest-list-columns:' . $flotille_manifest_columns . ';',
	)
);
// query/types/facets live in Interactivity *state* (shared, global to the
// namespace, see src/directory/shared/list-store.js), not per-element context: only
// `requeryNeeded` (this instance's own display cap vs. total-in-scope) is
// genuinely per-block, so it's the one thing this root carries in context.
$flotille_manifest_router_region = Post_Types::next_router_region_id( 'flotille-manifest-list' );
?>
<div
	<?php echo $flotille_manifest_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>
	data-wp-interactive="flotille-manifest/list"
	data-wp-router-region="<?php echo esc_attr( $flotille_manifest_router_region ); ?>"
	data-wp-key="<?php echo esc_attr( $flotille_manifest_router_region ); ?>"
	<?php echo wp_interactivity_data_wp_context( array( 'requeryNeeded' => $flotille_manifest_requery_needed ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper escapes. ?>
	data-wp-on-document--click="actions.closeFacetPanels"
	data-wp-on-document--keydown="actions.closeFacetPanelsOnEscape"
>
	<div class="flotille-manifest-list__controls">
		<?php if ( $flotille_manifest_search_on ) : ?>
			<input
				type="search"
				class="flotille-manifest-list__search"
				placeholder="<?php esc_attr_e( 'Search…', 'flotille-manifest' ); ?>"
				aria-label="<?php esc_attr_e( 'Search entries', 'flotille-manifest' ); ?>"
				data-wp-on--input="actions.setQuery"
				data-wp-bind--value="callbacks.queryValue"
			/>
		<?php endif; ?>

		<?php if ( $flotille_manifest_types_on ) : ?>
			<div class="flotille-manifest-list__chips" role="group" aria-label="<?php esc_attr_e( 'Filter by type', 'flotille-manifest' ); ?>">
				<?php foreach ( $flotille_manifest_type_labels as $flotille_manifest_slug => $flotille_manifest_label ) : ?>
					<button
						type="button"
						class="flotille-manifest-list__chip"
						<?php echo wp_interactivity_data_wp_context( array( 'chipType' => $flotille_manifest_slug ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper escapes. ?>
						data-wp-on--click="actions.toggleType"
						data-wp-class--is-active="callbacks.chipActive"
					><?php echo esc_html( $flotille_manifest_label ); ?></button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<?php if ( $flotille_manifest_facets_on && ! empty( $flotille_manifest_vocab ) ) : ?>
			<?php foreach ( $flotille_manifest_groups as $flotille_manifest_key => $flotille_manifest_group_entries ) : ?>
				<?php $flotille_manifest_facet_id = 'flotille-manifest-facet-' . $flotille_manifest_key . '-' . (string) wp_unique_id(); ?>
				<div
					class="flotille-manifest-list__facet"
					<?php echo wp_interactivity_data_wp_context( array( 'facetKey' => $flotille_manifest_key ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper escapes. ?>
				>
					<?php
					/**
					 * A closed toggle button that opens a checkbox tree
					 * (not a `<select>`: that can't offer several values at
					 * once, and a hierarchical parent like "Plugin" could
					 * only be a non-clickable `<optgroup>` label). A parent whose own value
					 * has no entries (`has_own` false, e.g. "Media" while
					 * nothing has literally `subtype=media`) renders as a
					 * plain group label, not a checkbox that would always
					 * filter to zero results.
					 */
					?>
					<button
						type="button"
						id="<?php echo esc_attr( $flotille_manifest_facet_id ); ?>"
						class="flotille-manifest-list__facet-toggle"
						aria-haspopup="true"
						data-wp-on--click="actions.toggleFacetPanel"
						data-wp-bind--aria-expanded="callbacks.facetPanelOpen"
					>
						<?php echo esc_html( $flotille_manifest_labels[ $flotille_manifest_key ] ?? $flotille_manifest_key ); ?>
						<span
							class="flotille-manifest-list__facet-count"
							data-wp-text="callbacks.facetCount"
							data-wp-class--is-visible="callbacks.facetCountVisible"
						>0</span>
					</button>
					<div
						class="flotille-manifest-list__facet-panel"
						role="group"
						aria-labelledby="<?php echo esc_attr( $flotille_manifest_facet_id ); ?>"
						data-wp-class--is-open="callbacks.facetPanelOpen"
					>
						<?php \Flotille\Manifest\Directory\Format::render_facet_nodes( $flotille_manifest_group_entries, $flotille_manifest_key ); ?>
					</div>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>

		<?php if ( $flotille_manifest_search_on || $flotille_manifest_types_on || ( $flotille_manifest_facets_on && ! empty( $flotille_manifest_vocab ) ) ) : ?>
			<button type="button" class="flotille-manifest-list__clear" data-wp-on--click="actions.clearAll">
				<?php esc_html_e( 'Clear filters', 'flotille-manifest' ); ?>
			</button>
		<?php endif; ?>
	</div>

	<ul class="flotille-manifest-list__grid">
		<?php foreach ( $flotille_manifest_cards as $flotille_manifest_card ) : ?>
			<?php
			$flotille_manifest_post = $flotille_manifest_card['post'];
			$flotille_manifest_item = array(
				'item' => array(
					'title'  => html_entity_decode( get_the_title( $flotille_manifest_post ), ENT_QUOTES ),
					'type'   => $flotille_manifest_card['type'],
					'facets' => (object) $flotille_manifest_card['facets'],
				),
			);
			?>
			<li
				class="flotille-manifest-list__item<?php echo Levels::is_featured( (int) $flotille_manifest_post->ID ) ? ' is-featured' : ''; ?>"
				<?php echo wp_interactivity_data_wp_context( $flotille_manifest_item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper escapes. ?>
				data-wp-bind--hidden="callbacks.itemHidden"
			>
				<a class="flotille-manifest-list__link" href="<?php echo esc_url( (string) get_permalink( $flotille_manifest_post ) ); ?>">
					<?php if ( $flotille_manifest_show_img && has_post_thumbnail( $flotille_manifest_post ) ) : ?>
						<span class="flotille-manifest-list__media">
							<?php
							echo get_the_post_thumbnail( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core markup.
								$flotille_manifest_post,
								'medium',
								array(
									'loading' => 'lazy',
									'alt'     => '',
								)
							);
							?>
						</span>
					<?php endif; ?>
					<span class="flotille-manifest-list__title"><?php echo esc_html( get_the_title( $flotille_manifest_post ) ); ?></span>
					<?php if ( $flotille_manifest_show_type ) : ?>
						<span class="flotille-manifest-list__badge"><?php echo esc_html( $flotille_manifest_type_labels[ $flotille_manifest_card['type'] ] ?? $flotille_manifest_card['type'] ); ?></span>
					<?php endif; ?>
				</a>
				<?php if ( '' !== $flotille_manifest_card['description'] ) : ?>
					<p class="flotille-manifest-list__description"><?php echo esc_html( $flotille_manifest_card['description'] ); ?></p>
				<?php elseif ( $flotille_manifest_show_exc && has_excerpt( $flotille_manifest_post ) ) : ?>
					<p class="flotille-manifest-list__excerpt"><?php echo esc_html( get_the_excerpt( $flotille_manifest_post ) ); ?></p>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
<?php
wp_reset_postdata();

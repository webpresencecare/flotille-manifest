<?php
/**
 * Server render for `flotille-manifest/filters` — standalone search/type/facet
 * controls for a directory Query Loop, decoupled from `flotille-manifest/list`'s
 * fixed grid so the entries themselves can be designed as ordinary
 * `core/post-template` blocks (title, image, a bound field, whatever the
 * user composes) instead of a one-size card layout.
 *
 * Filters entries via the SAME Interactivity `state` (not per-element
 * context) as `flotille-manifest/entry-card` (see `src/directory/shared/list-store.js`),
 * so the two work together despite being separate, sibling top-level
 * interactive regions on the page, not nested inside one shared block.
 *
 * Must **echo** (core buffers it).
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
use Flotille\Manifest\Directory\Format;
use Flotille\Manifest\Directory\Facet_Index;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_types = Post_Types::resolve_block_type_scope( $attributes );
if ( empty( $flotille_manifest_types ) ) {
	return;
}

$flotille_manifest_search_on = ! isset( $attributes['enableSearch'] ) || ! empty( $attributes['enableSearch'] );
$flotille_manifest_types_on  = ( ! isset( $attributes['enableTypeFilter'] ) || ! empty( $attributes['enableTypeFilter'] ) ) && count( $flotille_manifest_types ) > 1;
$flotille_manifest_facets_on = ! isset( $attributes['enableFacets'] ) || ! empty( $attributes['enableFacets'] );

$flotille_manifest_type_labels = array();
foreach ( $flotille_manifest_types as $flotille_manifest_t ) {
	$flotille_manifest_type_labels[ $flotille_manifest_t ] = (string) ( Schema::type( $flotille_manifest_t )['label'] ?? $flotille_manifest_t );
}

/**
 * The facet vocabulary is built from the same scope of entries the
 * accompanying Query Loop shows — same helper `flotille-manifest/list` uses, so
 * the two facet identically.
 */
$flotille_manifest_groups = array();
$flotille_manifest_labels = array();
if ( $flotille_manifest_facets_on ) {
	// Every real facet value, from the facet index (read once until an entry changes, whatever the directory's size).
	$flotille_manifest_facet_schema = Format::facet_schema( $flotille_manifest_types );
	$flotille_manifest_labels       = $flotille_manifest_facet_schema['labels'];
	$flotille_manifest_select_opts  = $flotille_manifest_facet_schema['select_opts'];
	$flotille_manifest_vocab        = Facet_Index::vocab( $flotille_manifest_types );

	$flotille_manifest_groups = Format::facet_groups( $flotille_manifest_vocab, $flotille_manifest_select_opts );
}//end if

if ( ! $flotille_manifest_search_on && ! $flotille_manifest_types_on && empty( $flotille_manifest_groups ) ) {
	return;
}

$flotille_manifest_wrapper = get_block_wrapper_attributes( array( 'class' => 'flotille-manifest-list flotille-manifest-filters' ) );
?>
<div
	<?php echo $flotille_manifest_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>
	data-wp-interactive="flotille-manifest/list"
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

		<?php if ( $flotille_manifest_facets_on && ! empty( $flotille_manifest_groups ) ) : ?>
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
						<?php Format::render_facet_nodes( $flotille_manifest_group_entries, $flotille_manifest_key ); ?>
					</div>
				</div>
			<?php endforeach; ?>
		<?php endif; ?>

		<button type="button" class="flotille-manifest-list__clear" data-wp-on--click="actions.clearAll">
			<?php esc_html_e( 'Clear filters', 'flotille-manifest' ); ?>
		</button>
	</div>
</div>

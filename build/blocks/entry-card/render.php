<?php
/**
 * Server render for `flotille-manifest/entry-card` — wraps one directory entry
 * inside a Query Loop's `core/post-template` so it responds to a
 * `flotille-manifest/filters` block, without dictating what the card itself
 * looks like: `$content` (the entry's own inner blocks — title, image, a
 * bound field, whatever's been composed) is rendered as-is inside.
 *
 * Filters via the SAME shared Interactivity `state` as `flotille-manifest/
 * filters` (see `src/directory/shared/list-store.js`): this card is its own
 * top-level interactive region (a sibling of the filters block in the DOM,
 * not nested under it: a Query Loop and the filters controls are separate
 * blocks), but state is shared across the whole namespace regardless of
 * DOM position, unlike per-element context.
 *
 * Core `require`s this file inside its own output buffer, so it must
 * **echo**; an early `return` just aborts rendering.
 *
 * @package Flotille\Manifest\Directory
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    The entry's own inner blocks, already rendered.
 * @var WP_Block $block      Block instance.
 */

declare( strict_types=1 );

use Flotille\Manifest\Directory\Post_Types;
use Flotille\Manifest\Directory\Format;
use Flotille\Manifest\Directory\Levels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $flotille_manifest_post_id || get_post_type( $flotille_manifest_post_id ) !== Post_Types::POST_TYPE ) {
	// Not a directory entry (e.g. previewed outside a matching Query Loop)
	// — still show the composed inner blocks, just without the filtering
	// wrapper around them.
	echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- inner blocks' own rendered, already-escaped markup.
	return;
}

$flotille_manifest_type = Post_Types::entry_type( $flotille_manifest_post_id );

$flotille_manifest_facets = array();
if ( '' !== $flotille_manifest_type ) {
	$flotille_manifest_facet_schema = Format::facet_schema( array( $flotille_manifest_type ) );
	$flotille_manifest_vocab        = array();
	$flotille_manifest_facets       = Format::entry_facets(
		$flotille_manifest_post_id,
		$flotille_manifest_type,
		$flotille_manifest_facet_schema['filterable'][ $flotille_manifest_type ] ?? array(),
		$flotille_manifest_facet_schema['select_opts'],
		$flotille_manifest_vocab
	);
}

$flotille_manifest_wrapper = get_block_wrapper_attributes( array( 'class' => 'flotille-manifest-list__item flotille-manifest-entry-card' . ( Levels::is_featured( (int) $flotille_manifest_post_id ) ? ' is-featured' : '' ) ) );
$flotille_manifest_context = wp_interactivity_data_wp_context(
	array(
		'item' => array(
			'title'  => html_entity_decode( get_the_title( $flotille_manifest_post_id ), ENT_QUOTES ),
			'type'   => $flotille_manifest_type,
			'facets' => (object) $flotille_manifest_facets,
		),
	)
);
?>
<div
	<?php echo $flotille_manifest_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>
	data-wp-interactive="flotille-manifest/list"
	<?php echo $flotille_manifest_context; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper output is safe. ?>
	data-wp-bind--hidden="callbacks.itemHidden"
>
	<?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- inner blocks' own rendered, already-escaped markup. ?>
</div>
<?php

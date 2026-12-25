<?php
/**
 * Server render for `flotille-manifest/repeater` — one `group` field of the current
 * entry, as a table (default) or a list of rows.
 *
 * Core wraps this in its own output buffer, so echo; an early `return` aborts.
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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_rep_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $flotille_manifest_rep_post_id || get_post_type( $flotille_manifest_rep_post_id ) !== Post_Types::POST_TYPE ) {
	return;
}

$flotille_manifest_rep_type = Post_Types::entry_type( $flotille_manifest_rep_post_id );
if ( '' === $flotille_manifest_rep_type ) {
	return;
}

$flotille_manifest_rep_key   = isset( $attributes['field'] ) ? sanitize_key( (string) $attributes['field'] ) : '';
$flotille_manifest_rep_field = '' !== $flotille_manifest_rep_key ? Schema::field( $flotille_manifest_rep_type, $flotille_manifest_rep_key ) : null;
if ( ! $flotille_manifest_rep_field || 'group' !== ( $flotille_manifest_rep_field['type'] ?? '' ) ) {
	return;
}
if ( ! Format::field_visible( $flotille_manifest_rep_field, $flotille_manifest_rep_type, $flotille_manifest_rep_post_id ) ) {
	return;
}

$flotille_manifest_rep_raw  = get_post_meta( $flotille_manifest_rep_post_id, Schema::meta_key( $flotille_manifest_rep_type, $flotille_manifest_rep_key ), true );
$flotille_manifest_rep_rows = Format::group_rows( $flotille_manifest_rep_raw, $flotille_manifest_rep_field );
if ( empty( $flotille_manifest_rep_rows ) ) {
	return;
}

// Which sub-fields to show, in order. Empty `columns` → all.
$flotille_manifest_rep_want = array_filter( array_map( 'sanitize_key', (array) ( $attributes['columns'] ?? array() ) ) );
$flotille_manifest_rep_subs = array();
foreach ( (array) ( $flotille_manifest_rep_field['subfields'] ?? array() ) as $flotille_manifest_rep_sub ) {
	if ( empty( $flotille_manifest_rep_want ) || in_array( $flotille_manifest_rep_sub['key'], $flotille_manifest_rep_want, true ) ) {
		$flotille_manifest_rep_subs[ $flotille_manifest_rep_sub['key'] ] = $flotille_manifest_rep_sub;
	}
}
if ( ! empty( $flotille_manifest_rep_want ) ) {
	// Honour the requested column order.
	$flotille_manifest_rep_ordered = array();
	foreach ( $flotille_manifest_rep_want as $flotille_manifest_rep_ck ) {
		if ( isset( $flotille_manifest_rep_subs[ $flotille_manifest_rep_ck ] ) ) {
			$flotille_manifest_rep_ordered[ $flotille_manifest_rep_ck ] = $flotille_manifest_rep_subs[ $flotille_manifest_rep_ck ];
		}
	}
	$flotille_manifest_rep_subs = $flotille_manifest_rep_ordered;
}
if ( empty( $flotille_manifest_rep_subs ) ) {
	return;
}

// Drop rows that are empty across the shown columns.
$flotille_manifest_rep_rows = array_values(
	array_filter(
		$flotille_manifest_rep_rows,
		static function ( $flotille_manifest_rep_row ) use ( $flotille_manifest_rep_subs ) {
			foreach ( array_keys( $flotille_manifest_rep_subs ) as $flotille_manifest_rep_ck ) {
				if ( '' !== (string) ( $flotille_manifest_rep_row[ $flotille_manifest_rep_ck ] ?? '' ) ) {
					return true;
				}
			}
			return false;
		}
	)
);
if ( empty( $flotille_manifest_rep_rows ) ) {
	return;
}

$flotille_manifest_rep_layout  = 'list' === ( $attributes['layout'] ?? 'table' ) ? 'list' : 'table';
$flotille_manifest_rep_header  = ! isset( $attributes['showHeader'] ) || ! empty( $attributes['showHeader'] );
$flotille_manifest_rep_labels  = ! isset( $attributes['showLabels'] ) || ! empty( $attributes['showLabels'] );
$flotille_manifest_rep_heading = isset( $attributes['headingText'] ) ? trim( (string) $attributes['headingText'] ) : '';
$flotille_manifest_rep_level   = max( 2, min( 6, (int) ( $attributes['headingLevel'] ?? 3 ) ) );

if ( '' === $flotille_manifest_rep_heading ) {
	$flotille_manifest_rep_heading = (string) $flotille_manifest_rep_field['label'];
}

$flotille_manifest_rep_wrapper = get_block_wrapper_attributes(
	array( 'class' => 'flotille-manifest-repeater is-layout-' . $flotille_manifest_rep_layout )
);
?>
<div <?php echo $flotille_manifest_rep_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>>
	<?php if ( '' !== $flotille_manifest_rep_heading ) : ?>
		<?php printf( '<h%1$d class="flotille-manifest-repeater__heading">%2$s</h%1$d>', (int) $flotille_manifest_rep_level, esc_html( $flotille_manifest_rep_heading ) ); ?>
	<?php endif; ?>

	<?php if ( 'table' === $flotille_manifest_rep_layout ) : ?>
		<table class="flotille-manifest-repeater__table">
			<?php if ( $flotille_manifest_rep_header ) : ?>
				<thead>
					<tr>
						<?php foreach ( $flotille_manifest_rep_subs as $flotille_manifest_rep_sub ) : ?>
							<th><?php echo esc_html( (string) $flotille_manifest_rep_sub['label'] ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
			<?php endif; ?>
			<tbody>
				<?php foreach ( $flotille_manifest_rep_rows as $flotille_manifest_rep_row ) : ?>
					<tr>
						<?php foreach ( $flotille_manifest_rep_subs as $flotille_manifest_rep_ck => $flotille_manifest_rep_sub ) : ?>
							<td><?php echo esc_html( (string) ( $flotille_manifest_rep_row[ $flotille_manifest_rep_ck ] ?? '' ) ); ?></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<ul class="flotille-manifest-repeater__list">
			<?php foreach ( $flotille_manifest_rep_rows as $flotille_manifest_rep_row ) : ?>
				<li class="flotille-manifest-repeater__item">
					<?php foreach ( $flotille_manifest_rep_subs as $flotille_manifest_rep_ck => $flotille_manifest_rep_sub ) : ?>
						<?php $flotille_manifest_rep_cell = (string) ( $flotille_manifest_rep_row[ $flotille_manifest_rep_ck ] ?? '' ); ?>
						<?php if ( '' !== $flotille_manifest_rep_cell ) : ?>
							<span class="flotille-manifest-repeater__cell">
								<?php if ( $flotille_manifest_rep_labels ) : ?>
									<span class="flotille-manifest-repeater__cell-label"><?php echo esc_html( (string) $flotille_manifest_rep_sub['label'] ); ?>:</span>
								<?php endif; ?>
								<?php echo esc_html( $flotille_manifest_rep_cell ); ?>
							</span>
						<?php endif; ?>
					<?php endforeach; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>
<?php

<?php
/**
 * Server render for `flotille-manifest/map` — the current entry's address on a map.
 *
 * With "Maps: Load at once", the baseline is an OpenStreetMap embed iframe
 * (real interactive map + marker, zero JavaScript of ours, no API key, works
 * with JS disabled). When JS *is* available, `view.js` hydrates it into a full
 * Leaflet map (custom marker, scroll/pinch zoom) via the Interactivity API.
 * With "Load after a click" (the default), a box says where the map comes from
 * and offers "Show the map"; nothing is loaded from the map service before.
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
use Flotille\Manifest\Directory\Address;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$flotille_manifest_post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
if ( ! $flotille_manifest_post_id || get_post_type( $flotille_manifest_post_id ) !== Post_Types::POST_TYPE ) {
	return;
}

$flotille_manifest_type = Post_Types::entry_type( $flotille_manifest_post_id );
if ( '' === $flotille_manifest_type ) {
	return;
}

// Which address field: the attribute, else the type's first address field.
$flotille_manifest_field_key = isset( $attributes['fieldKey'] ) ? sanitize_key( (string) $attributes['fieldKey'] ) : '';
if ( '' === $flotille_manifest_field_key ) {
	foreach ( Schema::fields( $flotille_manifest_type ) as $flotille_manifest_f ) {
		if ( 'address' === ( $flotille_manifest_f['type'] ?? '' ) ) {
			$flotille_manifest_field_key = (string) $flotille_manifest_f['key'];
			break;
		}
	}
}
if ( '' === $flotille_manifest_field_key ) {
	return;
}

$flotille_manifest_address = Address::sanitize(
	get_post_meta( $flotille_manifest_post_id, Schema::meta_key( $flotille_manifest_type, $flotille_manifest_field_key ), true )
);
$flotille_manifest_coords  = Address::coords( $flotille_manifest_address );
if ( null === $flotille_manifest_coords ) {
	return;
}

list( $flotille_manifest_lat, $flotille_manifest_lng ) = $flotille_manifest_coords;

$flotille_manifest_zoom   = max( 3, min( 19, (int) ( $attributes['zoom'] ?? 15 ) ) );
$flotille_manifest_height = max( 120, min( 900, (int) ( $attributes['height'] ?? 320 ) ) );
$flotille_manifest_link   = ! isset( $attributes['showLink'] ) || ! empty( $attributes['showLink'] );

// A bbox that tightens as the zoom rises.
$flotille_manifest_span    = 0.02 * pow( 2, 14 - $flotille_manifest_zoom );
$flotille_manifest_span    = max( 0.0015, min( 2.0, $flotille_manifest_span ) );
$flotille_manifest_min_lat = $flotille_manifest_lat - $flotille_manifest_span;
$flotille_manifest_max_lat = $flotille_manifest_lat + $flotille_manifest_span;
$flotille_manifest_min_lng = $flotille_manifest_lng - $flotille_manifest_span;
$flotille_manifest_max_lng = $flotille_manifest_lng + $flotille_manifest_span;

$flotille_manifest_embed = add_query_arg(
	array(
		'bbox'   => rawurlencode( "{$flotille_manifest_min_lng},{$flotille_manifest_min_lat},{$flotille_manifest_max_lng},{$flotille_manifest_max_lat}" ),
		'layer'  => 'mapnik',
		'marker' => rawurlencode( "{$flotille_manifest_lat},{$flotille_manifest_lng}" ),
	),
	'https://www.openstreetmap.org/export/embed.html'
);

$flotille_manifest_external = sprintf(
	'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=%3$d/%1$s/%2$s',
	$flotille_manifest_lat,
	$flotille_manifest_lng,
	$flotille_manifest_zoom
);

$flotille_manifest_label = '' !== $flotille_manifest_address['formatted']
	? $flotille_manifest_address['formatted']
	: Address::to_line( $flotille_manifest_address );

$flotille_manifest_title   = $flotille_manifest_label ? $flotille_manifest_label : __( 'Map', 'flotille-manifest' );
$flotille_manifest_wrapper = get_block_wrapper_attributes( array( 'class' => 'flotille-manifest-map' ) );
// With "Maps: Load after a click" (the default) the page holds nothing from the map service: neither the
// OpenStreetMap frame nor the tiles. `view.js` adds the map after the visitor's click (or at once when they asked
// this site to remember it).
$flotille_manifest_context = wp_interactivity_data_wp_context(
	Address::consent_context() + array(
		'embedUrl'    => $flotille_manifest_embed,
		'frameTitle'  => $flotille_manifest_title,
		'lat'         => $flotille_manifest_lat,
		'lng'         => $flotille_manifest_lng,
		'zoom'        => $flotille_manifest_zoom,
		'height'      => $flotille_manifest_height,
		'label'       => $flotille_manifest_label,
		'tileUrl'     => Address::tile_url(),
		'attribution' => Address::tile_attribution(),
		'cssUrl'      => plugins_url( 'build/leaflet/leaflet.css', FLOTILLE_MANIFEST_FILE ),
		'iconBaseUrl' => plugins_url( 'build/leaflet/images/', FLOTILLE_MANIFEST_FILE ),
		// Without this, `view.js` would replace a genuinely
		// working no-JS iframe with a Leaflet map showing CARTO's own
		// "API KEY REQUIRED" watermark tile — HTTP 200, a valid PNG, so
		// nothing ever throws for JS to catch and fall back from on its
		// own. See Address::tiles_ready().
		'tilesReady'  => Address::tiles_ready(),
	)
);
?>
<div
	<?php echo $flotille_manifest_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>
	data-wp-interactive="flotille-manifest/map"
	<?php echo $flotille_manifest_context; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper output is safe. ?>
	data-wp-init="callbacks.init"
>
	<?php if ( Address::load_after_click() ) : ?>
		<?php echo Address::consent_box( $flotille_manifest_height ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
	<?php else : ?>
		<iframe
			class="flotille-manifest-map__frame"
			title="<?php echo esc_attr( $flotille_manifest_title ); ?>"
			src="<?php echo esc_url( $flotille_manifest_embed ); ?>"
			style="width:100%;height:<?php echo (int) $flotille_manifest_height; ?>px;border:0;"
			loading="lazy"
			referrerpolicy="no-referrer-when-downgrade"
		></iframe>
	<?php endif; ?>
	<?php if ( $flotille_manifest_link ) : ?>
		<p class="flotille-manifest-map__link">
			<a href="<?php echo esc_url( $flotille_manifest_external ); ?>" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'View larger map', 'flotille-manifest' ); ?>
			</a>
		</p>
	<?php endif; ?>
</div>
<?php

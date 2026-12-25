<?php
/**
 * Server render for `flotille-manifest/list-map` — one map, a pin per geocoded
 * entry in scope.
 *
 * Baseline (no JS) is a real linked list of the same entries — genuinely
 * useful on its own, not just an empty shell waiting for JavaScript. When
 * `view.js` runs it hydrates a Leaflet map (via the Interactivity API,
 * same shape as `flotille-manifest/map`) with one marker per entry and removes
 * the fallback list; with "Maps: Load after a click" (the default) only after
 * the visitor's click on "Show the map". Must **echo** (core buffers it).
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

$flotille_manifest_types = Post_Types::resolve_block_type_scope( $attributes );
if ( empty( $flotille_manifest_types ) ) {
	return;
}

$flotille_manifest_max = max( 1, min( 500, (int) ( $attributes['maxEntries'] ?? 200 ) ) );

$flotille_manifest_query = new WP_Query(
	array(
		'post_type'              => Post_Types::POST_TYPE,
		'post_status'            => 'publish',
		'posts_per_page'         => $flotille_manifest_max,
		'orderby'                => 'title',
		'order'                  => 'ASC',
		'no_found_rows'          => true,
		'update_post_term_cache' => true,
		'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded list.
			array(
				'taxonomy' => Post_Types::TAXONOMY,
				'field'    => 'slug',
				'terms'    => $flotille_manifest_types,
			),
		),
	)
);

if ( ! $flotille_manifest_query->have_posts() ) {
	return;
}

// First `address` field key per type, resolved once and cached.
$flotille_manifest_address_field = array();
foreach ( $flotille_manifest_types as $flotille_manifest_t ) {
	foreach ( Schema::fields( $flotille_manifest_t ) as $flotille_manifest_f ) {
		if ( 'address' === ( $flotille_manifest_f['type'] ?? '' ) ) {
			$flotille_manifest_address_field[ $flotille_manifest_t ] = (string) $flotille_manifest_f['key'];
			break;
		}
	}
}

$flotille_manifest_points = array();
foreach ( $flotille_manifest_query->posts as $flotille_manifest_post ) {
	$flotille_manifest_type = Post_Types::entry_type( $flotille_manifest_post->ID );
	$flotille_manifest_key  = $flotille_manifest_address_field[ $flotille_manifest_type ] ?? '';
	if ( '' === $flotille_manifest_key ) {
		continue;
	}

	$flotille_manifest_address = Address::sanitize(
		get_post_meta( $flotille_manifest_post->ID, Schema::meta_key( $flotille_manifest_type, $flotille_manifest_key ), true )
	);
	$flotille_manifest_coords  = Address::coords( $flotille_manifest_address );
	if ( null === $flotille_manifest_coords ) {
		continue;
	}

	$flotille_manifest_points[] = array(
		'lat'   => $flotille_manifest_coords[0],
		'lng'   => $flotille_manifest_coords[1],
		'title' => html_entity_decode( get_the_title( $flotille_manifest_post ), ENT_QUOTES ),
		'url'   => (string) get_permalink( $flotille_manifest_post ),
	);
}//end foreach

if ( empty( $flotille_manifest_points ) ) {
	wp_reset_postdata();
	return;
}

$flotille_manifest_wrapper = get_block_wrapper_attributes( array( 'class' => 'flotille-manifest-list-map' ) );
// With "Maps: Load after a click" (the default) and tiles set up, a box offers "Show the map" above the list:
// nothing comes from the map service before. Without tiles the list stays the only view.
$flotille_manifest_ask     = Address::load_after_click() && Address::tiles_ready();
$flotille_manifest_context = wp_interactivity_data_wp_context(
	Address::consent_context() + array(
		'points'      => $flotille_manifest_points,
		'height'      => max( 200, min( 1200, (int) ( $attributes['height'] ?? 420 ) ) ),
		'tileUrl'     => Address::tile_url(),
		'attribution' => Address::tile_attribution(),
		'cssUrl'      => plugins_url( 'build/leaflet/leaflet.css', FLOTILLE_MANIFEST_FILE ),
		'iconBaseUrl' => plugins_url( 'build/leaflet/images/', FLOTILLE_MANIFEST_FILE ),
		// See flotille-manifest/map's render.php for why this guard exists.
		'tilesReady'  => Address::tiles_ready(),
	)
);
?>
<div
	<?php echo $flotille_manifest_wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pre-escaped by core. ?>
	data-wp-interactive="flotille-manifest/list-map"
	<?php echo $flotille_manifest_context; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper output is safe. ?>
	data-wp-init="callbacks.init"
>
	<?php if ( $flotille_manifest_ask ) : ?>
		<?php echo Address::consent_box( 0 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
	<?php endif; ?>
	<ul class="flotille-manifest-list-map__fallback">
		<?php foreach ( $flotille_manifest_points as $flotille_manifest_point ) : ?>
			<li>
				<a href="<?php echo esc_url( $flotille_manifest_point['url'] ); ?>">
					<?php echo esc_html( $flotille_manifest_point['title'] ); ?>
				</a>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
<?php
wp_reset_postdata();

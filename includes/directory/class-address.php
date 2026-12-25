<?php
/**
 * The `address` field value: a formatted string, structured parts, and
 * coordinates, stored as one object meta key. Shape mirrors what Photon
 * (OpenStreetMap) returns so geocoding fills it directly.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitisation, schema and formatting for address values.
 */
class Address {

	/**
	 * Every sub-key an address value carries.
	 *
	 * @var string[]
	 */
	public const KEYS = array(
		'formatted',
		'house_number',
		'street',
		'city',
		'county',
		'state',
		'postcode',
		'country',
		'country_code',
		'lat',
		'lng',
	);

	/**
	 * Default Leaflet raster tile URL for the interactive (JS-hydrated) map.
	 *
	 * CartoDB "Positron" tiles are OSM-derived but served from a CDN — chosen
	 * over the public `tile.openstreetmap.org` endpoint, which explicitly
	 * prohibits third-party app/plugin use and intermittently blocks such
	 * traffic (GatherPress hit this and moved to CartoDB; mirrored here
	 * rather than repeating the mistake).
	 *
	 * **CARTO requires a (free) API key.** Without one, its tile server
	 * returns a watermark tile ("API KEY REQUIRED" drawn into the PNG) with
	 * HTTP 200, so no status-code check can detect it. A key is free (`carto.com/basemaps/apikey`, no
	 * approval queue, 5M tile requests/month fair-use) — set it via
	 * `carto_api_key` in the plugin's own Settings screen and
	 * {@see tile_url()} appends it automatically. CARTO's own docs also say
	 * raster (PNG) basemaps are being phased out in favour of vector ones —
	 * a future move to vector tiles (MapLibre GL, not Leaflet's raster
	 * `L.tileLayer()`) would be a bigger change.
	 *
	 * Override the whole URL with the `flotille_manifest_map_tile_url` filter
	 * (e.g. for a self-hosted tile server, or a different provider
	 * entirely) — a filter callback is trusted to return something that
	 * already works, so `tile_url()` does not append the CARTO key to it.
	 */
	public const TILE_URL = 'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}.png';

	/**
	 * The Leaflet tile URL. Layers, from the bottom: the built-in CARTO tiles (with the CARTO key when one is set), the
	 * "Custom tile layer URL" setting (which replaces CARTO entirely: the key is never added to it), then the
	 * `flotille_manifest_map_tile_url` filter.
	 *
	 * @return string
	 */
	public static function tile_url(): string {
		$settings = Settings::get();
		$custom   = trim( (string) ( $settings['map_tile_url'] ?? '' ) );
		$key      = trim( (string) ( $settings['carto_api_key'] ?? '' ) );
		$default  = '' !== $custom ? $custom : self::TILE_URL . ( '' !== $key ? '?key=' . rawurlencode( $key ) : '' );

		$filtered = (string) apply_filters( 'flotille_manifest_map_tile_url', $default );
		return '' !== $filtered ? $filtered : $default;
	}

	/**
	 * Whether the interactive (Leaflet) map is expected to render tiles: a custom tile layer URL or a CARTO key is set,
	 * or a filter has taken responsibility for {@see tile_url()}. When false, `view.js` leaves the always-present no-JS
	 * OpenStreetMap iframe in place rather than replacing a working map with CARTO's watermarked "API KEY REQUIRED"
	 * tiles (HTTP 200, a valid PNG: no error JS could catch).
	 *
	 * @return bool
	 */
	public static function tiles_ready(): bool {
		if ( has_filter( 'flotille_manifest_map_tile_url' ) ) {
			return true;
		}
		$settings = Settings::get();
		return '' !== trim( (string) ( $settings['map_tile_url'] ?? '' ) ) || '' !== trim( (string) ( $settings['carto_api_key'] ?? '' ) );
	}

	/**
	 * Whether maps wait for the visitor's click on "Show the map" before anything is loaded from the map service
	 * (the "Maps" setting; the default).
	 *
	 * @return bool
	 */
	public static function load_after_click(): bool {
		return 'load' !== ( Settings::get()['map_loading'] ?? 'click' );
	}

	/**
	 * The name of the service the maps load from, for the line next to "Show the map": CARTO for the built-in tiles,
	 * OpenStreetMap for the plain map shown without tiles, otherwise the tile server's host name. Filter:
	 * `flotille_manifest_map_provider`.
	 *
	 * @return string
	 */
	public static function provider(): string {
		if ( ! self::tiles_ready() ) {
			$name = 'OpenStreetMap';
		} elseif ( self::TILE_URL === strtok( self::tile_url(), '?' ) ) {
			$name = 'CARTO';
		} else {
			$host = (string) wp_parse_url( str_replace( '{s}.', '', self::tile_url() ), PHP_URL_HOST );
			$name = '' !== $host ? $host : __( 'another website', 'flotille-manifest' );
		}

		return (string) apply_filters( 'flotille_manifest_map_provider', $name );
	}

	/**
	 * The box shown in place of a map until the visitor asks for it: what loading the map does, the "Show the map"
	 * button and "Remember for this site" (both only with JavaScript: they need it). Its directives belong to the map
	 * block's interactive region (context `shown`, `js`; actions `show`, `remember`).
	 *
	 * @param int $height The map's height, in pixels (the box keeps the page from jumping).
	 * @return string
	 */
	public static function consent_box( int $height ): string {
		ob_start();
		?>
		<div class="flotille-manifest-map-consent" style="min-height:<?php echo (int) $height; ?>px" data-wp-bind--hidden="context.shown">
			<p class="flotille-manifest-map-consent__text">
				<?php
				echo esc_html(
					sprintf(
						/* translators: %s: name of the map service, such as CARTO or OpenStreetMap. */
						__( 'Showing the map loads its pictures from %s.', 'flotille-manifest' ),
						self::provider()
					)
				);
				?>
			</p>
			<div class="flotille-manifest-map-consent__controls" data-wp-bind--hidden="!context.js">
				<button type="button" class="wp-element-button flotille-manifest-map-consent__button" data-wp-on--click="actions.show">
					<?php esc_html_e( 'Show the map', 'flotille-manifest' ); ?>
				</button>
				<label class="flotille-manifest-map-consent__remember">
					<input type="checkbox" data-wp-on--change="actions.remember" />
					<?php esc_html_e( 'Remember for this site', 'flotille-manifest' ); ?>
				</label>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The map context shared by the map blocks: whether to wait for a click, and where "Remember for this site" is kept
	 * (the browser's local storage, one key per site of a network; no cookie).
	 *
	 * @return array{consent: bool, shown: bool, js: bool, rememberKey: string}
	 */
	public static function consent_context(): array {
		return array(
			'consent'     => self::load_after_click(),
			'shown'       => ! self::load_after_click(),
			'js'          => false,
			'rememberKey' => 'flotille-manifest-maps:' . untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ),
		);
	}

	/**
	 * The map attribution HTML: the "Custom attribution" setting (plain text) when set, otherwise the OpenStreetMap /
	 * CARTO credit; then the `flotille_manifest_map_tile_attribution` filter. Keep it in step with the tile URL.
	 *
	 * @return string
	 */
	public static function tile_attribution(): string {
		$custom  = trim( (string) ( Settings::get()['map_tile_attribution'] ?? '' ) );
		$default = '' !== $custom
			? esc_html( $custom )
			: sprintf(
				/* translators: 1: OpenStreetMap credit link, 2: CARTO credit link. */
				__( '© %1$s contributors © %2$s', 'flotille-manifest' ),
				'<a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a>',
				'<a href="https://carto.com/attributions" target="_blank" rel="noopener noreferrer">CARTO</a>'
			);

		return (string) apply_filters( 'flotille_manifest_map_tile_attribution', $default );
	}

	/**
	 * Coerce an arbitrary value into the canonical address shape (every key
	 * present, empty string when unknown).
	 *
	 * @param mixed $raw Raw value.
	 * @return array<string,string>
	 */
	public static function sanitize( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array_fill_keys( self::KEYS, '' );

		foreach ( self::KEYS as $key ) {
			if ( ! isset( $raw[ $key ] ) ) {
				continue;
			}

			if ( 'lat' === $key || 'lng' === $key ) {
				$out[ $key ] = is_numeric( $raw[ $key ] ) ? (string) ( (float) $raw[ $key ] ) : '';
				continue;
			}

			$out[ $key ] = sanitize_text_field( (string) $raw[ $key ] );
		}

		return $out;
	}

	/**
	 * REST schema for the object meta.
	 *
	 * @return array<string,mixed>
	 */
	public static function rest_schema(): array {
		$properties = array();
		foreach ( self::KEYS as $key ) {
			$properties[ $key ] = array( 'type' => 'string' );
		}

		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'additionalProperties' => false,
		);
	}

	/**
	 * Whether an address has neither a formatted string nor coordinates.
	 *
	 * @param array<string,mixed> $value Address value.
	 * @return bool
	 */
	public static function is_empty( array $value ): bool {
		return '' === (string) ( $value['formatted'] ?? '' )
			&& '' === (string) ( $value['lat'] ?? '' );
	}

	/**
	 * Coordinates as floats, or null when unset.
	 *
	 * @param array<string,mixed> $value Address value.
	 * @return array{0:float,1:float}|null
	 */
	public static function coords( array $value ): ?array {
		$lat = $value['lat'] ?? '';
		$lng = $value['lng'] ?? '';
		if ( '' === (string) $lat || '' === (string) $lng ) {
			return null;
		}

		return array( (float) $lat, (float) $lng );
	}

	/**
	 * A one-line display string — the stored `formatted`, or built from parts.
	 *
	 * @param array<string,mixed> $value Address value.
	 * @return string
	 */
	public static function to_line( array $value ): string {
		if ( '' !== (string) ( $value['formatted'] ?? '' ) ) {
			return (string) $value['formatted'];
		}

		$street = trim( (string) ( $value['house_number'] ?? '' ) . ' ' . (string) ( $value['street'] ?? '' ) );
		$parts  = array_filter(
			array(
				$street,
				(string) ( $value['postcode'] ?? '' ),
				(string) ( $value['city'] ?? '' ),
				(string) ( $value['state'] ?? '' ),
				(string) ( $value['country'] ?? '' ),
			)
		);

		return implode( ', ', $parts );
	}
}

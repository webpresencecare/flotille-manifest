<?php
/**
 * Forward geocoding via a Photon (OpenStreetMap) proxy — the GatherPress model.
 *
 * All requests run server-side with a real User-Agent and a transient cache, so
 * the public Photon service isn't hit with per-keystroke autocomplete traffic
 * from browsers. The endpoint is overridable (`flotille_manifest_directory.photon_url`)
 * for a self-hosted Photon.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Geocoding proxy + the save-time fallback for un-geocoded addresses.
 */
class Geocoding {

	/**
	 * Default Photon endpoint.
	 */
	public const DEFAULT_ENDPOINT = 'https://photon.komoot.io/api';

	/**
	 * Transient key prefix.
	 */
	private const CACHE_PREFIX = 'flotille_manifest_geo_';

	/**
	 * Cache lifetime for a search result set.
	 */
	private const CACHE_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Minimum trimmed query length before calling Photon.
	 */
	public const MIN_QUERY = 3;

	/**
	 * Wire the save-time geocode fallback.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'save_post_' . Post_Types::POST_TYPE, array( __CLASS__, 'geocode_on_save' ), 20, 2 );
	}

	/**
	 * The Photon base URL in effect.
	 *
	 * @return string
	 */
	public static function endpoint(): string {
		$url = (string) ( Settings::get()['photon_url'] ?? '' );

		return '' !== $url ? esc_url_raw( $url ) : self::DEFAULT_ENDPOINT;
	}

	/**
	 * Forward search / autocomplete. Returns normalised address candidates.
	 *
	 * @param string $query Free-text address query.
	 * @param int    $limit Max results (1–15).
	 * @return array<int,array<string,string>>
	 */
	public static function search( string $query, int $limit = 8 ): array {
		$query = trim( $query );
		if ( mb_strlen( $query ) < self::MIN_QUERY ) {
			return array();
		}

		$limit = max( 1, min( 15, $limit ) );
		$lang  = substr( (string) get_locale(), 0, 2 );
		$key   = self::CACHE_PREFIX . md5( $query . '|' . $limit . '|' . $lang );

		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$url = add_query_arg(
			array(
				'limit' => $limit,
				'lang'  => $lang,
			),
			self::endpoint()
		) . '&q=' . rawurlencode( $query );

		// wp_safe_remote_get(): the endpoint is a setting, so refuse local and
		// private addresses. A self-hosted Photon on such an address can be
		// allowed with core's `http_request_host_is_external` filter.
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout' => 8,
				'headers' => array( 'User-Agent' => self::user_agent() ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		$body     = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$features = ( is_array( $body ) && isset( $body['features'] ) && is_array( $body['features'] ) )
			? $body['features']
			: array();

		$results = array();
		foreach ( $features as $feature ) {
			$normalised = self::normalise_feature( $feature );
			if ( null !== $normalised ) {
				$results[] = $normalised;
			}
		}

		set_transient( $key, $results, self::CACHE_TTL );

		return $results;
	}

	/**
	 * Geocode a single line and return the best match, or null.
	 *
	 * @param string $line Free-text address.
	 * @return array<string,string>|null
	 */
	public static function geocode_line( string $line ): ?array {
		$results = self::search( $line, 1 );

		return $results[0] ?? null;
	}

	/**
	 * On save: any address field that has a `formatted` string but no
	 * coordinates gets geocoded once (cached).
	 *
	 * @param int      $post_id Entry ID.
	 * @param \WP_Post $post    Entry.
	 * @return void
	 */
	public static function geocode_on_save( $post_id, $post ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		$type = Post_Types::entry_type( (int) $post_id );
		if ( '' === $type ) {
			return;
		}

		foreach ( Schema::fields( $type ) as $field ) {
			if ( 'address' !== ( $field['type'] ?? '' ) ) {
				continue;
			}

			$meta_key = Schema::meta_key( $type, (string) $field['key'] );
			$value    = Address::sanitize( get_post_meta( $post_id, $meta_key, true ) );

			$has_line   = '' !== $value['formatted'];
			$has_coords = null !== Address::coords( $value );
			if ( ! $has_line || $has_coords ) {
				continue;
			}

			$match = self::geocode_line( $value['formatted'] );
			if ( null === $match ) {
				continue;
			}

			// Keep the user's typed line; take structure + coords from Photon.
			$merged              = Address::sanitize( array_merge( $match, array( 'formatted' => $value['formatted'] ) ) );
			$merged['formatted'] = $value['formatted'];

			update_post_meta( $post_id, $meta_key, $merged );
		}//end foreach
	}

	/**
	 * User-Agent for outbound geocoding requests.
	 *
	 * @return string
	 */
	private static function user_agent(): string {
		return 'Flotille-Manifest/' . FLOTILLE_MANIFEST_VERSION . ' (' . home_url() . ')';
	}

	/**
	 * Turn one Photon GeoJSON feature into the address shape.
	 *
	 * @param mixed $feature One `features[]` entry.
	 * @return array<string,string>|null
	 */
	private static function normalise_feature( $feature ): ?array {
		if ( ! is_array( $feature ) ) {
			return null;
		}

		$coordinates = $feature['geometry']['coordinates'] ?? null;
		$properties  = is_array( $feature['properties'] ?? null ) ? $feature['properties'] : array();

		if ( ! is_array( $coordinates ) || count( $coordinates ) < 2 ) {
			return null;
		}

		$lng = (float) $coordinates[0];
		$lat = (float) $coordinates[1];

		$name    = (string) ( $properties['name'] ?? '' );
		$city    = (string) ( $properties['city'] ?? ( $properties['town'] ?? ( $properties['village'] ?? '' ) ) );
		$county  = (string) ( $properties['county'] ?? '' );
		$state   = (string) ( $properties['state'] ?? '' );
		$country = (string) ( $properties['country'] ?? '' );

		// Photon has no `street` property for an administrative-level match
		// (a country/state/city search, e.g. an entry whose whole address is
		// just "Estonia") — only for those does `name` duplicate one of the
		// fields already printed in `formatted` below. For a real POI (e.g.
		// "Eiffel Tower") `name` differs from all of them and is still the
		// right stand-in for a missing street line.
		//
		// Deliberately NOT compared against `county`: unlike
		// country/state/city, `county` is never included in `formatted`
		// below (nor in `Address::to_line()`'s own fallback), and a name/
		// county coincidence is common and legitimate — an Indian district
		// sharing its principal city's name ("Ahmedabad"), an Italian
		// province named after its capital ("Milan"/"Milano"), etc.
		// Comparing against it would drop the only visible copy of the
		// place name ("Milan, Italy" -> "Lombardy, Italy"). `$county` itself is still stored below
		// (unaffected) — just not compared against here; if `county` is
		// ever added to the printed line, this needs revisiting.
		$is_administrative_name = '' !== $name
			&& in_array( $name, array_filter( array( $country, $state, $city ) ), true );

		$out = array(
			'formatted'    => '',
			'house_number' => (string) ( $properties['housenumber'] ?? '' ),
			'street'       => (string) ( $properties['street'] ?? ( $is_administrative_name ? '' : $name ) ),
			'city'         => $city,
			'county'       => $county,
			'state'        => $state,
			'postcode'     => (string) ( $properties['postcode'] ?? '' ),
			'country'      => $country,
			'country_code' => strtoupper( (string) ( $properties['countrycode'] ?? '' ) ),
			'lat'          => (string) $lat,
			'lng'          => (string) $lng,
		);

		$street_line      = trim(
			( '' !== $out['house_number'] ? $out['house_number'] . ' ' : '' )
			. $out['street']
		);
		$out['formatted'] = implode(
			', ',
			array_filter(
				array( $street_line, $out['postcode'], $out['city'], $out['state'], $out['country'] )
			)
		);

		return $out;
	}
}

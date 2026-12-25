<?php
/**
 * Plugin settings: a single option array, its defaults, and the Settings API
 * registration for the admin screen.
 *
 * @package Flotille\Manifest\Wall
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Wall;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings store for Flotille Manifest.
 */
class Settings {

	const OPTION = 'flotille_manifest_wall';

	/**
	 * Widest wall allowed. Wider would be shrunk on most desktop screens (one
	 * pixel would no longer be one pixel) and even more on phones; a wall that
	 * needs more room grows taller instead (up to 5000 px).
	 */
	const MAX_WIDTH = 1000;

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'canvas_w'        => 1000,
			'canvas_h'        => 1000,
			'snap'            => 10,
			'buffer'          => 10,
			'min_w'           => 20,
			'min_h'           => 20,
			'price_per_pixel' => 0.0,
			// From the sponsor's directory entry: the logo (a picture field's key, or "featured" for the featured image)
			// and where it links (the entry's page, or a URL field's key).
			'logo_field'      => 'featured',
			'link_field'      => 'entry',
			// The page with the Join block, offered to visitors who cannot choose an area (0: the sign-in page).
			'join_page'       => 0,
			'expiry_mode'     => 'free',
			// Empty = the translated default (see label()), so the wall follows the site language.
			'reserved_label'  => '',
			'scheduled_label' => '',
			'rel'             => 'nofollow sponsored noopener',
			'grid_color'      => '#e6e6e6',
			'reserved_color'  => '#f0c674',
		);
	}

	/**
	 * Default text of the on-wall labels, translated.
	 *
	 * @return array<string, string>
	 */
	public static function default_labels(): array {
		return array(
			'reserved_label'  => __( 'Reserved', 'flotille-manifest' ),
			'scheduled_label' => __( 'Coming soon', 'flotille-manifest' ),
		);
	}

	/**
	 * An on-wall label: the owner's text, or the translated default when empty.
	 *
	 * @param string $key reserved_label or scheduled_label.
	 * @return string
	 */
	public static function label( string $key ): string {
		$value = trim( (string) self::get( $key ) );
		if ( '' !== $value ) {
			return $value;
		}
		return self::default_labels()[ $key ] ?? '';
	}

	/**
	 * Get the full settings array, merged over defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$all = wp_parse_args( $stored, self::defaults() );

		$all['canvas_w'] = min( self::MAX_WIDTH, (int) $all['canvas_w'] );
		$all['min_w']    = min( $all['canvas_w'], (int) $all['min_w'] );

		return $all;
	}

	/**
	 * Get a single setting value.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param mixed $input Raw submitted value.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::all();
		$out     = self::defaults();

		$out['canvas_w']        = max( 100, min( self::MAX_WIDTH, absint( $input['canvas_w'] ?? $current['canvas_w'] ) ) );
		$out['canvas_h']        = max( 100, min( 5000, absint( $input['canvas_h'] ?? $current['canvas_h'] ) ) );
		$out['snap']            = max( 1, min( 100, absint( $input['snap'] ?? $current['snap'] ) ) );
		$out['buffer']          = max( 0, min( 500, absint( $input['buffer'] ?? $current['buffer'] ) ) );
		$out['min_w']           = min( $out['canvas_w'], max( $out['snap'], absint( $input['min_w'] ?? $current['min_w'] ) ) );
		$out['min_h']           = min( $out['canvas_h'], max( $out['snap'], absint( $input['min_h'] ?? $current['min_h'] ) ) );
		$price                  = isset( $input['price_per_pixel'] ) ? (float) $input['price_per_pixel'] : (float) $current['price_per_pixel'];
		$out['price_per_pixel'] = max( 0.0, round( $price, 6 ) );

		$logo              = sanitize_key( (string) ( $input['logo_field'] ?? $current['logo_field'] ) );
		$out['logo_field'] = '' !== $logo ? $logo : 'featured';
		$link              = sanitize_key( (string) ( $input['link_field'] ?? $current['link_field'] ) );
		$out['link_field'] = '' !== $link ? $link : 'entry';
		$page              = absint( $input['join_page'] ?? $current['join_page'] );
		$out['join_page']  = $page > 0 && 'page' === get_post_type( $page ) ? $page : 0;

		$mode               = sanitize_key( $input['expiry_mode'] ?? $current['expiry_mode'] );
		$out['expiry_mode'] = in_array( $mode, array( 'free', 'reserve' ), true ) ? $mode : 'free';

		foreach ( self::default_labels() as $key => $default ) {
			$label = sanitize_text_field( $input[ $key ] ?? $current[ $key ] );
			// Typing the default text back in also means "default" (stays translated).
			$out[ $key ] = $label === $default ? '' : $label;
		}
		$out['rel'] = sanitize_text_field( $input['rel'] ?? $current['rel'] );

		$grid                  = sanitize_hex_color( $input['grid_color'] ?? '' );
		$out['grid_color']     = $grid ? $grid : $current['grid_color'];
		$reserved              = sanitize_hex_color( $input['reserved_color'] ?? '' );
		$out['reserved_color'] = $reserved ? $reserved : $current['reserved_color'];

		return $out;
	}

	/**
	 * Saves changed settings (unknown keys are ignored, each value checked by sanitize()).
	 *
	 * @param array<string, mixed> $changes New values.
	 * @return array<string, mixed> The saved settings.
	 */
	public static function save( array $changes ): array {
		$values = self::sanitize( array_merge( self::all(), $changes ) );
		update_option( self::OPTION, $values, false );
		return $values;
	}
}

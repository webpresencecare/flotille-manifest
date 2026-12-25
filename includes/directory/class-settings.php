<?php
/**
 * The `flotille_manifest_directory` option: geocoding, map tiles, members
 * (claims, joining, FluentCRM rules), notification emails and the "managed by"
 * display.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read/write and normalisation for plugin settings.
 */
class Settings {

	/**
	 * Option name.
	 */
	public const OPTION = 'flotille_manifest_directory';

	/**
	 * In-request cache, per site (a network request may switch sites).
	 *
	 * @var array<int, array<string,mixed>>
	 */
	private static $cache = array();

	/**
	 * Defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'photon_url'                    => '',
			'carto_api_key'                 => '',
			'map_tile_url'                  => '',
			'map_tile_attribution'          => '',
			// Maps: shown after the visitor's click (no request to the map service before), or at once.
			'map_loading'                   => 'click',
			// Ownership & claims.
			'claim_enabled'                 => false,
			'claim_mode'                    => 'manual',
			'fluentcrm_integration_enabled' => false,
			'claim_required_tags'           => array(),
			'claim_edit_tags'               => array(),
			'claim_featured_tags'           => array(),
			// Claim notification emails.
			'notify_claimant'               => true,
			'notify_admins_on_claim'        => false,
			'notify_admins_email'           => '',
			// Directory owner / "managed by" display.
			'main_user_id'                  => 0,
			'show_managed_by'               => false,
			'managed_by_include_main_user'  => false,
			'managed_by_link'               => 'none',
			// Sponsors and payments (FluentCart, or arranged by hand): the sponsor price, in the store currency; how
			// long a paid sponsorship or wall area lasts; how many days a member has to pay after approval.
			'sponsor_price'                 => 0.0,
			'period_months'                 => 12,
			'pay_days'                      => 14,
		);
	}

	/**
	 * Claim approval modes.
	 *
	 * @var string[]
	 */
	public const CLAIM_MODES = array( 'manual', 'auto_if_entitled' );

	/**
	 * When maps load: after a click on "Show the map", or with the page.
	 *
	 * @var string[]
	 */
	public const MAP_LOADING = array( 'click', 'load' );

	/**
	 * What a "This entry is managed by" author name links to.
	 *
	 * @var string[]
	 */
	public const MANAGED_BY_LINKS = array( 'none', 'author_archive' );

	/**
	 * The normalised settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$site = get_current_blog_id();
		if ( isset( self::$cache[ $site ] ) ) {
			return self::$cache[ $site ];
		}

		$raw                  = get_option( self::OPTION, array() );
		self::$cache[ $site ] = self::normalize( is_array( $raw ) ? $raw : array() );

		return self::$cache[ $site ];
	}

	/**
	 * Persist a settings payload; returns the normalised copy.
	 *
	 * @param array<string,mixed> $raw Raw payload.
	 * @return array<string,mixed>
	 */
	public static function save( array $raw ): array {
		$clean = self::normalize( $raw );
		update_option( self::OPTION, $clean, false );
		self::$cache[ get_current_blog_id() ] = $clean;

		return $clean;
	}

	/**
	 * Force a re-read.
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$cache = array();
	}

	/**
	 * Coerce a payload into the canonical shape.
	 *
	 * @param array<string,mixed> $raw Raw settings.
	 * @return array<string,mixed>
	 */
	private static function normalize( array $raw ): array {
		$out = self::defaults();

		$out['photon_url']    = isset( $raw['photon_url'] ) ? esc_url_raw( (string) $raw['photon_url'] ) : '';
		$out['carto_api_key'] = isset( $raw['carto_api_key'] ) ? sanitize_text_field( (string) $raw['carto_api_key'] ) : '';

		// A tile URL template keeps its {s} {z} {x} {y} placeholders (esc_url_raw() would encode the braces).
		$tile_url            = trim( sanitize_text_field( (string) ( $raw['map_tile_url'] ?? '' ) ) );
		$out['map_tile_url'] = preg_match( '#^https://[^\s"<>]+$#', $tile_url ) ? $tile_url : '';

		$out['map_tile_attribution'] = sanitize_text_field( (string) ( $raw['map_tile_attribution'] ?? '' ) );

		$loading            = (string) ( $raw['map_loading'] ?? 'click' );
		$out['map_loading'] = in_array( $loading, self::MAP_LOADING, true ) ? $loading : 'click';

		$out['claim_enabled'] = ! empty( $raw['claim_enabled'] );

		$mode              = (string) ( $raw['claim_mode'] ?? 'manual' );
		$out['claim_mode'] = in_array( $mode, self::CLAIM_MODES, true ) ? $mode : 'manual';

		$out['fluentcrm_integration_enabled'] = ! empty( $raw['fluentcrm_integration_enabled'] );
		$out['claim_required_tags']           = self::int_list( $raw['claim_required_tags'] ?? array() );
		$out['claim_edit_tags']               = self::int_list( $raw['claim_edit_tags'] ?? array() );
		$out['claim_featured_tags']           = self::int_list( $raw['claim_featured_tags'] ?? array() );

		// Automatic approval needs a rule saying who: without a FluentCRM tag a contact needs, any signed-in account
		// (on a network, any account of the network) would become a member or take over listings without review.
		if ( 'auto_if_entitled' === $out['claim_mode'] && ( ! $out['fluentcrm_integration_enabled'] || array() === $out['claim_required_tags'] ) ) {
			$out['claim_mode'] = 'manual';
		}

		$out['notify_claimant']        = ! array_key_exists( 'notify_claimant', $raw ) || ! empty( $raw['notify_claimant'] );
		$out['notify_admins_on_claim'] = ! empty( $raw['notify_admins_on_claim'] );

		$emails                     = array_filter(
			array_map( 'sanitize_email', array_map( 'trim', explode( ',', (string) ( $raw['notify_admins_email'] ?? '' ) ) ) ),
			static function ( $e ) {
				return '' !== $e && is_email( $e );
			}
		);
		$out['notify_admins_email'] = implode( ', ', $emails );

		$main_user_id        = max( 0, (int) ( $raw['main_user_id'] ?? 0 ) );
		$out['main_user_id'] = ( $main_user_id > 0 && get_userdata( $main_user_id ) ) ? $main_user_id : 0;

		$out['show_managed_by']              = ! empty( $raw['show_managed_by'] );
		$out['managed_by_include_main_user'] = ! empty( $raw['managed_by_include_main_user'] );

		$link                   = (string) ( $raw['managed_by_link'] ?? 'none' );
		$out['managed_by_link'] = in_array( $link, self::MANAGED_BY_LINKS, true ) ? $link : 'none';

		$price                = is_numeric( $raw['sponsor_price'] ?? null ) ? (float) $raw['sponsor_price'] : 0.0;
		$out['sponsor_price'] = max( 0.0, round( $price, 2 ) );
		$out['period_months'] = max( 1, min( 120, (int) ( $raw['period_months'] ?? 12 ) ) );
		$out['pay_days']      = max( 1, min( 365, (int) ( $raw['pay_days'] ?? 14 ) ) );

		return $out;
	}

	/**
	 * Normalise a value into a list of positive ints (FluentCRM tag ids).
	 *
	 * @param mixed $raw Raw list.
	 * @return int[]
	 */
	private static function int_list( $raw ): array {
		return array_values(
			array_unique(
				array_filter(
					array_map( 'intval', (array) $raw ),
					static function ( $n ) {
						return $n > 0;
					}
				)
			)
		);
	}
}

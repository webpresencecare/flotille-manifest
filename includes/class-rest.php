<?php
/**
 * REST routes for the settings screens (the parts add their own routes to the same namespace):
 *
 * - `flotille-manifest/v1/settings` (GET, POST): the current site's settings (parts, data on uninstall), for its
 *   administrators (`manage_options`).
 * - `flotille-manifest/v1/wall-settings` (GET, POST): the Pixel Wall's settings, the entry fields it can take the
 *   logo and link from, the pages for the join link and the default labels, for the site's administrators, when the
 *   wall runs on the site.
 * - `flotille-manifest/v1/network-settings` (GET, POST): the network's settings, for network administrators
 *   (`manage_network_options`), only when the plugin is activated for the whole network.
 *
 * Input is checked by each route's schema and again by Settings.
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's REST routes.
 */
final class Rest {

	/** Namespace. */
	public const REST_NAMESPACE = 'flotille-manifest/v1';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public static function routes(): void {
		$flag = array( 'type' => 'boolean' );
		register_rest_route(
			self::REST_NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_site' ),
					'permission_callback' => array( __CLASS__, 'can_manage_site' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'save_site' ),
					'permission_callback' => array( __CLASS__, 'can_manage_site' ),
					'args'                => array(
						'directory'   => $flag,
						'wall'        => $flag,
						'delete_data' => $flag,
					),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/wall-settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_wall' ),
					'permission_callback' => array( __CLASS__, 'can_manage_wall' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'save_wall' ),
					'permission_callback' => array( __CLASS__, 'can_manage_wall' ),
					'args'                => self::wall_args(),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/network-settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_network' ),
					'permission_callback' => array( __CLASS__, 'can_manage_network' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( __CLASS__, 'save_network' ),
					'permission_callback' => array( __CLASS__, 'can_manage_network' ),
					'args'                => array( 'delete_data' => $flag ),
				),
			)
		);
	}

	/**
	 * The wall settings' schema (Wall\Settings::sanitize() checks the values again).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function wall_args(): array {
		$integer = array( 'type' => 'integer' );
		$text    = array(
			'type'      => 'string',
			'maxLength' => 200,
		);
		return array(
			'canvas_w'        => $integer,
			'canvas_h'        => $integer,
			'snap'            => $integer,
			'buffer'          => $integer,
			'min_w'           => $integer,
			'min_h'           => $integer,
			'price_per_pixel' => array( 'type' => 'number' ),
			'logo_field'      => $text,
			'link_field'      => $text,
			'join_page'       => $integer,
			'expiry_mode'     => array(
				'type' => 'string',
				'enum' => array( 'free', 'reserve' ),
			),
			'reserved_label'  => $text,
			'scheduled_label' => $text,
			'rel'             => $text,
			'grid_color'      => $text,
			'reserved_color'  => $text,
		);
	}

	/**
	 * Permission callback of the wall route: the site's administrators, while the wall runs on the site.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_manage_wall() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( ! Settings::part_on( 'wall' ) ) {
			return new WP_Error( 'flotille_manifest_wall_off', __( 'The Pixel Wall is off on this site.', 'flotille-manifest' ), array( 'status' => 404 ) );
		}
		return true;
	}

	/**
	 * GET: the wall's settings, with the choices of its fields and the default labels.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_wall(): WP_REST_Response {
		return new WP_REST_Response( self::wall_response( Wall\Settings::all() ) );
	}

	/**
	 * POST: saves the wall's settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save_wall( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( self::wall_response( Wall\Settings::save( self::changes( $request, array_keys( self::wall_args() ) ) ) ) );
	}

	/**
	 * The wall route's answer.
	 *
	 * @param array<string, mixed> $values Settings.
	 * @return array<string, mixed>
	 */
	private static function wall_response( array $values ): array {
		$logo  = array( 'featured' => __( 'Featured image', 'flotille-manifest' ) );
		$link  = array( 'entry' => __( 'The entry’s directory page', 'flotille-manifest' ) );
		$types = Settings::part_on( 'directory' ) ? Directory\Schema::types() : array();
		foreach ( $types as $type ) {
			foreach ( (array) ( $type['fields'] ?? array() ) as $field ) {
				$key   = (string) ( $field['key'] ?? '' );
				$label = sprintf(
					/* translators: 1: field label, 2: entry type label. */
					__( '%1$s (%2$s)', 'flotille-manifest' ),
					(string) ( $field['label'] ?? $key ),
					(string) ( $type['label'] ?? '' )
				);
				$kind = (string) ( $field['type'] ?? '' );
				if ( in_array( $kind, array( 'media', 'gallery' ), true ) ) {
					$logo[ $key ] = isset( $logo[ $key ] ) ? $logo[ $key ] . ', ' . $label : $label;
				} elseif ( 'url' === $kind ) {
					$link[ $key ] = isset( $link[ $key ] ) ? $link[ $key ] . ', ' . $label : $label;
				}
			}
		}
		$pages     = array();
		$published = get_pages( array( 'post_status' => 'publish' ) );
		foreach ( is_array( $published ) ? $published : array() as $page ) {
			$pages[] = array(
				'value' => $page->ID,
				'label' => '' !== $page->post_title ? $page->post_title : '#' . $page->ID,
			);
		}
		$pairs = static fn( array $choices ): array => array_map(
			static fn( $value, $label ): array => array(
				'value' => (string) $value,
				'label' => (string) $label,
			),
			array_keys( $choices ),
			array_values( $choices )
		);
		return array(
			'values'    => $values,
			'directory' => Settings::part_on( 'directory' ),
			'logo'      => $pairs( $logo ),
			'link'      => $pairs( $link ),
			'pages'     => $pages,
			'labels'    => Wall\Settings::default_labels(),
			'maxWidth'  => Wall\Settings::MAX_WIDTH,
			'currency'  => Payments::money_format()['sign'],
			'cart'      => Payments::active(),
		);
	}

	/**
	 * Permission callback of the site route.
	 *
	 * @return bool
	 */
	public static function can_manage_site(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Permission callback of the network route.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_manage_network() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			return false;
		}
		if ( ! Settings::network_wide() ) {
			return new WP_Error( 'flotille_manifest_not_network_wide', __( 'The plugin is not active for the whole network.', 'flotille-manifest' ), array( 'status' => 404 ) );
		}
		return true;
	}

	/**
	 * GET: the site's own settings.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_site(): WP_REST_Response {
		return new WP_REST_Response( Settings::site_values() );
	}

	/**
	 * POST: saves the site's settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save_site( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( Settings::update_site( self::changes( $request, array( 'directory', 'wall', 'delete_data' ) ) ) );
	}

	/**
	 * GET: the network's settings.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_network(): WP_REST_Response {
		return new WP_REST_Response( Settings::network_values() );
	}

	/**
	 * POST: saves the network's settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save_network( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( Settings::update_network( self::changes( $request, array( 'delete_data' ) ) ) );
	}

	/**
	 * The given values among the known keys.
	 *
	 * @param WP_REST_Request    $request Request.
	 * @param array<int, string> $keys    Known keys.
	 * @return array<string, mixed>
	 */
	private static function changes( WP_REST_Request $request, array $keys ): array {
		$changes = array();
		foreach ( $keys as $key ) {
			if ( $request->has_param( $key ) ) {
				$changes[ $key ] = $request->get_param( $key );
			}
		}
		return $changes;
	}
}

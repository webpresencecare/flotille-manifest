<?php
/**
 * Block-binding source `flotille-manifest/field`.
 *
 * Lets any core block (Heading, Paragraph, Image, Button…) display a directory
 * field by binding to `{ "key": "<field key>" }` — the source resolves the
 * bound entry's type and reads `flotille_manifest_<type>_<key>` meta, formatted for
 * the field's schema type via {@see Format}.
 *
 * Extra binding args:
 * - `emptyText` — string to show when the value is empty (e.g. `present` for an
 *   open-ended "active until" year).
 * - `prefix` / `suffix` — wrap a non-empty value.
 * - `part` — for an `address` field, one sub-key (`city`, `country`…).
 * - `sub` / `row` — for a `group` field, one sub-field of one row (`row`
 *   defaults to 0).
 *
 * A field whose `showIf` conditions aren't met resolves to `emptyText` (or '')
 * regardless of its stored value — see {@see Format::field_visible()}.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the directory field binding source.
 */
class Bindings {

	/**
	 * Binding source name.
	 */
	public const SOURCE = 'flotille-manifest/field';

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the binding source, if core supports the API.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}

		register_block_bindings_source(
			self::SOURCE,
			array(
				'label'              => __( 'Directory field', 'flotille-manifest' ),
				'get_value_callback' => array( __CLASS__, 'get_value' ),
				'uses_context'       => array( 'postId', 'postType' ),
			)
		);
	}

	/**
	 * Resolve a bound field value.
	 *
	 * @param array<string,mixed> $source_args    Binding arguments.
	 * @param \WP_Block           $block_instance The block using the binding.
	 * @param string              $attribute_name Bound attribute (unused).
	 * @return string|null
	 */
	public static function get_value( array $source_args, $block_instance, $attribute_name = '' ) {
		unset( $attribute_name );

		$key = isset( $source_args['key'] ) ? sanitize_key( (string) $source_args['key'] ) : '';
		if ( '' === $key ) {
			return null;
		}

		$post_id = 0;
		if ( is_object( $block_instance ) && isset( $block_instance->context['postId'] ) ) {
			$post_id = (int) $block_instance->context['postId'];
		}
		if ( $post_id < 1 ) {
			$post_id = (int) get_the_ID();
		}
		if ( $post_id < 1 ) {
			return null;
		}

		$type = Post_Types::entry_type( $post_id );
		if ( '' === $type ) {
			return null;
		}

		$raw   = get_post_meta( $post_id, Schema::meta_key( $type, $key ), true );
		$field = Schema::field( $type, $key );

		if ( $field && ! Format::field_visible( $field, $type, $post_id ) ) {
			return isset( $source_args['emptyText'] ) ? (string) $source_args['emptyText'] : '';
		}

		// `{ "key": "address", "part": "city" }` binds one sub-key of an
		// address value.
		if ( $field && 'address' === ( $field['type'] ?? '' ) && ! empty( $source_args['part'] ) ) {
			$part  = sanitize_key( (string) $source_args['part'] );
			$addr  = Address::sanitize( is_array( $raw ) ? $raw : array() );
			$value = (string) ( $addr[ $part ] ?? '' );
		} elseif ( $field && 'group' === ( $field['type'] ?? '' ) && ! empty( $source_args['sub'] ) ) {
			// `{ "key": "discography", "sub": "year", "row": 0 }` binds one cell.
			$sub       = sanitize_key( (string) $source_args['sub'] );
			$row_index = isset( $source_args['row'] ) ? max( 0, (int) $source_args['row'] ) : 0;
			$rows      = Format::group_rows( $raw, $field );
			$value     = (string) ( $rows[ $row_index ][ $sub ] ?? '' );
		} else {
			$value = $field
				? Format::value( $raw, $field, $type )
				: ( is_scalar( $raw ) ? (string) $raw : '' );
		}

		if ( '' === $value ) {
			return isset( $source_args['emptyText'] ) ? (string) $source_args['emptyText'] : '';
		}

		$prefix = isset( $source_args['prefix'] ) ? (string) $source_args['prefix'] : '';
		$suffix = isset( $source_args['suffix'] ) ? (string) $source_args['suffix'] : '';

		return $prefix . $value . $suffix;
	}
}

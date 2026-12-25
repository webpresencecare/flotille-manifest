<?php
/**
 * Block-editor integration for `flotille_mani_entry`: loads the sidebar app,
 * and adds a type column + type filter to the entry list table.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Editor sidebar enqueue and entry-list admin columns.
 */
class Entry_Editor {

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_sidebar' ) );

		add_filter( 'manage_' . Post_Types::POST_TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Post_Types::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'column_value' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'type_filter_dropdown' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_admin_list_by_group' ) );
	}

	/**
	 * Scope the admin entry list to a group when `?flotille_manifest_group=` is set
	 * (from the group dropdown or a per-group submenu link).
	 *
	 * @param \WP_Query $query List-table query.
	 * @return void
	 */
	public static function filter_admin_list_by_group( $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'edit-' . Post_Types::POST_TYPE !== $screen->id ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter.
		$group = isset( $_GET[ Post_Types::GROUP_QUERY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ Post_Types::GROUP_QUERY_VAR ] ) ) : '';
		if ( '' === $group || null === Schema::group( $group ) ) {
			return;
		}

		$query->set(
			'tax_query',
			array(
				array(
					'taxonomy' => Post_Types::TAXONOMY,
					'field'    => 'slug',
					'terms'    => Post_Types::type_slugs_for_group( $group ),
				),
			)
		);
	}

	/**
	 * Load the sidebar bundle only when editing a directory entry.
	 *
	 * @return void
	 */
	public static function enqueue_sidebar(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Post_Types::POST_TYPE !== $screen->post_type ) {
			return;
		}

		$asset_path = FLOTILLE_MANIFEST_PATH . 'build/directory/editor.asset.php';
		if ( ! file_exists( $asset_path ) || ! file_exists( FLOTILLE_MANIFEST_PATH . 'build/directory/editor.js' ) ) {
			return;
		}

		$asset = include $asset_path;
		/**
		 * Script handles (a bundled stylesheet's fake handle dropped).
		 *
		 * @var array<int, non-empty-string> $deps
		 */
		$deps = array_values(
			array_filter(
				(array) $asset['dependencies'],
				static function ( $handle ): bool {
					return is_string( $handle ) && '' !== $handle && ! str_contains( $handle, '.css' );
				}
			)
		);

		wp_enqueue_script(
			'flotille-manifest-editor',
			plugins_url( 'build/directory/editor.js', FLOTILLE_MANIFEST_FILE ),
			$deps,
			$asset['version'],
			true
		);

		wp_set_script_translations( 'flotille-manifest-editor', 'flotille-manifest', FLOTILLE_MANIFEST_PATH . 'languages' );

		// Only people who review entries see the "Featured entry" checkbox and its position (members never change their level).
		wp_add_inline_script(
			'flotille-manifest-editor',
			'window.flotilleManifestEditor = ' . wp_json_encode(
				array(
					'canSetLevel' => current_user_can( 'edit_others_' . Roles::CAP_PLURAL ),
					'featuredUrl' => Featured_Screen::url(),
				)
			) . ';',
			'before'
		);

		if ( file_exists( FLOTILLE_MANIFEST_PATH . 'build/directory/dataviews.css' ) ) {
			wp_enqueue_style(
				'flotille-manifest-dataviews',
				plugins_url( 'build/directory/dataviews.css', FLOTILLE_MANIFEST_FILE ),
				array( 'wp-components' ),
				$asset['version']
			);
		}
	}

	/**
	 * Add a Type column after the title.
	 *
	 * @param array<string,string> $columns Existing columns.
	 * @return array<string,string>
	 */
	public static function columns( array $columns ): array {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['flotille_manifest_type'] = __( 'Type', 'flotille-manifest' );
			}
		}
		return $out;
	}

	/**
	 * Render the Type column value.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public static function column_value( string $column, int $post_id ): void {
		if ( 'flotille_manifest_type' !== $column ) {
			return;
		}

		$slug = Post_Types::entry_type( $post_id );
		if ( '' === $slug ) {
			echo '<span aria-hidden="true">—</span>';
			return;
		}

		$type = Schema::type( $slug );
		echo esc_html( $type ? $type['label'] : $slug );
	}

	/**
	 * Add a type dropdown to the entry list filters.
	 *
	 * @param string $post_type Current list-table post type.
	 * @return void
	 */
	public static function type_filter_dropdown( string $post_type ): void {
		if ( Post_Types::POST_TYPE !== $post_type ) {
			return;
		}

		$types = Schema::types();
		if ( empty( $types ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters, core pattern.
		$current       = isset( $_GET[ Post_Types::TAXONOMY ] ) ? sanitize_key( wp_unslash( $_GET[ Post_Types::TAXONOMY ] ) ) : '';
		$current_group = isset( $_GET[ Post_Types::GROUP_QUERY_VAR ] ) ? sanitize_key( wp_unslash( $_GET[ Post_Types::GROUP_QUERY_VAR ] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$groups = Schema::groups();
		if ( ! empty( $groups ) ) {
			echo '<select name="' . esc_attr( Post_Types::GROUP_QUERY_VAR ) . '">';
			echo '<option value="">' . esc_html__( 'All groups', 'flotille-manifest' ) . '</option>';
			foreach ( $groups as $gslug => $group ) {
				printf(
					'<option value="%s"%s>%s</option>',
					esc_attr( $gslug ),
					selected( $current_group, $gslug, false ),
					esc_html( $group['label'] )
				);
			}
			echo '</select>';
		}

		echo '<select name="' . esc_attr( Post_Types::TAXONOMY ) . '">';
		echo '<option value="">' . esc_html__( 'All types', 'flotille-manifest' ) . '</option>';
		foreach ( $types as $slug => $type ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $slug ),
				selected( $current, $slug, false ),
				esc_html( $type['label'] )
			);
		}
		echo '</select>';
	}
}

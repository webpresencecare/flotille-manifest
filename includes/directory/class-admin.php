<?php
/**
 * The Directory's items of the Flotille Manifest menu (Menu): the Types & Fields
 * React screen and a "Submissions" link with a pending count.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers admin screens for the directory.
 */
class Admin {

	/**
	 * Parent menu slug — the entry post type's own menu.
	 */
	private const PARENT = 'edit.php?post_type=' . Post_Types::POST_TYPE;

	/**
	 * Types & Fields screen slug (kept public — the schema-editor enqueue
	 * elsewhere references it).
	 */
	public const TYPES_FIELDS_SLUG = 'flotille-manifest-types-fields';

	/**
	 * DOM id the Types & Fields React app mounts into.
	 */
	public const ROOT_ID = 'flotille-manifest-types-fields-root';

	/**
	 * React screens: slug => [ menu title, bundle base name, root id ].
	 *
	 * @return array<non-falsy-string,array<string,string>>
	 */
	private static function screens(): array {
		return array(
			self::TYPES_FIELDS_SLUG => array(
				'title'  => __( 'Types & Fields', 'flotille-manifest' ),
				'bundle' => 'types-fields',
				'root'   => self::ROOT_ID,
			),
		);
	}

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Add the React screen submenus + the Submissions link.
	 *
	 * @return void
	 */
	public static function menu(): void {
		foreach ( self::screens() as $slug => $screen ) {
			add_submenu_page(
				self::PARENT,
				$screen['title'],
				$screen['title'],
				'manage_options',
				$slug,
				static function () use ( $screen ) {
					self::render_screen( $screen );
				}
			);
		}

		$pending = self::pending_count();
		add_submenu_page(
			self::PARENT,
			__( 'Submissions awaiting review', 'flotille-manifest' ),
			$pending > 0
				? sprintf(
					/* translators: %s: pending count bubble markup. */
					__( 'Submissions %s', 'flotille-manifest' ),
					'<span class="awaiting-mod"><span class="pending-count">' . (int) $pending . '</span></span>'
				)
				: __( 'Submissions', 'flotille-manifest' ),
			'edit_posts',
			'edit.php?post_status=pending&post_type=' . Post_Types::POST_TYPE
		);
	}

	/**
	 * Count directory entries awaiting review.
	 *
	 * @return int
	 */
	public static function pending_count(): int {
		$counts = wp_count_posts( Post_Types::POST_TYPE );

		return isset( $counts->pending ) ? (int) $counts->pending : 0;
	}

	/**
	 * Render a React screen's host page.
	 *
	 * @param array<string,string> $screen Screen definition.
	 * @return void
	 */
	private static function render_screen( array $screen ): void {
		$built = file_exists( FLOTILLE_MANIFEST_PATH . 'build/directory/' . $screen['bundle'] . '.js' );

		printf(
			'<div class="wrap"><h1>%s</h1><div id="%s"></div>%s</div>',
			esc_html( $screen['title'] ),
			esc_attr( $screen['root'] ),
			$built ? '' : '<p><em>' . esc_html__( 'Run npm install && npm run build in the plugin folder.', 'flotille-manifest' ) . '</em></p>'
		);
	}

	/**
	 * Enqueue whichever React screen bundle matches the current admin page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public static function enqueue( string $hook_suffix ): void {
		foreach ( self::screens() as $slug => $screen ) {
			if ( Post_Types::POST_TYPE . '_page_' . $slug !== $hook_suffix ) {
				continue;
			}

			$asset_path = FLOTILLE_MANIFEST_PATH . 'build/directory/' . $screen['bundle'] . '.asset.php';
			if ( ! file_exists( $asset_path ) ) {
				return;
			}

			$asset  = include $asset_path;
			$handle = 'flotille-manifest-' . $screen['bundle'];

			wp_enqueue_script(
				$handle,
				plugins_url( 'build/directory/' . $screen['bundle'] . '.js', FLOTILLE_MANIFEST_FILE ),
				self::script_deps( $asset['dependencies'] ),
				$asset['version'],
				true
			);
			wp_set_script_translations( $handle, 'flotille-manifest', FLOTILLE_MANIFEST_PATH . 'languages' );

			if ( file_exists( FLOTILLE_MANIFEST_PATH . 'build/directory/dataviews.css' ) ) {
				wp_enqueue_style(
					'flotille-manifest-dataviews',
					plugins_url( 'build/directory/dataviews.css', FLOTILLE_MANIFEST_FILE ),
					array( 'wp-components' ),
					$asset['version']
				);
			}

			$style = FLOTILLE_MANIFEST_PATH . 'build/directory/style-' . $screen['bundle'] . '.css';
			if ( file_exists( $style ) ) {
				wp_enqueue_style(
					$handle,
					plugins_url( 'build/directory/style-' . $screen['bundle'] . '.css', FLOTILLE_MANIFEST_FILE ),
					array( 'flotille-manifest-dataviews' ),
					$asset['version']
				);
			}

			wp_add_inline_script(
				$handle,
				'window.flotilleManifest = ' . wp_json_encode(
					array(
						'root'          => $screen['root'],
						'restNamespace' => Rest::REST_NAMESPACE,
						'fieldTypes'    => Schema::FIELD_TYPES,
						'cardinalities' => Schema::CARDINALITIES,
					)
				) . ';',
				'before'
			);

			return;
		}//end foreach
	}

	/**
	 * Drop any stray non-script dependency (e.g. a bundled `.css` import that
	 * the dependency-extraction plugin turned into a fake handle).
	 *
	 * @param array<int,mixed> $deps Raw dependency handles.
	 * @return array<int,non-empty-string>
	 */
	private static function script_deps( array $deps ): array {
		return array_values(
			array_filter(
				$deps,
				static function ( $handle ): bool {
					return is_string( $handle ) && '' !== $handle && ! str_contains( $handle, '.css' );
				}
			)
		);
	}
}

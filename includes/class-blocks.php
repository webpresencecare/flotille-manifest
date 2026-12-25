<?php
/**
 * Blocks: registers every block built into build/blocks/ (one folder per block, each with its block.json) from the
 * manifest the build writes (build/blocks/blocks-manifest.php, `wp-scripts build --blocks-manifest`): WordPress reads
 * one PHP file instead of a block.json per block. The two steps of `wp_register_block_types_from_metadata_collection()`
 * are done here, so a part switched off on the site registers none of its blocks, the wall's blocks get their render
 * callbacks, and each block's scripts get the plugin's translations.
 *
 * @package Flotille\Manifest
 */

declare( strict_types=1 );

namespace Flotille\Manifest;

use WP_Block_Metadata_Registry;
use WP_Block_Type;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block registration.
 */
final class Blocks {

	/** Names of the Pixel Wall's blocks start with this; every other block belongs to the Directory. */
	public const WALL_PREFIX = 'flotille-manifest/pixel-wall';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_filter( 'block_categories_all', array( __CLASS__, 'category' ) );
	}

	/**
	 * The part a block belongs to.
	 *
	 * @param string $name Block name.
	 * @return string directory or wall.
	 */
	public static function part( string $name ): string {
		return str_starts_with( $name, self::WALL_PREFIX ) ? 'wall' : 'directory';
	}

	/**
	 * One "Flotille Manifest" group in the block inserter for the blocks of both parts.
	 *
	 * @param array<int, array<string, mixed>> $categories Registered block categories.
	 * @return array<int, array<string, mixed>>
	 */
	public static function category( $categories ): array {
		$categories = (array) $categories;
		if ( ! in_array( 'flotille-manifest', wp_list_pluck( $categories, 'slug' ), true ) ) {
			$categories[] = array(
				'slug'  => 'flotille-manifest',
				'title' => 'Flotille Manifest',
				'icon'  => null,
			);
		}
		return $categories;
	}

	/**
	 * Registers the built blocks of the parts that run on this site, and their script translations.
	 *
	 * @return void
	 */
	public static function register(): void {
		$path = FLOTILLE_MANIFEST_DIR . '/build/blocks';
		if ( ! is_readable( $path . '/blocks-manifest.php' ) ) {
			return;
		}
		wp_register_block_metadata_collection( $path, $path . '/blocks-manifest.php' );
		$callbacks = Wall\Part::render_callbacks();
		foreach ( WP_Block_Metadata_Registry::get_collection_block_metadata_files( $path ) as $file ) {
			$metadata = WP_Block_Metadata_Registry::get_metadata( $file );
			$name     = is_array( $metadata ) && isset( $metadata['name'] ) && is_string( $metadata['name'] ) ? $metadata['name'] : '';
			if ( '' === $name || ! Settings::part_on( self::part( $name ) ) ) {
				continue;
			}
			$args = isset( $callbacks[ $name ] ) ? array( 'render_callback' => $callbacks[ $name ] ) : array();
			self::set_script_translations( register_block_type_from_metadata( $file, $args ) );
		}
	}

	/**
	 * Core gives a block's scripts the text domain but looks for the translation files only in
	 * wp-content/languages/plugins/; ours ship in the plugin's languages/ folder. Only scripts that already use wp-i18n:
	 * the call would otherwise add it as a dependency.
	 *
	 * @param WP_Block_Type|false $block The registered block, or false.
	 * @return void
	 */
	private static function set_script_translations( $block ): void {
		if ( ! $block instanceof WP_Block_Type ) {
			return;
		}
		$scripts = wp_scripts();
		foreach ( array_unique( array_merge( $block->editor_script_handles, $block->script_handles, $block->view_script_handles ) ) as $handle ) {
			$script = $scripts->registered[ $handle ] ?? null;
			if ( $script && in_array( 'wp-i18n', $script->deps, true ) ) {
				wp_set_script_translations( $handle, 'flotille-manifest', FLOTILLE_MANIFEST_DIR . '/languages' );
			}
		}
	}
}

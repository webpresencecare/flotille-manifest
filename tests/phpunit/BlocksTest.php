<?php
/**
 * Block registration: one manifest for both parts, only the blocks of the parts that run, render callbacks for the
 * wall's blocks, translations from the plugin's folder, block icons from @wordpress/icons.
 *
 * @package Flotille\Manifest
 */

use Flotille\Manifest\Blocks;
use Flotille\Manifest\Settings;

/**
 * @covers \Flotille\Manifest\Blocks
 */
class BlocksTest extends Manifest_TestCase {

	/**
	 * The built manifest.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function manifest(): array {
		$manifest = require FLOTILLE_MANIFEST_DIR . '/build/blocks/blocks-manifest.php';
		$this->assertIsArray( $manifest, 'Run npm run build: it writes the manifest.' );
		return $manifest;
	}

	/**
	 * Unregisters the plugin's blocks, then registers them again with the current settings.
	 */
	private function register_again(): void {
		$registry = WP_Block_Type_Registry::get_instance();
		foreach ( $registry->get_all_registered() as $name => $block ) {
			if ( str_starts_with( $name, 'flotille-manifest/' ) ) {
				$registry->unregister( $name );
			}
		}
		Blocks::register();
	}

	public function tear_down(): void {
		$this->parts( true, false );
		$this->register_again();
		parent::tear_down();
	}

	public function test_the_manifest_lists_every_built_block(): void {
		$files = glob( FLOTILLE_MANIFEST_DIR . '/build/blocks/*/block.json' );
		$built = array_map( static fn( string $file ): string => basename( dirname( $file ) ), is_array( $files ) ? $files : array() );
		$this->assertEqualsCanonicalizing( $built, array_keys( $this->manifest() ) );
		$this->assertCount( 20, $built, 'Eleven Directory blocks, nine Pixel Wall blocks.' );
	}

	public function test_only_the_blocks_of_the_parts_that_run(): void {
		$registry = WP_Block_Type_Registry::get_instance();

		$this->parts( false, true );
		$this->register_again();
		$this->assertFalse( $registry->is_registered( 'flotille-manifest/list' ) );
		$this->assertTrue( $registry->is_registered( 'flotille-manifest/pixel-wall' ) );

		$this->parts( true, true );
		$this->register_again();
		foreach ( $this->manifest() as $metadata ) {
			$block = $registry->get_registered( $metadata['name'] );
			$this->assertNotNull( $block, $metadata['name'] );
			$this->assertSame( 'flotille-manifest', $block->category, $metadata['name'] );
			$this->assertNull( $block->icon, $metadata['name'] . ': icons come from @wordpress/icons, not Dashicons.' );
			if ( 'wall' === Blocks::part( $metadata['name'] ) ) {
				$this->assertIsCallable( $block->render_callback, $metadata['name'] );
			}
		}
	}

	public function test_part_of_a_block_name(): void {
		$this->assertSame( 'wall', Blocks::part( 'flotille-manifest/pixel-wall-sponsor-logo' ) );
		$this->assertSame( 'directory', Blocks::part( 'flotille-manifest/list' ) );
	}

	public function test_editor_script_translations_come_from_the_plugin(): void {
		$block = WP_Block_Type_Registry::get_instance()->get_registered( 'flotille-manifest/fields' );
		$this->assertNotNull( $block );
		$this->assertNotEmpty( $block->editor_script_handles );
		$this->assertSame( FLOTILLE_MANIFEST_DIR . '/languages', wp_scripts()->registered[ $block->editor_script_handles[0] ]->translations_path );
	}

	public function test_one_inserter_category_for_both_parts(): void {
		$slugs = array_column( Blocks::category( array() ), 'slug' );
		$this->assertSame( array( 'flotille-manifest' ), $slugs );
		$this->assertCount( 1, Blocks::category( array( array( 'slug' => 'flotille-manifest' ) ) ) );
		$this->assertTrue( Settings::part_on( 'directory' ) );
	}
}

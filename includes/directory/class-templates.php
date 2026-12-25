<?php
/**
 * Plugin-provided block templates for the directory (WP 6.7+
 * `register_block_template`). The active theme still wins if it ships its own
 * `single-flotille_mani_entry.html` etc.
 *
 * Generic by design — the single template shows the entry title, description,
 * the `flotille-manifest/fields` block (every field for the type) and
 * `flotille-manifest/related` (every linked relationship), so one template serves
 * every type without per-type files.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the directory block templates.
 */
class Templates {

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the templates, if core supports the API.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'register_block_template' ) ) {
			return;
		}

		register_block_template(
			'flotille-manifest//single-' . Post_Types::POST_TYPE,
			array(
				'title'       => __( 'Directory entry', 'flotille-manifest' ),
				'description' => __( 'A single directory entry: title, description, its fields, and every linked relationship.', 'flotille-manifest' ),
				'post_types'  => array( Post_Types::POST_TYPE ),
				'plugin'      => 'flotille-manifest',
				'content'     => self::single_content(),
			)
		);

		register_block_template(
			'flotille-manifest//archive-' . Post_Types::POST_TYPE,
			array(
				'title'       => __( 'Directory archive', 'flotille-manifest' ),
				'description' => __( 'The directory index — a filterable list of every entry.', 'flotille-manifest' ),
				'plugin'      => 'flotille-manifest',
				'content'     => self::list_content( __( 'Directory', 'flotille-manifest' ), false ),
			)
		);

		register_block_template(
			'flotille-manifest//taxonomy-' . Post_Types::TAXONOMY,
			array(
				'title'       => __( 'Directory type archive', 'flotille-manifest' ),
				'description' => __( 'One directory type — a filterable list scoped to that type.', 'flotille-manifest' ),
				'plugin'      => 'flotille-manifest',
				'content'     => self::list_content( '', true ),
			)
		);
	}

	/**
	 * Block markup for the single-entry template.
	 *
	 * @return string
	 */
	private static function single_content(): string {
		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->

<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60"},"blockGap":"var:preset|spacing|40"}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:var(--wp--preset--spacing--50);margin-bottom:var(--wp--preset--spacing--60)">
<!-- wp:post-title {"level":1} /-->

<!-- wp:post-terms {"term":"flotille_manifest_type","className":"flotille-manifest-entry__type","fontSize":"small"} /-->

<!-- wp:post-featured-image {"align":"wide","style":{"border":{"radius":"0.5rem"}}} /-->

<!-- wp:post-content {"layout":{"type":"constrained"}} /-->

<!-- wp:flotille-manifest/fields {"columns":2} /-->

<!-- wp:flotille-manifest/map {"align":"wide"} /-->

<!-- wp:flotille-manifest/related /-->

<!-- wp:flotille-manifest/claim /-->
</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}

	/**
	 * Block markup for an archive / taxonomy template. A normal Query Loop
	 * (`inherit: true`, so it follows the archive's own query) that the user
	 * can restyle block by block.
	 *
	 * @param string $title       Static heading, or '' to use the queried-object title.
	 * @param bool   $is_taxonomy Whether this is the per-type archive.
	 * @return string
	 */
	private static function list_content( string $title, bool $is_taxonomy ): string {
		$heading = '' !== $title
			? '<!-- wp:heading {"level":1} --><h1 class="wp-block-heading">' . esc_html( $title ) . '</h1><!-- /wp:heading -->'
			: '<!-- wp:query-title {"type":"archive","level":1} /-->';

		if ( $is_taxonomy ) {
			$heading .= "\n\n" . '<!-- wp:term-description /-->';
		}

		return '<!-- wp:template-part {"slug":"header","tagName":"header"} /-->

<!-- wp:group {"tagName":"main","style":{"spacing":{"margin":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|60"},"blockGap":"var:preset|spacing|40"}},"layout":{"type":"constrained"}} -->
<main class="wp-block-group" style="margin-top:var(--wp--preset--spacing--50);margin-bottom:var(--wp--preset--spacing--60)">
' . $heading . '

<!-- wp:query {"queryId":0,"query":{"perPage":12,"pages":0,"offset":0,"postType":"flotille_mani_entry","order":"asc","orderBy":"title","inherit":true},"namespace":"flotille-manifest/query","align":"wide"} -->
<div class="wp-block-query alignwide">
<!-- wp:post-template {"layout":{"type":"grid","columnCount":3}} -->
<!-- wp:post-featured-image {"isLink":true,"aspectRatio":"4/3","style":{"border":{"radius":"6px"}}} /-->

<!-- wp:post-title {"isLink":true,"level":3,"fontSize":"medium"} /-->

<!-- wp:post-terms {"term":"flotille_manifest_type","fontSize":"small"} /-->

<!-- wp:flotille-manifest/fields {"columns":1} /-->
<!-- /wp:post-template -->

<!-- wp:query-no-results -->
<!-- wp:paragraph -->
<p>' . esc_html__( 'No entries found.', 'flotille-manifest' ) . '</p>
<!-- /wp:paragraph -->
<!-- /wp:query-no-results -->

<!-- wp:query-pagination {"layout":{"type":"flex","justifyContent":"space-between"}} -->
<!-- wp:query-pagination-previous /-->
<!-- wp:query-pagination-numbers /-->
<!-- wp:query-pagination-next /-->
<!-- /wp:query-pagination -->
</div>
<!-- /wp:query -->
</main>
<!-- /wp:group -->

<!-- wp:template-part {"slug":"footer","tagName":"footer"} /-->';
	}
}

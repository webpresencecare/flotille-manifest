<?php
/**
 * Block patterns — starting layouts for a directory built from a normal Query
 * Loop (the `flotille-manifest/query` variation) plus the directory field / related
 * blocks. Every block in a pattern is meant to be restyled by the user.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the directory pattern category and patterns.
 */
class Patterns {

	/**
	 * Pattern category slug.
	 */
	private const CATEGORY = 'flotille-manifest';

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register the category + patterns.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}

		register_block_pattern_category(
			self::CATEGORY,
			array( 'label' => __( 'Directory', 'flotille-manifest' ) )
		);

		register_block_pattern(
			'flotille-manifest/grid',
			array(
				'title'       => __( 'Directory grid', 'flotille-manifest' ),
				'description' => __( 'A responsive grid of directory entries with image, title, type and fields.', 'flotille-manifest' ),
				'categories'  => array( self::CATEGORY, 'query' ),
				'blockTypes'  => array( 'core/query' ),
				'content'     => self::query( 'grid' ),
			)
		);

		register_block_pattern(
			'flotille-manifest/rows',
			array(
				'title'       => __( 'Directory rows', 'flotille-manifest' ),
				'description' => __( 'A vertical list of directory entries, media beside text.', 'flotille-manifest' ),
				'categories'  => array( self::CATEGORY, 'query' ),
				'blockTypes'  => array( 'core/query' ),
				'content'     => self::query( 'rows' ),
			)
		);

		register_block_pattern(
			'flotille-manifest/entry-detail',
			array(
				'title'       => __( 'Directory entry — detail layout', 'flotille-manifest' ),
				'description' => __( 'Title, image, description, all fields and every linked relationship. For a single-entry template or page.', 'flotille-manifest' ),
				'categories'  => array( self::CATEGORY ),
				'content'     => self::entry_detail(),
			)
		);
	}

	/**
	 * A `flotille-manifest/filters` + `flotille-manifest/query` Query Loop pattern in
	 * one of two layouts. Each card is wrapped in `flotille-manifest/entry-card`
	 * so the filters block actually has something to show/hide — without
	 * that wrapper, filters and query would just sit next to each other
	 * doing nothing to one another.
	 *
	 * @param string $layout 'grid' | 'rows'.
	 * @return string
	 */
	private static function query( string $layout ): string {
		$is_grid = 'grid' === $layout;

		$template_open = $is_grid
			? '<!-- wp:post-template {"layout":{"type":"grid","columnCount":3,"minimumColumnWidth":null}} -->'
			: '<!-- wp:post-template {"style":{"spacing":{"blockGap":"var:preset|spacing|40"}}} -->';

		$card_inner = $is_grid
			? '<!-- wp:post-featured-image {"isLink":true,"aspectRatio":"4/3","style":{"border":{"radius":"6px"}}} /-->

<!-- wp:post-title {"isLink":true,"level":3,"fontSize":"medium"} /-->

<!-- wp:post-terms {"term":"flotille_manifest_type","fontSize":"small"} /-->

<!-- wp:flotille-manifest/fields {"columns":1} /-->'
			: '<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|30"}},"layout":{"type":"flex","flexWrap":"nowrap"}} -->
<div class="wp-block-group"><!-- wp:post-featured-image {"isLink":true,"width":"160px","height":"120px","style":{"border":{"radius":"6px"}}} /-->

<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:post-title {"isLink":true,"level":3,"fontSize":"medium"} /-->

<!-- wp:post-terms {"term":"flotille_manifest_type","fontSize":"small"} /-->

<!-- wp:post-excerpt {"moreText":""} /--></div>
<!-- /wp:group --></div>
<!-- /wp:group -->';

		// The card block saves its inner blocks inside its own <div>: the pattern must carry the same wrapper, or the
		// editor reports the card as invalid when the pattern is inserted (or offered in the Query Loop toolbar).
		$card = '<!-- wp:flotille-manifest/entry-card -->
<div class="wp-block-flotille-manifest-entry-card">' . $card_inner . '</div>
<!-- /wp:flotille-manifest/entry-card -->';

		return '<!-- wp:flotille-manifest/filters {"align":"wide"} /-->

<!-- wp:query {"queryId":0,"query":{"perPage":12,"pages":0,"offset":0,"postType":"flotille_mani_entry","order":"asc","orderBy":"title","inherit":false},"namespace":"flotille-manifest/query","align":"wide"} -->
<div class="wp-block-query alignwide">
' . $template_open . '
' . $card . '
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
<!-- /wp:query -->';
	}

	/**
	 * Single-entry detail layout.
	 *
	 * @return string
	 */
	private static function entry_detail(): string {
		return '<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|40"}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group">
<!-- wp:post-title {"level":1} /-->

<!-- wp:post-terms {"term":"flotille_manifest_type","fontSize":"small"} /-->

<!-- wp:post-featured-image {"align":"wide","style":{"border":{"radius":"8px"}}} /-->

<!-- wp:post-content {"layout":{"type":"constrained"}} /-->

<!-- wp:flotille-manifest/fields {"columns":2} /-->

<!-- wp:flotille-manifest/map {"align":"wide"} /-->

<!-- wp:flotille-manifest/related /-->
</div>
<!-- /wp:group -->';
	}
}

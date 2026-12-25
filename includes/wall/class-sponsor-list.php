<?php
/**
 * The sponsor list blocks: a "Sponsor list" (order by, group by category) whose
 * inner blocks repeat for each category, a "Sponsor template" that repeats its
 * inner blocks for each live sponsor (like core's Query Loop + Post Template),
 * and the small blocks that show one sponsor's logo, name, categories, date and
 * price paid.
 *
 * @package Flotille\Manifest\Wall
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Wall;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds and renders the sponsor list.
 */
class Sponsor_List {

	/**
	 * Block context key carrying the group being rendered:
	 * array{id:int, name:string, items:int[]} — id > 0 = a category,
	 * 0 = sponsors without a category, -1 = not grouped.
	 */
	const CONTEXT = 'flotille-manifest/wallSponsorGroup';

	/** Sort keys the list accepts. */
	const KEYS = array( 'name', 'date', 'category', 'price' );

	/** Most sort levels. */
	const MAX_LEVELS = 4;

	/** Editor script handle shared by all the sponsor blocks. */

	/** Front-end + editor style handle of the sponsor blocks. */

	/**
	 * Block folder => render method.
	 */
	const BLOCKS = array(
		'sponsors'            => 'render_list',
		'sponsor-template'    => 'render_template',
		'sponsor-group-title' => 'render_group_title',
		'sponsor-logo'        => 'render_logo',
		'sponsor-name'        => 'render_name',
		'sponsor-categories'  => 'render_categories',
		'sponsor-date'        => 'render_date',
		'sponsor-price'       => 'render_price',
	);

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_route' ) );
	}

	// ---- Data ----

	/**
	 * One live sponsor, or null when the post is not a live placement.
	 *
	 * @param int $id Placement ID.
	 * @return array{id:int, label:string, url:string, img:string, alt:string, cats:array<int,string>, date:int, price:string}|null
	 */
	public static function sponsor( int $id ): ?array {
		$post = $id > 0 ? get_post( $id ) : null;
		if ( ! $post || Post_Types::PLACEMENT !== $post->post_type || Post_Types::STATE_LIVE !== Post_Types::placement_state( $post ) ) {
			return null;
		}

		$link_name = (string) get_post_meta( $post->ID, Post_Types::META_LINK_NAME, true );
		$label     = '' !== $link_name ? $link_name : html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$alt       = (string) get_post_meta( $post->ID, Post_Types::META_ALT, true );
		$thumb_id  = (int) get_post_thumbnail_id( $post->ID );

		$cats  = array();
		$terms = get_the_terms( $post, Post_Types::TAX_CATEGORY );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$cats[ (int) $term->term_id ] = $term->name;
			}
			uasort( $cats, 'strnatcasecmp' );
		}

		return array(
			'id'    => (int) $post->ID,
			'label' => (string) $label,
			'url'   => (string) get_post_meta( $post->ID, Post_Types::META_URL, true ),
			'img'   => $thumb_id ? (string) wp_get_attachment_image_url( $thumb_id, 'full' ) : '',
			'alt'   => '' !== $alt ? $alt : (string) $label,
			'cats'  => $cats,
			'date'  => (int) get_post_timestamp( $post ),
			'price' => (string) get_post_meta( $post->ID, Post_Types::META_PRICE_PAID, true ),
		);
	}

	/**
	 * Every live sponsor (unsorted).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function sponsors(): array {
		$query = new \WP_Query(
			array(
				'post_type'      => Post_Types::PLACEMENT,
				'post_status'    => 'publish',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- bounded, admin-curated set.
				'posts_per_page' => 500,
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		update_post_thumbnail_cache( $query );

		$out = array();
		foreach ( (array) $query->posts as $post ) {
			$sponsor = $post instanceof \WP_Post ? self::sponsor( $post->ID ) : null;
			if ( null !== $sponsor ) {
				$out[] = $sponsor;
			}
		}
		return $out;
	}

	/**
	 * Clean sort levels: known keys, each once, at most MAX_LEVELS, "asc" or
	 * "desc". Defaults to name ascending.
	 *
	 * @param mixed $order_by The orderBy attribute (list of {key, dir}).
	 * @return array<int, array{key:string, dir:string}>
	 */
	public static function levels( $order_by ): array {
		$out  = array();
		$seen = array();
		foreach ( is_array( $order_by ) ? $order_by : array() as $level ) {
			if ( ! is_array( $level ) ) {
				continue;
			}
			$key = (string) ( $level['key'] ?? '' );
			if ( ! in_array( $key, self::KEYS, true ) || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'key' => $key,
				'dir' => 'desc' === ( $level['dir'] ?? '' ) ? 'desc' : 'asc',
			);
			if ( count( $out ) >= self::MAX_LEVELS ) {
				break;
			}
		}
		return $out ? $out : array(
			array(
				'key' => 'name',
				'dir' => 'asc',
			),
		);
	}

	/**
	 * A sponsor's value for one sort key; null = no value (sorts last).
	 *
	 * @param array<string, mixed> $sponsor Sponsor.
	 * @param string               $key     Sort key.
	 * @return string|int|float|null
	 */
	private static function sort_value( array $sponsor, string $key ) {
		switch ( $key ) {
			case 'name':
				return (string) $sponsor['label'];
			case 'date':
				return (int) $sponsor['date'];
			case 'category':
				return $sponsor['cats'] ? (string) reset( $sponsor['cats'] ) : null;
			case 'price':
				return '' !== $sponsor['price'] ? (float) $sponsor['price'] : null;
		}
		return null;
	}

	/**
	 * Sort sponsors by the levels. Inside a category group the category level
	 * is skipped (it orders the groups instead). A sponsor without a value
	 * (no category, no price paid) comes after the others in either direction.
	 * Ties end on the name, then the ID, so the order never depends on the query.
	 *
	 * @param array<int, array<string, mixed>>          $sponsors Sponsors.
	 * @param array<int, array{key:string, dir:string}> $levels   Clean levels.
	 * @param bool                                      $grouped  Inside a category group.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sort( array $sponsors, array $levels, bool $grouped ): array {
		usort(
			$sponsors,
			static function ( $a, $b ) use ( $levels, $grouped ) {
				foreach ( $levels as $level ) {
					if ( $grouped && 'category' === $level['key'] ) {
						continue;
					}
					$va = self::sort_value( $a, $level['key'] );
					$vb = self::sort_value( $b, $level['key'] );
					if ( null === $va || null === $vb ) {
						if ( null === $va && null === $vb ) {
							continue;
						}
						return null === $va ? 1 : -1;
					}
					$cmp = is_string( $va ) ? strnatcasecmp( $va, (string) $vb ) : $va <=> $vb;
					if ( 0 !== $cmp ) {
						return 'desc' === $level['dir'] ? -$cmp : $cmp;
					}
				}
				$cmp = strnatcasecmp( (string) $a['label'], (string) $b['label'] );
				return 0 !== $cmp ? $cmp : $a['id'] <=> $b['id'];
			}
		);
		return $sponsors;
	}

	/**
	 * The list as groups of sponsor IDs. Not grouped: one group (id -1).
	 * Grouped: one group per category, ordered by name (in the direction of the
	 * "category" level when there is one); a sponsor in several categories is in
	 * each; sponsors without a category form a last group (id 0).
	 *
	 * @param array<int, array<string, mixed>>          $sponsors Sponsors.
	 * @param array<int, array{key:string, dir:string}> $levels   Clean levels.
	 * @param bool                                      $grouped  Group by category.
	 * @return array<int, array{id:int, name:string, items:int[]}>
	 */
	public static function groups( array $sponsors, array $levels, bool $grouped ): array {
		if ( ! $sponsors ) {
			return array();
		}
		if ( ! $grouped ) {
			return array(
				array(
					'id'    => -1,
					'name'  => '',
					'items' => wp_list_pluck( self::sort( $sponsors, $levels, false ), 'id' ),
				),
			);
		}

		$dir = 'asc';
		foreach ( $levels as $level ) {
			if ( 'category' === $level['key'] ) {
				$dir = $level['dir'];
			}
		}

		$buckets = array();
		$names   = array();
		$other   = array();
		foreach ( $sponsors as $sponsor ) {
			if ( ! $sponsor['cats'] ) {
				$other[] = $sponsor;
				continue;
			}
			foreach ( $sponsor['cats'] as $term_id => $name ) {
				$buckets[ $term_id ][] = $sponsor;
				$names[ $term_id ]     = $name;
			}
		}
		uksort(
			$buckets,
			static function ( $a, $b ) use ( $names, $dir ) {
				$cmp = strnatcasecmp( $names[ $a ], $names[ $b ] );
				$cmp = 0 !== $cmp ? $cmp : $a <=> $b;
				return 'desc' === $dir ? -$cmp : $cmp;
			}
		);

		$groups = array();
		foreach ( $buckets as $term_id => $items ) {
			$groups[] = array(
				'id'    => (int) $term_id,
				'name'  => (string) $names[ $term_id ],
				'items' => wp_list_pluck( self::sort( $items, $levels, true ), 'id' ),
			);
		}
		if ( $other ) {
			$groups[] = array(
				'id'    => 0,
				'name'  => '',
				'items' => wp_list_pluck( self::sort( $other, $levels, true ), 'id' ),
			);
		}
		return $groups;
	}

	// ---- Editor preview ----

	/**
	 * The editor's preview route: the same groups and sponsors the front end
	 * would show for an order and a grouping.
	 *
	 * @return void
	 */
	public static function register_route(): void {
		register_rest_route(
			'flotille-manifest/v1',
			'/wall/sponsors',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_preview' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'order' => array(
						'type'    => 'string',
						'default' => '',
					),
					'group' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Preview response. The price paid is only sent to users who manage the
	 * wall (others see a placeholder in the editor).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_preview( \WP_REST_Request $request ): \WP_REST_Response {
		$levels = array();
		foreach ( explode( ',', (string) $request->get_param( 'order' ) ) as $part ) {
			$bits     = explode( ':', $part );
			$levels[] = array(
				'key' => $bits[0],
				'dir' => $bits[1] ?? 'asc',
			);
		}
		$levels    = self::levels( $levels );
		$sponsors  = self::sponsors();
		$see_price = current_user_can( Post_Types::CAPABILITY );

		$out = array();
		foreach ( $sponsors as $sponsor ) {
			$cats = array();
			foreach ( $sponsor['cats'] as $term_id => $name ) {
				$cats[] = array(
					'id'   => $term_id,
					'name' => $name,
				);
			}
			$out[] = array(
				'id'    => $sponsor['id'],
				'label' => $sponsor['label'],
				'url'   => $sponsor['url'],
				'img'   => $sponsor['img'],
				'alt'   => $sponsor['alt'],
				'cats'  => $cats,
				'date'  => wp_date( 'c', $sponsor['date'] ),
				'price' => ( $see_price && '' !== $sponsor['price'] ) ? Post_Types::format_price( (float) $sponsor['price'] ) : '',
			);
		}

		return new \WP_REST_Response(
			array(
				'groups'   => self::groups( $sponsors, $levels, (bool) $request->get_param( 'group' ) ),
				'sponsors' => $out,
			)
		);
	}

	// ---- Rendering ----

	/**
	 * Render the inner blocks of $block with extra context values (the way
	 * core's Post Template renders one post).
	 *
	 * @param \WP_Block            $block  Block whose inner blocks to render.
	 * @param array<string, mixed> $values Context values to add.
	 * @return string
	 */
	private static function render_inner( \WP_Block $block, array $values ): string {
		$instance = $block->parsed_block;
		// A name no block has: the inner blocks render, the block's own supports do not.
		$instance['blockName'] = 'core/null';

		$filter = static function ( $context ) use ( $values ) {
			return array_merge( (array) $context, $values );
		};
		add_filter( 'render_block_context', $filter, 1 );
		$html = ( new \WP_Block( $instance ) )->render( array( 'dynamic' => false ) );
		remove_filter( 'render_block_context', $filter, 1 );

		return (string) $html;
	}

	/**
	 * Sponsor list: its inner blocks once, or once per category when grouped.
	 * Nothing at all while there is no live sponsor.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Saved inner content (unused: rendered per group).
	 * @param \WP_Block            $block      Block.
	 * @return string
	 */
	public static function render_list( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		$grouped = ! empty( $attributes['groupByCategory'] );
		$groups  = self::groups( self::sponsors(), self::levels( $attributes['orderBy'] ?? array() ), $grouped );
		if ( ! $groups ) {
			return '';
		}

		$html = '';
		foreach ( $groups as $group ) {
			$inner = self::render_inner( $block, array( self::CONTEXT => $group ) );
			$html .= $grouped ? '<div class="flotille-manifest-wall-sponsors__group">' . $inner . '</div>' : $inner;
		}

		return '<div ' . get_block_wrapper_attributes() . '>' . $html . '</div>';
	}

	/**
	 * The group from a block's context, or null.
	 *
	 * @param \WP_Block $block Block.
	 * @return array{id:int, name:string, items:int[]}|null
	 */
	private static function group( \WP_Block $block ): ?array {
		$group = $block->context[ self::CONTEXT ] ?? null;
		if ( ! is_array( $group ) || ! isset( $group['id'], $group['items'] ) || ! is_array( $group['items'] ) ) {
			return null;
		}
		return array(
			'id'    => (int) $group['id'],
			'name'  => (string) ( $group['name'] ?? '' ),
			'items' => array_map( 'intval', $group['items'] ),
		);
	}

	/**
	 * Sponsor template: its inner blocks once per sponsor of the group, as a list.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Saved inner content (unused).
	 * @param \WP_Block            $block      Block.
	 * @return string
	 */
	public static function render_template( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		$group = self::group( $block );
		if ( ! $group || ! $group['items'] ) {
			return '';
		}

		$items = '';
		foreach ( $group['items'] as $id ) {
			$inner  = self::render_inner(
				$block,
				array(
					'postId'   => (int) $id,
					'postType' => Post_Types::PLACEMENT,
				)
			);
			$items .= '<li class="flotille-manifest-wall-sponsor">' . $inner . '</li>';
		}

		$classes = '';
		if ( isset( $attributes['style']['elements']['link']['color']['text'] ) ) {
			$classes = 'has-link-color';
		}
		$label = $group['id'] > 0 ? $group['name'] : __( 'Sponsors', 'flotille-manifest' );

		return sprintf(
			'<ul %1$s>%2$s</ul>',
			get_block_wrapper_attributes(
				array(
					'class'      => $classes,
					'aria-label' => $label,
				)
			),
			$items
		);
	}

	/**
	 * Group title: the category's name (or the "no category" title); nothing
	 * when the list is not grouped.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block.
	 * @return string
	 */
	public static function render_group_title( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		$group = self::group( $block );
		if ( ! $group || $group['id'] < 0 ) {
			return '';
		}
		$other = trim( (string) ( $attributes['otherLabel'] ?? '' ) );
		$text  = $group['id'] > 0 ? $group['name'] : ( '' !== $other ? $other : __( 'Other sponsors', 'flotille-manifest' ) );
		$level = max( 1, min( 6, (int) ( $attributes['level'] ?? 3 ) ) );

		return sprintf( '<h%1$d %2$s>%3$s</h%1$d>', $level, get_block_wrapper_attributes(), esc_html( $text ) );
	}

	/**
	 * The sponsor of a card block, from the postId context.
	 *
	 * @param \WP_Block $block Block.
	 * @return array<string, mixed>|null
	 */
	private static function card_sponsor( \WP_Block $block ): ?array {
		return self::sponsor( (int) ( $block->context['postId'] ?? 0 ) );
	}

	/**
	 * Link attributes for a sponsor's website (same rel as the wall's logos).
	 *
	 * @param string $url Website.
	 * @return string
	 */
	private static function link_attrs( string $url ): string {
		$rel = trim( (string) Settings::get( 'rel' ) );
		return 'href="' . esc_url( $url ) . '" target="_blank"' . ( '' !== $rel ? ' rel="' . esc_attr( $rel ) . '"' : '' );
	}

	/**
	 * Sponsor logo, on its own box (white by default, like on the wall).
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block.
	 * @return string
	 */
	public static function render_logo( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		$s = self::card_sponsor( $block );
		if ( ! $s ) {
			return '';
		}
		$width   = max( 16, min( 600, (int) ( $attributes['width'] ?? 64 ) ) );
		$height  = max( 16, min( 600, (int) ( $attributes['height'] ?? 48 ) ) );
		$wrapper = get_block_wrapper_attributes( array( 'style' => sprintf( 'width:%dpx;height:%dpx', $width, $height ) ) );
		$img     = '' !== $s['img'] ? sprintf( '<img src="%s" alt="%s" loading="lazy" decoding="async" />', esc_url( $s['img'] ), esc_attr( $s['alt'] ) ) : '';

		if ( ! empty( $attributes['isLink'] ) && '' !== $s['url'] ) {
			return '<a ' . $wrapper . ' ' . self::link_attrs( $s['url'] ) . '>' . $img . '</a>';
		}
		return '<div ' . $wrapper . '>' . $img . '</div>';
	}

	/**
	 * Sponsor name (the link name, else the placement title), linked to the
	 * sponsor's website by default.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block.
	 * @return string
	 */
	public static function render_name( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		$s = self::card_sponsor( $block );
		if ( ! $s ) {
			return '';
		}
		$level = max( 0, min( 6, (int) ( $attributes['level'] ?? 0 ) ) );
		$tag   = $level ? 'h' . $level : 'p';
		$text  = esc_html( $s['label'] );
		if ( ( $attributes['isLink'] ?? true ) && '' !== $s['url'] ) {
			$text = '<a ' . self::link_attrs( $s['url'] ) . '>' . $text . '</a>';
		}
		return sprintf( '<%1$s %2$s>%3$s</%1$s>', $tag, get_block_wrapper_attributes(), $text );
	}

	/**
	 * Sponsor categories. In a category group the group's own category is left
	 * out by default; nothing when no category is left.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block.
	 * @return string
	 */
	public static function render_categories( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		$s = self::card_sponsor( $block );
		if ( ! $s ) {
			return '';
		}
		$cats  = $s['cats'];
		$group = self::group( $block );
		if ( ( $attributes['hideGroupCategory'] ?? true ) && $group && $group['id'] > 0 ) {
			unset( $cats[ $group['id'] ] );
		}
		if ( ! $cats ) {
			return '';
		}
		$separator = (string) ( $attributes['separator'] ?? ', ' );
		return '<p ' . get_block_wrapper_attributes() . '>' . esc_html( implode( $separator, $cats ) ) . '</p>';
	}

	/**
	 * Date added (the placement's publish date, when it went on the wall).
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block.
	 * @return string
	 */
	public static function render_date( array $attributes, string $content, \WP_Block $block ): string {
		unset( $content );
		$s = self::card_sponsor( $block );
		if ( ! $s || ! $s['date'] ) {
			return '';
		}
		$format = trim( (string) ( $attributes['format'] ?? '' ) );
		$format = '' !== $format ? $format : (string) get_option( 'date_format' );
		return sprintf(
			'<p %1$s><time datetime="%2$s">%3$s</time></p>',
			get_block_wrapper_attributes(),
			esc_attr( (string) wp_date( 'c', $s['date'] ) ),
			esc_html( (string) wp_date( $format, $s['date'] ) )
		);
	}

	/**
	 * Price paid, in the wall's currency; nothing when it is not set.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Unused.
	 * @param \WP_Block            $block      Block.
	 * @return string
	 */
	public static function render_price( array $attributes, string $content, \WP_Block $block ): string {
		unset( $attributes, $content );
		$s = self::card_sponsor( $block );
		if ( ! $s || '' === $s['price'] ) {
			return '';
		}
		return '<p ' . get_block_wrapper_attributes() . '>' . esc_html( Post_Types::format_price( (float) $s['price'] ) ) . '</p>';
	}
}

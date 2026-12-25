<?php
/**
 * Custom post types for the pixel wall:
 *
 * - flotille_mani_spot : a live sponsor logo on the wall (you create these).
 * - flotille_mani_req   : a member's request for an area, for one of their directory entries.
 *
 * Also owns the placement geometry meta box, its save/validation, the admin
 * list columns, and the helpers that turn posts into rectangles for the
 * front-end render and the collision checks.
 *
 * @package Flotille\Manifest\Wall
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Wall;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and manages the two post types.
 */
class Post_Types {

	const PLACEMENT = 'flotille_mani_spot';
	const REQUEST   = 'flotille_mani_req';

	const TAX_CATEGORY = 'flotille_manifest_wall_cat';

	const META_X           = '_flotille_manifest_wall_x';
	const META_Y           = '_flotille_manifest_wall_y';
	const META_W           = '_flotille_manifest_wall_w';
	const META_H           = '_flotille_manifest_wall_h';
	const META_URL         = '_flotille_manifest_wall_url';
	const META_LINK_NAME   = '_flotille_manifest_wall_link_name';
	const META_ALT         = '_flotille_manifest_wall_alt';
	const META_STATUS      = '_flotille_manifest_wall_status';
	const META_CONFLICT    = '_flotille_manifest_wall_conflict';
	const META_PLACEMENT   = '_flotille_manifest_wall_placement_id';
	const META_END         = '_flotille_manifest_wall_end';
	const META_PRICE_QUOTE = '_flotille_manifest_wall_price_quote';
	const META_PRICE_PAID  = '_flotille_manifest_wall_price_paid';
	// A member's request (and its placement): the directory entry it is for, who asked, what is due and by when,
	// the payment's order, when it was paid and by which order (0: by hand), and the entry's sponsorship end before and
	// after this payment (a refund puts the earlier one back only if no later payment moved it).
	const META_ENTRY      = '_flotille_manifest_wall_entry_id';
	const META_USER       = '_flotille_manifest_wall_user';
	const META_AMOUNT     = '_flotille_manifest_wall_amount';
	const META_PAY_BY     = '_flotille_manifest_wall_pay_by';
	const META_ORDER      = '_flotille_manifest_wall_order';
	const META_PAID_AT    = '_flotille_manifest_wall_paid_at';
	const META_PAID_BY    = '_flotille_manifest_wall_paid_by';
	const META_PREV_UNTIL = '_flotille_manifest_wall_prev_until';
	const META_SET_UNTIL  = '_flotille_manifest_wall_set_until';

	// Placement lifecycle on the wall, derived from the native post status
	// (plus the optional end date for a published placement):
	// live = publish and within its window; reserved = pending (area held, no
	// logo); scheduled = future (held until the publish date); expired =
	// publish but past the end date; hidden = draft / trash / anything else.
	const STATE_LIVE      = 'live';
	const STATE_RESERVED  = 'reserved';
	const STATE_SCHEDULED = 'scheduled';
	const STATE_EXPIRED   = 'expired';
	const STATE_HIDDEN    = 'hidden';

	// flotille_mani_req meta statuses: reserved (waiting for review, holds its area), approved (its placement holds
	// the area, waiting for payment), paid (the logo is live), expired (not paid in time), released (refused),
	// refunded.
	const STATUS_RESERVED = 'reserved';
	const STATUS_APPROVED = 'approved';
	const STATUS_PAID     = 'paid';
	const STATUS_EXPIRED  = 'expired';
	const STATUS_RELEASED = 'released';
	const STATUS_REFUNDED = 'refunded';

	const MENU_SLUG = \Flotille\Manifest\Menu::WALL;

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );

		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_' . self::PLACEMENT, array( __CLASS__, 'save_placement' ), 10, 1 );

		// Block editor (like posts): fields in sidebar panels, private notes as the content.
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_info' ) );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'guard_rest' ), 10, 3 );
		add_action( 'rest_after_insert_' . self::PLACEMENT, array( __CLASS__, 'after_rest_save' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'enqueue_editor' ) );
		add_filter( 'write_your_story', array( __CLASS__, 'notes_placeholder' ), 10, 2 );

		add_filter( 'manage_' . self::PLACEMENT . '_posts_columns', array( __CLASS__, 'placement_columns' ) );
		add_action( 'manage_' . self::PLACEMENT . '_posts_custom_column', array( __CLASS__, 'placement_column' ), 10, 2 );
		add_filter( 'manage_' . self::REQUEST . '_posts_columns', array( __CLASS__, 'request_columns' ) );
		add_action( 'manage_' . self::REQUEST . '_posts_custom_column', array( __CLASS__, 'request_column' ), 10, 2 );
	}

	/**
	 * Capability every Pixel Wall screen and action needs: the wall carries
	 * sponsor links and the requests carry sponsors' emails, so only site
	 * administrators manage them (not authors or contributors).
	 */
	const CAPABILITY = 'manage_options';

	/**
	 * Every primitive post-type capability mapped to CAPABILITY.
	 *
	 * @return array<string, string>
	 */
	private static function post_type_caps(): array {
		$keys = array( 'edit_posts', 'edit_others_posts', 'edit_private_posts', 'edit_published_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'create_posts' );
		return array_fill_keys( $keys, self::CAPABILITY );
	}

	/**
	 * Register both post types and their meta.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_post_type(
			self::PLACEMENT,
			array(
				'labels'       => array(
					'name'          => __( 'Placements', 'flotille-manifest' ),
					'singular_name' => __( 'Placement', 'flotille-manifest' ),
					'add_new_item'  => __( 'Add New Placement', 'flotille-manifest' ),
					'edit_item'     => __( 'Edit Placement', 'flotille-manifest' ),
					'menu_name'     => __( 'Placements', 'flotille-manifest' ),
					'all_items'     => __( 'Wall placements', 'flotille-manifest' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => \Flotille\Manifest\Menu::parent(),
				'show_in_rest' => true,
				'menu_icon'    => 'core/image',
				// The editor (content) holds the private notes; it also gives placements the block
				// editor, which WordPress only uses for post types that support it.
				'supports'     => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
				'capabilities' => self::post_type_caps(),
				'map_meta_cap' => true,
				'rewrite'      => false,
			)
		);

		register_post_type(
			self::REQUEST,
			array(
				'labels'       => array(
					'name'          => __( 'Requests', 'flotille-manifest' ),
					'singular_name' => __( 'Request', 'flotille-manifest' ),
					'edit_item'     => __( 'View Request', 'flotille-manifest' ),
					'menu_name'     => __( 'Requests', 'flotille-manifest' ),
					'all_items'     => __( 'Wall requests', 'flotille-manifest' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => \Flotille\Manifest\Menu::parent(),
				'show_in_rest' => false,
				'menu_icon'    => 'core/receipt',
				'supports'     => array( 'title' ),
				'capabilities' => array_merge( self::post_type_caps(), array( 'create_posts' => 'do_not_allow' ) ),
				'map_meta_cap' => true,
				'rewrite'      => false,
			)
		);

		register_taxonomy(
			self::TAX_CATEGORY,
			array( self::PLACEMENT, self::REQUEST ),
			array(
				'labels'            => array(
					'name'          => __( 'Categories', 'flotille-manifest' ),
					'singular_name' => __( 'Category', 'flotille-manifest' ),
					'menu_name'     => __( 'Categories', 'flotille-manifest' ),
					'add_new_item'  => __( 'Add New Category', 'flotille-manifest' ),
				),
				'public'            => false,
				'hierarchical'      => true,
				'show_ui'           => true,
				'show_in_menu'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'capabilities'      => array(
					'manage_terms' => self::CAPABILITY,
					'edit_terms'   => self::CAPABILITY,
					'delete_terms' => self::CAPABILITY,
					'assign_terms' => self::CAPABILITY,
				),
				'rewrite'           => false,
			)
		);

		$int_meta = array(
			self::META_X,
			self::META_Y,
			self::META_W,
			self::META_H,
		);
		// Only on the two post types that carry geometry — '' registered the keys (and
		// their absint sanitizer) for every post type on the site.
		foreach ( array( self::PLACEMENT, self::REQUEST ) as $post_type ) {
			foreach ( $int_meta as $key ) {
				register_post_meta(
					$post_type,
					$key,
					array(
						'type'              => 'integer',
						'single'            => true,
						'default'           => 0,
						'sanitize_callback' => 'absint',
						'show_in_rest'      => self::PLACEMENT === $post_type,
						'auth_callback'     => array( __CLASS__, 'can_edit' ),
					)
				);
			}
		}

		// The placement's other fields, edited in the block editor's sidebar (REST meta),
		// cleaned the same way as in the classic box.
		$text_meta = array(
			self::META_URL        => static fn( $v ) => esc_url_raw( (string) $v ),
			self::META_LINK_NAME  => static fn( $v ) => sanitize_text_field( (string) $v ),
			self::META_ALT        => static fn( $v ) => sanitize_text_field( (string) $v ),
			self::META_END        => static fn( $v ) => self::normalize_bound( (string) $v, true ),
			self::META_PRICE_PAID => static fn( $v ) => self::normalize_price( (string) $v ),
		);
		foreach ( $text_meta as $key => $sanitize ) {
			register_post_meta(
				self::PLACEMENT,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'sanitize_callback' => $sanitize,
					'show_in_rest'      => true,
					'auth_callback'     => array( __CLASS__, 'can_edit' ),
				)
			);
		}
	}

	/**
	 * Read-only REST field `flotille_manifest_wall` on placements: what the editor shows next to
	 * the fields (state note, conflict and transparency flags).
	 *
	 * @return void
	 */
	public static function register_rest_info(): void {
		register_rest_field(
			self::PLACEMENT,
			'flotille_manifest_wall',
			array(
				'get_callback' => static function ( array $data ): array {
					$id = (int) $data['id'];
					return array(
						'state'    => self::placement_state( $id ),
						'note'     => self::state_note( self::placement_state( $id ) ),
						'conflict' => (bool) get_post_meta( $id, self::META_CONFLICT, true ),
					);
				},
				'schema'       => array(
					'type'     => 'object',
					'context'  => array( 'edit' ),
					'readonly' => true,
				),
			)
		);
	}

	/**
	 * After a block-editor save: snap the area to the grid and flag a conflict,
	 * as the classic box does on save.
	 *
	 * @param \WP_Post $post Saved placement.
	 * @return void
	 */
	public static function after_rest_save( \WP_Post $post ): void {
		$rect = Geometry::snap_rect(
			array(
				'x' => (int) get_post_meta( $post->ID, self::META_X, true ),
				'y' => (int) get_post_meta( $post->ID, self::META_Y, true ),
				'w' => (int) get_post_meta( $post->ID, self::META_W, true ),
				'h' => (int) get_post_meta( $post->ID, self::META_H, true ),
			),
			(int) Settings::get( 'snap' )
		);
		foreach ( array(
			'x' => self::META_X,
			'y' => self::META_Y,
			'w' => self::META_W,
			'h' => self::META_H,
		) as $k => $key ) {
			update_post_meta( $post->ID, $key, $rect[ $k ] );
		}
		self::update_conflict( $post->ID, $rect );
	}

	/**
	 * Flag (do not block) an out-of-bounds or colliding placement, but only
	 * while it is actually on the wall.
	 *
	 * @param int                $post_id Placement ID.
	 * @param array<string, int> $rect    Its snapped area.
	 * @return void
	 */
	public static function update_conflict( int $post_id, array $rect ): void {
		$conflict = false;
		if ( self::STATE_HIDDEN !== self::placement_state( $post_id ) ) {
			$conflict = ! Geometry::is_valid(
				$rect,
				(int) Settings::get( 'canvas_w' ),
				(int) Settings::get( 'canvas_h' ),
				(int) Settings::get( 'min_w' ),
				(int) Settings::get( 'min_h' )
			) || Geometry::collides( $rect, self::occupied_rects( $post_id, 0 ), (int) Settings::get( 'buffer' ) );
		}
		update_post_meta( $post_id, self::META_CONFLICT, $conflict ? 1 : 0 );
	}

	/**
	 * The status explanation shown with the placement fields (HTML, kses-safe).
	 *
	 * @return string
	 */
	public static function status_help(): string {
		return wp_kses_post( __( 'This placement follows its <strong>status</strong>: <strong>Published</strong> = live on the wall · <strong>Pending Review</strong> = the area is reserved (shown in the reserved area colour, no logo) · a <strong>scheduled</strong> future publish date holds the area until then · <strong>Draft</strong> = off the wall.', 'flotille-manifest' ) );
	}

	/**
	 * One-line note for a placement state ('' for live).
	 *
	 * @param string $state A STATE_* value.
	 * @return string
	 */
	public static function state_note( string $state ): string {
		$notes = array(
			self::STATE_RESERVED  => __( 'Currently reserved (Pending Review) — the area is held and shown in the reserved area colour, without a logo.', 'flotille-manifest' ),
			self::STATE_SCHEDULED => __( 'Scheduled — the area is held until the publish date, then the logo goes live automatically.', 'flotille-manifest' ),
			self::STATE_HIDDEN    => __( 'Draft — this placement is not on the wall and does not hold any space.', 'flotille-manifest' ),
			self::STATE_EXPIRED   => 'reserve' === Settings::get( 'expiry_mode' )
				? __( 'Past its end date — the logo is hidden and the area stays reserved (as set in Flotille Manifest → Settings (Pixel Wall tab)).', 'flotille-manifest' )
				: __( 'Past its end date — the logo is hidden and the area is free again (as set in Flotille Manifest → Settings (Pixel Wall tab)).', 'flotille-manifest' ),
		);
		return $notes[ $state ] ?? '';
	}

	/**
	 * Placeholder of the placement's content: the private notes.
	 *
	 * @param string   $text Core placeholder.
	 * @param \WP_Post $post Post being edited.
	 * @return string
	 */
	public static function notes_placeholder( $text, $post ) {
		if ( $post instanceof \WP_Post && self::PLACEMENT === $post->post_type ) {
			return __( 'Private notes, never shown on the site: links to the order or invoice, contact details, the sponsor’s directory entry…', 'flotille-manifest' );
		}
		return $text;
	}

	/**
	 * Block editor of a placement: the sidebar panels (build/placement-editor.js),
	 * plus a notice left by an action on a request (classic admin notices do not show there).
	 *
	 * @return void
	 */
	public static function enqueue_editor(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::PLACEMENT !== $screen->post_type ) {
			return;
		}
		$handle = 'flotille-manifest-wall-placement-editor';
		Block::register_built_script( $handle, 'placement-editor' );
		wp_enqueue_script( $handle );
		wp_add_inline_script(
			$handle,
			'window.flotilleManifestWallPlacement = ' . wp_json_encode(
				array(
					'snap'          => (int) Settings::get( 'snap' ),
					'pricePerPixel' => (float) Settings::get( 'price_per_pixel' ),
					'currency'      => \Flotille\Manifest\Payments::money_format()['sign'],
					'statusHelp'    => self::status_help(),
					'notice'        => Admin::take_notice(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Meta auth callback.
	 *
	 * @return bool
	 */
	public static function can_edit(): bool {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * The placements' REST routes (/wp/v2/flotille_mani_spot, with its revisions
	 * and autosaves) are for the block editor only. WordPress would let anyone
	 * read a published placement there, private notes and price paid included,
	 * so every request needs CAPABILITY. The wall and the sponsor list blocks
	 * never use these routes.
	 *
	 * @param mixed                $response Response so far (a WP_Error or null).
	 * @param array<string, mixed> $handler  Route handler.
	 * @param \WP_REST_Request     $request  Request.
	 * @return mixed
	 */
	public static function guard_rest( $response, $handler, $request ) {
		unset( $handler );
		// Checked even when WordPress already has an error (for example a missing parameter): outsiders are refused.
		if ( ! $request instanceof \WP_REST_Request ) {
			return $response;
		}
		// Core matches routes in any letter case (/wp/v2/FLOTILLE_MANI_SPOT), so this pattern does too.
		if ( ! preg_match( '#^/wp/v2/' . preg_quote( self::PLACEMENT, '#' ) . '(/|$)#i', $request->get_route() ) || current_user_can( self::CAPABILITY ) ) {
			return $response;
		}
		return new \WP_Error(
			'rest_forbidden',
			// phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own message, already translated by WordPress.
			__( 'Sorry, you are not allowed to do that.' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	// ---- Rectangle helpers ----

	/**
	 * Normalise a stored bound to "Y-m-d H:i" for comparison. A bare date is
	 * widened to the start of that day for a start bound and the end of the day
	 * for an end bound, so a date-only end stays inclusive.
	 *
	 * @param string $value  Stored value ("Y-m-d" or "Y-m-d H:i" / "Y-m-d\TH:i").
	 * @param bool   $is_end Whether this is the end bound.
	 * @return string "" when unset / unparseable.
	 */
	public static function normalize_bound( string $value, bool $is_end ): string {
		$value = trim( str_replace( 'T', ' ', $value ) );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			return $value . ( $is_end ? ' 23:59' : ' 00:00' );
		}
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2})/', $value, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * Placement lifecycle state, from the native post status plus — for a
	 * published placement — the optional end date.
	 *
	 * - publish  → live (or expired, once past the end date)
	 * - pending  → reserved (area held, no logo yet)
	 * - future   → scheduled (WordPress flips it to publish on its date)
	 * - anything else (draft, trash, …) → hidden
	 *
	 * @param \WP_Post|int $post Placement post or ID.
	 * @return string One of the STATE_* constants.
	 */
	public static function placement_state( $post ): string {
		$post = get_post( $post );
		if ( ! $post ) {
			return self::STATE_HIDDEN;
		}

		$now = current_time( 'Y-m-d H:i' );

		switch ( $post->post_status ) {
			case 'pending':
				return self::STATE_RESERVED;

			case 'future':
				// If cron is lagging and the date has already passed, treat it as live.
				return get_post_time( 'Y-m-d H:i', false, $post ) <= $now
					? self::STATE_LIVE
					: self::STATE_SCHEDULED;

			case 'publish':
				$end = self::normalize_bound( (string) get_post_meta( $post->ID, self::META_END, true ), true );
				return ( '' !== $end && $end < $now ) ? self::STATE_EXPIRED : self::STATE_LIVE;

			default:
				return self::STATE_HIDDEN;
		}
	}

	/**
	 * Whether a placement in the given state should still block its area from
	 * new requests. Live / reserved / scheduled always block; an expired
	 * placement blocks only when the expiry mode is "reserve"; hidden never
	 * blocks.
	 *
	 * @param string $state One of the STATE_* constants.
	 * @return bool
	 */
	public static function state_blocks_space( string $state ): bool {
		switch ( $state ) {
			case self::STATE_LIVE:
			case self::STATE_RESERVED:
			case self::STATE_SCHEDULED:
				return true;
			case self::STATE_EXPIRED:
				return 'reserve' === Settings::get( 'expiry_mode' );
			default:
				return false;
		}
	}

	/**
	 * Placements that touch the wall (published, pending or scheduled), each
	 * tagged with its lifecycle state. Drafts / trashed placements are left out.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_placements(): array {
		$query = new \WP_Query(
			array(
				'post_type'      => self::PLACEMENT,
				'post_status'    => array( 'publish', 'future', 'pending' ),
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- bounded, admin-curated set.
				'posts_per_page' => 500,
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$rows = array();
		foreach ( (array) $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$state = self::placement_state( $post );
			if ( self::STATE_HIDDEN === $state ) {
				continue;
			}
			$thumb_id = get_post_thumbnail_id( $post->ID );
			$end      = (string) get_post_meta( $post->ID, self::META_END, true );
			$cats     = wp_get_object_terms( $post->ID, self::TAX_CATEGORY, array( 'fields' => 'names' ) );
			$rows[]   = array(
				'id'        => $post->ID,
				'x'         => (int) get_post_meta( $post->ID, self::META_X, true ),
				'y'         => (int) get_post_meta( $post->ID, self::META_Y, true ),
				'w'         => (int) get_post_meta( $post->ID, self::META_W, true ),
				'h'         => (int) get_post_meta( $post->ID, self::META_H, true ),
				'url'       => (string) get_post_meta( $post->ID, self::META_URL, true ),
				'link_name' => (string) get_post_meta( $post->ID, self::META_LINK_NAME, true ),
				'alt'       => (string) get_post_meta( $post->ID, self::META_ALT, true ),
				'img'       => $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'full' ) : '',
				'status'    => $post->post_status,
				'end'       => $end,
				'state'     => $state,
				'cats'      => is_wp_error( $cats ) ? array() : $cats,
			);
		}//end foreach
		return $rows;
	}

	/**
	 * Reserved requests as rects (conflicting ones excluded — see below).
	 *
	 * @return array<int, array<string, int>>
	 */
	public static function get_reserved_requests(): array {
		$query = new \WP_Query(
			array(
				'post_type'      => self::REQUEST,
				'post_status'    => 'publish',
				// phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- bounded, admin-curated set.
				'posts_per_page' => 500,
				'no_found_rows'  => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- low-volume, admin-curated set.
				'meta_query'     => array(
					array(
						'key'   => self::META_STATUS,
						'value' => self::STATUS_RESERVED,
					),
				),
			)
		);

		$rows = array();
		foreach ( (array) $query->posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			// A request that was invalid or colliding at submission never holds space or
			// shows on the wall — otherwise one junk submission with huge coordinates could
			// grey out the whole wall. It stays in the Requests list, flagged as a conflict.
			if ( get_post_meta( $post->ID, self::META_CONFLICT, true ) ) {
				continue;
			}
			$rows[] = array(
				'id' => $post->ID,
				'x'  => (int) get_post_meta( $post->ID, self::META_X, true ),
				'y'  => (int) get_post_meta( $post->ID, self::META_Y, true ),
				'w'  => (int) get_post_meta( $post->ID, self::META_W, true ),
				'h'  => (int) get_post_meta( $post->ID, self::META_H, true ),
			);
		}
		return $rows;
	}

	/**
	 * Every rectangle that blocks new space: active placements that still block
	 * (live, scheduled, or — under "reserve" expiry mode — expired) plus
	 * reserved requests, optionally excluding one post of each type (the one
	 * being saved / approved).
	 *
	 * @param int $exclude_placement Placement ID to skip.
	 * @param int $exclude_request   Request ID to skip.
	 * @return array<int, array<string, int>>
	 */
	public static function occupied_rects( int $exclude_placement = 0, int $exclude_request = 0 ): array {
		$rects = array();

		foreach ( self::get_placements() as $row ) {
			if ( $row['id'] === $exclude_placement ) {
				continue;
			}
			if ( ! self::state_blocks_space( $row['state'] ) ) {
				continue;
			}
			$rects[] = array(
				'x' => $row['x'],
				'y' => $row['y'],
				'w' => $row['w'],
				'h' => $row['h'],
			);
		}

		foreach ( self::get_reserved_requests() as $row ) {
			if ( $row['id'] === $exclude_request ) {
				continue;
			}
			$rects[] = array(
				'x' => $row['x'],
				'y' => $row['y'],
				'w' => $row['w'],
				'h' => $row['h'],
			);
		}

		return $rects;
	}

	// ---- Placement meta box ----

	/**
	 * Register the geometry meta box.
	 *
	 * @return void
	 */
	public static function add_meta_box(): void {
		// In the block editor the fields are sidebar panels (enqueue_editor()); this box is
		// the fallback for the classic editor (e.g. the Classic Editor plugin).
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && self::PLACEMENT === $screen->post_type && $screen->is_block_editor() ) {
			// custom-fields support is only there so the fields reach the REST API: no
			// "Custom fields" box (shown to users who switched it on in the editor).
			remove_meta_box( 'postcustom', self::PLACEMENT, 'normal' );
			return;
		}
		add_meta_box(
			'flotille-manifest-wall-geometry',
			__( 'Placement geometry & link', 'flotille-manifest' ),
			array( __CLASS__, 'render_meta_box' ),
			self::PLACEMENT,
			'normal',
			'high'
		);

		// The featured image is the logo: move core's box from the bottom of the
		// side column to its top (re-adding the same id moves it).
		global $wp_meta_boxes;
		$box = $wp_meta_boxes[ self::PLACEMENT ]['side']['low']['postimagediv'] ?? null;
		if ( is_array( $box ) ) {
			add_meta_box( 'postimagediv', $box['title'], $box['callback'], self::PLACEMENT, 'side', 'high', $box['args'] );
		}
	}

	/**
	 * Render the geometry meta box.
	 *
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public static function render_meta_box( \WP_Post $post ): void {
		wp_nonce_field( 'flotille_manifest_wall_save_placement', 'flotille_manifest_wall_geometry_nonce' );

		$snap     = (int) Settings::get( 'snap' );
		$vals     = array(
			'x'         => (int) get_post_meta( $post->ID, self::META_X, true ),
			'y'         => (int) get_post_meta( $post->ID, self::META_Y, true ),
			'w'         => (int) get_post_meta( $post->ID, self::META_W, true ),
			'h'         => (int) get_post_meta( $post->ID, self::META_H, true ),
			'url'       => (string) get_post_meta( $post->ID, self::META_URL, true ),
			'link_name' => (string) get_post_meta( $post->ID, self::META_LINK_NAME, true ),
			'alt'       => (string) get_post_meta( $post->ID, self::META_ALT, true ),
			'end'       => (string) get_post_meta( $post->ID, self::META_END, true ),
			'paid'      => (string) get_post_meta( $post->ID, self::META_PRICE_PAID, true ),
		);
		$conflict = (bool) get_post_meta( $post->ID, self::META_CONFLICT, true );

		echo '<style>.flotille-manifest-wall-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:8px 0}.flotille-manifest-wall-grid label{display:block;font-weight:600}.flotille-manifest-wall-field{margin:10px 0}.flotille-manifest-wall-field input[type=url],.flotille-manifest-wall-field input[type=text]{width:100%}.flotille-manifest-wall-field input[type=number]{width:10em}</style>';

		wp_admin_notice(
			self::status_help(),
			array(
				'type'               => 'info',
				'additional_classes' => array( 'inline' ),
			)
		);
		if ( $conflict ) {
			wp_admin_notice(
				esc_html__( 'This placement currently overlaps another placement or a reserved request (including the spacing buffer). Adjust the coordinates.', 'flotille-manifest' ),
				array(
					'type'               => 'error',
					'additional_classes' => array( 'inline' ),
				)
			);
		}

		printf(
			'<p class="description">%s</p>',
			esc_html(
				sprintf(
					/* translators: %d is the grid step in pixels. */
					__( 'Coordinates are measured from the top-left of the wall, in wall pixels, and snap to a %d px grid on save.', 'flotille-manifest' ),
					$snap
				)
			)
		);

		echo '<div class="flotille-manifest-wall-grid">';
		foreach ( array(
			'x' => __( 'X', 'flotille-manifest' ),
			'y' => __( 'Y', 'flotille-manifest' ),
			'w' => __( 'Width', 'flotille-manifest' ),
			'h' => __( 'Height', 'flotille-manifest' ),
		) as $key => $label ) {
			printf(
				'<div><label for="flotille-manifest-wall-%1$s">%2$s</label><input type="number" step="%3$d" min="0" id="flotille-manifest-wall-%1$s" name="flotille_manifest_wall_%1$s" value="%4$d" /></div>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( (string) $snap ),
				(int) $vals[ $key ]
			);
		}
		echo '</div>';

		printf(
			'<div class="flotille-manifest-wall-field"><label for="flotille-manifest-wall-url"><strong>%s</strong></label><input type="url" id="flotille-manifest-wall-url" name="flotille_manifest_wall_url" value="%s" placeholder="https://example.com/?utm_source=pixel-wall" /></div>',
			esc_html__( 'Target URL', 'flotille-manifest' ),
			esc_attr( $vals['url'] )
		);
		printf(
			'<div class="flotille-manifest-wall-field"><label for="flotille-manifest-wall-link-name"><strong>%s</strong></label><input type="text" id="flotille-manifest-wall-link-name" name="flotille_manifest_wall_link_name" value="%s" /><p class="description">%s</p></div>',
			esc_html__( 'Link name (shown on hover)', 'flotille-manifest' ),
			esc_attr( $vals['link_name'] ),
			esc_html__( 'If left empty, the placement title is used.', 'flotille-manifest' )
		);
		printf(
			'<div class="flotille-manifest-wall-field"><label for="flotille-manifest-wall-alt"><strong>%s</strong></label><input type="text" id="flotille-manifest-wall-alt" name="flotille_manifest_wall_alt" value="%s" /></div>',
			esc_html__( 'Image alt text', 'flotille-manifest' ),
			esc_attr( $vals['alt'] )
		);

		printf(
			'<div class="flotille-manifest-wall-field"><label for="flotille-manifest-wall-end"><strong>%s</strong></label><input type="datetime-local" id="flotille-manifest-wall-end" name="flotille_manifest_wall_end" value="%s" /><p class="description">%s</p></div>',
			esc_html__( 'End date & time (optional)', 'flotille-manifest' ),
			esc_attr( self::datetime_input_value( $vals['end'], true ) ),
			esc_html__( 'The start date is the placement’s publish date. Once this end date passes, the placement is removed and the area is freed or kept reserved, as set in the Pixel Wall settings.', 'flotille-manifest' )
		);

		$state_note = self::state_note( self::placement_state( $post ) );
		if ( '' !== $state_note ) {
			echo '<p class="description">' . esc_html( $state_note ) . '</p>';
		}

		$ppp = (float) Settings::get( 'price_per_pixel' );
		if ( $ppp > 0 ) {
			$area = max( 0, $vals['w'] ) * max( 0, $vals['h'] );
			printf(
				'<p class="description"><strong>%1$s</strong> %2$s</p>',
				esc_html__( 'Price at the current rate:', 'flotille-manifest' ),
				esc_html( self::format_price( $area * $ppp ) )
			);
		}

		printf(
			'<div class="flotille-manifest-wall-field"><label for="flotille-manifest-wall-price-paid"><strong>%1$s</strong></label> <input type="number" id="flotille-manifest-wall-price-paid" name="flotille_manifest_wall_price_paid" value="%2$s" min="0" step="0.01" /> %3$s<p class="description">%4$s</p></div>',
			esc_html__( 'Price paid (optional)', 'flotille-manifest' ),
			esc_attr( $vals['paid'] ),
			esc_html( \Flotille\Manifest\Payments::money_format()['sign'] ),
			esc_html__( 'What the sponsor paid: filled in when a request is paid. Used to sort the sponsor list; shown only where a Sponsor price block is added.', 'flotille-manifest' )
		);
	}

	/**
	 * A price typed by the owner ("480", "480.5", "480,50") as a stored
	 * decimal string, or '' when empty or not a number.
	 *
	 * @param string $raw Raw input.
	 * @return string
	 */
	public static function normalize_price( string $raw ): string {
		$raw = str_replace( array( ' ', "\xC2\xA0", ',' ), array( '', '', '.' ), trim( $raw ) );
		if ( ! preg_match( '/^\d+(?:\.\d+)?$/', $raw ) ) {
			return '';
		}
		$amount = round( (float) $raw, 2 );
		return ( floor( $amount ) === $amount ) ? (string) (int) $amount : number_format( $amount, 2, '.', '' );
	}

	/**
	 * Stored bound ("Y-m-d H:i", or a bare "Y-m-d") as a value for a
	 * datetime-local input ("Y-m-d\TH:i").
	 *
	 * @param string $stored Stored value.
	 * @param bool   $is_end Whether this is the end bound.
	 * @return string
	 */
	private static function datetime_input_value( string $stored, bool $is_end ): string {
		$normalized = self::normalize_bound( $stored, $is_end );
		return '' === $normalized ? '' : str_replace( ' ', 'T', $normalized );
	}

	/**
	 * Format a price (Payments::amount_text(): the store currency with FluentCart, else a plain number).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function format_price( float $amount ): string {
		return \Flotille\Manifest\Payments::amount_text( $amount );
	}

	/**
	 * Save the geometry meta box.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public static function save_placement( int $post_id ): void {
		if ( ! isset( $_POST['flotille_manifest_wall_geometry_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['flotille_manifest_wall_geometry_nonce'] ) ), 'flotille_manifest_wall_save_placement' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( $post_id < 1 || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$snap = (int) Settings::get( 'snap' );
		$rect = Geometry::snap_rect(
			array(
				'x' => isset( $_POST['flotille_manifest_wall_x'] ) ? (int) $_POST['flotille_manifest_wall_x'] : 0,
				'y' => isset( $_POST['flotille_manifest_wall_y'] ) ? (int) $_POST['flotille_manifest_wall_y'] : 0,
				'w' => isset( $_POST['flotille_manifest_wall_w'] ) ? (int) $_POST['flotille_manifest_wall_w'] : 0,
				'h' => isset( $_POST['flotille_manifest_wall_h'] ) ? (int) $_POST['flotille_manifest_wall_h'] : 0,
			),
			$snap
		);

		update_post_meta( $post_id, self::META_X, $rect['x'] );
		update_post_meta( $post_id, self::META_Y, $rect['y'] );
		update_post_meta( $post_id, self::META_W, $rect['w'] );
		update_post_meta( $post_id, self::META_H, $rect['h'] );

		$url = isset( $_POST['flotille_manifest_wall_url'] ) ? esc_url_raw( wp_unslash( $_POST['flotille_manifest_wall_url'] ) ) : '';
		update_post_meta( $post_id, self::META_URL, $url );

		$link_name = isset( $_POST['flotille_manifest_wall_link_name'] ) ? sanitize_text_field( wp_unslash( $_POST['flotille_manifest_wall_link_name'] ) ) : '';
		update_post_meta( $post_id, self::META_LINK_NAME, $link_name );

		$alt = isset( $_POST['flotille_manifest_wall_alt'] ) ? sanitize_text_field( wp_unslash( $_POST['flotille_manifest_wall_alt'] ) ) : '';
		update_post_meta( $post_id, self::META_ALT, $alt );

		$raw = isset( $_POST['flotille_manifest_wall_end'] ) ? sanitize_text_field( wp_unslash( $_POST['flotille_manifest_wall_end'] ) ) : '';
		$raw = trim( str_replace( 'T', ' ', $raw ) );
		if ( preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $raw ) ) {
			$end = $raw;
		} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			$end = $raw . ' 23:59';
		} else {
			$end = '';
		}
		update_post_meta( $post_id, self::META_END, $end );

		$paid = isset( $_POST['flotille_manifest_wall_price_paid'] ) ? self::normalize_price( sanitize_text_field( wp_unslash( $_POST['flotille_manifest_wall_price_paid'] ) ) ) : '';
		if ( '' === $paid ) {
			delete_post_meta( $post_id, self::META_PRICE_PAID );
		} else {
			update_post_meta( $post_id, self::META_PRICE_PAID, $paid );
		}

		self::update_conflict( $post_id, $rect );
	}

	// ---- Admin columns ----

	/**
	 * Placement list columns.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function placement_columns( array $columns ): array {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['flotille_manifest_wall_logo']   = __( 'Logo', 'flotille-manifest' );
				$new['flotille_manifest_wall_coords'] = __( 'Area', 'flotille-manifest' );
				$new['flotille_manifest_wall_link']   = __( 'Link', 'flotille-manifest' );
				$new['flotille_manifest_wall_state']  = __( 'State', 'flotille-manifest' );
			}
		}
		return $new;
	}

	/**
	 * Placement column output.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public static function placement_column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'flotille_manifest_wall_logo':
				// The whole logo, scaled down: the square "thumbnail" size would crop a wide one.
				$thumb = get_the_post_thumbnail( $post_id, 'medium', array( 'style' => 'width:auto;height:auto;max-width:80px;max-height:60px' ) );
				echo $thumb ? wp_kses_post( $thumb ) : '&mdash;';
				break;
			case 'flotille_manifest_wall_coords':
				printf(
					'%1$d, %2$d &nbsp; %3$d&times;%4$d',
					(int) get_post_meta( $post_id, self::META_X, true ),
					(int) get_post_meta( $post_id, self::META_Y, true ),
					(int) get_post_meta( $post_id, self::META_W, true ),
					(int) get_post_meta( $post_id, self::META_H, true )
				);
				break;
			case 'flotille_manifest_wall_link':
				$url = (string) get_post_meta( $post_id, self::META_URL, true );
				if ( '' !== $url ) {
					$host = wp_parse_url( $url, PHP_URL_HOST );
					echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( $host ? $host : $url ) . '</a>';
				} else {
					echo '&mdash;';
				}
				break;
			case 'flotille_manifest_wall_state':
				$conflict = (bool) get_post_meta( $post_id, self::META_CONFLICT, true );
				$end      = (string) get_post_meta( $post_id, self::META_END, true );
				$state    = self::placement_state( $post_id );
				$labels   = array(
					self::STATE_LIVE      => array( __( 'Live', 'flotille-manifest' ), '#1a7f37' ),
					self::STATE_RESERVED  => array( __( 'Reserved', 'flotille-manifest' ), '#8a6d00' ),
					self::STATE_SCHEDULED => array( __( 'Scheduled', 'flotille-manifest' ), '#2271b1' ),
					self::STATE_EXPIRED   => array( __( 'Expired', 'flotille-manifest' ), '#b32d2e' ),
					self::STATE_HIDDEN    => array( __( 'Hidden', 'flotille-manifest' ), '#888' ),
				);
				printf( '<span style="color:%s">%s</span>', esc_attr( $labels[ $state ][1] ), esc_html( $labels[ $state ][0] ) );

				if ( self::STATE_SCHEDULED === $state ) {
					printf(
						'<br /><span style="color:#666;font-size:11px">%s %s</span>',
						esc_html__( 'starts', 'flotille-manifest' ),
						esc_html( (string) get_post_time( 'Y-m-d H:i', false, $post_id ) )
					);
				}
				if ( '' !== $end ) {
					printf(
						'<br /><span style="color:#666;font-size:11px">%s %s</span>',
						esc_html__( 'ends', 'flotille-manifest' ),
						esc_html( $end )
					);
				}
				if ( $conflict ) {
					echo ' <span style="color:#b32d2e">&#9888; ' . esc_html__( 'conflict', 'flotille-manifest' ) . '</span>';
				}
				break;
		}//end switch
	}

	/**
	 * Translated label of a request status.
	 *
	 * @param string $status One of the STATUS_* constants.
	 * @return string
	 */
	public static function request_status_label( string $status ): string {
		$labels = array(
			self::STATUS_RESERVED => _x( 'Waiting for review', 'request status', 'flotille-manifest' ),
			self::STATUS_APPROVED => _x( 'Approved, waiting for payment', 'request status', 'flotille-manifest' ),
			self::STATUS_PAID     => _x( 'Paid, live', 'request status', 'flotille-manifest' ),
			self::STATUS_EXPIRED  => _x( 'Not paid in time', 'request status', 'flotille-manifest' ),
			self::STATUS_RELEASED => _x( 'Released', 'request status', 'flotille-manifest' ),
			self::STATUS_REFUNDED => _x( 'Refunded', 'request status', 'flotille-manifest' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * Request list columns.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function request_columns( array $columns ): array {
		$new = array(
			'cb'                              => $columns['cb'] ?? '',
			'title'                           => __( 'Request', 'flotille-manifest' ),
			'flotille_manifest_wall_coords'   => __( 'Area', 'flotille-manifest' ),
			'flotille_manifest_wall_sponsor'  => __( 'Sponsor', 'flotille-manifest' ),
			'flotille_manifest_wall_status'   => __( 'Status', 'flotille-manifest' ),
			'flotille_manifest_wall_conflict' => __( 'Fits?', 'flotille-manifest' ),
			'date'                            => $columns['date'] ?? __( 'Submitted', 'flotille-manifest' ),
		);
		return $new;
	}

	/**
	 * Request column output.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 * @return void
	 */
	public static function request_column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'flotille_manifest_wall_coords':
				printf(
					'%1$d, %2$d &nbsp; %3$d&times;%4$d',
					(int) get_post_meta( $post_id, self::META_X, true ),
					(int) get_post_meta( $post_id, self::META_Y, true ),
					(int) get_post_meta( $post_id, self::META_W, true ),
					(int) get_post_meta( $post_id, self::META_H, true )
				);
				break;
			case 'flotille_manifest_wall_sponsor':
				$entry = (int) get_post_meta( $post_id, self::META_ENTRY, true );
				$user  = get_userdata( (int) get_post_meta( $post_id, self::META_USER, true ) );
				if ( $entry > 0 ) {
					echo '<a href="' . esc_url( (string) get_permalink( $entry ) ) . '">' . esc_html( get_the_title( $entry ) ) . '</a>';
					echo $user ? '<br /><span style="color:#666">' . esc_html( $user->display_name ) . '</span>' : '';
				} else {
					echo '&mdash;';
				}
				$amount = (string) get_post_meta( $post_id, self::META_AMOUNT, true );
				$quote  = (string) get_post_meta( $post_id, self::META_PRICE_QUOTE, true );
				if ( '' !== $amount ) {
					echo '<br /><span style="color:#666">' . esc_html__( 'Due:', 'flotille-manifest' ) . ' ' . esc_html( \Flotille\Manifest\Payments::amount_text( (float) $amount ) ) . '</span>';
				} elseif ( '' !== $quote ) {
					echo '<br /><span style="color:#666">' . esc_html__( 'Quoted:', 'flotille-manifest' ) . ' ' . esc_html( $quote ) . '</span>';
				}
				break;
			case 'flotille_manifest_wall_status':
				echo esc_html( self::request_status_label( (string) get_post_meta( $post_id, self::META_STATUS, true ) ) );
				$pid = (int) get_post_meta( $post_id, self::META_PLACEMENT, true );
				if ( $pid ) {
					echo ' &rarr; <a href="' . esc_url( (string) get_edit_post_link( $pid ) ) . '">#' . (int) $pid . '</a>';
				}
				break;
			case 'flotille_manifest_wall_conflict':
				$conflict = (bool) get_post_meta( $post_id, self::META_CONFLICT, true );
				echo $conflict
					? '<span style="color:#b32d2e">&#9888; ' . esc_html__( 'Overlaps', 'flotille-manifest' ) . '</span>'
					: '<span style="color:#1a7f37">&#10003;</span>';
				break;
		}//end switch
	}
}

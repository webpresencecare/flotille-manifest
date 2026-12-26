<?php
/**
 * The single `flotille_mani_entry` post type and its `flotille_manifest_type`
 * taxonomy.
 *
 * One post type carries every directory entry regardless of type; the type
 * taxonomy (one term per schema type) is what varies the field set, the
 * templates and the relationships. One post type rather than one per type:
 * `register_post_type()` caps names at 20 characters, and one post type keeps
 * relationships, queries and templates in one place (see
 * docs/directory/developer/architecture.md).
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the entry post type and the type taxonomy, and keeps the taxonomy
 * terms in step with the schema.
 */
class Post_Types {

	/**
	 * Entry post type name: 19 characters, within the 20-character limit of
	 * `register_post_type()`. "mani" stands for "manifest", which would not fit.
	 */
	public const POST_TYPE = 'flotille_mani_entry';

	/**
	 * Type taxonomy name.
	 */
	public const TAXONOMY = 'flotille_manifest_type';

	/**
	 * Free-form tag taxonomy (like post tags — same for every type).
	 */
	public const TAG_TAXONOMY = 'flotille_manifest_tag';

	/**
	 * Front-end query var for a group archive (`/directory-group/<slug>/`).
	 */
	public const GROUP_QUERY_VAR = 'flotille_manifest_group';

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( Schema::SAVED_ACTION, array( __CLASS__, 'sync_type_terms' ) );
		add_action( Schema::SAVED_ACTION, array( __CLASS__, 'flush_rewrites' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'archive_query' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'author_archive_query' ) );
		add_action( 'template_redirect', array( __CLASS__, 'redirect_old_type_archive' ) );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_filter( 'post_type_link', array( __CLASS__, 'entry_permalink' ), 10, 2 );
		add_filter( 'term_link', array( __CLASS__, 'type_term_link' ), 10, 3 );
	}

	/**
	 * Register the group query var.
	 *
	 * @param array<int,string> $vars Query vars.
	 * @return array<int,string>
	 */
	public static function add_query_var( array $vars ): array {
		$vars[] = self::GROUP_QUERY_VAR;
		return $vars;
	}

	/**
	 * Per-prefix counters backing {@see self::next_router_region_id()}.
	 *
	 * @var array<string,int>
	 */
	private static $router_region_counters = array();

	/**
	 * A stable `data-wp-router-region` id for the Nth `flotille-manifest/list` (or
	 * `list-map`) block instance rendered this request. Deliberately NOT
	 * `wp_unique_id()` (which increments per-*process*, not per-*position* —
	 * it would emit a *different* id on the Interactivity Router's own
	 * re-fetch of this same URL, and the router only merges a region when the
	 * same id exists in both the current and freshly-fetched documents). Two
	 * requests for the same URL render the same stored blocks in the same
	 * order, so "the Nth instance of this block" is a stable identifier
	 * across requests even without persisting anything — same shape as core's
	 * own `core/query` `queryId` attribute, just derived from render order
	 * instead of a saved block attribute (this block has no such attribute).
	 *
	 * @param string $prefix Block-specific prefix, e.g. `flotille-manifest-list`.
	 * @return string
	 */
	public static function next_router_region_id( string $prefix ): string {
		if ( ! isset( self::$router_region_counters[ $prefix ] ) ) {
			self::$router_region_counters[ $prefix ] = 0;
		}
		++self::$router_region_counters[ $prefix ];
		return $prefix . '-' . self::$router_region_counters[ $prefix ];
	}

	/**
	 * Slugs this plugin's own `/<type>/` rewrite rules ({@see
	 * self::register_type_url_rules()}) would collide with if a schema type
	 * reused one — currently just FluentCommunity's own configurable portal
	 * slug (`fluent_community_settings['slug']`, default `portal`), which it
	 * registers as a top-priority catch-all `^<slug>/(.+)/?` rule
	 * (`FluentCommunity\App\Hooks\Handlers\PortalHandler`). Reads its value
	 * via FluentCommunity's own `Helper::getPortalSlug()` rather than
	 * re-deriving the option/constant/filter logic here, so a site that
	 * overrides it stays correctly detected. Returns an empty array when
	 * FluentCommunity isn't active, so nothing changes for a site that never
	 * runs both plugins together.
	 *
	 * @return array<int,string>
	 */
	public static function reserved_type_slugs(): array {
		if ( ! class_exists( '\FluentCommunity\App\Services\Helper' ) ) {
			return array();
		}

		$slug = sanitize_key( (string) \FluentCommunity\App\Services\Helper::getPortalSlug() );

		return '' !== $slug ? array( $slug ) : array();
	}

	/**
	 * Type slugs belonging to a group, or all type slugs when the group is
	 * unknown/empty.
	 *
	 * @param string $group_slug Group slug.
	 * @return array<int,string>
	 */
	public static function type_slugs_for_group( string $group_slug ): array {
		$group_slug = sanitize_key( $group_slug );
		if ( '' === $group_slug || null === Schema::group( $group_slug ) ) {
			return array_keys( Schema::types() );
		}

		return Schema::type_slugs_in_group( $group_slug );
	}

	/**
	 * Resolve which type slugs a front-end block is scoped to, from its
	 * `group`/`types` attributes — falling back to the current type-archive
	 * term, then every type. Shared by `flotille-manifest/list` and
	 * `flotille-manifest/list-map` so the two stay scoped identically.
	 *
	 * @param array<string,mixed> $attributes Block attributes (`group`, `types`).
	 * @return array<int,string>
	 */
	public static function resolve_block_type_scope( array $attributes ): array {
		$group = isset( $attributes['group'] ) ? sanitize_key( (string) $attributes['group'] ) : '';
		if ( '' !== $group && null !== Schema::group( $group ) ) {
			$types = Schema::type_slugs_in_group( $group );
			if ( ! empty( $types ) ) {
				return $types;
			}
			return array();
		}

		$types = array_values( array_filter( array_map( 'sanitize_key', (array) ( $attributes['types'] ?? array() ) ) ) );

		if ( empty( $types ) && is_tax( self::TAXONOMY ) ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$types = array( $term->slug );
			}
		}

		if ( empty( $types ) ) {
			$types = array_keys( Schema::types() );
		}

		return $types;
	}

	/**
	 * Front-end archive tuning: bump per-page, and scope to a group when a
	 * `/directory-group/<slug>/` URL was hit.
	 *
	 * @param \WP_Query $query Main query.
	 * @return void
	 */
	public static function archive_query( $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$group = (string) $query->get( self::GROUP_QUERY_VAR );

		$is_directory_view = $query->is_post_type_archive( self::POST_TYPE )
			|| $query->is_tax( self::TAXONOMY )
			|| '' !== $group;

		if ( ! $is_directory_view ) {
			return;
		}

		$query->set( 'posts_per_page', 48 );
		$query->set( 'orderby', 'title' );
		$query->set( 'order', 'ASC' );

		if ( '' !== $group ) {
			$query->set( 'post_type', self::POST_TYPE );
			$query->set(
				'tax_query',
				array(
					array(
						'taxonomy' => self::TAXONOMY,
						'field'    => 'slug',
						'terms'    => self::type_slugs_for_group( $group ),
					),
				)
			);
		}

		self::apply_request_filters_to_query( $query, $group );
	}

	/**
	 * WordPress's native author archive (`/author/<login>/`) only queries
	 * `post` by default — a directory entry a member has claimed would never
	 * show there. Widens it to include this CPT too, so Settings' "managed
	 * by" author-archive link option actually shows something. A site can
	 * add further post types (its own custom ones) via the
	 * `flotille_manifest_author_archive_post_types` filter.
	 *
	 * @param \WP_Query $query Main query.
	 * @return void
	 */
	public static function author_archive_query( $query ): void {
		if ( is_admin() || ! $query->is_main_query() || ! $query->is_author() ) {
			return;
		}

		$existing = $query->get( 'post_type' );
		$existing = empty( $existing ) ? array( 'post' ) : (array) $existing;

		/**
		 * Post types (beyond `post`) to include on an author archive.
		 *
		 * @param string[] $post_types Default: this plugin's own CPT only.
		 */
		$extra = (array) apply_filters( 'flotille_manifest_author_archive_post_types', array( self::POST_TYPE ) );

		$query->set( 'post_type', array_values( array_unique( array_merge( $existing, $extra ) ) ) );
	}

	/**
	 * Search/type/facet filters requested via the URL — shared by the
	 * `flotille-manifest/list`/`list-map` block renders, the composable
	 * `core/query` stack ({@see Blocks::filter_query_loop_vars()}) and this
	 * archive's own main query above. Read-only, front-end display filtering
	 * (no state change), same class of thing as core's own `?s=` search — no
	 * nonce needed.
	 *
	 * @return array{search: string, types: array<int,string>, facets: array<string,array<int,string>>}
	 */
	public static function filters_from_request(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only front-end filter, no state change.
		$search = isset( $_GET['flotille_manifest_search'] ) ? sanitize_text_field( wp_unslash( $_GET['flotille_manifest_search'] ) ) : '';

		$types = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only front-end filter, no state change.
		if ( isset( $_GET['flotille_manifest_types'] ) && is_array( $_GET['flotille_manifest_types'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only front-end filter, no state change.
			$types = array_values( array_filter( array_map( 'sanitize_key', wp_unslash( $_GET['flotille_manifest_types'] ) ) ) );
		}

		$facets = array();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only front-end filter, no state change; every value is sanitized in the loop below before use.
		if ( isset( $_GET['flotille_manifest_facets'] ) && is_array( $_GET['flotille_manifest_facets'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only front-end filter, no state change; every value is sanitized per-element below before use.
			foreach ( wp_unslash( $_GET['flotille_manifest_facets'] ) as $facet_key => $facet_values ) {
				$facet_key = sanitize_key( (string) $facet_key );
				if ( '' === $facet_key || ! is_array( $facet_values ) ) {
					continue;
				}
				$facet_values = array_values(
					array_filter(
						array_map(
							static function ( $v ) {
								return strtolower( sanitize_text_field( (string) $v ) );
							},
							$facet_values
						)
					)
				);
				if ( ! empty( $facet_values ) ) {
					$facets[ $facet_key ] = $facet_values;
				}
			}
		}//end if

		return array(
			'search' => trim( $search ),
			'types'  => $types,
			'facets' => $facets,
		);
	}

	/**
	 * The full, uncapped set of entry IDs (within `$types`) matching a title
	 * search and/or a set of facet values — the exact same per-entry facet
	 * tags {@see Format::entry_facets()} already computes for cards/vocab, so
	 * this can never drift from what a visitor sees client-side
	 * (`isVisible()` in `src/blocks/list/filter.js`: title
	 * substring match, OR within one facet key, AND across facet keys).
	 *
	 * Returns `null` (not `[]`) when neither `$search` nor `$facets` is
	 * actually active — the caller should then skip `post__in` entirely so an
	 * unfiltered request costs nothing extra.
	 *
	 * @param array<int,string>               $types   Type slugs already resolved to scope.
	 * @param string                          $search  Free-text query (title-only match).
	 * @param array<string,array<int,string>> $facets  `{ key: [lowercased values] }`.
	 * @return array<int,int>|null
	 */
	public static function matching_entry_ids( array $types, string $search, array $facets ): ?array {
		$search = trim( $search );
		$facets = array_filter(
			$facets,
			static function ( $values ) {
				return ! empty( $values );
			}
		);

		if ( '' === $search && empty( $facets ) ) {
			return null;
		}

		if ( empty( $types ) ) {
			return array();
		}

		// Which entries have which facet values comes from the facet index (built once until entries change).
		$ids = Facet_Index::matching( $types, $facets );
		if ( '' === $search || empty( $ids ) ) {
			return $ids;
		}

		return array_values(
			array_intersect(
				array_map(
					'intval',
					get_posts(
						array(
							'post_type'              => self::POST_TYPE,
							'post_status'            => 'publish',
							'posts_per_page'         => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- ids only.
							'fields'                 => 'ids',
							'no_found_rows'          => true,
							's'                      => $search,
							// Title-only, matching the client's own isVisible().
							'search_columns'         => array( 'post_title' ),
							'update_post_meta_cache' => false,
							'update_post_term_cache' => false,
						)
					)
				),
				$ids
			)
		);
	}

	/**
	 * Apply request-filter (search/type/facet) narrowing to a directory main
	 * query (archive / type-archive / group-archive). Composable `core/query`
	 * instances go through {@see Blocks::filter_query_loop_vars()} instead —
	 * this one is specifically for the `inherit:true` templates.
	 *
	 * @param \WP_Query $query Main query, already scoped by the caller.
	 * @param string    $group Group slug from the URL, '' if none.
	 * @return void
	 */
	private static function apply_request_filters_to_query( $query, string $group ): void {
		$filters = self::filters_from_request();

		if ( $query->is_tax( self::TAXONOMY ) ) {
			$term       = get_queried_object();
			$base_types = ( $term instanceof \WP_Term ) ? array( $term->slug ) : array();
		} elseif ( '' !== $group ) {
			$base_types = self::type_slugs_for_group( $group );
		} else {
			$base_types = array_keys( Schema::types() );
		}

		$types = ! empty( $filters['types'] )
			? array_values( array_intersect( $base_types, $filters['types'] ) )
			: $base_types;

		if ( empty( $types ) ) {
			$query->set( 'post__in', array( 0 ) );
			return;
		}

		if ( ! empty( $filters['types'] ) ) {
			$query->set(
				'tax_query',
				array(
					array(
						'taxonomy' => self::TAXONOMY,
						'field'    => 'slug',
						'terms'    => $types,
					),
				)
			);
		}

		$ids = self::matching_entry_ids( $types, $filters['search'], $filters['facets'] );
		if ( null !== $ids ) {
			$query->set( 'post__in', ! empty( $ids ) ? $ids : array( 0 ) );
		}
	}

	/**
	 * Register the post type and taxonomy.
	 *
	 * @return void
	 */
	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'             => array(
					'name'          => __( 'Directory types', 'flotille-manifest' ),
					'singular_name' => __( 'Directory type', 'flotille-manifest' ),
				),
				'public'             => true,
				'publicly_queryable' => true,
				'hierarchical'       => false,
				'show_ui'            => true,
				// Terms are managed on the Types & Fields screen, not the
				// default taxonomy table; keep it off the admin menu. The
				// editor gets its own control (the entry sidebar), so no metabox.
				'show_in_menu'       => false,
				'meta_box_cb'        => false,
				'show_in_rest'       => true,
				// No auto column — a nicer "Type" column is added in
				// Entry_Editor, and the list already has a type filter.
				'show_admin_column'  => false,
				'query_var'          => true,
				'rewrite'            => array( 'slug' => 'directory-type' ),
				// Whoever edits entries chooses their type (members too, for their own new entries; see Member_Admin).
				'capabilities'       => array( 'assign_terms' => 'edit_' . Roles::CAP_PLURAL ),
			)
		);

		register_taxonomy(
			self::TAG_TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Tags', 'flotille-manifest' ),
					'singular_name' => __( 'Tag', 'flotille-manifest' ),
					'add_new_item'  => __( 'Add tag', 'flotille-manifest' ),
					'search_items'  => __( 'Search tags', 'flotille-manifest' ),
					'popular_items' => __( 'Popular tags', 'flotille-manifest' ),
					'menu_name'     => __( 'Tags', 'flotille-manifest' ),
				),
				'public'            => true,
				'hierarchical'      => false,
				'show_ui'           => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'show_tagcloud'     => true,
				'query_var'         => true,
				'rewrite'           => array( 'slug' => 'directory-tag' ),
				'capabilities'      => array( 'assign_terms' => 'edit_' . Roles::CAP_PLURAL ),
			)
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'          => __( 'Directory', 'flotille-manifest' ),
					'singular_name' => __( 'Directory entry', 'flotille-manifest' ),
					// The plugin's one admin menu (Menu): its name is not translated.
					'menu_name'     => \Flotille\Manifest\Menu::TITLE,
					'add_new'       => __( 'Add entry', 'flotille-manifest' ),
					'add_new_item'  => __( 'Add entry', 'flotille-manifest' ),
					'edit_item'     => __( 'Edit directory entry', 'flotille-manifest' ),
					'search_items'  => __( 'Search directory', 'flotille-manifest' ),
					'all_items'     => __( 'Directory entries', 'flotille-manifest' ),
				),
				'public'          => true,
				'has_archive'     => true,
				'menu_icon'       => \Flotille\Manifest\Menu::ICON,
				'menu_position'   => \Flotille\Manifest\Menu::POSITION,
				'show_in_rest'    => true,
				'rewrite'         => array(
					'slug'       => 'entry',
					'with_front' => false,
				),
				'supports'        => array( 'title', 'editor', 'thumbnail', 'excerpt', 'revisions', 'custom-fields', 'page-attributes', 'author' ),
				'taxonomies'      => array( self::TAXONOMY, self::TAG_TAXONOMY ),
				// Own capability set so directory editing is independent of blog
				// posting; see {@see Roles}. `create_posts` is pinned to a
				// dedicated cap, which members hold too: they add entries (which
				// wait for review, as members cannot publish) and edit their own.
				'capability_type' => array( Roles::CAP_SINGULAR, Roles::CAP_PLURAL ),
				'map_meta_cap'    => true,
				'capabilities'    => Roles::post_type_caps(),
			)
		);

		// Group archive: /directory-group/<slug>/ → the CPT archive template,
		// scoped to that group's types by {@see self::archive_query()}.
		add_rewrite_rule(
			'^directory-group/([^/]+)/?$',
			'index.php?post_type=' . self::POST_TYPE . '&' . self::GROUP_QUERY_VAR . '=$matches[1]',
			'top'
		);

		self::register_type_url_rules();
	}

	/**
	 * Pretty per-type URLs: `/<type>/` (archive) and `/<type>/<slug>/`
	 * (single), one literal rule pair per *current* schema type — the same
	 * "enumerate known terms" approach WooCommerce uses for
	 * `/product-category/%product_cat%/`, since core's automatic `%tag%`
	 * permastruct substitution doesn't walk taxonomy terms. Literal slugs (not
	 * a catch-all regex) so these can only ever collide with a real WP page
	 * that happens to share an exact type slug — the same caveat WooCommerce
	 * has with product categories vs. pages.
	 *
	 * The archive rule reuses the type taxonomy's own query var, so
	 * {@see self::archive_query()} and the taxonomy archive template apply
	 * unchanged regardless of which URL was requested. The single rule
	 * resolves by `name` alone (post_name is unique within the post type) —
	 * {@see self::entry_permalink()} is what makes this form canonical, and
	 * core's own `redirect_canonical()` 301s the old `/entry/<slug>/` URL to
	 * it automatically.
	 *
	 * @return void
	 */
	private static function register_type_url_rules(): void {
		foreach ( array_keys( Schema::types() ) as $type_slug ) {
			$type_slug = sanitize_key( (string) $type_slug );
			if ( '' === $type_slug ) {
				continue;
			}

			add_rewrite_rule(
				'^' . $type_slug . '/page/([0-9]+)/?$',
				'index.php?' . self::TAXONOMY . '=' . $type_slug . '&paged=$matches[1]',
				'top'
			);
			add_rewrite_rule(
				'^' . $type_slug . '/?$',
				'index.php?' . self::TAXONOMY . '=' . $type_slug,
				'top'
			);
			add_rewrite_rule(
				'^' . $type_slug . '/([^/]+)/?$',
				'index.php?post_type=' . self::POST_TYPE . '&name=$matches[1]',
				'top'
			);
		}//end foreach
	}

	/**
	 * Make `get_permalink()` for an entry emit `/<type>/<slug>/` once it has a
	 * known type; falls back to the default `/entry/<slug>/` structure
	 * otherwise (dangling/removed type).
	 *
	 * @param string   $post_link Default permalink.
	 * @param \WP_Post $post      Post.
	 * @return string
	 */
	public static function entry_permalink( string $post_link, \WP_Post $post ): string {
		if ( self::POST_TYPE !== $post->post_type ) {
			return $post_link;
		}

		$type_slug = self::entry_type( $post->ID );
		if ( '' === $type_slug || null === Schema::type( $type_slug ) ) {
			return $post_link;
		}

		return home_url( user_trailingslashit( $type_slug . '/' . $post->post_name ) );
	}

	/**
	 * Make `get_term_link()` for the type taxonomy emit the pretty `/<type>/`
	 * archive URL — so `core/post-terms` and any other core-generated term
	 * link never produces core's default `/directory-type/<type>/` form.
	 *
	 * @param string   $term_link Default term link.
	 * @param \WP_Term $term      Term.
	 * @param string   $taxonomy  Taxonomy name.
	 * @return string
	 */
	public static function type_term_link( string $term_link, \WP_Term $term, string $taxonomy ): string {
		if ( self::TAXONOMY !== $taxonomy ) {
			return $term_link;
		}

		return self::type_archive_url( $term->slug );
	}

	/**
	 * The front-end URL of a type archive.
	 *
	 * @param string $type_slug Type slug.
	 * @return string
	 */
	public static function type_archive_url( string $type_slug ): string {
		return home_url( user_trailingslashit( sanitize_key( $type_slug ) ) );
	}

	/**
	 * 301 a request to core's default `/directory-type/<type>/` archive URL over
	 * to the pretty `/<type>/` one (preserving pagination). Only fires when that
	 * prefix is literally in the request path, so it can never loop against
	 * the pretty URL structure.
	 *
	 * @return void
	 */
	public static function redirect_old_type_archive(): void {
		if ( ! is_tax( self::TAXONOMY ) || is_admin() ) {
			return;
		}

		$term = get_queried_object();
		if ( ! ( $term instanceof \WP_Term ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only path check; never echoed or used in a query.
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
		if ( '' === $path || false === strpos( $path, '/directory-type/' ) ) {
			return;
			// Only the prefixed URL needs redirecting.
		}

		$target = self::type_archive_url( $term->slug );
		if ( preg_match( '#/page/(\d+)/?$#', $path, $matches ) ) {
			$target = trailingslashit( $target ) . 'page/' . $matches[1] . '/';
		}

		wp_safe_redirect( $target, 301 );
		exit;
	}

	/**
	 * Rebuild the saved rewrite rules after the schema changes (types
	 * added/removed) — a soft flush, no `.htaccess` rewrite needed since the
	 * front controller rule is untouched.
	 *
	 * Re-registers the per-type rules first: `register()` already ran on this
	 * request's `init` (before the schema change reached this callback), so
	 * `$wp_rewrite`'s in-memory extra rules still reflect the *old* type list —
	 * `flush_rewrite_rules()` only persists whatever is currently registered.
	 *
	 * @return void
	 */
	public static function flush_rewrites(): void {
		self::register_type_url_rules();
		flush_rewrite_rules( false );
	}

	/**
	 * The front-end URL of a group archive.
	 *
	 * @param string $group_slug Group slug.
	 * @return string
	 */
	public static function group_archive_url( string $group_slug ): string {
		return home_url( 'directory-group/' . sanitize_key( $group_slug ) . '/' );
	}

	/**
	 * Ensure the type taxonomy has exactly one term per schema type. Adds
	 * missing terms and renames terms whose label drifted; never deletes
	 * (removing a type from the schema should not orphan its entries).
	 *
	 * @param array<string,mixed> $schema The saved schema.
	 * @return void
	 */
	public static function sync_type_terms( array $schema ): void {
		if ( ! taxonomy_exists( self::TAXONOMY ) ) {
			return;
		}

		foreach ( (array) ( $schema['types'] ?? array() ) as $slug => $type ) {
			$slug        = (string) $slug;
			$label       = (string) ( $type['label'] ?? $slug );
			$description = (string) ( $type['description'] ?? '' );
			$term        = get_term_by( 'slug', $slug, self::TAXONOMY );

			// The type's description is the term description: the type archive template shows it.
			if ( ! $term ) {
				wp_insert_term(
					$label,
					self::TAXONOMY,
					array(
						'slug'        => $slug,
						'description' => $description,
					)
				);
				continue;
			}

			if ( $term->name !== $label || $term->description !== $description ) {
				wp_update_term(
					$term->term_id,
					self::TAXONOMY,
					array(
						'name'        => $label,
						'description' => $description,
					)
				);
			}
		}//end foreach

		// A type removed from the schema leaves its term behind; delete it once no entry (any status) uses it.
		global $wpdb;
		$slugs = array_map( 'strval', array_keys( (array) ( $schema['types'] ?? array() ) ) );
		$terms = get_terms(
			array(
				'taxonomy'   => self::TAXONOMY,
				'hide_empty' => false,
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $orphan ) {
			if ( in_array( $orphan->slug, $slugs, true ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- counts every status, unlike the term's own count.
			$used = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $orphan->term_taxonomy_id ) );
			if ( 0 === $used ) {
				wp_delete_term( $orphan->term_id, self::TAXONOMY );
			}
		}
	}

	/**
	 * The type slug assigned to an entry (first term of the type taxonomy), or
	 * empty string.
	 *
	 * @param int $post_id Entry post ID.
	 * @return string
	 */
	public static function entry_type( int $post_id ): string {
		$terms = get_the_terms( $post_id, self::TAXONOMY );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return '';
		}

		return (string) $terms[0]->slug;
	}
}

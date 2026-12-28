<?php
/**
 * REST surface for the directory.
 *
 * Routes: the schema and settings (Types & Fields and Settings screens), entry
 * search and field values, relationship edges, the geocoding proxy, import /
 * export, and claims. See docs/directory/developer/rest-api.md.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the plugin's REST routes under `flotille-manifest/v1`.
 *
 * @phpstan-import-type ClaimRow from Claims
 */
class Rest {

	/**
	 * REST namespace for every route the plugin owns.
	 */
	public const REST_NAMESPACE = 'flotille-manifest/v1';

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/schema',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_schema' ),
					'permission_callback' => array( __CLASS__, 'can_edit_entries' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'update_schema' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/directory-settings',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_settings' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'update_settings' ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/porter/export',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'porter_export' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'group'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'settings' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/porter/import',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'porter_import' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/entries',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'search_entries' ),
				'permission_callback' => array( __CLASS__, 'can_edit_entries' ),
				'args'                => array(
					'type'     => array(
						'type'     => 'string',
						'required' => true,
					),
					'search'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'exclude'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'per_page' => array(
						'type'    => 'integer',
						'default' => 20,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/field-values',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'field_values' ),
				'permission_callback' => array( __CLASS__, 'can_edit_entries' ),
				'args'                => array(
					'type'  => array(
						'type'     => 'string',
						'required' => true,
					),
					'key'   => array(
						'type'     => 'string',
						'required' => true,
					),
					'limit' => array(
						'type'    => 'integer',
						'default' => 50,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/geo/search',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'geo_search' ),
				'permission_callback' => array( __CLASS__, 'can_edit_entries' ),
				'args'                => array(
					'q'     => array(
						'type'     => 'string',
						'required' => true,
					),
					'limit' => array(
						'type'    => 'integer',
						'default' => 8,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/relations/(?P<key>[A-Za-z0-9_-]+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_relation' ),
					'permission_callback' => array( __CLASS__, 'can_edit_entry_param' ),
					'args'                => self::relation_args(),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'set_relation' ),
					'permission_callback' => array( __CLASS__, 'can_edit_entry_param' ),
					'args'                => self::relation_args(),
				),
			)
		);

		// Claims — a member requests to manage an entry; an editor reviews.
		register_rest_route(
			self::REST_NAMESPACE,
			'/claims',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_claims' ),
					'permission_callback' => array( __CLASS__, 'can_moderate' ),
					'args'                => array(
						'status' => array(
							'type'    => 'string',
							'enum'    => array( 'pending', 'approved', 'rejected', 'released' ),
							'default' => 'pending',
						),
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_claim' ),
					'permission_callback' => 'is_user_logged_in',
					'args'                => array(
						'entry' => array(
							'type'     => 'integer',
							'required' => true,
						),
						'note'  => array(
							'type'      => 'string',
							'default'   => '',
							'maxLength' => Claims::NOTE_LENGTH,
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/claims/(?P<id>\d+)/(?P<action>approve|reject)',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'decide_claim' ),
				'permission_callback' => array( __CLASS__, 'can_moderate' ),
			)
		);

		// Joining: a signed-in person asks to become a Directory Member (reviewed like a claim).
		register_rest_route(
			self::REST_NAMESPACE,
			'/join',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_join' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array(
					'note' => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => Claims::NOTE_LENGTH,
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/claims/release',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'release_claim' ),
				'permission_callback' => 'is_user_logged_in',
				'args'                => array(
					'entry' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Editors + administrators (anyone who can edit others' entries) may
	 * moderate the claim queue.
	 *
	 * @return bool
	 */
	public static function can_moderate(): bool {
		return current_user_can( 'edit_others_' . Roles::CAP_PLURAL );
	}

	/**
	 * GET /claims — the moderation queue.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function list_claims( \WP_REST_Request $request ): \WP_REST_Response {
		$status = (string) $request->get_param( 'status' );
		$rows   = Claims::by_status( $status );

		return rest_ensure_response( array( 'claims' => array_map( array( __CLASS__, 'claim_shape' ), $rows ) ) );
	}

	/**
	 * Serialise a claim row for the moderation UI.
	 *
	 * @param ClaimRow $row Claim row.
	 * @return array<string,mixed>
	 */
	private static function claim_shape( $row ): array {
		$join  = Joins::is_join( $row );
		$entry = $join ? null : get_post( (int) $row->entry_id );
		$user  = get_userdata( (int) $row->user_id );

		return array(
			'id'      => (int) $row->id,
			'kind'    => $join ? 'join' : 'claim',
			'status'  => (string) $row->status,
			'method'  => (string) $row->method,
			'note'    => (string) $row->note,
			'created' => (string) $row->created,
			'decided' => $row->decided ? (string) $row->decided : null,
			'entry'   => $join ? null : array(
				'id'       => (int) $row->entry_id,
				'title'    => $entry ? get_the_title( $entry ) : __( '(deleted entry)', 'flotille-manifest' ),
				'type'     => $entry ? Post_Types::entry_type( (int) $row->entry_id ) : '',
				'editLink' => $entry ? get_edit_post_link( $entry, 'raw' ) : '',
				'viewLink' => $entry ? get_permalink( $entry ) : '',
				'ownerId'  => $entry ? (int) $entry->post_author : 0,
			),
			'user'    => array(
				'id'    => (int) $row->user_id,
				'name'  => $user ? $user->display_name : __( '(deleted user)', 'flotille-manifest' ),
				'email' => $user ? $user->user_email : '',
			),
		);
	}

	/**
	 * POST /join: the signed-in person asks to join the directory.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create_join( \WP_REST_Request $request ) {
		$user_id = get_current_user_id();
		$result  = Joins::request( $user_id, (string) $request->get_param( 'note' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response(
			array(
				'id'    => (int) $result,
				'state' => Joins::state_for( $user_id ),
			)
		);
	}

	/**
	 * POST /claims — a member files a claim.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function create_claim( \WP_REST_Request $request ) {
		$entry_id = (int) $request->get_param( 'entry' );
		$note     = (string) $request->get_param( 'note' );

		$result = Claims::request( $entry_id, get_current_user_id(), 'button', $note );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$claim = Claims::get( (int) $result );

		return rest_ensure_response(
			array(
				'claimId' => (int) $result,
				'state'   => Claims::state_for( $entry_id, get_current_user_id() ),
				'status'  => $claim ? $claim->status : Claims::STATUS_PENDING,
			)
		);
	}

	/**
	 * POST /claims/<id>/(approve|reject).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function decide_claim( \WP_REST_Request $request ) {
		$id     = (int) $request->get_param( 'id' );
		$action = (string) $request->get_param( 'action' );
		$note   = sanitize_textarea_field( (string) $request->get_param( 'note' ) );

		$result = 'approve' === $action
			? Claims::approve( $id, get_current_user_id() )
			: Claims::reject( $id, get_current_user_id(), $note );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * POST /claims/release — an owner gives up a listing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function release_claim( \WP_REST_Request $request ) {
		$entry_id = (int) $request->get_param( 'entry' );

		$result = Claims::release( $entry_id, get_current_user_id() );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return rest_ensure_response(
			array(
				'ok'    => true,
				'state' => Claims::state_for( $entry_id, get_current_user_id() ),
			)
		);
	}

	/**
	 * Shared arg schema for the relation routes.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function relation_args(): array {
		return array(
			'entry'     => array(
				'type'     => 'integer',
				'required' => true,
			),
			'direction' => array(
				'type'    => 'string',
				'enum'    => array( 'to', 'from', 'both' ),
				'default' => 'to',
			),
			// POST: the linked entries the page showed, so a list saved from it removes only those.
			'seen'      => array(
				'type'  => 'array',
				'items' => array( 'type' => 'integer' ),
			),
		);
	}

	/**
	 * Only users who can manage the site may read or write the schema.
	 *
	 * @return bool
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET /schema — the normalised schema plus the vocabularies the editor
	 * needs to render its controls.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_schema(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'schema'        => Schema::get(),
				'fieldTypes'    => Schema::FIELD_TYPES,
				'cardinalities' => Schema::CARDINALITIES,
				'countries'     => Countries::names(),
			)
		);
	}

	/**
	 * GET /field-values — distinct values of a repeatable/tag field across the
	 * type's entries, most-used first. Powers the tag-style suggestions.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function field_values( \WP_REST_Request $request ): \WP_REST_Response {
		$type_slug = sanitize_key( (string) $request->get_param( 'type' ) );
		$field_key = sanitize_key( (string) $request->get_param( 'key' ) );
		$limit     = min( 200, max( 1, (int) $request->get_param( 'limit' ) ) );

		$field = Schema::field( $type_slug, $field_key );
		if ( null === $field ) {
			return rest_ensure_response( array( 'values' => array() ) );
		}

		$meta_key = Schema::meta_key( $type_slug, $field_key );

		// Values of other people's unpublished entries only for those who review entries.
		$statuses = current_user_can( 'edit_others_' . Roles::CAP_PLURAL ) ? array( 'publish', 'pending', 'draft', 'future' ) : array( 'publish' );

		$ids = get_posts(
			array(
				'post_type'      => Post_Types::POST_TYPE,
				'post_status'    => $statuses,
				'posts_per_page' => 800, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- ids only, no_found_rows, building an admin autocomplete list.
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- bounded.
					array(
						'taxonomy' => Post_Types::TAXONOMY,
						'field'    => 'slug',
						'terms'    => $type_slug,
					),
				),
			)
		);

		$tally = array();
		foreach ( $ids as $id ) {
			$stored = get_post_meta( $id, $meta_key, true );
			$stored = is_array( $stored ) ? $stored : ( '' === $stored || null === $stored ? array() : array( $stored ) );
			foreach ( $stored as $value ) {
				$value = is_scalar( $value ) ? trim( (string) $value ) : '';
				if ( '' === $value ) {
					continue;
				}
				$tally[ $value ] = ( $tally[ $value ] ?? 0 ) + 1;
			}
		}

		arsort( $tally );
		$tally = array_slice( $tally, 0, $limit, true );

		$values = array();
		foreach ( $tally as $value => $count ) {
			$values[] = array(
				'value' => (string) $value,
				'count' => (int) $count,
			);
		}

		return rest_ensure_response( array( 'values' => $values ) );
	}

	/**
	 * POST /schema — replace the schema with the submitted payload.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function update_schema( \WP_REST_Request $request ) {
		$payload = $request->get_json_params();
		$payload = is_array( $payload ) ? $payload : array();

		$collision = self::colliding_type_slug( $payload );
		if ( '' !== $collision ) {
			return new \WP_Error(
				'flotille_manifest_reserved_type_slug',
				sprintf(
					/* translators: %s: the type slug that collides with another plugin's URL. */
					__( 'The type slug "%s" is used by another active plugin\'s own front-end URLs and can\'t be saved — pick a different slug.', 'flotille-manifest' ),
					$collision
				),
				array( 'status' => 400 )
			);
		}

		$stored = Schema::save( $payload );

		return rest_ensure_response( array( 'schema' => $stored ) );
	}

	/**
	 * The first submitted type slug (predicting {@see Schema}'s own
	 * key-or-`slug`-member, `sanitize_key()`, 32-char-cap derivation) that
	 * collides with a slug reserved by another active plugin's own rewrite
	 * rules ({@see Post_Types::reserved_type_slugs()}), or `''` if none do.
	 *
	 * @param array<string,mixed> $payload Raw schema payload as submitted.
	 * @return string
	 */
	private static function colliding_type_slug( array $payload ): string {
		$reserved = Post_Types::reserved_type_slugs();
		if ( empty( $reserved ) ) {
			return '';
		}

		$raw_types = isset( $payload['types'] ) && is_array( $payload['types'] ) ? $payload['types'] : array();

		foreach ( $raw_types as $key => $type ) {
			if ( ! is_array( $type ) ) {
				continue;
			}

			$slug = sanitize_key( (string) ( $type['slug'] ?? '' ) );
			if ( '' === $slug ) {
				$slug = sanitize_key( (string) $key );
			}
			$slug = substr( $slug, 0, 32 );

			if ( in_array( $slug, $reserved, true ) ) {
				return $slug;
			}
		}

		return '';
	}

	/**
	 * GET /directory-settings: the Directory's settings plus the groups and FluentCRM tags its screen shows.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get_settings(): \WP_REST_Response {
		return rest_ensure_response(
			array(
				'settings'        => Settings::get(),
				'groups'          => array_values( Schema::groups() ),
				'claimModes'      => Settings::CLAIM_MODES,
				'fluentCrmActive' => function_exists( 'FluentCrmApi' ),
				'fluentCrmTags'   => self::fluentcrm_tags(),
			)
		);
	}

	/**
	 * Every FluentCRM tag as `{ value, label }`, or an empty list when
	 * FluentCRM is not active.
	 *
	 * @return array<int,array{value:int,label:string}>
	 */
	private static function fluentcrm_tags(): array {
		if ( ! function_exists( 'FluentCrmApi' ) ) {
			return array();
		}

		$out = array();
		// NOT `(array) FluentCrmApi( 'tags' )->all()` — `->all()` returns a
		// `FluentCrm\Framework\Database\Orm\Collection` object, and PHP's
		// `(array)` cast on an object converts its (mangled, non-public)
		// *properties* to an array rather than its items — the foreach below
		// then iterated the wrong structure entirely and silently found zero
		// valid tags every time, however many tags actually existed. The
		// Collection is itself iterable (`IteratorAggregate`), so a plain
		// `foreach` over it needs no cast at all.
		foreach ( FluentCrmApi( 'tags' )->all() as $tag ) {
			$id = is_object( $tag ) ? (int) ( $tag->id ?? 0 ) : (int) ( $tag['id'] ?? 0 );
			if ( $id < 1 ) {
				continue;
			}
			$title = is_object( $tag ) ? (string) ( $tag->title ?? '' ) : (string) ( $tag['title'] ?? '' );
			$out[] = array(
				'value' => $id,
				'label' => '' !== $title ? $title : (string) $id,
			);
		}

		return $out;
	}

	/**
	 * POST /settings — replace settings.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function update_settings( \WP_REST_Request $request ): \WP_REST_Response {
		$payload = $request->get_json_params();
		$stored  = Settings::save( is_array( $payload ) ? $payload : array() );

		return rest_ensure_response( array( 'settings' => $stored ) );
	}

	/**
	 * GET /porter/export — the full export bundle (JSON).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function porter_export( \WP_REST_Request $request ): \WP_REST_Response {
		return rest_ensure_response(
			Porter::export(
				array(
					'group'    => (string) $request->get_param( 'group' ),
					'settings' => (bool) $request->get_param( 'settings' ),
				)
			)
		);
	}

	/**
	 * POST /porter/import — apply an export bundle.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function porter_import( \WP_REST_Request $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || ! isset( $body['bundle'] ) || ! is_array( $body['bundle'] ) ) {
			return new \WP_Error( 'flotille_manifest_no_bundle', __( 'No bundle in the request.', 'flotille-manifest' ), array( 'status' => 400 ) );
		}

		$summary = Porter::import(
			$body['bundle'],
			array(
				'schema'   => (string) ( $body['schema'] ?? 'merge' ),
				'entries'  => (string) ( $body['entries'] ?? 'update' ),
				'settings' => ! empty( $body['settings'] ),
			)
		);

		if ( is_wp_error( $summary ) ) {
			return $summary;
		}

		return rest_ensure_response( array( 'summary' => $summary ) );
	}

	/**
	 * Any user who can edit directory entries may use the search + relation
	 * routes.
	 *
	 * @return bool
	 */
	public static function can_edit_entries(): bool {
		// Page authors (blocks' settings) and anyone who edits directory entries, members included.
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_' . Roles::CAP_PLURAL );
	}

	/**
	 * Permission for the relation routes: the caller must be able to edit the
	 * `entry` the request targets.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function can_edit_entry_param( \WP_REST_Request $request ): bool {
		$entry_id = (int) $request->get_param( 'entry' );

		return $entry_id > 0 && current_user_can( 'edit_post', $entry_id );
	}

	/**
	 * GET /entries — typed entry search for attaching relationships.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function search_entries( \WP_REST_Request $request ): \WP_REST_Response {
		$type     = sanitize_key( (string) $request->get_param( 'type' ) );
		$search   = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		$exclude  = array_filter( array_map( 'absint', explode( ',', (string) $request->get_param( 'exclude' ) ) ) );

		$query = new \WP_Query(
			array(
				'post_type'              => Post_Types::POST_TYPE,
				'post_status'            => array( 'publish', 'future', 'draft', 'pending' ),
				'posts_per_page'         => $per_page,
				'orderby'                => 'title',
				'order'                  => 'ASC',
				's'                      => $search,
				'post__not_in'           => $exclude,
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- scoped, admin-only search.
					array(
						'taxonomy' => Post_Types::TAXONOMY,
						'field'    => 'slug',
						'terms'    => $type,
					),
				),
			)
		);

		// Unpublished entries only for people who could open them in the editor: this
		// route is gated on the generic `edit_posts`, so a contributor could otherwise list
		// every draft/pending/scheduled entry's title.
		$visible = array_filter(
			(array) $query->posts,
			static function ( $post ): bool {
				return $post instanceof \WP_Post && ( 'publish' === $post->post_status || current_user_can( 'edit_post', $post->ID ) );
			}
		);
		$items   = array_map( array( __CLASS__, 'format_entry' ), array_values( $visible ) );

		return rest_ensure_response( array( 'items' => $items ) );
	}

	/**
	 * GET /geo/search — address autocomplete via the Photon proxy.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function geo_search( \WP_REST_Request $request ): \WP_REST_Response {
		$query   = (string) $request->get_param( 'q' );
		$limit   = (int) $request->get_param( 'limit' );
		$results = Geocoding::search( $query, $limit );

		return rest_ensure_response( array( 'results' => $results ) );
	}

	/**
	 * GET /relations/<key> — the entries currently linked to `entry` on one
	 * relation, in the requested direction.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function get_relation( \WP_REST_Request $request ) {
		$resolved = self::resolve_relation( $request );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		return rest_ensure_response( self::relation_payload( $resolved ) );
	}

	/**
	 * POST /relations/<key> — replace the linked entries for `entry` on one
	 * relation/direction.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function set_relation( \WP_REST_Request $request ) {
		$resolved = self::resolve_relation( $request );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		// `get_param()` merges JSON body, form body and query, so this works
		// for the sidebar's apiFetch JSON as well as plain form posts. Each
		// target is either a bare id or `{ id, meta }` (edge attributes);
		// `Relations::set_links()` sanitises `meta` against the relation's
		// `edge_fields`, so it's passed through as-is here.
		$raw     = $request->get_param( 'targets' );
		$targets = array();
		$seen    = array();
		foreach ( is_array( $raw ) ? $raw : array() as $item ) {
			$id   = absint( is_array( $item ) ? ( $item['id'] ?? 0 ) : $item );
			$meta = is_array( $item ) && is_array( $item['meta'] ?? null ) ? $item['meta'] : array();

			if ( $id < 1 || isset( $seen[ $id ] ) || ( 'both' === $resolved['direction'] && $id === $resolved['entry_id'] ) || Post_Types::entry_type( $id ) !== $resolved['target_type'] || ! Relations::can_read_entry( $id ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$targets[]   = array(
				'id'   => $id,
				'meta' => $meta,
			);
		}

		// Stored links the person may not read stay, so they count: on a one-link side the save is refused (without
		// naming them) rather than replacing a link the person never saw.
		$hidden  = array_values(
			array_filter(
				array_column( Relations::links( $resolved['relation']['key'], $resolved['entry_id'], $resolved['direction'] ), 'id' ),
				static fn( $id ): bool => ! Relations::can_read_entry( (int) $id )
			)
		);
		$allowed = Relations::check_cardinality( $resolved['relation'], $resolved['direction'], $resolved['entry_id'], wp_list_pluck( $targets, 'id' ), array_map( 'intval', $hidden ) );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}

		$page_ids = $request->get_param( 'seen' );
		$page_ids = is_array( $page_ids ) ? array_map( 'intval', $page_ids ) : null;

		// A member's changes to their own published entry wait for review, like its fields.
		if ( Member_Edits::is_moderated_edit( $resolved['entry_id'] ) ) {
			Member_Edits::queue_relation( $resolved['entry_id'], $resolved['relation']['key'], $resolved['direction'], $targets, $page_ids );
			return rest_ensure_response( self::relation_payload( $resolved ) );
		}

		if ( null !== $page_ids ) {
			$targets = Relations::with_unseen( $resolved['relation']['key'], $resolved['entry_id'], $resolved['direction'], $targets, $page_ids );
		}
		Relations::set_links( $resolved['relation']['key'], $resolved['entry_id'], $resolved['direction'], $targets );

		return rest_ensure_response( self::relation_payload( $resolved ) );
	}

	/**
	 * Validate a relation request and work out the direction, expected target
	 * type and display label.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function resolve_relation( \WP_REST_Request $request ) {
		$key       = (string) $request->get_param( 'key' );
		$entry_id  = (int) $request->get_param( 'entry' );
		$direction = (string) $request->get_param( 'direction' );

		$relation = null;
		foreach ( Schema::relations() as $candidate ) {
			if ( $candidate['key'] === $key ) {
				$relation = $candidate;
				break;
			}
		}

		if ( null === $relation ) {
			return new \WP_Error( 'flotille_manifest_unknown_relation', __( 'Unknown relationship.', 'flotille-manifest' ), array( 'status' => 404 ) );
		}

		if ( get_post_type( $entry_id ) !== Post_Types::POST_TYPE ) {
			return new \WP_Error( 'flotille_manifest_bad_entry', __( 'Not a directory entry.', 'flotille-manifest' ), array( 'status' => 404 ) );
		}

		if ( 'both' === $direction && ! Schema::is_symmetric( $relation ) ) {
			return new \WP_Error( 'flotille_manifest_not_symmetric', __( 'The two ends of this relationship are separate lists.', 'flotille-manifest' ), array( 'status' => 400 ) );
		}

		if ( 'from' === $direction ) {
			$expected_entry_type = $relation['to'];
			$target_type         = $relation['from'];
			$label               = $relation['to_label'];
		} else {
			$expected_entry_type = $relation['from'];
			$target_type         = $relation['to'];
			$label               = $relation['from_label'];
		}

		// The entry must be the type on this side of the relation, or edges would be
		// written between the wrong kinds of entries.
		if ( Post_Types::entry_type( $entry_id ) !== $expected_entry_type ) {
			return new \WP_Error( 'flotille_manifest_wrong_entry_type', __( 'This relationship does not apply to this kind of entry.', 'flotille-manifest' ), array( 'status' => 400 ) );
		}

		return array(
			'relation'            => $relation,
			'entry_id'            => $entry_id,
			'direction'           => $direction,
			'target_type'         => $target_type,
			'expected_entry_type' => $expected_entry_type,
			'label'               => $label,
		);
	}

	/**
	 * Build the response body for a resolved relation request.
	 *
	 * @param array<string,mixed> $resolved Output of {@see self::resolve_relation()}.
	 * @return array<string,mixed>
	 */
	private static function relation_payload( array $resolved ): array {
		// The member who changed this list sees their proposed version until it is reviewed.
		$pending = Member_Edits::is_moderated_edit( $resolved['entry_id'] )
			? Member_Edits::pending_relation( $resolved['entry_id'], $resolved['relation']['key'], $resolved['direction'] )
			: null;

		if ( null !== $pending ) {
			$rows = array_map(
				static function ( $target ) {
					return array(
						'id'   => (int) ( $target['id'] ?? 0 ),
						'meta' => (array) ( $target['meta'] ?? array() ),
					);
				},
				$pending
			);
		} else {
			$rows = Relations::links( $resolved['relation']['key'], $resolved['entry_id'], $resolved['direction'] );
		}

		// Only entries this person may read: the others' drafts, pending and private entries stay hidden (and their
		// links stay, as the editor sends back the ids it showed: Relations::with_unseen()).
		$items = array();
		foreach ( $rows as $row ) {
			$post = get_post( $row['id'] );
			if ( $post instanceof \WP_Post && Relations::can_read_entry( $post->ID ) ) {
				$entry         = self::format_entry( $post );
				$entry['meta'] = $row['meta'];
				$items[]       = $entry;
			}
		}

		return array(
			'key'        => $resolved['relation']['key'],
			'direction'  => $resolved['direction'],
			'targetType' => $resolved['target_type'],
			'label'      => $resolved['label'],
			'edgeFields' => Schema::relation_edge_fields( $resolved['relation']['key'] ),
			'items'      => $items,
			// 0 = no limit; otherwise the number of links this side may hold (relationship cardinality).
			'max'        => Relations::side_limit( $resolved['relation'], $resolved['direction'] ),
			'pending'    => null !== $pending,
		);
	}

	/**
	 * Compact representation of an entry for the editor lists.
	 *
	 * @param \WP_Post $post Entry post.
	 * @return array<string,mixed>
	 */
	private static function format_entry( \WP_Post $post ): array {
		return array(
			'id'     => $post->ID,
			'title'  => html_entity_decode( get_the_title( $post ), ENT_QUOTES ),
			'status' => $post->post_status,
			'type'   => Post_Types::entry_type( $post->ID ),
		);
	}
}

<?php
/**
 * Directory export / import — a single self-contained JSON bundle:
 * schema (types/fields/groups/relations), optional settings, every entry keyed
 * by slug with un-prefixed field values + tags + featured image URL, and every
 * relationship keyed by from/to slug. Portable between sites.
 *
 * The native WordPress WXR export only covers the posts + meta + terms — not
 * the schema (an option) or the relationships (a custom table) — so this is the
 * real move/backup path.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds and consumes the directory bundle.
 */
class Porter {

	/**
	 * Bundle format identifier + version.
	 */
	public const FORMAT  = 'flotille-manifest';
	public const VERSION = 1;

	/**
	 * Build an export bundle.
	 *
	 * @param array{group?:string,settings?:bool} $opts Options. `group` limits to
	 *                                                  one group's types/entries;
	 *                                                  `settings` includes the
	 *                                                  settings option.
	 * @return array<string,mixed>
	 */
	public static function export( array $opts = array() ): array {
		$group         = isset( $opts['group'] ) ? sanitize_key( (string) $opts['group'] ) : '';
		$with_settings = ! empty( $opts['settings'] );

		$schema     = Schema::get();
		$type_slugs = ( '' !== $group && null !== Schema::group( $group ) )
			? Schema::type_slugs_in_group( $group )
			: array_keys( $schema['types'] );

		// Trim the schema to the exported types when scoped to a group.
		if ( '' !== $group ) {
			$schema['types']     = array_intersect_key( $schema['types'], array_flip( $type_slugs ) );
			$schema['relations'] = array_values(
				array_filter(
					$schema['relations'],
					static function ( $r ) use ( $type_slugs ) {
						return in_array( $r['from'], $type_slugs, true ) && in_array( $r['to'], $type_slugs, true );
					}
				)
			);
			$keep_groups         = array();
			foreach ( $schema['types'] as $t ) {
				if ( ! empty( $t['group'] ) ) {
					$keep_groups[ $t['group'] ] = true;
				}
			}
			$schema['groups'] = array_intersect_key( $schema['groups'], $keep_groups );
		}

		$entries = array();
		$ids     = array();

		if ( ! empty( $type_slugs ) ) {
			$query = new \WP_Query(
				array(
					'post_type'      => Post_Types::POST_TYPE,
					'post_status'    => array( 'publish', 'pending', 'draft', 'future', 'private' ),
					'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- export, ids used downstream.
					'no_found_rows'  => true,
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- export.
						array(
							'taxonomy' => Post_Types::TAXONOMY,
							'field'    => 'slug',
							'terms'    => $type_slugs,
						),
					),
				)
			);

			foreach ( (array) $query->posts as $post ) {
				if ( ! $post instanceof \WP_Post ) {
					continue;
				}
				$ids[]     = $post->ID;
				$entries[] = self::export_entry( $post );
			}
		}//end if

		$relations = self::export_relations( $ids );

		$bundle = array(
			'format'    => self::FORMAT,
			'version'   => self::VERSION,
			'generated' => gmdate( 'c' ),
			'site'      => home_url( '/' ),
			'group'     => $group,
			'schema'    => $schema,
			'entries'   => $entries,
			'relations' => $relations,
		);

		if ( $with_settings ) {
			$bundle['settings'] = Settings::get();
		}

		return $bundle;
	}

	/**
	 * One entry as a portable dict.
	 *
	 * @param \WP_Post $post Entry.
	 * @return array<string,mixed>
	 */
	private static function export_entry( \WP_Post $post ): array {
		$type = Post_Types::entry_type( $post->ID );
		$meta = array();

		foreach ( Schema::fields( $type ) as $field ) {
			$key   = (string) $field['key'];
			$value = get_post_meta( $post->ID, Schema::meta_key( $type, $key ), true );

			if ( 'media' === ( $field['type'] ?? '' ) && $value ) {
				$url          = wp_get_attachment_url( (int) $value );
				$meta[ $key ] = $url ? $url : '';
				continue;
			}

			$meta[ $key ] = $value;
		}

		$thumb_id  = get_post_thumbnail_id( $post->ID );
		$thumb_url = $thumb_id ? wp_get_attachment_url( $thumb_id ) : '';

		return array(
			'slug'       => $post->post_name,
			'type'       => $type,
			'title'      => $post->post_title,
			'content'    => $post->post_content,
			'excerpt'    => $post->post_excerpt,
			'status'     => $post->post_status,
			'date'       => $post->post_date_gmt,
			'menu_order' => (int) $post->menu_order,
			'tags'       => wp_get_object_terms( $post->ID, Post_Types::TAG_TAXONOMY, array( 'fields' => 'names' ) ),
			'thumbnail'  => $thumb_url ? $thumb_url : '',
			'meta'       => $meta,
			'featured'   => self::export_featured( (int) $post->ID ),
		);
	}

	/**
	 * An entry's featured state for the bundle: false, true (no position) or its position.
	 *
	 * @param int $post_id Entry id.
	 * @return bool|int
	 */
	private static function export_featured( int $post_id ) {
		if ( ! Levels::is_featured( $post_id ) ) {
			return false;
		}
		$position = Levels::get_order( $post_id );
		return $position > 0 ? $position : true;
	}

	/**
	 * All relationship edges among the given entry IDs, keyed by slug.
	 *
	 * @param array<int,int> $ids Entry IDs in scope.
	 * @return array<int,array<string,mixed>>
	 */
	private static function export_relations( array $ids ): array {
		if ( empty( $ids ) ) {
			return array();
		}

		$slug_of = array();
		foreach ( $ids as $id ) {
			$slug_of[ $id ] = get_post_field( 'post_name', $id );
		}
		$id_set = array_flip( $ids );

		$out = array();
		foreach ( Schema::relations() as $relation ) {
			foreach ( $ids as $from_id ) {
				if ( Post_Types::entry_type( $from_id ) !== $relation['from'] ) {
					continue;
				}
				$sort      = 0;
				$positions = Relations::positions( $relation['key'], (int) $from_id );
				foreach ( Relations::get_to_with_meta( $relation['key'], (int) $from_id ) as $edge ) {
					if ( ! isset( $id_set[ $edge['id'] ] ) ) {
						continue;
					}
					$row = array(
						'key'  => $relation['key'],
						'from' => $slug_of[ $from_id ],
						'to'   => $slug_of[ $edge['id'] ],
						// A symmetric list counts in both columns at once: its stored positions only make sense together.
						'sort' => Schema::is_symmetric( $relation ) ? $positions[ $edge['id'] ]['sort'] : $sort++,
						'meta' => $edge['meta'],
					);
					if ( null !== $positions[ $edge['id'] ]['to_sort'] ) {
						$row['to_sort'] = $positions[ $edge['id'] ]['to_sort'];
					}
					$out[] = $row;
				}
			}//end foreach
		}//end foreach

		return $out;
	}

	/**
	 * Import a bundle.
	 *
	 * @param array<string,mixed>                                  $bundle Parsed bundle.
	 * @param array{schema?:string,entries?:string,settings?:bool} $opts   `schema`:
	 *        merge|replace (default merge). `entries`: update|skip (default
	 *        update). `settings`: apply the bundled settings.
	 * @return array<string,mixed>|\WP_Error Summary, or an error.
	 */
	public static function import( array $bundle, array $opts = array() ) {
		if ( ( $bundle['format'] ?? '' ) !== self::FORMAT ) {
			return new \WP_Error( 'flotille_manifest_bad_bundle', __( 'Not a directory export file.', 'flotille-manifest' ), array( 'status' => 400 ) );
		}

		$schema_mode    = 'replace' === ( $opts['schema'] ?? 'merge' ) ? 'replace' : 'merge';
		$entry_mode     = 'skip' === ( $opts['entries'] ?? 'update' ) ? 'skip' : 'update';
		$apply_settings = ! empty( $opts['settings'] ) && isset( $bundle['settings'] );

		$summary = array(
			'types_added'    => 0,
			'groups_added'   => 0,
			'relations_defs' => 0,
			'created'        => 0,
			'updated'        => 0,
			'skipped'        => 0,
			'edges'          => 0,
			'unresolved'     => 0,
		);

		/* --- Schema --- */
		$incoming = is_array( $bundle['schema'] ?? null ) ? $bundle['schema'] : array();

		if ( 'replace' === $schema_mode ) {
			$merged                    = $incoming;
			$summary['types_added']    = count( $incoming['types'] ?? array() );
			$summary['groups_added']   = count( $incoming['groups'] ?? array() );
			$summary['relations_defs'] = count( $incoming['relations'] ?? array() );
		} else {
			$merged = Schema::get();
			foreach ( (array) ( $incoming['groups'] ?? array() ) as $gslug => $group ) {
				if ( ! isset( $merged['groups'][ $gslug ] ) ) {
					$merged['groups'][ $gslug ] = $group;
					++$summary['groups_added'];
				}
			}
			foreach ( (array) ( $incoming['types'] ?? array() ) as $tslug => $type ) {
				if ( ! isset( $merged['types'][ $tslug ] ) ) {
					$merged['types'][ $tslug ] = $type;
					++$summary['types_added'];
				}
			}
			$have = array();
			foreach ( $merged['relations'] as $r ) {
				$have[ $r['key'] ] = true;
			}
			foreach ( (array) ( $incoming['relations'] ?? array() ) as $r ) {
				if ( empty( $have[ $r['key'] ?? '' ] ) ) {
					$merged['relations'][] = $r;
					++$summary['relations_defs'];
				}
			}
		}//end if
		Schema::save( $merged );
		Meta::register();

		if ( $apply_settings ) {
			Settings::save( (array) $bundle['settings'] );
		}

		/* --- Entries --- */
		$slug_to_id = array();
		foreach ( (array) ( $bundle['entries'] ?? array() ) as $entry ) {
			$result = self::import_entry( $entry, $entry_mode );
			if ( is_wp_error( $result ) || ! $result['id'] ) {
				continue;
			}
			$slug_to_id[ $entry['slug'] ] = $result['id'];
			++$summary[ $result['action'] ];
		}

		/* --- Relations --- */
		$grouped   = array();
		$positions = array();
		foreach ( (array) ( $bundle['relations'] ?? array() ) as $edge ) {
			$from = $slug_to_id[ $edge['from'] ?? '' ] ?? 0;
			$to   = $slug_to_id[ $edge['to'] ?? '' ] ?? 0;
			if ( ! $from || ! $to ) {
				++$summary['unresolved'];
				continue;
			}
			$grouped[ $edge['key'] . '|' . $from ][] = array(
				'id'   => $to,
				'meta' => is_array( $edge['meta'] ?? null ) ? $edge['meta'] : array(),
			);
			$relation                                = Schema::relation( (string) $edge['key'] );
			$position                                = array();
			// Elsewhere the order of the bundle is the order on the from-entry's page.
			if ( null !== $relation && Schema::is_symmetric( $relation ) && is_numeric( $edge['sort'] ?? null ) ) {
				$position['sort'] = max( 0, (int) $edge['sort'] );
			}
			if ( is_numeric( $edge['to_sort'] ?? null ) ) {
				$position['to_sort'] = max( 0, (int) $edge['to_sort'] );
			}
			if ( ! empty( $position ) ) {
				$positions[] = array( (string) $edge['key'], $from, $to, $position );
			}
		}//end foreach
		foreach ( $grouped as $compound => $targets ) {
			list( $key, $from_id ) = explode( '|', $compound, 2 );
			Relations::set_targets( $key, (int) $from_id, $targets );
			$summary['edges'] += count( $targets );
		}
		foreach ( $positions as $position ) {
			Relations::set_positions( ...$position );
		}

		return $summary;
	}

	/**
	 * Create or update one entry from its dict.
	 *
	 * @param array<string,mixed> $entry Entry dict.
	 * @param string              $mode  update|skip.
	 * @return array{id:int,action:string}|\WP_Error
	 */
	private static function import_entry( array $entry, string $mode ) {
		$slug = sanitize_title( (string) ( $entry['slug'] ?? '' ) );
		$type = sanitize_key( (string) ( $entry['type'] ?? '' ) );
		if ( '' === $slug || null === Schema::type( $type ) ) {
			return new \WP_Error( 'skip', 'bad entry' );
		}

		$existing = get_page_by_path( $slug, OBJECT, Post_Types::POST_TYPE );
		if ( $existing && 'skip' === $mode ) {
			return array(
				'id'     => (int) $existing->ID,
				'action' => 'skipped',
			);
		}

		$postarr = array(
			'post_type'    => Post_Types::POST_TYPE,
			'post_name'    => $slug,
			'post_title'   => wp_strip_all_tags( (string) ( $entry['title'] ?? $slug ) ),
			'post_content' => (string) ( $entry['content'] ?? '' ),
			'post_excerpt' => (string) ( $entry['excerpt'] ?? '' ),
			'post_status'  => in_array( $entry['status'] ?? 'publish', array( 'publish', 'pending', 'draft', 'future', 'private' ), true ) ? $entry['status'] : 'publish',
			'menu_order'   => (int) ( $entry['menu_order'] ?? 0 ),
		);
		if ( ! empty( $entry['date'] ) ) {
			$postarr['post_date_gmt'] = (string) $entry['date'];
		}

		if ( $existing ) {
			$postarr['ID'] = $existing->ID;
			$post_id       = wp_update_post( $postarr, true );
			$action        = 'updated';
		} else {
			$post_id = wp_insert_post( $postarr, true );
			$action  = 'created';
		}
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return new \WP_Error( 'skip', 'insert failed' );
		}

		wp_set_object_terms( $post_id, $type, Post_Types::TAXONOMY );

		$tags = array_filter( array_map( 'sanitize_text_field', (array) ( $entry['tags'] ?? array() ) ) );
		wp_set_object_terms( $post_id, $tags, Post_Types::TAG_TAXONOMY );

		foreach ( Schema::fields( $type ) as $field ) {
			$key = (string) $field['key'];
			if ( ! array_key_exists( $key, (array) ( $entry['meta'] ?? array() ) ) ) {
				continue;
			}
			$value    = $entry['meta'][ $key ];
			$meta_key = Schema::meta_key( $type, $key );

			if ( 'media' === ( $field['type'] ?? '' ) && is_string( $value ) && '' !== $value ) {
				$att = self::sideload( $value, (int) $post_id );
				update_post_meta( $post_id, $meta_key, $att ? $att : 0 );
				continue;
			}

			update_post_meta( $post_id, $meta_key, $value );
		}

		if ( ! empty( $entry['thumbnail'] ) && ! get_post_thumbnail_id( $post_id ) ) {
			$att = self::sideload( (string) $entry['thumbnail'], (int) $post_id );
			if ( $att ) {
				set_post_thumbnail( $post_id, $att );
			}
		}

		// Featured: false = not featured, true = featured without a position, 1, 2, 3… = featured at that position.
		// Bundles without the key leave the entry's current state alone.
		if ( array_key_exists( 'featured', $entry ) ) {
			$featured = $entry['featured'];
			$position = is_int( $featured ) || ( is_string( $featured ) && ctype_digit( $featured ) ) ? (int) $featured : 0;
			$is_on    = true === $featured || $position > 0;
			if ( $is_on ) {
				Levels::set( (int) $post_id, Levels::FEATURED );
				Levels::set_order( (int) $post_id, $position );
			} elseif ( Levels::is_featured( (int) $post_id ) ) {
				Levels::set( (int) $post_id, 'normal' );
				Levels::set_order( (int) $post_id, 0 );
			}
		}

		$saved = get_post( $post_id );
		if ( $saved ) {
			Geocoding::geocode_on_save( (int) $post_id, $saved );
		}

		return array(
			'id'     => (int) $post_id,
			'action' => $action,
		);
	}

	/**
	 * Sideload an image URL into the media library, best-effort.
	 *
	 * @param string $url     Image URL.
	 * @param int    $post_id Attach to this post.
	 * @return int Attachment ID, or 0.
	 */
	private static function sideload( string $url, int $post_id ): int {
		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$id = media_sideload_image( $url, $post_id, null, 'id' );

		return is_wp_error( $id ) ? 0 : (int) $id;
	}
}

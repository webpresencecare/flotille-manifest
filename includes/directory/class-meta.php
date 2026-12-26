<?php
/**
 * Dynamic post-meta registration driven by the schema.
 *
 * Every field of every type becomes a registered `flotille_manifest_<type>_<key>`
 * meta key on the entry post type, with `show_in_rest` so the block editor
 * sidebar, the block-binding source and `meta_query` all see it natively.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers schema fields as post meta.
 */
class Meta {

	/**
	 * Wire hooks.
	 *
	 * @return void
	 */
	public static function init(): void {
		// After Post_Types::register() (default priority 10 on init).
		add_action( 'init', array( __CLASS__, 'register' ), 11 );
		add_filter( 'rest_pre_insert_' . Post_Types::POST_TYPE, array( __CLASS__, 'require_fields' ), 10, 2 );
	}

	/**
	 * Refuse to publish (or schedule) an entry through the REST API — the block editor — while a field marked
	 * "Required" is empty. Drafts and pending entries can still be saved incomplete.
	 *
	 * @param \stdClass|\WP_Error $prepared_post The post about to be saved.
	 * @param \WP_REST_Request    $request       The request.
	 * @return \stdClass|\WP_Error
	 */
	public static function require_fields( $prepared_post, $request ) {
		if ( is_wp_error( $prepared_post ) ) {
			return $prepared_post;
		}

		$post_id  = (int) ( $prepared_post->ID ?? 0 );
		$existing = $post_id ? get_post( $post_id ) : null;
		$status   = (string) ( $prepared_post->post_status ?? ( $existing ? $existing->post_status : '' ) );
		if ( ! in_array( $status, array( 'publish', 'future' ), true ) ) {
			return $prepared_post;
		}

		// The type: the one sent with this save, otherwise the entry's.
		$type     = $post_id ? Post_Types::entry_type( $post_id ) : '';
		$term_ids = $request->get_param( Post_Types::TAXONOMY );
		if ( is_array( $term_ids ) && ! empty( $term_ids ) ) {
			$term = get_term( (int) reset( $term_ids ), Post_Types::TAXONOMY );
			$type = ( $term instanceof \WP_Term ) ? $term->slug : $type;
		}
		if ( '' === $type ) {
			return $prepared_post;
		}

		$incoming = (array) ( $request->get_param( 'meta' ) ?? array() );
		$missing  = array();
		foreach ( Schema::fields( $type ) as $field ) {
			if ( empty( $field['required'] ) || ( $post_id && ! Format::field_visible( $field, $type, $post_id ) ) ) {
				continue;
			}
			$key   = Schema::meta_key( $type, (string) $field['key'] );
			$value = array_key_exists( $key, $incoming ) ? $incoming[ $key ] : ( $post_id ? get_post_meta( $post_id, $key, true ) : '' );
			if ( self::is_empty_value( $value, (string) $field['type'] ) ) {
				$missing[] = (string) $field['label'];
			}
		}

		// Small tables: a filled row needs its required cells.
		foreach ( Schema::fields( $type ) as $field ) {
			if ( 'group' !== ( $field['type'] ?? '' ) ) {
				continue;
			}
			$key   = Schema::meta_key( $type, (string) $field['key'] );
			$value = array_key_exists( $key, $incoming ) ? $incoming[ $key ] : ( $post_id ? get_post_meta( $post_id, $key, true ) : '' );
			foreach ( Format::group_rows( $value, $field ) as $row ) {
				if ( self::is_empty_value( array( $row ), 'group' ) ) {
					continue;
				}
				foreach ( (array) ( $field['subfields'] ?? array() ) as $sub ) {
					if ( ! empty( $sub['required'] ) && self::is_empty_value( $row[ $sub['key'] ] ?? '', (string) $sub['type'] ) ) {
						$missing[] = $field['label'] . ' › ' . $sub['label'];
					}
				}
			}
		}

		// Links: every link needs its relationship's required attributes.
		if ( $post_id ) {
			foreach ( Schema::relations() as $relation ) {
				$required = array_filter(
					(array) ( $relation['edge_fields'] ?? array() ),
					static function ( $edge ) {
						return ! empty( $edge['required'] );
					}
				);
				if ( empty( $required ) ) {
					continue;
				}
				$sides     = array();
				$symmetric = Schema::is_symmetric( $relation );
				if ( $symmetric && $relation['from'] === $type ) {
					$sides[] = array( Relations::links( $relation['key'], $post_id, 'both' ), $relation['from_label'] );
				}
				if ( ! $symmetric && $relation['from'] === $type ) {
					$sides[] = array( Relations::get_to_with_meta( $relation['key'], $post_id ), $relation['from_label'] );
				}
				if ( ! $symmetric && $relation['to'] === $type ) {
					$sides[] = array( Relations::get_from_with_meta( $relation['key'], $post_id ), $relation['to_label'] );
				}
				foreach ( $sides as list( $links, $label ) ) {
					foreach ( $links as $link ) {
						foreach ( $required as $edge ) {
							if ( self::is_empty_value( $link['meta'][ $edge['key'] ] ?? '', (string) $edge['type'] ) ) {
								$missing[] = sprintf( '%1$s › %2$s (%3$s)', $label, $edge['label'], get_the_title( (int) $link['id'] ) );
							}
						}
					}
				}
			}//end foreach
		}//end if
		$missing = array_values( array_unique( $missing ) );

		if ( empty( $missing ) ) {
			return $prepared_post;
		}

		return new \WP_Error(
			'flotille_manifest_required_fields',
			sprintf(
				/* translators: %s: comma-separated field labels. */
				__( 'Fill in the required fields before publishing: %s.', 'flotille-manifest' ),
				implode( ', ', $missing )
			),
			array( 'status' => 400 )
		);
	}

	/**
	 * Whether a stored or incoming field value counts as empty for "Required".
	 *
	 * @param mixed  $value      Value.
	 * @param string $field_type Schema field type.
	 * @return bool
	 */
	public static function is_empty_value( $value, string $field_type ): bool {
		if ( 'address' === $field_type ) {
			return ! is_array( $value ) || '' === trim( (string) ( $value['formatted'] ?? '' ) );
		}
		if ( in_array( $field_type, array( 'media', 'rating' ), true ) ) {
			return is_array( $value ) ? empty( array_filter( array_map( 'intval', $value ) ) ) : (int) $value < 1;
		}
		if ( 'boolean' === $field_type ) {
			return empty( $value ) || 'false' === $value;
		}
		if ( is_array( $value ) ) {
			return empty(
				array_filter(
					$value,
					static function ( $item ) {
						if ( is_array( $item ) ) {
							// A group row: filled when one cell is.
							foreach ( $item as $cell ) {
								if ( is_scalar( $cell ) && '' !== trim( (string) $cell ) ) {
									return true;
								}
							}
							return false;
						}
						return is_scalar( $item ) && '' !== trim( (string) $item );
					}
				)
			);
		}
		return null === $value || '' === trim( (string) $value );
	}

	/**
	 * Register a meta key for every field in the schema.
	 *
	 * @return void
	 */
	public static function register(): void {
		foreach ( Schema::types() as $type_slug => $type ) {
			foreach ( ( $type['fields'] ?? array() ) as $field ) {
				self::register_field( (string) $type_slug, $field );
			}
		}
	}

	/**
	 * Register one field's meta key.
	 *
	 * @param string              $type_slug Type slug.
	 * @param array<string,mixed> $field     Normalised field definition.
	 * @return void
	 */
	private static function register_field( string $type_slug, array $field ): void {
		$key        = (string) $field['key'];
		$repeatable = ! empty( $field['repeatable'] );
		$meta_key   = Schema::meta_key( $type_slug, $key );
		$base_type  = self::primitive_type( (string) $field['type'] );

		// `register_post_meta()` (like core's `register_meta()` generally)
		// ADDS its sanitize_callback as a filter — it does not replace a
		// prior registration for the same key. Calling `Meta::register()`
		// more than once in a request (for example a script that saves the
		// schema and registers again, right after `Schema::save()`, on top
		// of the normal `init`-hooked call that already ran) stacks
		// a second (often-identical, harmless) sanitize_callback — until a
		// field's shape actually changes (e.g. `repeatable` toggled) within
		// that same request, at which point the OLD callback's output feeds
		// into the NEW one and silently corrupts the value (e.g. a
		// field switched from single to repeatable in one request: the stale
		// scalar callback turns a string into "Array", then the new
		// repeatable callback writes back an empty array, with no error). Unregistering first
		// makes re-registration idempotent regardless of what changed.
		unregister_meta_key( 'post', $meta_key, Post_Types::POST_TYPE );

		$args = array(
			'object_subtype' => Post_Types::POST_TYPE,
			'single'         => true,
			'auth_callback'  => static function ( $allowed, $meta_key, $post_id ) {
				return current_user_can( 'edit_post', (int) $post_id );
			},
		);

		if ( 'address' === (string) $field['type'] ) {
			// Structured object: geocoding fills every sub-key. An address
			// field holds one address: its `repeatable` switch is ignored.
			$args['type']              = 'object';
			$args['default']           = array();
			$args['show_in_rest']      = array( 'schema' => Address::rest_schema() );
			$args['sanitize_callback'] = array( Address::class, 'sanitize' );
			register_post_meta( Post_Types::POST_TYPE, $meta_key, $args );
			return;
		}

		if ( 'group' === (string) $field['type'] ) {
			// A row: one object property per scalar sub-field.
			$row_props = array();
			foreach ( (array) ( $field['subfields'] ?? array() ) as $subfield ) {
				$row_props[ (string) $subfield['key'] ] = array(
					'type' => self::primitive_type( (string) $subfield['type'] ),
				);
			}
			$row_schema = array(
				'type'                 => 'object',
				'properties'           => $row_props,
				'additionalProperties' => false,
			);

			$args['sanitize_callback'] = static function ( $value ) use ( $field ) {
				return Meta::sanitize_group( $value, $field );
			};

			if ( ! empty( $field['repeatable'] ) ) {
				$args['type']         = 'array';
				$args['default']      = array();
				$args['show_in_rest'] = array(
					'schema' => array(
						'type'  => 'array',
						'items' => $row_schema,
					),
				);
			} else {
				$args['type']         = 'object';
				$args['default']      = array();
				$args['show_in_rest'] = array( 'schema' => $row_schema );
			}

			register_post_meta( Post_Types::POST_TYPE, $meta_key, $args );
			return;
		}//end if

		if ( 'gallery' === (string) $field['type'] ) {
			// Always an ordered list of attachment IDs — `repeatable` is
			// ignored for gallery fields, same as address/group.
			$args['type']              = 'array';
			$args['default']           = array();
			$args['show_in_rest']      = array(
				'schema' => array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				),
			);
			$args['sanitize_callback'] = static function ( $value ): array {
				$value = is_array( $value ) ? $value : array();
				return array_values( array_filter( array_map( 'absint', $value ) ) );
			};
			register_post_meta( Post_Types::POST_TYPE, $meta_key, $args );
			return;
		}

		$scalar_schema = self::scalar_rest_schema( $base_type, (string) $field['type'], (array) ( $field['validation'] ?? array() ) );

		if ( $repeatable ) {
			$args['type']              = 'array';
			$args['default']           = array();
			$args['show_in_rest']      = array(
				'schema' => array(
					'type'  => 'array',
					'items' => $scalar_schema,
				),
			);
			$args['sanitize_callback'] = static function ( $value ) use ( $field ): array {
				$value = is_array( $value ) ? $value : array();
				return array_values(
					array_map(
						static function ( $item ) use ( $field ) {
							return Meta::sanitize_scalar( $item, (string) $field['type'] );
						},
						$value
					)
				);
			};
		} else {
			$args['type']              = $base_type;
			$args['show_in_rest']      = array( 'schema' => $scalar_schema );
			$args['sanitize_callback'] = static function ( $value ) use ( $field ) {
				return Meta::sanitize_scalar( $value, (string) $field['type'] );
			};

			// A `default` is only safe when it can't violate a min-type
			// constraint (core rejects a schema-invalid default at register
			// time); an unset scalar meta reads back as '' / 0 / false anyway.
			// primitive_type() can return 'integer' (the `media` field type,
			// an attachment ID) as well as 'number' — both need a numeric
			// default, not the string '' (register_meta() logs a type
			// mismatch notice otherwise).
			if ( count( $scalar_schema ) === 1 ) {
				if ( 'boolean' === $base_type ) {
					$args['default'] = false;
				} elseif ( in_array( $base_type, array( 'number', 'integer' ), true ) ) {
					$args['default'] = 0;
				} else {
					$args['default'] = '';
				}
			}
		}//end if

		register_post_meta( Post_Types::POST_TYPE, $meta_key, $args );
	}

	/**
	 * Build the REST `schema` fragment for a scalar field, folding in the
	 * field's validation rules so core enforces them on block-editor / REST
	 * writes (a `sanitize_callback` cannot reject, but a schema can).
	 *
	 * `year` bounds stay advisory (the value is a string, so JSON-schema
	 * `minimum`/`maximum` don't bite).
	 *
	 * @param string              $base_type  Primitive REST type.
	 * @param string              $field_type Schema field type.
	 * @param array<string,mixed> $validation Validation rules.
	 * @return array<string,mixed>
	 */
	private static function scalar_rest_schema( string $base_type, string $field_type, array $validation ): array {
		$schema = array( 'type' => $base_type );

		if ( empty( $validation ) ) {
			return $schema;
		}

		$text_like = in_array( $field_type, array( 'text', 'textarea', 'rich_text', 'url', 'email', 'phone', 'color' ), true );

		if ( $text_like && isset( $validation['pattern'] ) ) {
			$schema['pattern'] = (string) $validation['pattern'];
		}
		if ( $text_like && isset( $validation['minLength'] ) ) {
			$schema['minLength'] = (int) $validation['minLength'];
		}
		if ( $text_like && isset( $validation['maxLength'] ) ) {
			$schema['maxLength'] = (int) $validation['maxLength'];
		}
		if ( 'number' === $field_type && isset( $validation['minValue'] ) ) {
			$schema['minimum'] = $validation['minValue'] + 0;
		}
		if ( 'number' === $field_type && isset( $validation['maxValue'] ) ) {
			$schema['maximum'] = $validation['maxValue'] + 0;
		}

		return $schema;
	}

	/**
	 * Map a schema field type to a REST/meta primitive type.
	 *
	 * @param string $field_type Schema field type.
	 * @return string
	 */
	private static function primitive_type( string $field_type ): string {
		switch ( $field_type ) {
			case 'number':
			case 'rating':
				return 'number';
			case 'boolean':
				return 'boolean';
			case 'media':
				return 'integer';
			default:
				return 'string';
		}
	}

	/**
	 * Sanitize a `group` field value: a single row object, or (repeatable) a
	 * list of row objects. Unknown keys are dropped, each value is sanitised by
	 * its sub-field type, entirely-blank rows are removed, and the `max` row
	 * cap is enforced.
	 *
	 * @param mixed               $value Raw value.
	 * @param array<string,mixed> $field Group field definition.
	 * @return array<string,mixed>|array<int,array<string,mixed>>
	 */
	public static function sanitize_group( $value, array $field ) {
		$subfields = is_array( $field['subfields'] ?? null ) ? $field['subfields'] : array();

		$clean_row = static function ( $row ) use ( $subfields ): array {
			$row = is_array( $row ) ? $row : array();
			$out = array();
			foreach ( $subfields as $subfield ) {
				$key         = (string) $subfield['key'];
				$out[ $key ] = self::sanitize_scalar( $row[ $key ] ?? '', (string) $subfield['type'] );
			}
			return $out;
		};

		$row_is_blank = static function ( array $row ): bool {
			foreach ( $row as $cell ) {
				if ( is_scalar( $cell ) && '' !== (string) $cell ) {
					return false;
				}
			}
			return true;
		};

		if ( empty( $field['repeatable'] ) ) {
			return $clean_row( $value );
		}

		$rows = is_array( $value ) ? array_values( $value ) : array();
		$rows = array_values(
			array_filter(
				array_map( $clean_row, $rows ),
				static function ( array $row ) use ( $row_is_blank ): bool {
					return ! $row_is_blank( $row );
				}
			)
		);

		$max = (int) ( $field['max'] ?? 0 );
		if ( $max > 0 && count( $rows ) > $max ) {
			$rows = array_slice( $rows, 0, $max );
		}

		return $rows;
	}

	/**
	 * Sanitize a single scalar value according to its schema field type.
	 *
	 * @param mixed  $value      Raw value.
	 * @param string $field_type Schema field type.
	 * @return mixed
	 */
	public static function sanitize_scalar( $value, string $field_type ) {
		switch ( $field_type ) {
			case 'number':
				return is_numeric( $value ) ? $value + 0 : 0;
			case 'rating':
				return max( 0, min( 5, (int) round( is_numeric( $value ) ? $value + 0 : 0 ) ) );
			case 'boolean':
				return is_scalar( $value ) && (bool) rest_sanitize_boolean( (string) $value );
			case 'media':
				return absint( $value );
			case 'url':
				return esc_url_raw( (string) $value );
			case 'email':
				return sanitize_email( (string) $value );
			case 'phone':
				// Light normalise: digits, plus, hyphen, space, parens only.
				return trim( (string) preg_replace( '/[^0-9+()\-\s]/', '', (string) $value ) );
			case 'color':
				$value = strtolower( trim( (string) $value ) );
				return preg_match( '/^#[0-9a-f]{6}$|^#[0-9a-f]{3}$/', $value ) ? $value : '';
			case 'year':
				$value = preg_replace( '/[^0-9]/', '', (string) $value );
				return preg_match( '/^\d{1,4}$/', (string) $value ) ? (string) $value : '';
			case 'country':
				return Countries::normalize( (string) $value );
			case 'date':
				// Accepts three precision levels: YYYY, YYYY-MM, YYYY-MM-DD.
				$value = sanitize_text_field( (string) $value );
				if ( ! preg_match( '/^(\d{4})(?:-(\d{2})(?:-(\d{2}))?)?$/', $value, $parts ) ) {
					return '';
				}
				if ( isset( $parts[2] ) && ( (int) $parts[2] < 1 || (int) $parts[2] > 12 ) ) {
					return '';
				}
				if ( isset( $parts[3] ) && ( (int) $parts[3] < 1 || (int) $parts[3] > 31 ) ) {
					return '';
				}
				return $value;
			case 'textarea':
				return sanitize_textarea_field( (string) $value );
			case 'rich_text':
				return wp_kses_post( (string) $value );
			case 'select':
			case 'text':
			default:
				return sanitize_text_field( (string) $value );
		}//end switch
	}
}

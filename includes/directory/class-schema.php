<?php
/**
 * The directory schema: entry types, their field sets, and the relationship
 * definitions between types.
 *
 * The whole schema lives in a single option (`flotille_manifest_schema`). It is
 * authored through the "Flotille Manifest → Types & Fields" screen and consumed by
 * {@see Post_Types} (type taxonomy terms), {@see Meta} (per-field post meta
 * registration), {@see Relations} (edge validation) and the block-editor
 * sidebar / front-end blocks.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read/write and normalisation for the directory schema option.
 */
class Schema {

	/**
	 * Option name holding the entire schema array.
	 */
	public const OPTION = 'flotille_manifest_schema';

	/**
	 * Fired after the schema is saved. {@see Post_Types::sync_type_terms()}
	 * hooks this to keep the `flotille_manifest_type` taxonomy in step.
	 */
	public const SAVED_ACTION = 'flotille_manifest_schema_saved';

	/**
	 * Field types the schema editor may assign. `relation` is modelled separately via {@see self::relations()}.
	 *
	 * @var string[]
	 */
	public const FIELD_TYPES = array(
		'text',
		'textarea',
		'rich_text',
		'url',
		'email',
		'phone',
		'number',
		'year',
		'date',
		'boolean',
		'select',
		'country',
		'color',
		'rating',
		'media',
		'gallery',
		'address',
		'group',
	);

	/**
	 * Field types allowed inside a `group` field's rows. Scalars only — no
	 * nested groups, media or address in v1.
	 *
	 * @var string[]
	 */
	public const SUBFIELD_TYPES = array(
		'text',
		'textarea',
		'url',
		'email',
		'phone',
		'number',
		'year',
		'date',
		'boolean',
		'select',
		'country',
	);

	/**
	 * Comparison operators a `showIf` condition may use.
	 *
	 * @var string[]
	 */
	public const CONDITION_OPS = array( 'is', 'is_not', 'contains', 'gt', 'lt' );

	/**
	 * Cap on `showIf` conditions per field — one AND-joined list, no nesting.
	 */
	private const MAX_CONDITIONS = 5;

	/**
	 * Relationship cardinalities.
	 *
	 * @var string[]
	 */
	public const CARDINALITIES = array(
		'one_to_one',
		'one_to_many',
		'many_to_many',
	);

	/**
	 * In-request cache of the normalised schema, per site (a network request may switch sites).
	 *
	 * @var array<int, array<string,mixed>>
	 */
	private static $cache = array();

	/**
	 * No load-time hooks yet; the class is a static accessor.
	 *
	 * @return void
	 */
	public static function init(): void {}

	/**
	 * The shape returned when nothing has been configured.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'version'   => 1,
			'groups'    => array(),
			'types'     => array(),
			'relations' => array(),
		);
	}

	/**
	 * The normalised schema.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$site = get_current_blog_id();
		if ( isset( self::$cache[ $site ] ) ) {
			return self::$cache[ $site ];
		}

		$raw = get_option( self::OPTION, array() );
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		self::$cache[ $site ] = self::normalize( $raw );

		return self::$cache[ $site ];
	}

	/**
	 * Persist a schema submitted by the editor. Returns the normalised copy
	 * that was stored.
	 *
	 * @param array<string,mixed> $raw Raw schema payload.
	 * @return array<string,mixed>
	 */
	public static function save( array $raw ): array {
		$clean = self::normalize( $raw );

		update_option( self::OPTION, $clean, false );
		self::$cache[ get_current_blog_id() ] = $clean;

		/**
		 * Fires after the directory schema has been saved.
		 *
		 * @param array<string,mixed> $clean The normalised, stored schema.
		 */
		do_action( 'flotille_manifest_schema_saved', $clean );

		return $clean;
	}

	/**
	 * All groups (independent sub-directories), keyed by slug.
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function groups(): array {
		return self::get()['groups'];
	}

	/**
	 * A single group, or null.
	 *
	 * @param string $slug Group slug.
	 * @return array<string,string>|null
	 */
	public static function group( string $slug ): ?array {
		return self::groups()[ $slug ] ?? null;
	}

	/**
	 * The group slug a type belongs to ('' when ungrouped).
	 *
	 * @param string $type_slug Type slug.
	 * @return string
	 */
	public static function group_of_type( string $type_slug ): string {
		return (string) ( self::type( $type_slug )['group'] ?? '' );
	}

	/**
	 * Type slugs in a group. An empty $group_slug returns ungrouped types.
	 *
	 * @param string $group_slug Group slug.
	 * @return array<int,string>
	 */
	public static function type_slugs_in_group( string $group_slug ): array {
		$out = array();
		foreach ( self::types() as $slug => $type ) {
			if ( (string) ( $type['group'] ?? '' ) === $group_slug ) {
				$out[] = (string) $slug;
			}
		}
		return $out;
	}

	/**
	 * Whether members may claim / manage entries of a type.
	 *
	 * @param string $type_slug Type slug.
	 * @return bool
	 */
	public static function type_is_claimable( string $type_slug ): bool {
		return ! empty( self::type( $type_slug )['claimable'] );
	}

	/**
	 * Whether a bound member may edit a given field.
	 *
	 * @param string $type_slug Type slug.
	 * @param string $field_key Field key.
	 * @return bool
	 */
	public static function field_member_editable( string $type_slug, string $field_key ): bool {
		$field = self::field( $type_slug, $field_key );

		return null === $field || ! empty( $field['member_editable'] );
	}

	/**
	 * All entry types, keyed by slug.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function types(): array {
		return self::get()['types'];
	}

	/**
	 * A single entry type, or null.
	 *
	 * @param string $slug Type slug.
	 * @return array<string,mixed>|null
	 */
	public static function type( string $slug ): ?array {
		return self::types()[ $slug ] ?? null;
	}

	/**
	 * Ordered field definitions for a type.
	 *
	 * @param string $slug Type slug.
	 * @return array<int,array<string,mixed>>
	 */
	public static function fields( string $slug ): array {
		return self::type( $slug )['fields'] ?? array();
	}

	/**
	 * A single field definition within a type, or null.
	 *
	 * @param string $type_slug Type slug.
	 * @param string $field_key Field key.
	 * @return array<string,mixed>|null
	 */
	public static function field( string $type_slug, string $field_key ): ?array {
		foreach ( self::fields( $type_slug ) as $field ) {
			if ( $field['key'] === $field_key ) {
				return $field;
			}
		}

		return null;
	}

	/**
	 * The validation rules of a field ( `[]` when none ).
	 *
	 * @param string $type_slug Type slug.
	 * @param string $field_key Field key.
	 * @return array<string,mixed>
	 */
	public static function field_validation( string $type_slug, string $field_key ): array {
		$field = self::field( $type_slug, $field_key );

		return is_array( $field['validation'] ?? null ) ? $field['validation'] : array();
	}

	/**
	 * The sub-field definitions of a `group` field ( `[]` if not a group ).
	 *
	 * @param string $type_slug Type slug.
	 * @param string $field_key Field key.
	 * @return array<int,array<string,mixed>>
	 */
	public static function subfields( string $type_slug, string $field_key ): array {
		$field = self::field( $type_slug, $field_key );

		return ( $field && 'group' === $field['type'] && is_array( $field['subfields'] ?? null ) )
			? $field['subfields']
			: array();
	}

	/**
	 * All relationship definitions.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function relations(): array {
		return self::get()['relations'];
	}

	/**
	 * Relationship definitions that touch a given type on either end.
	 *
	 * @param string $type_slug Type slug.
	 * @return array<int,array<string,mixed>>
	 */
	public static function relations_for_type( string $type_slug ): array {
		return array_values(
			array_filter(
				self::relations(),
				static function ( array $relation ) use ( $type_slug ): bool {
					return $relation['from'] === $type_slug || $relation['to'] === $type_slug;
				}
			)
		);
	}

	/**
	 * A single relationship definition, or null.
	 *
	 * @param string $relation_key Relation key.
	 * @return array<string,mixed>|null
	 */
	public static function relation( string $relation_key ): ?array {
		foreach ( self::relations() as $relation ) {
			if ( $relation['key'] === $relation_key ) {
				return $relation;
			}
		}

		return null;
	}

	/**
	 * Whether a relationship is symmetric: it links a type to itself under the same label on both ends, so an entry has
	 * one list of links, whichever entry each link was made from. A one_to_many relationship never is: its two ends
	 * hold a different number of links.
	 *
	 * @param array<string,mixed> $relation Relation definition.
	 * @return bool
	 */
	public static function is_symmetric( array $relation ): bool {
		return $relation['from'] === $relation['to']
			&& ( $relation['from_label'] ?? '' ) === ( $relation['to_label'] ?? '' )
			&& 'one_to_many' !== ( $relation['cardinality'] ?? '' );
	}

	/**
	 * The edge field definitions of a relationship ( `[]` when none ). These
	 * describe attributes of the *link itself* — e.g. a `band_musician`
	 * relation's `from_year`/`to_year` — stored on the edge row, not on either
	 * endpoint's post meta.
	 *
	 * @param string $relation_key Relation key.
	 * @return array<int,array<string,mixed>>
	 */
	public static function relation_edge_fields( string $relation_key ): array {
		$relation = self::relation( $relation_key );

		return ( $relation && is_array( $relation['edge_fields'] ?? null ) ) ? $relation['edge_fields'] : array();
	}

	/**
	 * The post-meta key a type's field is stored under. Per-type prefixed so
	 * two types can carry a same-named field with different shapes without
	 * colliding.
	 *
	 * @param string $type_slug Type slug.
	 * @param string $field_key Field key.
	 * @return string
	 */
	public static function meta_key( string $type_slug, string $field_key ): string {
		return 'flotille_manifest_' . $type_slug . '_' . $field_key;
	}

	/**
	 * Force a re-read on next {@see self::get()} (tests / long-running CLI).
	 *
	 * @return void
	 */
	public static function flush_cache(): void {
		self::$cache = array();
	}

	/**
	 * Coerce an arbitrary payload into the canonical schema shape.
	 *
	 * @param array<string,mixed> $raw Raw schema.
	 * @return array<string,mixed>
	 */
	private static function normalize( array $raw ): array {
		$out = self::defaults();

		// Groups first — types validate their `group` against these.
		$raw_groups = isset( $raw['groups'] ) && is_array( $raw['groups'] ) ? $raw['groups'] : array();
		foreach ( $raw_groups as $key => $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			$gslug = sanitize_key( (string) ( $group['slug'] ?? $key ) );
			$gslug = substr( $gslug, 0, 32 );
			if ( '' === $gslug || isset( $out['groups'][ $gslug ] ) ) {
				continue;
			}
			$glabel                  = sanitize_text_field( (string) ( $group['label'] ?? $gslug ) );
			$out['groups'][ $gslug ] = array(
				'slug'  => $gslug,
				'label' => '' !== $glabel ? $glabel : $gslug,
			);
		}

		$raw_types = isset( $raw['types'] ) && is_array( $raw['types'] ) ? $raw['types'] : array();

		foreach ( $raw_types as $key => $type ) {
			if ( ! is_array( $type ) ) {
				continue;
			}

			// The slug can come either as an explicit member or the array key.
			// Fall back to the key so a blanked slug field in the editor never
			// silently drops the whole type.
			$slug = sanitize_key( (string) ( $type['slug'] ?? '' ) );
			if ( '' === $slug ) {
				$slug = sanitize_key( (string) $key );
			}
			$slug = substr( $slug, 0, 32 );
			if ( '' === $slug || isset( $out['types'][ $slug ] ) ) {
				continue;
			}

			$label = sanitize_text_field( (string) ( $type['label'] ?? $slug ) );

			$group = sanitize_key( (string) ( $type['group'] ?? '' ) );
			if ( '' !== $group && ! isset( $out['groups'][ $group ] ) ) {
				$group = '';
			}

			$out['types'][ $slug ] = array(
				'slug'        => $slug,
				'label'       => '' !== $label ? $label : $slug,
				'plural'      => sanitize_text_field( (string) ( $type['plural'] ?? $label ) ),
				'description' => sanitize_text_field( (string) ( $type['description'] ?? '' ) ),
				'group'       => $group,
				'claimable'   => ! empty( $type['claimable'] ),
				'fields'      => self::normalize_fields( $type['fields'] ?? array() ),
			);
		}//end foreach

		$raw_relations = isset( $raw['relations'] ) && is_array( $raw['relations'] ) ? $raw['relations'] : array();

		foreach ( $raw_relations as $relation ) {
			if ( ! is_array( $relation ) ) {
				continue;
			}

			$rkey = sanitize_key( (string) ( $relation['key'] ?? '' ) );
			$rkey = substr( $rkey, 0, 64 );
			$from = sanitize_key( (string) ( $relation['from'] ?? '' ) );
			$to   = sanitize_key( (string) ( $relation['to'] ?? '' ) );

			if ( '' === $rkey || ! isset( $out['types'][ $from ], $out['types'][ $to ] ) ) {
				continue;
			}

			$cardinality = (string) ( $relation['cardinality'] ?? 'many_to_many' );
			if ( ! in_array( $cardinality, self::CARDINALITIES, true ) ) {
				$cardinality = 'many_to_many';
			}

			$out['relations'][] = array(
				'key'         => $rkey,
				'from'        => $from,
				'to'          => $to,
				'from_label'  => sanitize_text_field( (string) ( $relation['from_label'] ?? '' ) ),
				'to_label'    => sanitize_text_field( (string) ( $relation['to_label'] ?? '' ) ),
				'cardinality' => $cardinality,
				// Attributes of the *link itself* (e.g. "member from/to"),
				// stored on the edge row — see Relations::add()'s $meta param.
				// Same restricted scalar set as a group field's sub-fields.
				'edge_fields' => self::normalize_subfields( $relation['edge_fields'] ?? array() ),
			);
		}//end foreach

		return $out;
	}

	/**
	 * Normalise one type's ordered field list.
	 *
	 * @param mixed $raw_fields Raw field list.
	 * @return array<int,array<string,mixed>>
	 */
	private static function normalize_fields( $raw_fields ): array {
		if ( ! is_array( $raw_fields ) ) {
			return array();
		}

		$fields     = array();
		$seen       = array();
		$raw_by_key = array();

		foreach ( $raw_fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$key = sanitize_key( (string) ( $field['key'] ?? '' ) );
			$key = substr( $key, 0, 40 );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ]       = true;
			$raw_by_key[ $key ] = $field;

			$type = (string) ( $field['type'] ?? 'text' );
			if ( ! in_array( $type, self::FIELD_TYPES, true ) ) {
				$type = 'text';
			}

			$label = sanitize_text_field( (string) ( $field['label'] ?? $key ) );

			$definition = array(
				'key'             => $key,
				'label'           => '' !== $label ? $label : $key,
				'type'            => $type,
				'required'        => ! empty( $field['required'] ),
				'repeatable'      => ! empty( $field['repeatable'] ),
				'filterable'      => ! empty( $field['filterable'] ),
				// Whether a bound member may change this field from the front
				// end / stripped editor. Absent → editable (opt-out, not in).
				'member_editable' => ! array_key_exists( 'member_editable', $field ) || ! empty( $field['member_editable'] ),
				'help'            => sanitize_text_field( (string) ( $field['help'] ?? '' ) ),
				'options'         => 'select' === $type ? self::normalize_options( $field['options'] ?? array() ) : array(),
				'validation'      => self::normalize_validation( $field['validation'] ?? array(), $type ),
			);

			if ( 'group' === $type ) {
				// A group holds an ordered list of rows (repeatable) or a single
				// row object (repeatable false), each row a fixed set of scalar
				// sub-fields.
				$definition['subfields'] = self::normalize_subfields( $field['subfields'] ?? array() );
				$definition['min']       = max( 0, (int) ( $field['min'] ?? 0 ) );
				$definition['max']       = max( 0, (int) ( $field['max'] ?? 0 ) );
			}

			$fields[] = $definition;
		}//end foreach

		// showIf is normalised in a second pass so a condition may reference any
		// sibling field regardless of declaration order.
		$known_keys = wp_list_pluck( $fields, 'key' );
		foreach ( $fields as &$normalised_field ) {
			$normalised_field['showIf'] = self::normalize_show_if(
				$raw_by_key[ $normalised_field['key'] ]['showIf'] ?? array(),
				$normalised_field['key'],
				$known_keys
			);
		}
		unset( $normalised_field );

		return $fields;
	}

	/**
	 * Normalise a field's `showIf` conditions: an AND-joined, one-level list of
	 * `{ field, op, value }`, each referencing a *different* sibling field of
	 * the same type. Unknown fields, self-references and bad operators are
	 * dropped rather than rejecting the whole list.
	 *
	 * @param mixed         $raw        Raw condition list.
	 * @param string        $self_key   The field this list belongs to.
	 * @param array<string> $known_keys Every field key in this type.
	 * @return array<int,array<string,string>>
	 */
	private static function normalize_show_if( $raw, string $self_key, array $known_keys ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out = array();

		foreach ( $raw as $condition ) {
			if ( ! is_array( $condition ) || count( $out ) >= self::MAX_CONDITIONS ) {
				continue;
			}

			$field = sanitize_key( (string) ( $condition['field'] ?? '' ) );
			if ( '' === $field || $field === $self_key || ! in_array( $field, $known_keys, true ) ) {
				continue;
			}

			$op = (string) ( $condition['op'] ?? 'is' );
			if ( ! in_array( $op, self::CONDITION_OPS, true ) ) {
				$op = 'is';
			}

			$out[] = array(
				'field' => $field,
				'op'    => $op,
				'value' => sanitize_text_field( (string) ( $condition['value'] ?? '' ) ),
			);
		}//end foreach

		return $out;
	}

	/**
	 * Normalise a field's optional validation rules. Only the keys that make
	 * sense for the field type are kept; empty rules produce an empty array.
	 *
	 * @param mixed  $raw   Raw validation sub-object.
	 * @param string $type  Field type.
	 * @return array<string,mixed>
	 */
	private static function normalize_validation( $raw, string $type ): array {
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out = array();

		$text_like    = in_array( $type, array( 'text', 'textarea', 'rich_text', 'url', 'email', 'phone', 'color' ), true );
		$numeric_like = in_array( $type, array( 'number', 'year' ), true );

		if ( $text_like || $numeric_like ) {
			$pattern = trim( (string) ( $raw['pattern'] ?? '' ) );
			// Keep only a pattern PHP can actually compile.
			if ( '' !== $pattern && false !== @preg_match( '/' . str_replace( '/', '\/', $pattern ) . '/', '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- probing an author-supplied regex.
				$out['pattern'] = $pattern;
			}
		}

		if ( $text_like ) {
			foreach ( array( 'minLength', 'maxLength' ) as $rule ) {
				if ( isset( $raw[ $rule ] ) && '' !== $raw[ $rule ] && (int) $raw[ $rule ] >= 0 ) {
					$out[ $rule ] = (int) $raw[ $rule ];
				}
			}
		}

		if ( $numeric_like ) {
			foreach ( array( 'minValue', 'maxValue' ) as $rule ) {
				if ( isset( $raw[ $rule ] ) && '' !== $raw[ $rule ] && is_numeric( $raw[ $rule ] ) ) {
					$out[ $rule ] = $raw[ $rule ] + 0;
				}
			}
		}

		return $out;
	}

	/**
	 * Normalise a group field's sub-field list (scalars only, no nesting).
	 *
	 * @param mixed $raw_subfields Raw sub-field list.
	 * @return array<int,array<string,mixed>>
	 */
	private static function normalize_subfields( $raw_subfields ): array {
		if ( ! is_array( $raw_subfields ) ) {
			return array();
		}

		$subfields = array();
		$seen      = array();

		foreach ( $raw_subfields as $subfield ) {
			if ( ! is_array( $subfield ) ) {
				continue;
			}

			$key = substr( sanitize_key( (string) ( $subfield['key'] ?? '' ) ), 0, 40 );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$type = (string) ( $subfield['type'] ?? 'text' );
			if ( ! in_array( $type, self::SUBFIELD_TYPES, true ) ) {
				$type = 'text';
			}

			$label = sanitize_text_field( (string) ( $subfield['label'] ?? $key ) );

			$subfields[] = array(
				'key'      => $key,
				'label'    => '' !== $label ? $label : $key,
				'type'     => $type,
				'required' => ! empty( $subfield['required'] ),
				'options'  => 'select' === $type ? self::normalize_options( $subfield['options'] ?? array() ) : array(),
			);
		}//end foreach

		return $subfields;
	}

	/**
	 * Normalise a select field's option list into `{value,label,parent}`
	 * triples. `parent` is optional — a sibling option's `value` this option
	 * nests under (e.g. "Page Builder" under "Plugins"), for display only
	 * (grouping/indentation); the stored field value is always the leaf
	 * option's own value, never affected by its parent.
	 *
	 * @param mixed $raw_options Raw options.
	 * @return array<int,array<string,string>>
	 */
	private static function normalize_options( $raw_options ): array {
		if ( ! is_array( $raw_options ) ) {
			return array();
		}

		$options = array();

		foreach ( $raw_options as $option ) {
			if ( is_string( $option ) ) {
				$value  = sanitize_text_field( $option );
				$label  = $value;
				$parent = '';
			} elseif ( is_array( $option ) ) {
				$value  = sanitize_text_field( (string) ( $option['value'] ?? '' ) );
				$label  = sanitize_text_field( (string) ( $option['label'] ?? $value ) );
				$parent = sanitize_text_field( (string) ( $option['parent'] ?? '' ) );
			} else {
				continue;
			}

			if ( '' === $value ) {
				continue;
			}

			$options[] = array(
				'value'  => $value,
				'label'  => '' !== $label ? $label : $value,
				'parent' => $parent,
			);
		}//end foreach

		// Second pass, same shape as showIf's: a parent must be a *different*,
		// existing sibling value, and hierarchy is capped at THREE tiers
		// (top-level, child, grandchild) — an option whose full ancestor chain would
		// run four or more deep, or that cycles back on itself, is flattened
		// to top-level rather than rejected outright. Chain/cycle checks use
		// each option's ORIGINAL declared parent (this snapshot), not any
		// flattening already applied earlier in this same pass — a rare
		// edge case (an invalid ancestor two-plus levels up) can in theory
		// under-flatten by one step; not worth a full fixed-point pass for.
		$values    = wp_list_pluck( $options, 'value' );
		$parent_of = array();
		foreach ( $options as $o ) {
			$parent_of[ $o['value'] ] = $o['parent'];
		}

		foreach ( $options as &$option ) {
			if ( '' === $option['parent'] ) {
				continue;
			}
			if ( $option['parent'] === $option['value'] || ! in_array( $option['parent'], $values, true ) ) {
				$option['parent'] = '';
				continue;
			}

			$chain = array( $option['value'] );
			$walk  = $option['parent'];
			$safe  = true;
			while ( '' !== $walk ) {
				if ( in_array( $walk, $chain, true ) ) {
					$safe = false;
					// Cycle.
					break;
				}
				$chain[] = $walk;
				if ( count( $chain ) > 3 ) {
					$safe = false;
					// Would be 4+ tiers deep.
					break;
				}
				$walk = $parent_of[ $walk ] ?? '';
			}

			if ( ! $safe ) {
				$option['parent'] = '';
			}
		}//end foreach
		unset( $option );

		return $options;
	}
}

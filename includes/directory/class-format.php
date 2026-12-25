<?php
/**
 * Formats a stored field value for display.
 *
 * Shared by the `flotille-manifest/field` block-binding source and the
 * `flotille-manifest/fields` block so both render a value the same way. Returns
 * plain text (the caller escapes); `media` returns an image URL.
 *
 * @package Flotille\Manifest\Directory
 */

declare( strict_types=1 );

namespace Flotille\Manifest\Directory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Field value formatting.
 */
class Format {

	/**
	 * Format a field's stored value.
	 *
	 * @param mixed               $raw       Stored meta value.
	 * @param array<string,mixed> $field     Schema field definition.
	 * @param string              $type_slug Owning type slug (unused for now,
	 *                                       kept for future per-type formatting).
	 * @return string
	 */
	public static function value( $raw, array $field, string $type_slug = '' ): string {
		unset( $type_slug );

		$field_type = (string) ( $field['type'] ?? 'text' );

		if ( 'address' === $field_type ) {
			return Address::to_line( is_array( $raw ) ? $raw : array() );
		}

		if ( 'group' === $field_type ) {
			$rows  = self::group_rows( $raw, $field );
			$lines = array();
			foreach ( $rows as $row ) {
				$cells = array_filter(
					array_values( $row ),
					static function ( $cell ) {
						return '' !== $cell;
					}
				);
				if ( ! empty( $cells ) ) {
					$lines[] = implode( ' · ', $cells );
				}
			}
			return implode( '; ', $lines );
		}

		if ( 'gallery' === $field_type ) {
			$ids  = is_array( $raw ) ? $raw : array();
			$urls = array_filter(
				array_map(
					static function ( $id ) {
						return wp_get_attachment_image_url( (int) $id, 'thumbnail' );
					},
					$ids
				)
			);
			return implode( ', ', $urls );
		}

		if ( ! empty( $field['repeatable'] ) ) {
			$items = is_array( $raw ) ? $raw : array();
			$items = array_filter(
				array_map(
					static function ( $item ) use ( $field_type, $field ) {
						return self::scalar( $item, $field_type, $field );
					},
					$items
				),
				static function ( $item ) {
					return '' !== $item;
				}
			);

			return implode( ', ', $items );
		}

		return self::scalar( $raw, $field_type, $field );
	}

	/**
	 * Whether a field's `showIf` conditions are satisfied for one entry. A
	 * field with no conditions is always visible; a dangling reference (the
	 * sibling field was since removed) is ignored rather than hiding the field.
	 *
	 * @param array<string,mixed> $field     Field definition.
	 * @param string              $type_slug Owning type slug.
	 * @param int                 $post_id   Entry id.
	 * @return bool
	 */
	public static function field_visible( array $field, string $type_slug, int $post_id ): bool {
		$rules = (array) ( $field['showIf'] ?? array() );
		if ( empty( $rules ) ) {
			return true;
		}

		foreach ( $rules as $rule ) {
			$ref = Schema::field( $type_slug, (string) ( $rule['field'] ?? '' ) );
			if ( ! $ref ) {
				continue;
			}

			$raw = get_post_meta( $post_id, Schema::meta_key( $type_slug, $ref['key'] ), true );
			if ( ! self::condition_matches( $rule, $raw, $ref ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether one stored value satisfies one `showIf` condition.
	 *
	 * @param array<string,mixed> $rule      `{ field, op, value }`.
	 * @param mixed               $raw       The referenced field's current value.
	 * @param array<string,mixed> $ref_field The referenced field's definition.
	 * @return bool
	 */
	private static function condition_matches( array $rule, $raw, array $ref_field ): bool {
		$op   = (string) ( $rule['op'] ?? 'is' );
		$want = (string) ( $rule['value'] ?? '' );

		if ( 'boolean' === ( $ref_field['type'] ?? '' ) ) {
			$actual_true = ! empty( $raw ) && 'false' !== $raw;
			$want_true   = in_array( strtolower( $want ), array( '1', 'true', 'yes', 'on' ), true );
			return 'is_not' === $op ? ( $actual_true !== $want_true ) : ( $actual_true === $want_true );
		}

		if ( ! empty( $ref_field['repeatable'] ) && is_array( $raw ) ) {
			if ( 'contains' === $op ) {
				foreach ( $raw as $item ) {
					if ( is_scalar( $item ) && 0 === strcasecmp( (string) $item, $want ) ) {
						return true;
					}
				}
				return false;
			}
			$raw = implode( ',', array_map( 'strval', $raw ) );
		}

		$actual = is_scalar( $raw ) ? (string) $raw : '';

		switch ( $op ) {
			case 'is_not':
				return 0 !== strcasecmp( $actual, $want );
			case 'contains':
				return '' !== $want && false !== stripos( $actual, $want );
			case 'gt':
				return is_numeric( $actual ) && is_numeric( $want ) && ( $actual + 0 ) > ( $want + 0 );
			case 'lt':
				return is_numeric( $actual ) && is_numeric( $want ) && ( $actual + 0 ) < ( $want + 0 );
			case 'is':
			default:
				return 0 === strcasecmp( $actual, $want );
		}
	}

	/**
	 * Normalise a `group` field's stored value into a list of display rows.
	 * Each row maps a sub-field key to its formatted string. A non-repeatable
	 * group returns a single-element list.
	 *
	 * @param mixed               $raw   Stored meta value (object or array).
	 * @param array<string,mixed> $field Group field definition.
	 * @return array<int,array<string,string>>
	 */
	public static function group_rows( $raw, array $field ): array {
		$subfields = is_array( $field['subfields'] ?? null ) ? $field['subfields'] : array();
		if ( empty( $subfields ) ) {
			return array();
		}

		$raw_rows = empty( $field['repeatable'] )
			? array( is_array( $raw ) ? $raw : array() )
			: ( is_array( $raw ) ? array_values( $raw ) : array() );

		$rows = array();
		foreach ( $raw_rows as $raw_row ) {
			$raw_row = is_array( $raw_row ) ? $raw_row : array();
			$row     = array();
			foreach ( $subfields as $subfield ) {
				$key         = (string) $subfield['key'];
				$row[ $key ] = self::scalar(
					$raw_row[ $key ] ?? '',
					(string) $subfield['type'],
					$subfield
				);
			}
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * The sub-field definitions of a group, keyed by sub-field key.
	 *
	 * @param array<string,mixed> $field Group field definition.
	 * @return array<string,array<string,mixed>>
	 */
	public static function subfield_map( array $field ): array {
		$map = array();
		foreach ( (array) ( $field['subfields'] ?? array() ) as $subfield ) {
			$map[ (string) $subfield['key'] ] = $subfield;
		}
		return $map;
	}

	/**
	 * A reviewer-facing summary of a relationship edge's attributes (e.g. a
	 * `bandmusician` edge's instrument/from/to), for display next to the linked
	 * entry on the front end. `"Label: value"` pairs, schema order, empty
	 * values skipped.
	 *
	 * @param array<string,mixed>            $meta        Edge meta (`{ key: value }`).
	 * @param array<int,array<string,mixed>> $edge_fields The relation's edge field defs.
	 * @return string
	 */
	public static function edge_summary( array $meta, array $edge_fields ): string {
		$parts = array();

		foreach ( $edge_fields as $field ) {
			$key = (string) $field['key'];
			if ( ! array_key_exists( $key, $meta ) ) {
				continue;
			}
			$value = self::scalar( $meta[ $key ], (string) $field['type'], $field );
			if ( '' === $value ) {
				continue;
			}
			$parts[] = $field['label'] . ': ' . $value;
		}

		return implode( ' · ', $parts );
	}

	/**
	 * Format a single scalar value.
	 *
	 * @param mixed               $value      Raw value.
	 * @param string              $field_type Schema field type.
	 * @param array<string,mixed> $field      Full field definition (for select options).
	 * @return string
	 */
	private static function scalar( $value, string $field_type, array $field ): string {
		$string = is_scalar( $value ) ? (string) $value : '';

		switch ( $field_type ) {
			case 'select':
				foreach ( ( $field['options'] ?? array() ) as $option ) {
					if ( (string) $option['value'] === $string ) {
						return (string) $option['label'];
					}
				}
				return $string;

			case 'date':
				// Three precision levels: YYYY, YYYY-MM, YYYY-MM-DD — format
				// each appropriately rather than mis-parsing a partial date.
				if ( preg_match( '/^\d{4}$/', $string ) ) {
					return $string;
				}
				if ( preg_match( '/^\d{4}-\d{2}$/', $string ) ) {
					$timestamp = strtotime( $string . '-01' );
					return $timestamp ? (string) wp_date( 'F Y', $timestamp ) : $string;
				}
				$timestamp = strtotime( $string );
				return $timestamp ? (string) wp_date( (string) get_option( 'date_format' ), $timestamp ) : '';

			case 'boolean':
				return ( $string && 'false' !== $string )
					? __( 'Yes', 'flotille-manifest' )
					: '';

			case 'media':
				$url = wp_get_attachment_image_url( (int) $string, 'large' );
				return $url ? (string) $url : '';

			case 'rating':
				$stars = max( 0, min( 5, (int) $string ) );
				return str_repeat( '★', $stars ) . str_repeat( '☆', 5 - $stars );

			case 'color':
			case 'phone':
			case 'url':
			case 'email':
			case 'year':
			case 'number':
			case 'text':
			case 'textarea':
			case 'rich_text':
			default:
				return $string;
		}//end switch
	}

	/**
	 * Filterable fields per type, a flat label map, and (for a `select`
	 * field) its schema-defined options indexed by lowercased value —
	 * everything both an entry's own facet tags ({@see entry_facets()}) and
	 * the full facet vocabulary ({@see facet_groups()}) need. Shared by
	 * `flotille-manifest/list` and `flotille-manifest/filters` so scoping a facet
	 * list to a set of types behaves identically in both.
	 *
	 * @param array<int,string> $types Type slugs in scope.
	 * @return array{filterable: array<string,array<int,array<mixed>>>, labels: array<string,string>, select_opts: array<string,array<string,array<mixed>>>}
	 */
	public static function facet_schema( array $types ): array {
		$filterable  = array();
		$labels      = array();
		$select_opts = array();

		foreach ( $types as $type ) {
			foreach ( Schema::fields( $type ) as $field ) {
				if ( empty( $field['filterable'] ) ) {
					continue;
				}
				$filterable[ $type ][]   = $field;
				$labels[ $field['key'] ] = (string) $field['label'];

				if ( 'select' === $field['type'] && ! isset( $select_opts[ $field['key'] ] ) ) {
					$by_value = array();
					foreach ( (array) $field['options'] as $option ) {
						$by_value[ strtolower( (string) $option['value'] ) ] = array(
							'label'  => (string) $option['label'],
							'parent' => strtolower( (string) ( $option['parent'] ?? '' ) ),
						);
					}
					$select_opts[ $field['key'] ] = $by_value;
				}
			}
		}

		return array(
			'filterable'  => $filterable,
			'labels'      => $labels,
			'select_opts' => $select_opts,
		);
	}

	/**
	 * One entry's facet tags — `{ key: [lowercased values] }` — and, by
	 * reference, feeds the running facet vocabulary `{ key: { lowered =>
	 * {label,parent} } }` a caller is accumulating across many entries (for
	 * building a dropdown's option list via {@see facet_groups()}).
	 *
	 * `address` facets on its `country` sub-value only (faceting the whole
	 * stored object would dump every sub-key — lat, lng, street…  — in as if
	 * they were alternative values of the same field); `group` isn't faceted
	 * at all yet.
	 *
	 * @param int                        $post_id     Entry post ID.
	 * @param string                     $type        Entry's type slug.
	 * @param array<int,array<mixed>>    $filterable  This type's filterable fields — `facet_schema()['filterable'][$type]`.
	 * @param array<string,array<mixed>> $select_opts `facet_schema()['select_opts']`.
	 * @param array<string,array<mixed>> $vocab       By reference: accumulated vocabulary.
	 * @return array<string,array<int,string>>
	 */
	public static function entry_facets( int $post_id, string $type, array $filterable, array $select_opts, array &$vocab ): array {
		$tags = array();

		foreach ( $filterable as $field ) {
			$key = (string) $field['key'];
			$raw = get_post_meta( $post_id, Schema::meta_key( $type, $key ), true );

			if ( 'address' === $field['type'] ) {
				$vals = array( (string) ( is_array( $raw ) ? ( $raw['country'] ?? '' ) : '' ) );
			} elseif ( 'group' === $field['type'] ) {
				$vals = array();
			} else {
				$vals = is_array( $raw ) ? $raw : array( $raw );
			}

			foreach ( $vals as $v ) {
				$v = is_scalar( $v ) ? trim( (string) $v ) : '';
				if ( '' === $v ) {
					continue;
				}
				$low                   = strtolower( $v );
				$schema_option         = $select_opts[ $key ][ $low ] ?? null;
				$tags[ $key ][]        = $low;
				$vocab[ $key ][ $low ] = array(
					// A select field's stored value and its label can differ
					// (e.g. "active" / "Currently active") — show the
					// schema's label when there is one.
					'label'  => $schema_option['label'] ?? $v,
					'parent' => $schema_option['parent'] ?? '',
				);
			}
		}//end foreach

		return $tags;
	}

	/**
	 * Build a dropdown-ready grouped structure from an accumulated facet
	 * vocabulary: top-level entries, each optionally carrying `children`
	 * (rendered as an `<optgroup>` by the caller) for a `select` field with
	 * parent/child options (e.g. "Page Builder" under "Plugins"). A parent
	 * whose own value has no entries but whose children do still gets a
	 * group entry (`has_own: false`) so the grouping stays legible.
	 *
	 * @param array<string,array<mixed>> $vocab       `{ key: { lowered => {label,parent} } }` — mutated in place (sorted).
	 * @param array<string,array<mixed>> $select_opts `facet_schema()['select_opts']`.
	 * @return array<string,array<int,array<mixed>>> `{ key: [ {value,label,has_own,children} ] }`.
	 */
	public static function facet_groups( array $vocab, array $select_opts ): array {
		$groups = array();
		foreach ( $vocab as $key => $set ) {
			$groups[ $key ] = self::build_facet_tree( $set, $select_opts[ $key ] ?? array() );
		}

		return $groups;
	}

	/**
	 * Build a genuinely nested facet tree from one facet's flat vocabulary
	 * (lowercased value => `{label,parent}`, as accumulated by
	 * {@see entry_facets()}) and the field's full schema option map — needed
	 * to resolve an ancestor's own label/parent even when that ancestor has
	 * no directly-tagged entries of its own (e.g. a "Media" group header
	 * with nothing literally `subtype=media`, or a middle tier of a 3-tier
	 * chain that's itself never used directly).
	 *
	 * Genuinely recursive: supports whatever nesting depth
	 * {@see Schema::normalize_options()} allows (three tiers), not hardcoded to one level of children.
	 *
	 * @param array<string,array{label:string,parent:string}> $set         This facet's tagged values.
	 * @param array<string,array{label:string,parent:string}> $schema_opts `facet_schema()['select_opts'][key]`.
	 * @return array<int,array{value:string,label:string,has_own:bool,children:array<mixed>}>
	 */
	private static function build_facet_tree( array $set, array $schema_opts ): array {
		$nodes = array();

		$ensure_node = static function ( $low ) use ( &$nodes, $set, $schema_opts ) {
			if ( isset( $nodes[ $low ] ) ) {
				return;
			}
			$has_own       = isset( $set[ $low ] );
			$nodes[ $low ] = array(
				'value'    => $low,
				'label'    => $has_own ? $set[ $low ]['label'] : ( $schema_opts[ $low ]['label'] ?? $low ),
				'has_own'  => $has_own,
				'children' => array(),
			// Filled with child KEYS first, resolved to nodes at the end.
			);
		};

		$parent_of = static function ( $low ) use ( $set, $schema_opts ) {
			if ( isset( $set[ $low ]['parent'] ) ) {
				return $set[ $low ]['parent'];
			}
			return $schema_opts[ $low ]['parent'] ?? '';
		};

		// Every tagged value, plus every ancestor up its chain (even if
		// untagged itself), needs a node so a group header still renders.
		foreach ( array_keys( $set ) as $low ) {
			$ensure_node( $low );
			$walk  = $parent_of( $low );
			$guard = 0;
			// Cycle/runaway safety net — schema already prevents
			// this, but a facet tree should never infinite-loop even if data
			// somehow got out of sync with the schema that produced it.
			while ( '' !== $walk && $guard < 10 ) {
				$ensure_node( $walk );
				$walk = $parent_of( $walk );
				++$guard;
			}
		}

		$roots = array();
		foreach ( array_keys( $nodes ) as $low ) {
			$parent = $parent_of( $low );
			if ( '' !== $parent && isset( $nodes[ $parent ] ) ) {
				$nodes[ $parent ]['children'][] = $low;
			} else {
				$roots[] = $low;
			}
		}

		$label_cmp = static function ( $a, $b ) use ( &$nodes ) {
			return strnatcasecmp( $nodes[ $a ]['label'], $nodes[ $b ]['label'] );
		};

		// Recursively sort each node's children (by label) and resolve the
		// stored child KEYS into full nested node arrays.
		$build = static function ( $low ) use ( &$build, &$nodes, $label_cmp ) {
			$node = $nodes[ $low ];
			usort( $node['children'], $label_cmp );
			$node['children'] = array_map( $build, $node['children'] );
			return $node;
		};

		usort( $roots, $label_cmp );

		return array_map( $build, $roots );
	}

	/**
	 * Render one facet's nested checkbox tree — shared by `flotille-manifest/
	 * list` and `flotille-manifest/filters` so the two facet identically at
	 * any depth {@see build_facet_tree()} produced, not just one level of
	 * children. Recurses into its own output for each node's `children`.
	 *
	 * Unlike this class's other, purely data-shaped methods, this one
	 * ECHOES markup directly — call it from inside a block's own output
	 * buffer, same convention as every `render.php` in this plugin.
	 *
	 * @param array<int,array{value:string,label:string,has_own:bool,children:array<mixed>}> $nodes     Tree nodes.
	 * @param string                                                                         $facet_key This facet's own key (for `data-facet`).
	 * @param int                                                                            $depth     Internal — 0 for the top-level call (the caller's own
	 *                                                                                                   `<ul class="…facet-tree">` wrapper is used as-is, no
	 *                                                                                                   `--child` indent modifier); each recursive call increments it.
	 * @return void
	 */
	public static function render_facet_nodes( array $nodes, string $facet_key, int $depth = 0 ): void {
		if ( empty( $nodes ) ) {
			return;
		}
		$class = $depth > 0 ? 'flotille-manifest-list__facet-tree flotille-manifest-list__facet-tree--child' : 'flotille-manifest-list__facet-tree';
		?>
		<ul class="<?php echo esc_attr( $class ); ?>">
			<?php foreach ( $nodes as $node ) : ?>
				<li>
					<?php if ( empty( $node['children'] ) || $node['has_own'] ) : ?>
						<label>
							<input
								type="checkbox"
								data-facet="<?php echo esc_attr( $facet_key ); ?>"
								value="<?php echo esc_attr( $node['value'] ); ?>"
								<?php echo wp_interactivity_data_wp_context( array( 'facetValue' => $node['value'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core helper escapes. ?>
								data-wp-on--change="actions.toggleFacet"
								data-wp-bind--checked="callbacks.facetChecked"
							/>
							<?php echo esc_html( $node['label'] ); ?>
						</label>
					<?php else : ?>
						<span class="flotille-manifest-list__facet-group-label"><?php echo esc_html( $node['label'] ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $node['children'] ) ) : ?>
						<?php self::render_facet_nodes( $node['children'], $facet_key, $depth + 1 ); ?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}
}

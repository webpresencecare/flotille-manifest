/**
 * Turns a schema type's field list into a DataForm config (plain fields) plus
 * the repeatable and address fields, which get dedicated controls.
 */

import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import { useSelect } from '@wordpress/data';
import { store as coreStore } from '@wordpress/core-data';
import { MediaUpload, MediaUploadCheck } from '@wordpress/block-editor';
import {
	Button,
	TextControl,
	TextareaControl,
	ToggleControl,
	SelectControl,
	ComboboxControl,
	FormTokenField,
	BaseControl,
	Flex,
	FlexItem,
	Spinner,
} from '@wordpress/components';
import { metaKey } from '../shared/api';
import {
	chevronDown as chevronDownIcon,
	chevronLeft as chevronLeftIcon,
	chevronRight as chevronRightIcon,
	chevronUp as chevronUpIcon,
	trash as trashIcon,
} from '@wordpress/icons';

/**
 * Map a schema field type to a DataForm field definition.
 *
 * @param {Object} field    Schema field.
 * @param {string} typeSlug Owning type slug.
 * @return {Object} DataForm field definition.
 */
function toDataFormField( field, typeSlug ) {
	const base = {
		id: metaKey( typeSlug, field.key ),
		label: field.label,
		description: field.help || undefined,
	};

	switch ( field.type ) {
		case 'number':
			return { ...base, type: 'integer' };
		case 'boolean':
			return { ...base, type: 'boolean', Edit: 'checkbox' };
		case 'select':
			return {
				...base,
				type: 'text',
				Edit: 'select',
				elements: ( field.options || [] ).map( ( o ) => ( {
					value: o.value,
					label: o.label,
				} ) ),
			};
		case 'textarea':
		case 'rich_text':
			return { ...base, type: 'text', Edit: 'textarea' };
		case 'media':
			return { ...base, type: 'integer' };
		case 'year':
			return {
				...base,
				type: 'text',
				description:
					field.help ||
					__(
						'A year, e.g. 1997. Leave empty for “ongoing”.',
						'flotille-manifest'
					),
			};
		case 'date':
			return {
				...base,
				type: 'text',
				description:
					field.help ||
					__(
						'YYYY, YYYY-MM, or YYYY-MM-DD — as precise as you know it.',
						'flotille-manifest'
					),
			};
		case 'phone':
			return {
				...base,
				type: 'text',
				description:
					field.help || __( 'e.g. +1 555 0100', 'flotille-manifest' ),
			};
		case 'text':
		case 'url':
		case 'email':
		default:
			return { ...base, type: 'text' };
	}
}

/**
 * Whether a value satisfies one `showIf` condition. Mirrors
 * `Format::condition_matches()` in PHP — keep the two in step.
 *
 * @param {Object}  rule     `{ field, op, value }`.
 * @param {unknown} raw      The referenced field's current value.
 * @param {Object}  refField The referenced field's definition.
 * @return {boolean} Whether the condition matches.
 */
function matchesCondition( rule, raw, refField ) {
	const op = rule.op || 'is';
	const want = String( rule.value ?? '' );

	if ( refField.type === 'boolean' ) {
		const actualTrue = !! raw && raw !== '0' && raw !== 'false';
		const wantTrue = [ '1', 'true', 'yes', 'on' ].includes(
			want.toLowerCase()
		);
		return op === 'is_not'
			? actualTrue !== wantTrue
			: actualTrue === wantTrue;
	}

	let actual = raw;
	if ( refField.repeatable && Array.isArray( raw ) ) {
		if ( op === 'contains' ) {
			return raw.some(
				( item ) => String( item ).toLowerCase() === want.toLowerCase()
			);
		}
		actual = raw.join( ',' );
	}
	actual = actual === null || actual === undefined ? '' : String( actual );

	switch ( op ) {
		case 'is_not':
			return actual.toLowerCase() !== want.toLowerCase();
		case 'contains':
			return (
				want !== '' &&
				actual.toLowerCase().includes( want.toLowerCase() )
			);
		case 'gt':
			return (
				actual !== '' &&
				want !== '' &&
				! isNaN( actual ) &&
				! isNaN( want ) &&
				Number( actual ) > Number( want )
			);
		case 'lt':
			return (
				actual !== '' &&
				want !== '' &&
				! isNaN( actual ) &&
				! isNaN( want ) &&
				Number( actual ) < Number( want )
			);
		case 'is':
		default:
			return actual.toLowerCase() === want.toLowerCase();
	}
}

/**
 * Whether a field's `showIf` conditions are met against the entry's current
 * (possibly unsaved) values.
 *
 * @param {Object}   field     Field definition.
 * @param {Object[]} allFields Every field of the type (to resolve references).
 * @param {string}   typeSlug  Type slug.
 * @param {Object}   values    Current meta object (`metaKey → value`).
 * @return {boolean} Whether the field should be shown.
 */
function isFieldVisible( field, allFields, typeSlug, values ) {
	const rules = field.showIf || [];
	if ( ! rules.length ) {
		return true;
	}
	return rules.every( ( rule ) => {
		const ref = allFields.find( ( f ) => f.key === rule.field );
		if ( ! ref ) {
			return true;
		}
		return matchesCondition(
			rule,
			values[ metaKey( typeSlug, ref.key ) ],
			ref
		);
	} );
}

/**
 * Build the `{ fields, form }` pair DataForm needs for a type, and the
 * separate list of repeatable fields. Fields whose `showIf` isn't met against
 * `values` are left out of every bucket.
 *
 * @param {Object} type     Schema type (with `fields`).
 * @param {string} typeSlug Type slug.
 * @param {Object} values   Current meta object, for evaluating `showIf`.
 * @return {{dataFormFields: Object[], form: Object, repeatable: Object[]}} Config.
 */
/**
 * Whether a field value counts as empty for "Required" (same rules as the
 * server's `Meta::is_empty_value()`).
 *
 * @param {unknown} value Value.
 * @param {string}  type  Field type.
 * @return {boolean} Empty.
 */
function isEmptyValue( value, type ) {
	if ( 'address' === type ) {
		return ! value || ! String( value.formatted || '' ).trim();
	}
	if ( 'media' === type || 'rating' === type ) {
		return Array.isArray( value )
			? ! value.some( ( v ) => Number( v ) > 0 )
			: ! ( Number( value ) > 0 );
	}
	if ( 'boolean' === type ) {
		return ! value || 'false' === value || '0' === value;
	}
	if ( Array.isArray( value ) ) {
		return ! value.some( ( item ) =>
			item && 'object' === typeof item
				? Object.values( item ).some( ( c ) =>
						String( c ?? '' ).trim()
					)
				: String( item ?? '' ).trim()
		);
	}
	if ( value && 'object' === typeof value ) {
		return ! Object.values( value ).some( ( c ) =>
			String( c ?? '' ).trim()
		);
	}
	return ! String( value ?? '' ).trim();
}

/**
 * Labels of the visible required fields that are still empty.
 *
 * @param {Object} type     Schema type.
 * @param {string} typeSlug Type slug.
 * @param {Object} values   Current meta values.
 * @return {string[]} Field labels.
 */
export function missingRequired( type, typeSlug, values = {} ) {
	const everything = type?.fields || [];
	return everything
		.filter(
			( f ) =>
				f.required &&
				isFieldVisible( f, everything, typeSlug, values ) &&
				isEmptyValue( values[ metaKey( typeSlug, f.key ) ], f.type )
		)
		.map( ( f ) => f.label );
}

export function buildFormConfig( type, typeSlug, values = {} ) {
	const everything = type?.fields || [];
	// Required fields carry an asterisk; the panel also lists the empty ones in words.
	const all = everything
		.filter( ( f ) => isFieldVisible( f, everything, typeSlug, values ) )
		.map( ( f ) => ( f.required ? { ...f, label: `${ f.label } *` } : f ) );

	// Field types with their own dedicated control — never routed through
	// DataForm or the generic repeatable/tag buckets.
	const CUSTOM_TYPES = [
		'address',
		'group',
		'gallery',
		'color',
		'rating',
		'media',
	];

	const address = all.filter( ( f ) => 'address' === f.type );
	const group = all.filter( ( f ) => 'group' === f.type );
	const gallery = all.filter( ( f ) => 'gallery' === f.type );
	const media = all.filter( ( f ) => 'media' === f.type );
	const color = all.filter( ( f ) => 'color' === f.type );
	const rating = all.filter( ( f ) => 'rating' === f.type );
	const country = all.filter(
		( f ) => 'country' === f.type && ! f.repeatable
	);
	// Repeatable text-ish fields get a tag input with cross-entry-value
	// suggestions — but only where reusing an existing value across entries
	// actually makes sense (a shared vocabulary like a genre/instrument
	// name). `url`/`email` are excluded: every value is unique to its own
	// entry, so suggesting another entry's URL/address here isn't a useful
	// autocomplete — it reads as a data leak ("why can I see another
	// entry's link while typing mine?"). Those fall through to the plain
	// add/remove `RepeatableField` below instead.
	const tag = all.filter(
		( f ) =>
			f.repeatable && [ 'text', 'select', 'country' ].includes( f.type )
	);
	const repeatable = all.filter(
		( f ) =>
			f.repeatable &&
			! CUSTOM_TYPES.includes( f.type ) &&
			! tag.includes( f )
	);
	const flat = all.filter(
		( f ) => ! f.repeatable && ! CUSTOM_TYPES.includes( f.type )
	);

	return {
		dataFormFields: flat.map( ( f ) => toDataFormField( f, typeSlug ) ),
		form: {
			type: 'regular',
			fields: flat.map( ( f ) => metaKey( typeSlug, f.key ) ),
		},
		repeatable,
		tag,
		address,
		country,
		group,
		gallery,
		media,
		color,
		rating,
	};
}

/**
 * A single-select country picker (searchable).
 *
 * @param {Object}                  props           Props.
 * @param {Object}                  props.field     Schema field.
 * @param {string}                  props.value     Current value.
 * @param {(value: string) => void} props.onChange  Called with the next value.
 * @param {string[]}                props.countries Country names.
 * @return {Element} Control.
 */
export function CountryField( { field, value, onChange, countries } ) {
	const options = ( countries || [] ).map( ( name ) => ( {
		value: name,
		label: name,
	} ) );

	return (
		<ComboboxControl
			__nextHasNoMarginBottom
			label={ field.label }
			help={ field.help || undefined }
			value={ value || '' }
			options={ options }
			allowReset
			onChange={ ( next ) => onChange( next || '' ) }
		/>
	);
}

/**
 * A tag-style input for a repeatable field. For a plain text-ish field
 * (`text`/`country`/`email`/`url`), suggestions are the values already used
 * across this type's entries (most-used first) — unchanged behaviour. For a
 * repeatable **`select`** field (e.g. a hierarchical `subtype`), suggestions
 * are instead every option actually defined in Types & Fields — not just
 * values already used elsewhere — ordered depth-first so a parent option is
 * immediately followed by its own children/grandchildren, the same grouping
 * Types & Fields' own dash-hierarchy editor and the front-end facet tree
 * follow ({@link Schema::normalize_options()}). Each token/suggestion is
 * displayed as a "Top › Child › Grandchild" breadcrumb via `displayTransform`
 * so a leaf option still reads clearly once picked, without changing the
 * raw stored value (still the option's own `value`, never the breadcrumb
 * text).
 *
 * @param {Object}                    props          Props.
 * @param {Object}                    props.field    Schema field.
 * @param {string}                    props.typeSlug Type slug.
 * @param {Array}                     props.value    Current array value.
 * @param {(value: string[]) => void} props.onChange Called with the next array.
 * @return {Element} Control.
 */
export function TagField( { field, typeSlug, value, onChange } ) {
	const items = Array.isArray( value ) ? value.map( String ) : [];
	const isHierarchicalSelect =
		'select' === field.type &&
		Array.isArray( field.options ) &&
		field.options.length > 0;
	const [ suggestions, setSuggestions ] = useState( [] );

	useEffect( () => {
		if ( isHierarchicalSelect ) {
			return;
		}
		let active = true;
		apiFetch( {
			path: `/flotille-manifest/v1/field-values?type=${ encodeURIComponent(
				typeSlug
			) }&key=${ encodeURIComponent( field.key ) }`,
		} )
			.then(
				( r ) =>
					active &&
					setSuggestions( ( r.values || [] ).map( ( v ) => v.value ) )
			)
			.catch( () => active && setSuggestions( [] ) );
		return () => {
			active = false;
		};
	}, [ typeSlug, field.key, isHierarchicalSelect ] );

	let effectiveSuggestions = suggestions;
	let displayTransform;

	if ( isHierarchicalSelect ) {
		const byValue = {};
		field.options.forEach( ( o ) => {
			byValue[ o.value ] = o;
		} );
		const breadcrumb = ( optionValue, guard = 0 ) => {
			const option = byValue[ optionValue ];
			if ( ! option ) {
				return optionValue;
			}
			if ( ! option.parent || guard > 5 ) {
				return option.label;
			}
			return `${ breadcrumb( option.parent, guard + 1 ) } › ${
				option.label
			}`;
		};
		const order = [];
		const addChildrenOf = ( parentValue ) => {
			field.options
				.filter( ( o ) => ( o.parent || '' ) === parentValue )
				.forEach( ( o ) => {
					order.push( o.value );
					addChildrenOf( o.value );
				} );
		};
		addChildrenOf( '' );
		effectiveSuggestions = order;
		displayTransform = ( token ) => breadcrumb( token );
	}

	return (
		<FormTokenField
			__nextHasNoMarginBottom
			label={ field.label }
			value={ items }
			suggestions={ effectiveSuggestions }
			displayTransform={ displayTransform }
			onChange={ ( next ) => onChange( next.map( String ) ) }
			__experimentalExpandOnFocus
			__experimentalShowHowTo={ false }
		/>
	);
}

/**
 * A single repeatable field: an add/remove list of typed inputs, stored in
 * meta as an array.
 *
 * @param {Object}                 props          Props.
 * @param {Object}                 props.field    Schema field.
 * @param {string}                 props.typeSlug Type slug.
 * @param {Array}                  props.value    Current array value.
 * @param {(value: Array) => void} props.onChange Called with the next array.
 * @return {Element} Control.
 */
export function RepeatableField( { field, typeSlug, value, onChange } ) {
	const items = Array.isArray( value ) ? value : [];
	const [ draft, setDraft ] = useState( '' );

	const update = ( index, next ) => {
		const copy = items.slice();
		copy[ index ] = next;
		onChange( copy );
	};
	const remove = ( index ) => {
		onChange( items.filter( ( _, i ) => i !== index ) );
	};
	const add = () => {
		const trimmed = String( draft ).trim();
		if ( '' === trimmed ) {
			return;
		}
		onChange( [ ...items, trimmed ] );
		setDraft( '' );
	};

	return (
		<BaseControl
			__nextHasNoMarginBottom
			id={ `flotille-manifest-dir-rep-${ metaKey( typeSlug, field.key ) }` }
			label={ field.label }
			help={ field.help || undefined }
		>
			{ items.map( ( item, index ) => (
				<Flex
					key={ index }
					align="flex-end"
					gap={ 2 }
					style={ { marginBottom: 8 } }
				>
					<FlexItem isBlock>
						<TextControl
							__nextHasNoMarginBottom
							hideLabelFromVision
							label={ `${ field.label } ${ index + 1 }` }
							value={ String( item ?? '' ) }
							type={ 'number' === field.type ? 'number' : 'text' }
							onChange={ ( next ) => update( index, next ) }
						/>
					</FlexItem>
					<FlexItem>
						<Button
							size="small"
							isDestructive
							variant="tertiary"
							onClick={ () => remove( index ) }
						>
							{
								/* translators: Label of a button or checkbox that removes the item beside it. */
								__( 'Remove', 'flotille-manifest' )
							}
						</Button>
					</FlexItem>
				</Flex>
			) ) }

			<Flex align="flex-end" gap={ 2 }>
				<FlexItem isBlock>
					<TextControl
						__nextHasNoMarginBottom
						hideLabelFromVision
						label={ __( 'New value', 'flotille-manifest' ) }
						placeholder={ __(
							'Type a value, then Enter or Add',
							'flotille-manifest'
						) }
						value={ draft }
						type={ 'number' === field.type ? 'number' : 'text' }
						onChange={ setDraft }
						onKeyDown={ ( event ) => {
							if ( 'Enter' === event.key ) {
								event.preventDefault();
								add();
							}
						} }
						onBlur={ add }
					/>
				</FlexItem>
				<FlexItem>
					<Button size="small" variant="secondary" onClick={ add }>
						{ __( 'Add', 'flotille-manifest' ) }
					</Button>
				</FlexItem>
			</Flex>
		</BaseControl>
	);
}

/**
 * One scalar sub-field input inside a group row.
 *
 * @param {Object}                   props           Props.
 * @param {Object}                   props.subfield  Sub-field definition (`key,label,type,options`).
 * @param {unknown}                  props.value     Current cell value.
 * @param {(value: unknown) => void} props.onChange  Called with the next cell value.
 * @param {string[]}                 props.countries Country names (for `country` sub-fields).
 * @return {Element} Control.
 */
export function SubfieldInput( { subfield, value, onChange, countries } ) {
	const common = {
		__nextHasNoMarginBottom: true,
		label: subfield.required ? `${ subfield.label } *` : subfield.label,
	};

	switch ( subfield.type ) {
		case 'boolean':
			return (
				<ToggleControl
					{ ...common }
					checked={ !! value }
					onChange={ onChange }
				/>
			);
		case 'select':
			return (
				<SelectControl
					{ ...common }
					value={ value || '' }
					options={ [
						{ value: '', label: '—' },
						...( subfield.options || [] ).map( ( o ) => ( {
							value: o.value,
							label: o.label,
						} ) ),
					] }
					onChange={ onChange }
				/>
			);
		case 'country':
			return (
				<ComboboxControl
					{ ...common }
					value={ value || '' }
					options={ ( countries || [] ).map( ( name ) => ( {
						value: name,
						label: name,
					} ) ) }
					allowReset
					onChange={ ( next ) => onChange( next || '' ) }
				/>
			);
		case 'textarea':
			return (
				<TextareaControl
					{ ...common }
					value={ String( value ?? '' ) }
					onChange={ onChange }
				/>
			);
		default: {
			const inputType =
				{
					number: 'number',
					year: 'number',
					date: 'date',
					email: 'email',
					url: 'url',
				}[ subfield.type ] || 'text';
			return (
				<TextControl
					{ ...common }
					type={ inputType }
					value={ String( value ?? '' ) }
					onChange={ onChange }
				/>
			);
		}
	}
}

/**
 * A group field: a fixed row of sub-fields (`repeatable: false`) or an
 * add/remove list of such rows (`repeatable: true`). Stored in meta as an
 * object, or an array of objects.
 *
 * @param {Object}                           props           Props.
 * @param {Object}                           props.field     Schema field (`subfields`, `repeatable`, `min`, `max`).
 * @param {string}                           props.typeSlug  Type slug.
 * @param {Object|Object[]}                  props.value     Current value (object or array).
 * @param {(value: Object|Object[]) => void} props.onChange  Called with the next value.
 * @param {string[]}                         props.countries Country names.
 * @return {Element} Control.
 */
export function GroupField( { field, typeSlug, value, onChange, countries } ) {
	const subfields = field.subfields || [];

	if ( subfields.length === 0 ) {
		return null;
	}

	const min = Math.max( 0, parseInt( field.min, 10 ) || 0 );
	const max = Math.max( 0, parseInt( field.max, 10 ) || 0 );

	const blankRow = () =>
		Object.fromEntries( subfields.map( ( s ) => [ s.key, '' ] ) );

	const renderRow = ( row, onRowChange ) => (
		<div style={ { display: 'grid', gap: 8 } }>
			{ subfields.map( ( sub ) => (
				<SubfieldInput
					key={ sub.key }
					subfield={ sub }
					countries={ countries }
					value={ ( row || {} )[ sub.key ] }
					onChange={ ( next ) =>
						onRowChange( { ...( row || {} ), [ sub.key ]: next } )
					}
				/>
			) ) }
		</div>
	);

	// --- single row ---------------------------------------------------
	if ( ! field.repeatable ) {
		const row = value && 'object' === typeof value ? value : {};
		return (
			<BaseControl
				__nextHasNoMarginBottom
				id={ `flotille-manifest-dir-group-${ metaKey( typeSlug, field.key ) }` }
				label={ field.label }
				help={ field.help || undefined }
			>
				{ renderRow( row, onChange ) }
			</BaseControl>
		);
	}

	// --- many rows ---------------------------------------------------
	const stored = Array.isArray( value ) ? value : [];
	const rows =
		stored.length >= min
			? stored
			: [
					...stored,
					...Array.from( { length: min - stored.length }, blankRow ),
				];

	const setRow = ( index, next ) => {
		const copy = rows.slice();
		copy[ index ] = next;
		onChange( copy );
	};
	const removeRow = ( index ) =>
		onChange( rows.filter( ( _, i ) => i !== index ) );
	const moveRow = ( index, delta ) => {
		const target = index + delta;
		if ( target < 0 || target >= rows.length ) {
			return;
		}
		const copy = rows.slice();
		[ copy[ index ], copy[ target ] ] = [ copy[ target ], copy[ index ] ];
		onChange( copy );
	};
	const addRow = () => onChange( [ ...rows, blankRow() ] );

	return (
		<BaseControl
			__nextHasNoMarginBottom
			id={ `flotille-manifest-dir-group-${ metaKey( typeSlug, field.key ) }` }
			label={ field.label }
			help={ field.help || undefined }
		>
			{ rows.map( ( row, index ) => (
				<div
					key={ index }
					style={ {
						border: '1px solid #e0e0e0',
						borderRadius: 4,
						padding: 12,
						marginBottom: 8,
					} }
				>
					{ renderRow( row, ( next ) => setRow( index, next ) ) }
					<Flex
						justify="flex-start"
						gap={ 2 }
						style={ { marginTop: 8 } }
					>
						<FlexItem>
							<Button
								size="small"
								icon={ chevronUpIcon }
								label={ __( 'Move up', 'flotille-manifest' ) }
								onClick={ () => moveRow( index, -1 ) }
							/>
						</FlexItem>
						<FlexItem>
							<Button
								size="small"
								icon={ chevronDownIcon }
								label={ __( 'Move down', 'flotille-manifest' ) }
								onClick={ () => moveRow( index, 1 ) }
							/>
						</FlexItem>
						<FlexItem>
							<Button
								size="small"
								isDestructive
								variant="tertiary"
								disabled={ rows.length <= min }
								onClick={ () => removeRow( index ) }
							>
								{ __( 'Remove', 'flotille-manifest' ) }
							</Button>
						</FlexItem>
					</Flex>
				</div>
			) ) }

			<Button
				size="small"
				variant="secondary"
				disabled={ max > 0 && rows.length >= max }
				onClick={ addRow }
			>
				{ __( 'Add row', 'flotille-manifest' ) }
			</Button>
		</BaseControl>
	);
}

/**
 * A gallery field: an ordered set of images, picked from the media library
 * (multi-select), reorderable, removable. Stores an array of attachment IDs.
 *
 * @param {Object}                    props          Props.
 * @param {Object}                    props.field    Schema field.
 * @param {Array}                     props.value    Current array of attachment IDs.
 * @param {(value: number[]) => void} props.onChange Called with the next array.
 * @return {Element} Control.
 */
export function GalleryField( { field, value, onChange } ) {
	const ids = Array.isArray( value )
		? value.map( Number ).filter( Boolean )
		: [];

	// Re-select only when the list of IDs changes (a new array arrives on every render).
	const idsKey = ids.join( ',' );
	const media = useSelect(
		( select ) =>
			idsKey
				? idsKey
						.split( ',' )
						.map( ( id ) =>
							select( coreStore ).getMedia( Number( id ) )
						)
				: [],
		[ idsKey ]
	);

	const remove = ( id ) => onChange( ids.filter( ( i ) => i !== id ) );
	const move = ( index, delta ) => {
		const target = index + delta;
		if ( target < 0 || target >= ids.length ) {
			return;
		}
		const next = ids.slice();
		[ next[ index ], next[ target ] ] = [ next[ target ], next[ index ] ];
		onChange( next );
	};

	return (
		<BaseControl __nextHasNoMarginBottom help={ field.help || undefined }>
			<BaseControl.VisualLabel>{ field.label }</BaseControl.VisualLabel>
			<div role="group" aria-label={ field.label }>
				{ ids.length > 0 && (
					<Flex wrap gap={ 2 } style={ { marginBottom: 8 } }>
						{ ids.map( ( id, index ) => {
							const item = media[ index ];
							const thumb =
								item?.media_details?.sizes?.thumbnail
									?.source_url || item?.source_url;
							return (
								<FlexItem key={ id }>
									<div style={ { width: 80 } }>
										{ thumb ? (
											<img
												src={ thumb }
												alt=""
												style={ {
													width: '100%',
													height: 80,
													objectFit: 'cover',
													borderRadius: 4,
												} }
											/>
										) : (
											<Spinner />
										) }
										<Flex
											justify="center"
											gap={ 1 }
											style={ { marginTop: 2 } }
										>
											<Button
												size="small"
												icon={ chevronLeftIcon }
												label={ __(
													'Move earlier',
													'flotille-manifest'
												) }
												onClick={ () =>
													move( index, -1 )
												}
											/>
											<Button
												size="small"
												icon={ chevronRightIcon }
												label={ __(
													'Move later',
													'flotille-manifest'
												) }
												onClick={ () =>
													move( index, 1 )
												}
											/>
											<Button
												size="small"
												isDestructive
												icon={ trashIcon }
												label={ __(
													'Remove',
													'flotille-manifest'
												) }
												onClick={ () => remove( id ) }
											/>
										</Flex>
									</div>
								</FlexItem>
							);
						} ) }
					</Flex>
				) }

				<MediaUploadCheck>
					<MediaUpload
						multiple
						gallery
						value={ ids }
						allowedTypes={ [ 'image' ] }
						onSelect={ ( selected ) =>
							onChange(
								( Array.isArray( selected )
									? selected
									: [ selected ]
								).map( ( item ) => item.id )
							)
						}
						render={ ( { open } ) => (
							<Button variant="secondary" onClick={ open }>
								{ ids.length > 0
									? __( 'Edit gallery', 'flotille-manifest' )
									: __(
											'Choose images',
											'flotille-manifest'
										) }
							</Button>
						) }
					/>
				</MediaUploadCheck>
			</div>
		</BaseControl>
	);
}

/**
 * A media field: one picture from the media library, chosen with the media
 * picker (a repeatable media field behaves like a gallery). Stores the
 * attachment ID.
 *
 * @param {Object}                  props          Props.
 * @param {Object}                  props.field    Schema field.
 * @param {number}                  props.value    Current attachment ID (or an array, when repeatable).
 * @param {(value: number) => void} props.onChange Called with the next value.
 * @return {Element} Control.
 */
export function MediaField( { field, value, onChange } ) {
	const id = Number( value ) || 0;
	const item = useSelect(
		( select ) => ( id ? select( coreStore ).getMedia( id ) : null ),
		[ id ]
	);

	if ( field.repeatable ) {
		return (
			<GalleryField
				field={ field }
				value={ value }
				onChange={ onChange }
			/>
		);
	}

	const thumb =
		item?.media_details?.sizes?.medium?.source_url ||
		item?.media_details?.sizes?.thumbnail?.source_url ||
		item?.source_url;

	return (
		<BaseControl __nextHasNoMarginBottom help={ field.help || undefined }>
			<BaseControl.VisualLabel>{ field.label }</BaseControl.VisualLabel>
			<div role="group" aria-label={ field.label }>
				{ id > 0 && (
					<div style={ { marginBottom: 8 } }>
						{ thumb ? (
							<img
								src={ thumb }
								alt={ item?.alt_text || '' }
								style={ {
									display: 'block',
									maxWidth: '100%',
									maxHeight: 160,
									borderRadius: 4,
								} }
							/>
						) : (
							<Spinner />
						) }
					</div>
				) }
				<Flex justify="flex-start" gap={ 2 }>
					<MediaUploadCheck>
						<MediaUpload
							value={ id || undefined }
							allowedTypes={ [ 'image' ] }
							onSelect={ ( selected ) =>
								onChange( Number( selected?.id ) || 0 )
							}
							render={ ( { open } ) => (
								<Button variant="secondary" onClick={ open }>
									{ id > 0
										? __(
												'Replace image',
												'flotille-manifest'
											)
										: __(
												'Choose an image',
												'flotille-manifest'
											) }
								</Button>
							) }
						/>
					</MediaUploadCheck>
					{ id > 0 && (
						<Button
							variant="tertiary"
							isDestructive
							onClick={ () => onChange( 0 ) }
						>
							{ __( 'Remove', 'flotille-manifest' ) }
						</Button>
					) }
				</Flex>
			</div>
		</BaseControl>
	);
}

/**
 * A colour field: a hex text input (source of truth — supports 3- or
 * 6-digit hex) paired with a native colour-picker swatch as a shortcut.
 *
 * @param {Object}                  props          Props.
 * @param {Object}                  props.field    Schema field.
 * @param {string}                  props.value    Current hex value.
 * @param {(value: string) => void} props.onChange Called with the next hex value.
 * @return {Element} Control.
 */
export function ColorField( { field, value, onChange } ) {
	const hex = String( value || '' );
	const swatchValue = /^#[0-9a-f]{6}$/i.test( hex ) ? hex : '#000000';

	return (
		<Flex align="flex-end" gap={ 2 }>
			<FlexItem isBlock>
				<TextControl
					__nextHasNoMarginBottom
					label={ field.label }
					help={ field.help || undefined }
					placeholder="#RRGGBB"
					value={ hex }
					onChange={ onChange }
				/>
			</FlexItem>
			<FlexItem>
				<input
					type="color"
					aria-label={ __( 'Pick a colour', 'flotille-manifest' ) }
					value={ swatchValue }
					onChange={ ( event ) => onChange( event.target.value ) }
					style={ {
						width: 36,
						height: 36,
						padding: 0,
						border: '1px solid #949494',
						borderRadius: 4,
					} }
				/>
			</FlexItem>
		</Flex>
	);
}

/**
 * A 0-5 star rating field.
 *
 * @param {Object}                  props          Props.
 * @param {Object}                  props.field    Schema field.
 * @param {number|string}           props.value    Current rating (0-5).
 * @param {(value: number) => void} props.onChange Called with the next rating.
 * @return {Element} Control.
 */
export function RatingField( { field, value, onChange } ) {
	const current = Math.max( 0, Math.min( 5, parseInt( value, 10 ) || 0 ) );

	return (
		<BaseControl __nextHasNoMarginBottom help={ field.help || undefined }>
			<BaseControl.VisualLabel>{ field.label }</BaseControl.VisualLabel>
			<div role="group" aria-label={ field.label }>
				<div>
					{ [ 1, 2, 3, 4, 5 ].map( ( star ) => (
						<Button
							key={ star }
							icon={
								star <= current ? 'star-filled' : 'star-empty'
							}
							label={ sprintf(
								/* translators: %d: star number, 1-5. */
								__( '%d star', 'flotille-manifest' ),
								star
							) }
							onClick={ () =>
								onChange( star === current ? 0 : star )
							}
						/>
					) ) }
				</div>
			</div>
		</BaseControl>
	);
}

/**
 * An address field: type-ahead against the geocoding proxy, or type a line and
 * let it geocode on save. Stores the structured object (formatted + parts +
 * lat/lng).
 *
 * @param {Object}                  props          Props.
 * @param {Object}                  props.field    Schema field.
 * @param {Object}                  props.value    Current address object.
 * @param {(value: Object) => void} props.onChange Called with the next address object.
 * @return {Element} Control.
 */
export function AddressField( { field, value, onChange } ) {
	const addr = value && 'object' === typeof value ? value : {};
	const [ query, setQuery ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const [ status, setStatus ] = useState( 'idle' );
	const [ open, setOpen ] = useState( ! addr.formatted );
	const timer = useRef( null );

	useEffect( () => {
		if ( timer.current ) {
			clearTimeout( timer.current );
		}
		const q = query.trim();
		if ( q.length < 3 ) {
			setResults( [] );
			setStatus( 'idle' );
			return undefined;
		}
		timer.current = setTimeout( () => {
			setStatus( 'searching' );
			apiFetch( {
				path: `/flotille-manifest/v1/geo/search?q=${ encodeURIComponent(
					q
				) }`,
			} )
				.then( ( r ) => {
					setResults( ( r && r.results ) || [] );
					setStatus( 'done' );
				} )
				.catch( () => {
					setResults( [] );
					setStatus( 'error' );
				} );
		}, 350 );
		return () => clearTimeout( timer.current );
	}, [ query ] );

	const pick = ( result ) => {
		onChange( result );
		setOpen( false );
		setQuery( '' );
		setResults( [] );
		setStatus( 'idle' );
	};

	const dropdownStyle = {
		margin: '4px 0 8px',
		padding: 4,
		listStyle: 'none',
		border: '1px solid #ccc',
		borderRadius: 4,
		maxHeight: 220,
		overflowY: 'auto',
	};

	return (
		<BaseControl
			__nextHasNoMarginBottom
			id={ `flotille-manifest-dir-addr-${ field.key }` }
			label={ field.label }
			help={ field.help || undefined }
		>
			{ addr.formatted && ! open && (
				<div style={ { marginBottom: 6 } }>
					<strong>{ addr.formatted }</strong>
					{ addr.lat && (
						<span style={ { opacity: 0.6 } }>
							{ ` (${ Number( addr.lat ).toFixed(
								4
							) }, ${ Number( addr.lng ).toFixed( 4 ) })` }
						</span>
					) }
					<div>
						<Button
							size="small"
							variant="link"
							onClick={ () => setOpen( true ) }
						>
							{ __( 'Change', 'flotille-manifest' ) }
						</Button>
						{ ' · ' }
						<Button
							size="small"
							variant="link"
							isDestructive
							onClick={ () => {
								onChange( {} );
								setOpen( true );
							} }
						>
							{ __( 'Clear', 'flotille-manifest' ) }
						</Button>
					</div>
				</div>
			) }

			{ open && (
				<>
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Search for an address',
							'flotille-manifest'
						) }
						placeholder={ __(
							'Start typing, e.g. 10 Downing Street…',
							'flotille-manifest'
						) }
						value={ query }
						onChange={ setQuery }
					/>

					{ 'searching' === status && (
						<p style={ { margin: '4px 0', opacity: 0.7 } }>
							{ __( 'Searching…', 'flotille-manifest' ) }
						</p>
					) }
					{ 'error' === status && (
						<p style={ { margin: '4px 0', color: '#b32d2e' } }>
							{ __(
								'Address lookup failed — try again.',
								'flotille-manifest'
							) }
						</p>
					) }
					{ 'done' === status &&
						0 === results.length &&
						query.trim().length >= 3 && (
							<p style={ { margin: '4px 0', opacity: 0.7 } }>
								{ __( 'No matches.', 'flotille-manifest' ) }
							</p>
						) }

					{ results.length > 0 && (
						<ul style={ dropdownStyle }>
							{ results.map( ( result, index ) => (
								<li key={ index }>
									<Button
										variant="tertiary"
										style={ {
											width: '100%',
											justifyContent: 'flex-start',
											textAlign: 'left',
											height: 'auto',
											padding: '4px 6px',
										} }
										onClick={ () => pick( result ) }
									>
										{ result.formatted }
									</Button>
								</li>
							) ) }
						</ul>
					) }

					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'…or paste the address (it geocodes when you save)',
							'flotille-manifest'
						) }
						value={ addr.formatted || '' }
						onChange={ ( next ) =>
							onChange( { ...addr, formatted: next } )
						}
					/>
				</>
			) }
		</BaseControl>
	);
}

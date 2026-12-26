/**
 * The Types & Fields editor: define entry types, their field sets, and the
 * relationship definitions between types. Edits are held locally and persisted
 * as one payload with "Save changes".
 */

import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	Button,
	Card,
	CardBody,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TabPanel,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { DataViews } from '@wordpress/dataviews/wp';

import { fetchSchema, saveSchema, EMPTY_SCHEMA } from '../shared/api';
import {
	chevronDown as chevronDownIcon,
	chevronUp as chevronUpIcon,
	trash as trashIcon,
} from '@wordpress/icons';

/**
 * Serialize a `select` field's options to the options textarea's own
 * "value|label" text, one per line — a child option's line gets one
 * leading "-", a grandchild two ("--"), the two levels of nesting this
 * schema supports ({@link Schema::normalize_options()} — a would-be
 * great-grandchild, or a cycle, is flattened to top-level server-side).
 * Depth is derived by walking each option's own `parent` chain rather than
 * trusting a stored depth, so it always matches what the schema actually
 * contains.
 *
 * @param {Array} options Option defs `{value,label,parent}`.
 * @return {string} Textarea text.
 */
function optionsToText( options ) {
	const byValue = {};
	( options || [] ).forEach( ( o ) => {
		byValue[ o.value ] = o;
	} );
	const depthOf = ( o, guard = 0 ) => {
		if ( ! o.parent || guard > 5 ) {
			return 0;
		}
		const parent = byValue[ o.parent ];
		if ( ! parent ) {
			return 0;
		}
		return 1 + depthOf( parent, guard + 1 );
	};

	return ( options || [] )
		.map( ( o ) => {
			const prefix = '-'.repeat( depthOf( o ) );
			const body =
				o.value === o.label ? o.value : `${ o.value }|${ o.label }`;
			return prefix + body;
		} )
		.join( '\n' );
}

/**
 * Parse the options textarea's dash-prefixed lines back into option defs.
 * Leading dash count is nesting depth: 0 = top-level, 1 = a child of the
 * nearest preceding depth-0 line, 2 = a grandchild of the nearest preceding
 * depth-1 line — the two levels this schema supports. A "-"/"--" line with
 * no matching ancestor above it to attach to, or a line with 3+ dashes, is
 * kept as top-level instead and reported in `warnings` so the caller can
 * show it (this schema's own save-time normalisation would otherwise
 * flatten it silently).
 *
 * @param {string} text Textarea text.
 * @return {{options: Array, warnings: string[]}} The options, and the lines kept as top-level.
 */
function parseOptionsText( text ) {
	const warnings = [];
	let lastTopLevel = '';
	let lastChild = '';

	const options = text
		.split( '\n' )
		.map( ( line ) => line.trim() )
		.filter( Boolean )
		.map( ( line ) => {
			const match = line.match( /^(-*)(.*)$/ );
			const depth = match ? match[ 1 ].length : 0;
			const body = ( match ? match[ 2 ] : line ).trim();
			const [ rawValue, rawLabel ] = body.split( '|' );
			const value = ( rawValue || '' ).trim();
			const label = ( rawLabel || value ).trim() || value;

			let parent = '';
			let effectiveDepth = 0;

			if ( depth === 1 ) {
				if ( lastTopLevel ) {
					parent = lastTopLevel;
					effectiveDepth = 1;
				} else {
					warnings.push(
						sprintf(
							/* translators: %s: option label. */
							__(
								'"%s" starts with "-" but there’s no option above it to nest under — kept as top-level.',
								'flotille-manifest'
							),
							label
						)
					);
				}
			} else if ( depth === 2 ) {
				if ( lastChild ) {
					parent = lastChild;
					effectiveDepth = 2;
				} else {
					warnings.push(
						sprintf(
							/* translators: %s: option label. */
							__(
								'"%s" starts with "--" but there’s no child option ("-") above it to nest under — kept as top-level.',
								'flotille-manifest'
							),
							label
						)
					);
				}
			} else if ( depth >= 3 ) {
				warnings.push(
					sprintf(
						/* translators: %s: option label. */
						__(
							'"%s" used more than two levels of "-" — only two levels of nesting are supported here, so it was kept as a top-level option.',
							'flotille-manifest'
						),
						label
					)
				);
			}

			if ( 0 === effectiveDepth ) {
				lastTopLevel = value;
				lastChild = '';
			} else if ( 1 === effectiveDepth ) {
				lastChild = value;
			}

			return { value, label, parent };
		} )
		.filter( ( o ) => '' !== o.value );

	return { options, warnings };
}

const DEFAULT_VIEW = {
	type: 'table',
	perPage: 50,
	page: 1,
	sort: { field: 'label', direction: 'asc' },
	search: '',
	filters: [],
	titleField: 'label',
	fields: [ 'slug', 'group', 'fieldCount', 'relationCount' ],
	layout: {},
};

/**
 * Slugify a label into a schema key.
 *
 * @param {string} value Text.
 * @return {string} Slug.
 */
function slugify( value ) {
	return String( value || '' )
		.toLowerCase()
		.replace( /[^a-z0-9]+/g, '_' )
		.replace( /^_+|_+$/g, '' )
		.slice( 0, 32 );
}

/**
 * Client-side clean-up before a save: guarantee every type has a slug (fall
 * back to its object key), drop fields with no key, and strip the transient
 * `keyManual` UI flag.
 *
 * @param {Object} schema Working schema.
 * @return {Object} Payload safe to POST.
 */
function sanitizeForSave( schema ) {
	const out = JSON.parse( JSON.stringify( schema ) );
	Object.keys( out.types || {} ).forEach( ( key ) => {
		const type = out.types[ key ];
		if ( ! type.slug ) {
			type.slug = key;
		}
		type.fields = ( type.fields || [] ).filter(
			( field ) => field.key && String( field.key ).trim()
		);
		type.fields.forEach( ( field ) => delete field.keyManual );
	} );
	return out;
}

/**
 * A fresh field definition.
 *
 * @return {Object} Field.
 */
function newField() {
	return {
		key: '',
		label: '',
		type: 'text',
		required: false,
		repeatable: false,
		member_editable: true,
		help: '',
		options: [],
	};
}

/**
 * Editor root.
 *
 * @param {Object} props        Props.
 * @param {Object} props.config Localised config (`fieldTypes`, `cardinalities`).
 * @return {Element} App.
 */
export default function App( { config } ) {
	const [ schema, setSchema ] = useState( null );
	// 'idle' | 'saving' | 'saved' | 'dirty' | 'error'
	const [ saveState, setSaveState ] = useState( 'idle' );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( '' );
	const [ editingType, setEditingType ] = useState( null );
	const [ view, setView ] = useState( DEFAULT_VIEW );

	const fieldTypes = config.fieldTypes || [ 'text' ];
	const cardinalities = config.cardinalities || [ 'many_to_many' ];

	const schemaRef = useRef( schema );
	schemaRef.current = schema;
	const saveTimer = useRef( null );
	const inFlight = useRef( false );

	useEffect( () => {
		fetchSchema()
			.then( ( { schema: s } ) => setSchema( s ) )
			.catch( ( e ) => {
				setSchema( EMPTY_SCHEMA );
				setError(
					e.message ||
						/* translators: Error message on the Types & fields screen of the directory. */
						__( 'Could not load the schema.', 'flotille-manifest' )
				);
			} );
	}, [] );

	const typeRows = useMemo( () => {
		if ( ! schema ) {
			return [];
		}
		return Object.values( schema.types || {} ).map( ( type ) => ( {
			slug: type.slug,
			label: type.label,
			group:
				( schema.groups || {} )[ type.group || '' ]?.label ||
				( type.group ? type.group : '—' ),
			fieldCount: ( type.fields || [] ).length,
			relationCount: ( schema.relations || [] ).filter(
				( r ) => r.from === type.slug || r.to === type.slug
			).length,
		} ) );
	}, [ schema ] );

	const doSave = () => {
		if ( saveTimer.current ) {
			clearTimeout( saveTimer.current );
			saveTimer.current = null;
		}
		const current = schemaRef.current;
		if ( ! current ) {
			return;
		}
		const payload = sanitizeForSave( current );
		const sentTypes = Object.keys( payload.types || {} );
		inFlight.current = true;
		setSaveState( 'saving' );
		setError( '' );

		saveSchema( payload )
			.then( ( stored ) => {
				const dropped = sentTypes.filter(
					( s ) => ! stored.types[ s ]
				);
				setSaveState( 'saved' );
				setNotice(
					dropped.length
						? sprintf(
								/* translators: %s: comma-separated type slugs. */
								__(
									'Saved, but the server rejected: %s. Give each one a slug and at least one keyed field.',
									'flotille-manifest'
								),
								dropped.join( ', ' )
							)
						: ''
				);
			} )
			.catch( ( e ) => {
				setSaveState( 'error' );
				setError(
					e.message || __( 'Save failed.', 'flotille-manifest' )
				);
			} )
			.finally( () => {
				inFlight.current = false;
			} );
	};

	const scheduleSave = () => {
		setSaveState( 'dirty' );
		if ( saveTimer.current ) {
			clearTimeout( saveTimer.current );
		}
		saveTimer.current = setTimeout( doSave, 700 );
	};

	// Flush a pending save on unmount, and warn on tab close mid-save.
	useEffect( () => {
		const warn = ( event ) => {
			if ( saveTimer.current || inFlight.current ) {
				event.preventDefault();
				event.returnValue = '';
			}
		};
		window.addEventListener( 'beforeunload', warn );
		return () => {
			window.removeEventListener( 'beforeunload', warn );
			if ( saveTimer.current ) {
				doSave();
			}
		};
	}, [] );

	const mutate = ( updater ) => {
		setSchema( ( current ) =>
			updater( JSON.parse( JSON.stringify( current ) ) )
		);
		setNotice( '' );
		scheduleSave();
	};

	const addType = () => {
		// eslint-disable-next-line no-alert
		const raw = window.prompt( __( 'New type name', 'flotille-manifest' ) );
		const label = ( raw || '' ).trim();
		if ( ! label ) {
			return;
		}

		// Resolve the slug (and any collision) up front, against the live
		// schema, so the value used to open the editor matches the value
		// actually stored.
		let slug = slugify( label ) || 'type';
		while ( schema.types[ slug ] ) {
			slug = `${ slug }_2`;
		}

		mutate( ( s ) => {
			s.types[ slug ] = {
				slug,
				label,
				plural: label,
				description: '',
				fields: [],
			};
			return s;
		} );
		setEditingType( slug );
	};

	const deleteType = ( slug ) => {
		if (
			// eslint-disable-next-line no-alert -- a plain confirmation before deleting; core's ConfirmDialog is still experimental.
			! window.confirm(
				sprintf(
					/* translators: %s: type slug. */
					__(
						'Remove the "%s" type from the schema? Existing entries keep their data.',
						'flotille-manifest'
					),
					slug
				)
			)
		) {
			return;
		}
		mutate( ( s ) => {
			delete s.types[ slug ];
			s.relations = ( s.relations || [] ).filter(
				( r ) => r.from !== slug && r.to !== slug
			);
			return s;
		} );
	};

	if ( ! schema ) {
		return <Spinner />;
	}

	const typeFields = [
		{
			id: 'label',
			label: __( 'Type', 'flotille-manifest' ),
			enableHiding: false,
		},
		{ id: 'slug', label: __( 'Slug', 'flotille-manifest' ) },
		{
			id: 'group',
			label: __( 'Group', 'flotille-manifest' ),
			render: ( { item } ) => item.group,
			enableSorting: true,
		},
		{
			id: 'fieldCount',
			label: __( 'Fields', 'flotille-manifest' ),
			render: ( { item } ) => item.fieldCount,
			enableSorting: true,
		},
		{
			id: 'relationCount',
			label: __( 'Relationships', 'flotille-manifest' ),
			render: ( { item } ) => item.relationCount,
			enableSorting: true,
		},
	];

	const typeActions = [
		{
			id: 'edit',
			label: __( 'Edit', 'flotille-manifest' ),
			isPrimary: true,
			callback: ( items ) => setEditingType( items[ 0 ].slug ),
		},
		{
			id: 'delete',
			label: __( 'Delete', 'flotille-manifest' ),
			isDestructive: true,
			callback: ( items ) => deleteType( items[ 0 ].slug ),
		},
	];

	return (
		<div className="flotille-manifest-app">
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( '' ) }>
					{ notice }
				</Notice>
			) }

			<div className="flotille-manifest-app__bar">
				<Button
					variant="secondary"
					onClick={ doSave }
					isBusy={ saveState === 'saving' }
					disabled={ saveState === 'saving' }
				>
					{ __( 'Save now', 'flotille-manifest' ) }
				</Button>
				<span className="flotille-manifest-muted">
					{ saveState === 'saving' &&
						__( 'Saving…', 'flotille-manifest' ) }
					{ saveState === 'saved' &&
						__( 'All changes saved', 'flotille-manifest' ) }
					{ saveState === 'dirty' &&
						__( 'Saving shortly…', 'flotille-manifest' ) }
					{ saveState === 'error' &&
						__(
							'Save failed — use Save now',
							'flotille-manifest'
						) }
				</span>
			</div>

			<TabPanel
				className="flotille-manifest-app__tabs"
				tabs={ [
					{
						name: 'types',
						title: __( 'Types & fields', 'flotille-manifest' ),
					},
					{
						name: 'groups',
						title: __( 'Groups', 'flotille-manifest' ),
					},
					{
						name: 'relations',
						title: __( 'Relationships', 'flotille-manifest' ),
					},
				] }
			>
				{ ( tab ) => {
					if ( tab.name === 'groups' ) {
						return (
							<GroupsTab schema={ schema } mutate={ mutate } />
						);
					}
					if ( tab.name === 'relations' ) {
						return (
							<RelationsTab
								schema={ schema }
								cardinalities={ cardinalities }
								mutate={ mutate }
							/>
						);
					}
					return (
						<>
							<div className="flotille-manifest-app__bar">
								<Button variant="secondary" onClick={ addType }>
									{ __( 'Add type', 'flotille-manifest' ) }
								</Button>
							</div>
							<DataViews
								data={ typeRows }
								fields={ typeFields }
								view={ view }
								onChangeView={ setView }
								defaultLayouts={ { table: {} } }
								actions={ typeActions }
								getItemId={ ( item ) => item.slug }
								paginationInfo={ {
									totalItems: typeRows.length,
									totalPages: 1,
								} }
								isLoading={ false }
							/>
						</>
					);
				} }
			</TabPanel>

			{ editingType && schema.types[ editingType ] && (
				<TypeEditor
					type={ schema.types[ editingType ] }
					fieldTypes={ fieldTypes }
					groups={ schema.groups || {} }
					onClose={ () => setEditingType( null ) }
					onChange={ ( nextType ) =>
						mutate( ( s ) => {
							s.types[ editingType ] = nextType;
							return s;
						} )
					}
				/>
			) }
		</div>
	);
}

/**
 * Modal editor for one type and its fields.
 *
 * @param {Object}                 props            Props.
 * @param {Object}                 props.type       Type definition.
 * @param {string[]}               props.fieldTypes Allowed field types.
 * @param {(type: Object) => void} props.onChange   Called with the updated type.
 * @param {() => void}             props.onClose    Close handler.
 * @param {Object}                 props.groups     Groups (sub-directories), keyed by slug.
 * @return {Element} Modal.
 */
function TypeEditor( { type, fieldTypes, groups, onChange, onClose } ) {
	const set = ( patch ) => onChange( { ...type, ...patch } );
	// Keyed by field index — the dash-hierarchy parse warnings for that
	// field's own options textarea (see `parseOptionsText()`).
	const [ optionWarnings, setOptionWarnings ] = useState( {} );

	const setField = ( index, patch ) => {
		const fields = type.fields.map( ( f, i ) =>
			i === index ? { ...f, ...patch } : f
		);
		set( { fields } );
	};

	const addField = () => set( { fields: [ ...type.fields, newField() ] } );

	const removeField = ( index ) =>
		set( { fields: type.fields.filter( ( _, i ) => i !== index ) } );

	const moveField = ( index, delta ) => {
		const target = index + delta;
		if ( target < 0 || target >= type.fields.length ) {
			return;
		}
		const fields = type.fields.slice();
		[ fields[ index ], fields[ target ] ] = [
			fields[ target ],
			fields[ index ],
		];
		set( { fields } );
	};

	return (
		<Modal
			title={ sprintf(
				/* translators: %s: type label. */
				__( 'Edit type: %s', 'flotille-manifest' ),
				type.label
			) }
			onRequestClose={ onClose }
			style={ { maxWidth: '960px', width: '90vw' } }
		>
			<Card>
				<CardBody
					style={ {
						display: 'flex',
						flexDirection: 'column',
						gap: '16px',
					} }
				>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Label (singular)', 'flotille-manifest' ) }
						value={ type.label }
						onChange={ ( label ) => set( { label } ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Label (plural)', 'flotille-manifest' ) }
						value={ type.plural }
						onChange={ ( plural ) => set( { plural } ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Slug', 'flotille-manifest' ) }
						value={ type.slug }
						help={ __(
							'Used in meta keys and URLs. Changing it orphans existing values.',
							'flotille-manifest'
						) }
						onChange={ ( slug ) =>
							set( { slug: slugify( slug ) } )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Group', 'flotille-manifest' ) }
						help={ __(
							'An independent sub-directory. Types in different groups don’t mix in listings or default queries.',
							'flotille-manifest'
						) }
						value={ type.group || '' }
						options={ [
							{
								value: '',
								label: __(
									'— Ungrouped —',
									'flotille-manifest'
								),
							},
							...Object.values( groups || {} ).map( ( g ) => ( {
								value: g.slug,
								label: g.label,
							} ) ),
						] }
						onChange={ ( group ) => set( { group } ) }
					/>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __( 'Description', 'flotille-manifest' ) }
						value={ type.description }
						onChange={ ( description ) => set( { description } ) }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __(
							'Members can claim & manage these entries',
							'flotille-manifest'
						) }
						help={ __(
							'Shows a “Claim this listing” button on the entry. An approved claim makes the member its owner; their edits go to a review queue.',
							'flotille-manifest'
						) }
						checked={ !! type.claimable }
						onChange={ ( claimable ) => set( { claimable } ) }
					/>
				</CardBody>
			</Card>

			<h3 style={ { marginTop: 24 } }>
				{ __( 'Fields', 'flotille-manifest' ) }
			</h3>

			{ type.fields.length === 0 && (
				<p className="flotille-manifest-muted">
					{ __( 'No fields yet.', 'flotille-manifest' ) }
				</p>
			) }

			{ type.fields.map( ( field, index ) => (
				<div className="flotille-manifest-field-row" key={ index }>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Label', 'flotille-manifest' ) }
						value={ field.label }
						onChange={ ( label ) =>
							setField( index, {
								label,
								// Track the label as the key until the key is
								// edited by hand — then leave it alone.
								...( field.keyManual
									? {}
									: {
											key: slugify( label ).slice(
												0,
												40
											),
										} ),
							} )
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Key', 'flotille-manifest' ) }
						value={ field.key }
						help={
							field.keyManual
								? undefined
								: __( 'Auto from label', 'flotille-manifest' )
						}
						onChange={ ( key ) =>
							setField( index, {
								key: slugify( key ).slice( 0, 40 ),
								keyManual: true,
							} )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Type', 'flotille-manifest' ) }
						value={ field.type }
						options={ fieldTypes.map( ( t ) => ( {
							value: t,
							label: t,
						} ) ) }
						onChange={ ( t ) =>
							setField( index, {
								type: t,
								...( t === 'group' && ! field.subfields
									? { subfields: [], min: 0, max: 0 }
									: {} ),
							} )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Required', 'flotille-manifest' ) }
						help={ __(
							'The entry cannot be published while it is empty.',
							'flotille-manifest'
						) }
						checked={ !! field.required }
						onChange={ ( required ) =>
							setField( index, { required } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Repeatable', 'flotille-manifest' ) }
						checked={ !! field.repeatable }
						onChange={ ( repeatable ) =>
							setField( index, { repeatable } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Filter', 'flotille-manifest' ) }
						help={ __(
							'Offer as a facet on the directory list.',
							'flotille-manifest'
						) }
						checked={ !! field.filterable }
						onChange={ ( filterable ) =>
							setField( index, { filterable } )
						}
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Member-editable', 'flotille-manifest' ) }
						help={ __(
							'Let a bound member change this field (still reviewed).',
							'flotille-manifest'
						) }
						checked={ field.member_editable !== false }
						onChange={ ( memberEditable ) =>
							setField( index, {
								member_editable: memberEditable,
							} )
						}
					/>
					<div>
						<Button
							size="small"
							icon={ chevronUpIcon }
							label={ __( 'Move up', 'flotille-manifest' ) }
							onClick={ () => moveField( index, -1 ) }
						/>
						<Button
							size="small"
							icon={ chevronDownIcon }
							label={ __( 'Move down', 'flotille-manifest' ) }
							onClick={ () => moveField( index, 1 ) }
						/>
						<Button
							size="small"
							isDestructive
							icon={ trashIcon }
							label={ __( 'Remove', 'flotille-manifest' ) }
							onClick={ () => removeField( index ) }
						/>
					</div>

					{ field.type === 'select' && (
						<div className="flotille-manifest-field-row__options">
							<TextareaControl
								__nextHasNoMarginBottom
								label={ __(
									'Options (one value|label per line — start a line with "-" to nest it under the nearest option above, or "--" to nest it under the nearest "-" option)',
									'flotille-manifest'
								) }
								value={ optionsToText( field.options ) }
								onChange={ ( raw ) => {
									const { options, warnings } =
										parseOptionsText( raw );
									setField( index, { options } );
									setOptionWarnings( ( prev ) => ( {
										...prev,
										[ index ]: warnings,
									} ) );
								} }
							/>
							{ ( optionWarnings[ index ] || [] ).map(
								( message, i ) => (
									<Notice
										key={ i }
										status="warning"
										isDismissible={ false }
									>
										{ message }
									</Notice>
								)
							) }
						</div>
					) }

					{ field.type === 'group' && (
						<GroupSubfields
							field={ field }
							onChange={ ( patch ) => setField( index, patch ) }
						/>
					) }

					<FieldValidation
						field={ field }
						onChange={ ( validation ) =>
							setField( index, { validation } )
						}
					/>

					<FieldShowIf
						field={ field }
						siblings={ type.fields.filter(
							( f, i ) => i !== index
						) }
						onChange={ ( showIf ) => setField( index, { showIf } ) }
					/>
				</div>
			) ) }

			<div className="flotille-manifest-app__bar">
				<Button variant="secondary" onClick={ addField }>
					{ __( 'Add field', 'flotille-manifest' ) }
				</Button>
				<Button variant="primary" onClick={ onClose }>
					{ __( 'Done', 'flotille-manifest' ) }
				</Button>
			</div>
		</Modal>
	);
}

/**
 * Field types allowed inside a group row (kept in step with
 * `Schema::SUBFIELD_TYPES`).
 */
const SUBFIELD_TYPES = [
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
];

/**
 * The sub-field editor shown under a `group`-type field: min/max rows and an
 * ordered list of scalar sub-fields.
 *
 * @param {Object}                  props          Props.
 * @param {Object}                  props.field    The group field definition.
 * @param {(patch: Object) => void} props.onChange Called with a patch to merge into the field.
 * @return {Element} Editor.
 */
function GroupSubfields( { field, onChange } ) {
	const subfields = field.subfields || [];

	const setSub = ( i, patch ) =>
		onChange( {
			subfields: subfields.map( ( s, idx ) =>
				idx === i ? { ...s, ...patch } : s
			),
		} );

	const addSub = () =>
		onChange( {
			subfields: [
				...subfields,
				{
					key: '',
					label: '',
					type: 'text',
					required: false,
					options: [],
				},
			],
		} );

	const removeSub = ( i ) =>
		onChange( { subfields: subfields.filter( ( _, idx ) => idx !== i ) } );

	const moveSub = ( i, delta ) => {
		const target = i + delta;
		if ( target < 0 || target >= subfields.length ) {
			return;
		}
		const next = subfields.slice();
		[ next[ i ], next[ target ] ] = [ next[ target ], next[ i ] ];
		onChange( { subfields: next } );
	};

	return (
		<div className="flotille-manifest-field-row__options">
			<p className="flotille-manifest-muted">
				{ __(
					'A group is a mini table: each row has the sub-fields below. Turn on “Repeatable” for many rows, off for a single fixed row.',
					'flotille-manifest'
				) }
			</p>

			<div
				style={ {
					display: 'flex',
					gap: 12,
					maxWidth: 320,
				} }
			>
				<TextControl
					__nextHasNoMarginBottom
					type="number"
					label={ __( 'Min rows', 'flotille-manifest' ) }
					value={ field.min || 0 }
					onChange={ ( v ) =>
						onChange( {
							min: Math.max( 0, parseInt( v, 10 ) || 0 ),
						} )
					}
				/>
				<TextControl
					__nextHasNoMarginBottom
					type="number"
					label={ __( 'Max rows (0 = ∞)', 'flotille-manifest' ) }
					value={ field.max || 0 }
					onChange={ ( v ) =>
						onChange( {
							max: Math.max( 0, parseInt( v, 10 ) || 0 ),
						} )
					}
				/>
			</div>

			{ subfields.length === 0 && (
				<p className="flotille-manifest-muted">
					{ __( 'No sub-fields yet.', 'flotille-manifest' ) }
				</p>
			) }

			{ subfields.map( ( sub, i ) => (
				<div className="flotille-manifest-field-row" key={ i }>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Label', 'flotille-manifest' ) }
						value={ sub.label }
						onChange={ ( label ) =>
							setSub( i, {
								label,
								...( sub.keyManual
									? {}
									: {
											key: slugify( label ).slice(
												0,
												40
											),
										} ),
							} )
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Key', 'flotille-manifest' ) }
						value={ sub.key }
						onChange={ ( key ) =>
							setSub( i, {
								key: slugify( key ).slice( 0, 40 ),
								keyManual: true,
							} )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Type', 'flotille-manifest' ) }
						value={ sub.type }
						options={ SUBFIELD_TYPES.map( ( t ) => ( {
							value: t,
							label: t,
						} ) ) }
						onChange={ ( type ) => setSub( i, { type } ) }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Required', 'flotille-manifest' ) }
						checked={ !! sub.required }
						onChange={ ( required ) => setSub( i, { required } ) }
					/>
					<div>
						<Button
							size="small"
							icon={ chevronUpIcon }
							label={ __( 'Move up', 'flotille-manifest' ) }
							onClick={ () => moveSub( i, -1 ) }
						/>
						<Button
							size="small"
							icon={ chevronDownIcon }
							label={ __( 'Move down', 'flotille-manifest' ) }
							onClick={ () => moveSub( i, 1 ) }
						/>
						<Button
							size="small"
							isDestructive
							icon={ trashIcon }
							label={ __( 'Remove', 'flotille-manifest' ) }
							onClick={ () => removeSub( i ) }
						/>
					</div>

					{ sub.type === 'select' && (
						<div className="flotille-manifest-field-row__options">
							<TextareaControl
								__nextHasNoMarginBottom
								label={ __(
									'Options (one value|label per line)',
									'flotille-manifest'
								) }
								value={ ( sub.options || [] )
									.map( ( o ) =>
										o.value === o.label
											? o.value
											: `${ o.value }|${ o.label }`
									)
									.join( '\n' ) }
								onChange={ ( raw ) =>
									setSub( i, {
										options: raw
											.split( '\n' )
											.map( ( line ) => line.trim() )
											.filter( Boolean )
											.map( ( line ) => {
												const [ value, label ] =
													line.split( '|' );
												return {
													value: value.trim(),
													label: (
														label || value
													).trim(),
												};
											} ),
									} )
								}
							/>
						</div>
					) }
				</div>
			) ) }

			<div className="flotille-manifest-app__bar">
				<Button variant="secondary" size="small" onClick={ addSub }>
					{ __( 'Add sub-field', 'flotille-manifest' ) }
				</Button>
			</div>
		</div>
	);
}

/**
 * Optional validation rules for a field. Only the inputs that apply to the
 * field type are shown; nothing renders for types with no rules (boolean,
 * select, media, address, group, …).
 *
 * @param {Object}                       props          Props.
 * @param {Object}                       props.field    Field definition.
 * @param {(validation: Object) => void} props.onChange Called with the next `validation` object.
 * @return {Element|null} Editor.
 */
function FieldValidation( { field, onChange } ) {
	const textLike = [
		'text',
		'textarea',
		'rich_text',
		'url',
		'email',
		'phone',
		'color',
	].includes( field.type );
	const numeric = [ 'number', 'year' ].includes( field.type );

	if ( ! textLike && ! numeric ) {
		return null;
	}

	const v = field.validation || {};
	const set = ( patch ) => {
		const next = { ...v, ...patch };
		Object.keys( next ).forEach( ( k ) => {
			if ( next[ k ] === '' || next[ k ] === undefined ) {
				delete next[ k ];
			}
		} );
		onChange( next );
	};

	return (
		<div className="flotille-manifest-field-row__options">
			<p className="flotille-manifest-muted">
				{ __( 'Validation (optional)', 'flotille-manifest' ) }
			</p>
			<div style={ { display: 'flex', gap: 12, flexWrap: 'wrap' } }>
				{ textLike && (
					<>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Pattern (regex)',
								'flotille-manifest'
							) }
							value={ v.pattern || '' }
							onChange={ ( pattern ) => set( { pattern } ) }
						/>
						<TextControl
							__nextHasNoMarginBottom
							type="number"
							label={ __( 'Min length', 'flotille-manifest' ) }
							value={ v.minLength ?? '' }
							onChange={ ( minLength ) =>
								set( {
									minLength:
										minLength === ''
											? ''
											: Math.max(
													0,
													parseInt( minLength, 10 ) ||
														0
												),
								} )
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							type="number"
							label={ __( 'Max length', 'flotille-manifest' ) }
							value={ v.maxLength ?? '' }
							onChange={ ( maxLength ) =>
								set( {
									maxLength:
										maxLength === ''
											? ''
											: Math.max(
													0,
													parseInt( maxLength, 10 ) ||
														0
												),
								} )
							}
						/>
					</>
				) }
				{ numeric && (
					<>
						<TextControl
							__nextHasNoMarginBottom
							type="number"
							label={ __( 'Min value', 'flotille-manifest' ) }
							value={ v.minValue ?? '' }
							onChange={ ( minValue ) =>
								set( {
									minValue:
										minValue === ''
											? ''
											: Number( minValue ),
								} )
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							type="number"
							label={ __( 'Max value', 'flotille-manifest' ) }
							value={ v.maxValue ?? '' }
							onChange={ ( maxValue ) =>
								set( {
									maxValue:
										maxValue === ''
											? ''
											: Number( maxValue ),
								} )
							}
						/>
					</>
				) }
			</div>
		</div>
	);
}

/**
 * Field types that make a sensible `showIf` reference (their stored value
 * compares cleanly to a typed-in string). Group/address/media are excluded.
 */
const CONDITION_REF_TYPES = [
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
];

const CONDITION_OPS = [
	{ value: 'is', label: __( 'is', 'flotille-manifest' ) },
	{ value: 'is_not', label: __( 'is not', 'flotille-manifest' ) },
	{ value: 'contains', label: __( 'contains', 'flotille-manifest' ) },
	{ value: 'gt', label: __( 'is greater than', 'flotille-manifest' ) },
	{ value: 'lt', label: __( 'is less than', 'flotille-manifest' ) },
];

/**
 * "Show only if" conditions for a field: an AND-joined list, each comparing a
 * sibling field's value.
 *
 * @param {Object}                     props          Props.
 * @param {Object}                     props.field    Field definition.
 * @param {Object[]}                   props.siblings Every other field of the type.
 * @param {(showIf: Object[]) => void} props.onChange Called with the next `showIf` array.
 * @return {Element|null} Editor.
 */
function FieldShowIf( { field, siblings, onChange } ) {
	const refs = siblings.filter( ( f ) =>
		CONDITION_REF_TYPES.includes( f.type )
	);
	if ( refs.length === 0 ) {
		return null;
	}

	const rules = field.showIf || [];

	const setRule = ( i, patch ) =>
		onChange(
			rules.map( ( r, idx ) => ( idx === i ? { ...r, ...patch } : r ) )
		);
	const addRule = () =>
		onChange( [ ...rules, { field: refs[ 0 ].key, op: 'is', value: '' } ] );
	const removeRule = ( i ) =>
		onChange( rules.filter( ( _, idx ) => idx !== i ) );

	return (
		<div className="flotille-manifest-field-row__options">
			<p className="flotille-manifest-muted">
				{ __(
					'Show this field only if (all conditions must match):',
					'flotille-manifest'
				) }
			</p>

			{ rules.map( ( rule, i ) => (
				<div
					key={ i }
					style={ {
						display: 'flex',
						gap: 8,
						alignItems: 'flex-end',
						flexWrap: 'wrap',
						marginBottom: 8,
					} }
				>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Field', 'flotille-manifest' ) }
						value={ rule.field }
						options={ refs.map( ( f ) => ( {
							value: f.key,
							label: f.label,
						} ) ) }
						onChange={ ( value ) => setRule( i, { field: value } ) }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Operator', 'flotille-manifest' ) }
						value={ rule.op }
						options={ CONDITION_OPS }
						onChange={ ( value ) => setRule( i, { op: value } ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Value', 'flotille-manifest' ) }
						value={ rule.value }
						onChange={ ( value ) => setRule( i, { value } ) }
					/>
					<Button
						size="small"
						isDestructive
						icon={ trashIcon }
						label={ __( 'Remove condition', 'flotille-manifest' ) }
						onClick={ () => removeRule( i ) }
					/>
				</div>
			) ) }

			<Button variant="secondary" size="small" onClick={ addRule }>
				{ __( 'Add condition', 'flotille-manifest' ) }
			</Button>
		</div>
	);
}

/**
 * Relationships tab.
 *
 * @param {Object}                                        props               Props.
 * @param {Object}                                        props.schema        Schema.
 * @param {string[]}                                      props.cardinalities Allowed cardinalities.
 * @param {(updater: (schema: Object) => Object) => void} props.mutate        Schema mutator.
 * @return {Element} Tab.
 */
function RelationsTab( { schema, cardinalities, mutate } ) {
	const typeOptions = Object.values( schema.types || {} ).map( ( t ) => ( {
		value: t.slug,
		label: t.label,
	} ) );

	const relations = schema.relations || [];

	const setRelation = ( index, patch ) =>
		mutate( ( s ) => {
			s.relations[ index ] = { ...s.relations[ index ], ...patch };
			return s;
		} );

	const addRelation = () =>
		mutate( ( s ) => {
			s.relations = s.relations || [];
			s.relations.push( {
				key: `relation_${ s.relations.length + 1 }`,
				from: typeOptions[ 0 ]?.value || '',
				to: typeOptions[ 0 ]?.value || '',
				from_label: '',
				to_label: '',
				cardinality: 'many_to_many',
			} );
			return s;
		} );

	const removeRelation = ( index ) =>
		mutate( ( s ) => {
			s.relations.splice( index, 1 );
			return s;
		} );

	if ( typeOptions.length < 1 ) {
		return (
			<Notice status="warning" isDismissible={ false }>
				{ __(
					'Add at least one type before defining relationships.',
					'flotille-manifest'
				) }
			</Notice>
		);
	}

	return (
		<>
			{ relations.map( ( relation, index ) => (
				<div className="flotille-manifest-relation-row" key={ index }>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Key', 'flotille-manifest' ) }
						value={ relation.key }
						onChange={ ( key ) =>
							setRelation( index, {
								key: slugify( key ).slice( 0, 64 ),
							} )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'From type', 'flotille-manifest' ) }
						value={ relation.from }
						options={ typeOptions }
						onChange={ ( from ) => setRelation( index, { from } ) }
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'To type', 'flotille-manifest' ) }
						value={ relation.to }
						options={ typeOptions }
						onChange={ ( to ) => setRelation( index, { to } ) }
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Label on "from" side',
							'flotille-manifest'
						) }
						value={ relation.from_label }
						onChange={ ( value ) =>
							setRelation( index, { from_label: value } )
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Label on "to" side',
							'flotille-manifest'
						) }
						value={ relation.to_label }
						onChange={ ( value ) =>
							setRelation( index, { to_label: value } )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Cardinality', 'flotille-manifest' ) }
						value={ relation.cardinality }
						options={ cardinalities.map( ( c ) => ( {
							value: c,
							label: c,
						} ) ) }
						onChange={ ( cardinality ) =>
							setRelation( index, { cardinality } )
						}
					/>
					<Button
						size="small"
						isDestructive
						icon={ trashIcon }
						label={ __( 'Remove', 'flotille-manifest' ) }
						onClick={ () => removeRelation( index ) }
					/>

					<RelationEdgeFields
						relation={ relation }
						onChange={ ( value ) =>
							setRelation( index, { edge_fields: value } )
						}
					/>
				</div>
			) ) }

			<div className="flotille-manifest-app__bar">
				<Button variant="secondary" onClick={ addRelation }>
					{ __( 'Add relationship', 'flotille-manifest' ) }
				</Button>
			</div>
		</>
	);
}

/**
 * Optional attributes of the *link itself* (e.g. a membership's from/to
 * years) — a fixed set of scalar fields stored on every edge of this
 * relationship, not on either endpoint.
 *
 * @param {Object}                     props          Props.
 * @param {Object}                     props.relation Relationship definition.
 * @param {(fields: Object[]) => void} props.onChange Called with the next `edge_fields` array.
 * @return {Element} Editor.
 */
function RelationEdgeFields( { relation, onChange } ) {
	const fields = relation.edge_fields || [];

	const setField = ( i, patch ) =>
		onChange(
			fields.map( ( f, idx ) => ( idx === i ? { ...f, ...patch } : f ) )
		);
	const addField = () =>
		onChange( [
			...fields,
			{
				key: '',
				label: '',
				type: 'text',
				required: false,
				options: [],
			},
		] );
	const removeField = ( i ) =>
		onChange( fields.filter( ( _, idx ) => idx !== i ) );

	return (
		<div className="flotille-manifest-field-row__options">
			<p className="flotille-manifest-muted">
				{ __(
					'Attributes of the link itself (e.g. "member from/to years") — one fixed value per linked pair, not per entry.',
					'flotille-manifest'
				) }
			</p>

			{ fields.map( ( field, i ) => (
				<div className="flotille-manifest-field-row" key={ i }>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Label', 'flotille-manifest' ) }
						value={ field.label }
						onChange={ ( label ) =>
							setField( i, {
								label,
								...( field.keyManual
									? {}
									: {
											key: slugify( label ).slice(
												0,
												40
											),
										} ),
							} )
						}
					/>
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'Key', 'flotille-manifest' ) }
						value={ field.key }
						onChange={ ( key ) =>
							setField( i, {
								key: slugify( key ).slice( 0, 40 ),
								keyManual: true,
							} )
						}
					/>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Type', 'flotille-manifest' ) }
						value={ field.type }
						options={ SUBFIELD_TYPES.map( ( t ) => ( {
							value: t,
							label: t,
						} ) ) }
						onChange={ ( type ) => setField( i, { type } ) }
					/>
					<ToggleControl
						__nextHasNoMarginBottom
						label={ __( 'Required', 'flotille-manifest' ) }
						help={ __(
							'An entry cannot be published while one of its links lacks it.',
							'flotille-manifest'
						) }
						checked={ !! field.required }
						onChange={ ( required ) => setField( i, { required } ) }
					/>
					<Button
						size="small"
						isDestructive
						icon={ trashIcon }
						label={ __( 'Remove', 'flotille-manifest' ) }
						onClick={ () => removeField( i ) }
					/>

					{ field.type === 'select' && (
						<div className="flotille-manifest-field-row__options">
							<TextareaControl
								__nextHasNoMarginBottom
								label={ __(
									'Options (one value|label per line)',
									'flotille-manifest'
								) }
								value={ ( field.options || [] )
									.map( ( o ) =>
										o.value === o.label
											? o.value
											: `${ o.value }|${ o.label }`
									)
									.join( '\n' ) }
								onChange={ ( raw ) =>
									setField( i, {
										options: raw
											.split( '\n' )
											.map( ( line ) => line.trim() )
											.filter( Boolean )
											.map( ( line ) => {
												const [ value, label ] =
													line.split( '|' );
												return {
													value: value.trim(),
													label: (
														label || value
													).trim(),
												};
											} ),
									} )
								}
							/>
						</div>
					) }
				</div>
			) ) }

			<Button variant="secondary" size="small" onClick={ addField }>
				{ __( 'Add edge attribute', 'flotille-manifest' ) }
			</Button>
		</div>
	);
}

/**
 * Groups tab — independent sub-directories. Each type is assigned to one (or
 * none) in its own editor.
 *
 * @param {Object}                                        props        Props.
 * @param {Object}                                        props.schema Schema.
 * @param {(updater: (schema: Object) => Object) => void} props.mutate Schema mutator.
 * @return {Element} Tab.
 */
function GroupsTab( { schema, mutate } ) {
	const groups = Object.values( schema.groups || {} );

	const addGroup = () => {
		// eslint-disable-next-line no-alert
		const raw = window.prompt(
			__( 'New group name', 'flotille-manifest' )
		);
		const label = ( raw || '' ).trim();
		if ( ! label ) {
			return;
		}
		let slug = slugify( label ) || 'group';
		while ( schema.groups && schema.groups[ slug ] ) {
			slug = `${ slug }_2`;
		}
		mutate( ( s ) => {
			s.groups = s.groups || {};
			s.groups[ slug ] = { slug, label };
			return s;
		} );
	};

	const renameGroup = ( slug, label ) =>
		mutate( ( s ) => {
			if ( s.groups && s.groups[ slug ] ) {
				s.groups[ slug ].label = label;
			}
			return s;
		} );

	const deleteGroup = ( slug ) => {
		if (
			// eslint-disable-next-line no-alert -- a plain confirmation before deleting; core's ConfirmDialog is still experimental.
			! window.confirm(
				__(
					'Delete this group? Its types become ungrouped; entries and fields are untouched.',
					'flotille-manifest'
				)
			)
		) {
			return;
		}
		mutate( ( s ) => {
			delete ( s.groups || {} )[ slug ];
			Object.values( s.types || {} ).forEach( ( t ) => {
				if ( t.group === slug ) {
					t.group = '';
				}
			} );
			return s;
		} );
	};

	return (
		<>
			<p className="flotille-manifest-muted">
				{ __(
					'A group is a self-contained directory on this site (e.g. “Music” vs “Companies”). Types in different groups don’t appear together in the admin list, the group archive, or a group-scoped block.',
					'flotille-manifest'
				) }
			</p>

			{ groups.length === 0 && (
				<p className="flotille-manifest-muted">
					{ __(
						'No groups — every type is in one shared directory.',
						'flotille-manifest'
					) }
				</p>
			) }

			{ groups.map( ( group ) => {
				const count = Object.values( schema.types || {} ).filter(
					( t ) => ( t.group || '' ) === group.slug
				).length;
				return (
					<div
						key={ group.slug }
						style={ {
							display: 'flex',
							gap: 12,
							alignItems: 'flex-end',
							padding: 12,
							border: '1px solid #e0e0e0',
							borderRadius: 4,
							marginBottom: 8,
						} }
					>
						<div style={ { flex: '1 1 260px' } }>
							<TextControl
								__nextHasNoMarginBottom
								label={ __( 'Name', 'flotille-manifest' ) }
								value={ group.label }
								onChange={ ( label ) =>
									renameGroup( group.slug, label )
								}
							/>
						</div>
						<code style={ { paddingBottom: 8 } }>
							{ group.slug }
						</code>
						<span
							className="flotille-manifest-muted"
							style={ { paddingBottom: 8 } }
						>
							{ sprintf(
								/* translators: %d: number of types. */
								__( '%d type(s)', 'flotille-manifest' ),
								count
							) }
						</span>
						<Button
							size="small"
							isDestructive
							icon={ trashIcon }
							label={ __( 'Delete', 'flotille-manifest' ) }
							onClick={ () => deleteGroup( group.slug ) }
						/>
					</div>
				);
			} ) }

			<div className="flotille-manifest-app__bar">
				<Button variant="secondary" onClick={ addGroup }>
					{ __( 'Add group', 'flotille-manifest' ) }
				</Button>
			</div>
		</>
	);
}

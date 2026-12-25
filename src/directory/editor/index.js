/**
 * Entry-editor sidebar for `flotille_mani_entry`.
 *
 * Panels: pick the entry's type (the `flotille_manifest_type` term — its default
 * metabox is disabled); edit that type's field set (non-repeatable fields via
 * DataForm, repeatable via a dedicated repeater); manage its relationships.
 * Everything reads/writes post meta or the relations table over REST, so the
 * block-binding source and front-end blocks see the values with no extra
 * wiring.
 */

import { registerPlugin } from '@wordpress/plugins';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { dispatch, useSelect } from '@wordpress/data';
import { store as coreStore, useEntityProp } from '@wordpress/core-data';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	CheckboxControl,
	ExternalLink,
	SelectControl,
	Spinner,
	Notice,
	TextControl,
} from '@wordpress/components';
import { DataForm } from '@wordpress/dataviews/wp';

import { fetchSchema, metaKey, EMPTY_SCHEMA } from '../shared/api';
import {
	buildFormConfig,
	missingRequired,
	RepeatableField,
	AddressField,
	CountryField,
	TagField,
	GroupField,
	GalleryField,
	MediaField,
	ColorField,
	RatingField,
} from './fields';
import RelationsPanel from './relations';

const POST_TYPE = 'flotille_mani_entry';
const TAXONOMY = 'flotille_manifest_type';

/**
 * Load the schema (and the country list) once for the editor session.
 *
 * @return {{schema: Object|null, countries: string[]}} State.
 */
function useSchema() {
	const [ state, setState ] = useState( { schema: null, countries: [] } );

	useEffect( () => {
		let active = true;
		fetchSchema()
			.then(
				( { schema: s, countries } ) =>
					active &&
					setState( { schema: s, countries: countries || [] } )
			)
			.catch(
				() =>
					active &&
					setState( { schema: EMPTY_SCHEMA, countries: [] } )
			);
		return () => {
			active = false;
		};
	}, [] );

	return state;
}

/**
 * The entry's type: its slug, a setter that writes the single term, and the
 * term maps.
 *
 * @return {{ typeSlug: string, setTypeSlug: (slug: string) => void, bySlug: Object }} State.
 */
function useEntryType() {
	const { bySlug, byId } = useSelect( ( select ) => {
		const query = { per_page: 100, context: 'view', hide_empty: false };
		const records = select( coreStore ).getEntityRecords(
			'taxonomy',
			TAXONOMY,
			query
		);
		const maps = { bySlug: {}, byId: {} };
		( records || [] ).forEach( ( term ) => {
			maps.bySlug[ term.slug ] = term;
			maps.byId[ term.id ] = term;
		} );
		return maps;
	}, [] );

	const [ termIds, setTermIds ] = useEntityProp(
		'postType',
		POST_TYPE,
		TAXONOMY
	);

	const typeSlug = useMemo( () => {
		const first = Array.isArray( termIds ) ? termIds[ 0 ] : undefined;
		return first && byId[ first ] ? byId[ first ].slug : '';
	}, [ termIds, byId ] );

	const setTypeSlug = ( slug ) => {
		if ( ! slug ) {
			setTermIds( [] );
			return;
		}
		const term = bySlug[ slug ];
		setTermIds( term ? [ term.id ] : [] );
	};

	return { typeSlug, setTypeSlug, bySlug };
}

/**
 * Type picker panel.
 *
 * @param {Object}                 props             Props.
 * @param {Object}                 props.schema      Loaded schema.
 * @param {string}                 props.typeSlug    Current type slug.
 * @param {(slug: string) => void} props.setTypeSlug Type setter.
 * @return {Element} Panel.
 */
function TypePanel( { schema, typeSlug, setTypeSlug } ) {
	const types = Object.values( schema.types || {} );
	const [ meta, setMeta ] = useEntityProp( 'postType', POST_TYPE, 'meta' );
	const canSetLevel = !! window.flotilleManifestEditor?.canSetLevel;
	const featuredUrl = window.flotilleManifestEditor?.featuredUrl || '';
	const isFeatured = 'featured' === meta?._flotille_manifest_level;
	const featuredOrder =
		Number( meta?._flotille_manifest_featured_order ) || 0;

	return (
		<PluginDocumentSettingPanel
			name="flotille-manifest-type"
			title={ __( 'Directory type', 'flotille-manifest' ) }
		>
			{ types.length === 0 ? (
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'No types defined yet. Add one under Flotille Manifest → Types & Fields.',
						'flotille-manifest'
					) }
				</Notice>
			) : (
				<SelectControl
					__nextHasNoMarginBottom
					label={ __( 'Type', 'flotille-manifest' ) }
					value={ typeSlug }
					options={ [
						{
							value: '',
							label: __(
								'— Select a type —',
								'flotille-manifest'
							),
						},
						...types.map( ( t ) => ( {
							value: t.slug,
							label: t.label,
						} ) ),
					] }
					onChange={ setTypeSlug }
				/>
			) }
			{ canSetLevel && (
				<div style={ { marginTop: 16 } }>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __( 'Featured entry', 'flotille-manifest' ) }
						help={ __(
							'Shown first in directory lists: a sponsor, a paid listing, or any entry you want to highlight.',
							'flotille-manifest'
						) }
						checked={ isFeatured }
						onChange={ ( checked ) =>
							setMeta( {
								...meta,
								_flotille_manifest_level: checked
									? 'featured'
									: 'normal',
								...( checked
									? {}
									: {
											_flotille_manifest_featured_order: 0,
										} ),
							} )
						}
					/>
					{ isFeatured && (
						<div style={ { marginTop: 12 } }>
							<TextControl
								__nextHasNoMarginBottom
								__next40pxDefaultSize
								type="number"
								min={ 1 }
								step={ 1 }
								label={ __(
									'Position among featured entries',
									'flotille-manifest'
								) }
								help={ __(
									'1 comes first. Without a number, the entry follows the numbered ones.',
									'flotille-manifest'
								) }
								value={ featuredOrder > 0 ? featuredOrder : '' }
								onChange={ ( value ) =>
									setMeta( {
										...meta,
										_flotille_manifest_featured_order:
											Math.max(
												0,
												parseInt( value, 10 ) || 0
											),
									} )
								}
							/>
							{ featuredUrl && (
								<p style={ { marginTop: 8 } }>
									<ExternalLink href={ featuredUrl }>
										{ __(
											'Order all featured entries',
											'flotille-manifest'
										) }
									</ExternalLink>
								</p>
							) }
						</div>
					) }
				</div>
			) }
		</PluginDocumentSettingPanel>
	);
}

/**
 * Field-set panel for the selected type.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.schema    Loaded schema.
 * @param {string}   props.typeSlug  Current type slug.
 * @param {string[]} props.countries Country names for country fields.
 * @return {Element|null} Panel, or null when no type is chosen.
 */
function FieldsPanel( { schema, typeSlug, countries } ) {
	const [ meta, setMeta ] = useEntityProp( 'postType', POST_TYPE, 'meta' );

	const type = typeSlug ? schema.types?.[ typeSlug ] : null;

	const {
		dataFormFields,
		form,
		repeatable,
		tag,
		address,
		country,
		group,
		gallery,
		media,
		color,
		rating,
	} = useMemo(
		() => buildFormConfig( type, typeSlug, meta || {} ),
		[ type, typeSlug, meta ]
	);

	if ( ! type ) {
		return null;
	}

	if ( 0 === ( type.fields || [] ).length ) {
		return (
			<PluginDocumentSettingPanel
				name="flotille-manifest-fields"
				title={ __( 'Directory fields', 'flotille-manifest' ) }
			>
				<p>
					{ __(
						'This type has no fields yet. Add some under Flotille Manifest → Types & Fields.',
						'flotille-manifest'
					) }
				</p>
			</PluginDocumentSettingPanel>
		);
	}

	const data = meta || {};
	const missing = missingRequired( type, typeSlug, data );

	return (
		<PluginDocumentSettingPanel
			name="flotille-manifest-fields"
			title={ __( 'Directory fields', 'flotille-manifest' ) }
		>
			{ missing.length > 0 && (
				<Notice status="warning" isDismissible={ false }>
					{ sprintf(
						/* translators: %s: comma-separated field labels. */
						__(
							'Required before publishing: %s',
							'flotille-manifest'
						),
						missing.join( ', ' )
					) }
				</Notice>
			) }

			{ dataFormFields.length > 0 && (
				<DataForm
					data={ data }
					fields={ dataFormFields }
					form={ form }
					onChange={ ( edits ) => setMeta( { ...meta, ...edits } ) }
				/>
			) }

			{ country.map( ( field ) => {
				const key = metaKey( typeSlug, field.key );
				return (
					<CountryField
						key={ key }
						field={ field }
						countries={ countries }
						value={ data[ key ] }
						onChange={ ( next ) =>
							setMeta( { ...meta, [ key ]: next } )
						}
					/>
				);
			} ) }

			{ tag.map( ( field ) => {
				const key = metaKey( typeSlug, field.key );
				return (
					<TagField
						key={ key }
						field={ field }
						typeSlug={ typeSlug }
						value={ data[ key ] }
						onChange={ ( next ) =>
							setMeta( { ...meta, [ key ]: next } )
						}
					/>
				);
			} ) }

			{ repeatable.map( ( field ) => {
				const key = metaKey( typeSlug, field.key );
				return (
					<RepeatableField
						key={ key }
						field={ field }
						typeSlug={ typeSlug }
						value={ data[ key ] }
						onChange={ ( next ) =>
							setMeta( { ...meta, [ key ]: next } )
						}
					/>
				);
			} ) }

			{ address.map( ( field ) => {
				const key = metaKey( typeSlug, field.key );
				return (
					<AddressField
						key={ key }
						field={ field }
						value={ data[ key ] }
						onChange={ ( next ) =>
							setMeta( { ...meta, [ key ]: next } )
						}
					/>
				);
			} ) }

			{ group.map( ( field ) => {
				const key = metaKey( typeSlug, field.key );
				return (
					<GroupField
						key={ key }
						field={ field }
						typeSlug={ typeSlug }
						countries={ countries }
						value={ data[ key ] }
						onChange={ ( next ) =>
							setMeta( { ...meta, [ key ]: next } )
						}
					/>
				);
			} ) }

			{ gallery.map( ( field ) => {
				const key = metaKey( typeSlug, field.key );
				return (
					<GalleryField
						key={ key }
						field={ field }
						value={ data[ key ] }
						onChange={ ( next ) =>
							setMeta( { ...meta, [ key ]: next } )
						}
					/>
				);
			} ) }

			{ media.map( ( field ) => {
				const key = metaKey( typeSlug, field.key );
				return (
					<MediaField
						key={ key }
						field={ field }
						value={ data[ key ] }
						onChange={ ( next ) =>
							setMeta( { ...meta, [ key ]: next } )
						}
					/>
				);
			} ) }

			{ color.map( ( field ) => {
				const key = metaKey( typeSlug, field.key );
				return (
					<ColorField
						key={ key }
						field={ field }
						value={ data[ key ] }
						onChange={ ( next ) =>
							setMeta( { ...meta, [ key ]: next } )
						}
					/>
				);
			} ) }

			{ rating.map( ( field ) => {
				const key = metaKey( typeSlug, field.key );
				return (
					<RatingField
						key={ key }
						field={ field }
						value={ data[ key ] }
						onChange={ ( next ) =>
							setMeta( { ...meta, [ key ]: next } )
						}
					/>
				);
			} ) }
		</PluginDocumentSettingPanel>
	);
}

/**
 * Sidebar root.
 *
 * @return {Element|null} Panels.
 */
function DirectorySidebar() {
	const { schema, countries } = useSchema();

	const { postId, isEntry } = useSelect( ( select ) => {
		const editor = select( editorStore );
		return {
			postId: editor.getCurrentPostId(),
			isEntry: editor.getCurrentPostType() === POST_TYPE,
		};
	}, [] );

	const { typeSlug, setTypeSlug } = useEntryType();

	if ( ! isEntry ) {
		return null;
	}

	if ( ! schema ) {
		return (
			<PluginDocumentSettingPanel
				name="flotille-manifest-type"
				title={ __( 'Directory type', 'flotille-manifest' ) }
			>
				<Spinner />
			</PluginDocumentSettingPanel>
		);
	}

	return (
		<>
			<TypePanel
				schema={ schema }
				typeSlug={ typeSlug }
				setTypeSlug={ setTypeSlug }
			/>
			<FieldsPanel
				schema={ schema }
				typeSlug={ typeSlug }
				countries={ countries }
			/>
			<RelationsPanel
				schema={ schema }
				typeSlug={ typeSlug }
				postId={ postId }
				countries={ countries }
			/>
		</>
	);
}

registerPlugin( 'flotille-manifest-editor', { render: DirectorySidebar } );

// The type is chosen in the Directory type panel above (one type per entry). Core's own taxonomy panel would let editors
// add more type terms, or create stray ones by typing: hide it (in memory only, nothing is saved to preferences).
dispatch( editorStore ).removeEditorPanel(
	'taxonomy-panel-flotille_manifest_type'
);

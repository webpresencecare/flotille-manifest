/**
 * Editor UI for `flotille-manifest/list`: choose types, layout and which controls
 * to expose, with a live server-rendered preview.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	FormTokenField,
	RangeControl,
	ToggleControl,
	SelectControl,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import ServerSideRender from '@wordpress/server-side-render';
import { __, _x } from '@wordpress/i18n';

import metadata from './block.json';
import { fetchSchema } from '../../directory/shared/api';
import './style.scss';
import { grid as gridIcon } from '@wordpress/icons';

registerBlockType( metadata.name, {
	icon: gridIcon,
	edit: function Edit( { attributes, setAttributes } ) {
		const blockProps = useBlockProps();
		const [ typeSlugs, setTypeSlugs ] = useState( [] );
		const [ groups, setGroups ] = useState( [] );

		useEffect( () => {
			fetchSchema()
				.then( ( { schema } ) => {
					setTypeSlugs( Object.keys( schema.types || {} ) );
					setGroups( Object.values( schema.groups || {} ) );
				} )
				.catch( () => {
					setTypeSlugs( [] );
					setGroups( [] );
				} );
		}, [] );

		const {
			group,
			types,
			columns,
			maxEntries,
			showImage,
			showType,
			showExcerpt,
			descriptionField,
			orderby,
			order,
			enableSearch,
			enableTypeFilter,
			enableFacets,
		} = attributes;

		return (
			<div { ...blockProps }>
				<InspectorControls>
					<PanelBody title={ __( 'Query', 'flotille-manifest' ) }>
						{ groups.length > 0 && (
							<SelectControl
								__nextHasNoMarginBottom
								label={ __( 'Group', 'flotille-manifest' ) }
								help={ __(
									'Scope to one sub-directory. Overrides the type list below.',
									'flotille-manifest'
								) }
								value={ group || '' }
								options={ [
									{
										value: '',
										label: __(
											'— Any / use types —',
											'flotille-manifest'
										),
									},
									...groups.map( ( g ) => ( {
										value: g.slug,
										label: g.label,
									} ) ),
								] }
								onChange={ ( value ) =>
									setAttributes( { group: value } )
								}
							/>
						) }
						<FormTokenField
							__nextHasNoMarginBottom
							label={ __(
								'Types (empty = all)',
								'flotille-manifest'
							) }
							value={ types }
							suggestions={ typeSlugs }
							onChange={ ( value ) =>
								setAttributes( { types: value } )
							}
							disabled={ !! group }
							__experimentalExpandOnFocus
						/>
						<SelectControl
							__nextHasNoMarginBottom
							label={ __( 'Order by', 'flotille-manifest' ) }
							value={ orderby }
							options={ [
								{
									value: 'title',
									label: __( 'Title', 'flotille-manifest' ),
								},
								{
									value: 'date',
									label: __( 'Date', 'flotille-manifest' ),
								},
								{
									value: 'menu_order',
									label: __(
										'Menu order',
										'flotille-manifest'
									),
								},
							] }
							onChange={ ( value ) =>
								setAttributes( { orderby: value } )
							}
						/>
						<SelectControl
							__nextHasNoMarginBottom
							label={ _x(
								'Order',
								'sort order',
								'flotille-manifest'
							) }
							value={ order }
							options={ [
								{
									value: 'asc',
									label: __(
										'Ascending',
										'flotille-manifest'
									),
								},
								{
									value: 'desc',
									label: __(
										'Descending',
										'flotille-manifest'
									),
								},
							] }
							onChange={ ( value ) =>
								setAttributes( { order: value } )
							}
						/>
						<RangeControl
							__nextHasNoMarginBottom
							label={ __( 'Max entries', 'flotille-manifest' ) }
							value={ maxEntries }
							min={ 10 }
							max={ 500 }
							step={ 10 }
							onChange={ ( value ) =>
								setAttributes( { maxEntries: value } )
							}
						/>
					</PanelBody>
					<PanelBody
						title={ __( 'Layout', 'flotille-manifest' ) }
						initialOpen={ false }
					>
						<RangeControl
							__nextHasNoMarginBottom
							label={ __( 'Columns', 'flotille-manifest' ) }
							value={ columns }
							min={ 1 }
							max={ 6 }
							onChange={ ( value ) =>
								setAttributes( { columns: value } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Featured image',
								'flotille-manifest'
							) }
							checked={ showImage }
							onChange={ ( value ) =>
								setAttributes( { showImage: value } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Type badge', 'flotille-manifest' ) }
							checked={ showType }
							onChange={ ( value ) =>
								setAttributes( { showType: value } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Excerpt', 'flotille-manifest' ) }
							checked={ showExcerpt }
							onChange={ ( value ) =>
								setAttributes( { showExcerpt: value } )
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Description field',
								'flotille-manifest'
							) }
							help={ __(
								'A field key shown on each card instead — e.g. "bio" for people, "tagline" for companies. Looked up per entry’s own type; falls back to the excerpt above when empty here or missing on that type.',
								'flotille-manifest'
							) }
							value={ descriptionField }
							onChange={ ( value ) =>
								setAttributes( { descriptionField: value } )
							}
						/>
					</PanelBody>
					<PanelBody
						title={ __( 'Controls', 'flotille-manifest' ) }
						initialOpen={ false }
					>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Search box', 'flotille-manifest' ) }
							checked={ enableSearch }
							onChange={ ( value ) =>
								setAttributes( { enableSearch: value } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Type chips', 'flotille-manifest' ) }
							checked={ enableTypeFilter }
							onChange={ ( value ) =>
								setAttributes( { enableTypeFilter: value } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __( 'Field facets', 'flotille-manifest' ) }
							checked={ enableFacets }
							onChange={ ( value ) =>
								setAttributes( { enableFacets: value } )
							}
						/>
					</PanelBody>
				</InspectorControls>

				<ServerSideRender
					block={ metadata.name }
					attributes={ attributes }
				/>
			</div>
		);
	},
	save: () => null,
} );

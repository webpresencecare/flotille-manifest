/**
 * Editor UI for `flotille-manifest/filters`: choose the entry scope and which
 * controls to expose, with a live server-rendered preview. Pair this block
 * with a `core/query` block (the "Directory entries" variation) whose
 * `core/post-template` items are wrapped in `flotille-manifest/entry-card` —
 * that's what actually responds to these filters.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	FormTokenField,
	ToggleControl,
	SelectControl,
	Notice,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import { fetchSchema } from '../../directory/shared/api';
import './style.scss';
import { filter as filterIcon } from '@wordpress/icons';

registerBlockType( metadata.name, {
	icon: filterIcon,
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

		const { group, types, enableSearch, enableTypeFilter, enableFacets } =
			attributes;

		return (
			<div { ...blockProps }>
				<InspectorControls>
					<PanelBody title={ __( 'Query', 'flotille-manifest' ) }>
						{ groups.length > 0 && (
							<SelectControl
								__nextHasNoMarginBottom
								label={ __( 'Group', 'flotille-manifest' ) }
								help={ __(
									'Scope to one sub-directory. Overrides the type list below. Match this to the paired Query block.',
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
							help={ __(
								'Match this to the paired Query block’s own taxonomy filter.',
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

				<Notice status="info" isDismissible={ false }>
					{ __(
						'Filters a paired Query Loop (the "Directory entries" variation) whose post-template items are wrapped in a "Directory entry card" block — filtering needs that wrapper to work. The Query Loop also needs "Enhanced pagination" turned on (its own Advanced settings) for a filter change to actually re-run the query — the "Directory entries" variation enables this by default, but a hand-built Query Loop needs it switched on manually.',
						'flotille-manifest'
					) }
				</Notice>

				<ServerSideRender
					block={ metadata.name }
					attributes={ attributes }
				/>
			</div>
		);
	},
	save: () => null,
} );

/**
 * Editor UI for `flotille-manifest/list-map`: choose the entry scope + height,
 * with a live server-rendered preview.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	FormTokenField,
	RangeControl,
	SelectControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import { fetchSchema } from '../../directory/shared/api';
import './style.scss';
import { globe as globeIcon } from '@wordpress/icons';

registerBlockType( metadata.name, {
	icon: globeIcon,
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

		const { group, types, height, maxEntries } = attributes;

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
						<RangeControl
							__nextHasNoMarginBottom
							label={ __( 'Max entries', 'flotille-manifest' ) }
							help={ __(
								'Only entries with a geocoded address show a pin.',
								'flotille-manifest'
							) }
							value={ maxEntries }
							min={ 10 }
							max={ 500 }
							step={ 10 }
							onChange={ ( value ) =>
								setAttributes( { maxEntries: value } )
							}
						/>
						<RangeControl
							__nextHasNoMarginBottom
							label={ __( 'Height (px)', 'flotille-manifest' ) }
							value={ height }
							min={ 200 }
							max={ 1200 }
							step={ 20 }
							onChange={ ( value ) =>
								setAttributes( { height: value } )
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

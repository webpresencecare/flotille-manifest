/**
 * Editor UI for `flotille-manifest/repeater`: pick one of the entry type's `group`
 * fields, choose layout + which sub-fields to show, preview via server render.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	TextControl,
	RangeControl,
	ToggleControl,
	FormTokenField,
	Notice,
	Spinner,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import { fetchSchema } from '../../directory/shared/api';
import { useEntryId } from '../../directory/shared/use-entry-id';
import './style.scss';
import { table as tableIcon } from '@wordpress/icons';

/**
 * Every `group` field across every type, as `{ key, label, subfields }`.
 *
 * @param {Object} schema Loaded schema.
 * @return {Object[]} Group fields.
 */
function groupFields( schema ) {
	const out = [];
	Object.values( schema?.types || {} ).forEach( ( type ) => {
		( type.fields || [] ).forEach( ( f ) => {
			if (
				f.type === 'group' &&
				! out.some( ( g ) => g.key === f.key )
			) {
				out.push( f );
			}
		} );
	} );
	return out;
}

registerBlockType( metadata.name, {
	icon: tableIcon,
	edit: function Edit( { attributes, setAttributes, context } ) {
		const blockProps = useBlockProps();
		const [ schema, setSchema ] = useState( null );

		useEffect( () => {
			fetchSchema()
				.then( ( { schema: s } ) => setSchema( s ) )
				.catch( () => setSchema( { types: {} } ) );
		}, [] );

		const postId = useEntryId( context?.postId );
		const {
			field,
			columns,
			layout,
			showHeader,
			showLabels,
			headingText,
			headingLevel,
		} = attributes;

		const groups = groupFields( schema || {} );
		const current = groups.find( ( g ) => g.key === field );
		const subOptions = ( current?.subfields || [] ).map( ( s ) => s.key );

		return (
			<div { ...blockProps }>
				<InspectorControls>
					<PanelBody
						title={ __( 'Group field', 'flotille-manifest' ) }
					>
						{ ! schema && <Spinner /> }
						{ schema && groups.length === 0 && (
							<Notice status="warning" isDismissible={ false }>
								{ __(
									'No group fields defined. Add one under Flotille Manifest → Types & Fields.',
									'flotille-manifest'
								) }
							</Notice>
						) }
						{ schema && groups.length > 0 && (
							<>
								<SelectControl
									__nextHasNoMarginBottom
									label={ __( 'Field', 'flotille-manifest' ) }
									value={ field }
									options={ [
										{
											value: '',
											label: __(
												'— Select a group field —',
												'flotille-manifest'
											),
										},
										...groups.map( ( g ) => ( {
											value: g.key,
											label: g.label,
										} ) ),
									] }
									onChange={ ( value ) =>
										setAttributes( { field: value } )
									}
								/>
								{ current && (
									<FormTokenField
										__nextHasNoMarginBottom
										label={ __(
											'Columns (leave empty for all)',
											'flotille-manifest'
										) }
										value={ columns }
										suggestions={ subOptions }
										onChange={ ( value ) =>
											setAttributes( { columns: value } )
										}
										__experimentalExpandOnFocus
										__experimentalShowHowTo={ false }
									/>
								) }
							</>
						) }
					</PanelBody>

					<PanelBody
						title={ __( 'Display', 'flotille-manifest' ) }
						initialOpen={ false }
					>
						<SelectControl
							__nextHasNoMarginBottom
							label={ __( 'Layout', 'flotille-manifest' ) }
							value={ layout }
							options={ [
								{
									value: 'table',
									label: __( 'Table', 'flotille-manifest' ),
								},
								{
									value: 'list',
									label: __( 'List', 'flotille-manifest' ),
								},
							] }
							onChange={ ( value ) =>
								setAttributes( { layout: value } )
							}
						/>
						{ layout === 'table' && (
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Show header row',
									'flotille-manifest'
								) }
								checked={ showHeader }
								onChange={ ( value ) =>
									setAttributes( { showHeader: value } )
								}
							/>
						) }
						{ layout === 'list' && (
							<ToggleControl
								__nextHasNoMarginBottom
								label={ __(
									'Show sub-field labels',
									'flotille-manifest'
								) }
								checked={ showLabels }
								onChange={ ( value ) =>
									setAttributes( { showLabels: value } )
								}
							/>
						) }
						<TextControl
							__nextHasNoMarginBottom
							label={ __( 'Heading', 'flotille-manifest' ) }
							value={ headingText }
							help={ __(
								'Leave empty to use the field label.',
								'flotille-manifest'
							) }
							onChange={ ( value ) =>
								setAttributes( { headingText: value } )
							}
						/>
						<RangeControl
							__nextHasNoMarginBottom
							label={ __( 'Heading level', 'flotille-manifest' ) }
							min={ 2 }
							max={ 6 }
							value={ headingLevel }
							onChange={ ( value ) =>
								setAttributes( { headingLevel: value } )
							}
						/>
					</PanelBody>
				</InspectorControls>

				{ field ? (
					<ServerSideRender
						block={ metadata.name }
						attributes={ attributes }
						urlQueryArgs={ postId ? { post_id: postId } : {} }
					/>
				) : (
					<p>
						{ __(
							'Pick a group field in the block settings.',
							'flotille-manifest'
						) }
					</p>
				) }
			</div>
		);
	},
	save() {
		return null;
	},
} );

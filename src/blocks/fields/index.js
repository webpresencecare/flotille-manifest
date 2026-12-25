/**
 * Editor UI for `flotille-manifest/fields`: choose which fields to show and how
 * many columns, with a live server-rendered preview.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	FormTokenField,
	ToggleControl,
	RangeControl,
	Notice,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import { useEntryId } from '../../directory/shared/use-entry-id';
import './style.scss';
import { listView as listViewIcon } from '@wordpress/icons';

registerBlockType( metadata.name, {
	icon: listViewIcon,
	edit: function Edit( { attributes, setAttributes, context } ) {
		const blockProps = useBlockProps();
		const { include, exclude, hideEmpty, columns } = attributes;

		const postId = useEntryId( context?.postId );

		return (
			<div { ...blockProps }>
				<InspectorControls>
					<PanelBody title={ __( 'Fields', 'flotille-manifest' ) }>
						<FormTokenField
							__nextHasNoMarginBottom
							label={ __(
								'Only these keys',
								'flotille-manifest'
							) }
							value={ include }
							onChange={ ( value ) =>
								setAttributes( { include: value } )
							}
							__experimentalExpandOnFocus
						/>
						<FormTokenField
							__nextHasNoMarginBottom
							label={ __(
								'Hide these keys',
								'flotille-manifest'
							) }
							value={ exclude }
							onChange={ ( value ) =>
								setAttributes( { exclude: value } )
							}
							__experimentalExpandOnFocus
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Hide empty fields',
								'flotille-manifest'
							) }
							checked={ hideEmpty }
							onChange={ ( value ) =>
								setAttributes( { hideEmpty: value } )
							}
						/>
						<RangeControl
							__nextHasNoMarginBottom
							label={ __( 'Columns', 'flotille-manifest' ) }
							value={ columns }
							min={ 1 }
							max={ 4 }
							onChange={ ( value ) =>
								setAttributes( { columns: value } )
							}
						/>
					</PanelBody>
				</InspectorControls>

				{ postId ? (
					<ServerSideRender
						block={ metadata.name }
						attributes={ attributes }
						urlQueryArgs={ { post_id: postId } }
					/>
				) : (
					<Notice status="info" isDismissible={ false }>
						{ __(
							'Add this inside a directory entry to see its fields.',
							'flotille-manifest'
						) }
					</Notice>
				) }
			</div>
		);
	},
	save: () => null,
} );

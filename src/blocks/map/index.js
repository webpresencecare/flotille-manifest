/**
 * Editor UI for `flotille-manifest/map`.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	RangeControl,
	ToggleControl,
	Notice,
} from '@wordpress/components';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import { useEntryId } from '../../directory/shared/use-entry-id';
import './style.scss';
import { mapMarker as mapMarkerIcon } from '@wordpress/icons';

registerBlockType( metadata.name, {
	icon: mapMarkerIcon,
	edit: function Edit( { attributes, setAttributes, context } ) {
		const blockProps = useBlockProps();
		const { fieldKey, height, zoom, showLink } = attributes;

		const postId = useEntryId( context?.postId );

		return (
			<div { ...blockProps }>
				<InspectorControls>
					<PanelBody title={ __( 'Map', 'flotille-manifest' ) }>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Address field key',
								'flotille-manifest'
							) }
							help={ __(
								'Leave empty to use the type’s first address field.',
								'flotille-manifest'
							) }
							value={ fieldKey }
							onChange={ ( value ) =>
								setAttributes( { fieldKey: value } )
							}
						/>
						<RangeControl
							__nextHasNoMarginBottom
							label={ __( 'Height (px)', 'flotille-manifest' ) }
							value={ height }
							min={ 120 }
							max={ 900 }
							step={ 20 }
							onChange={ ( value ) =>
								setAttributes( { height: value } )
							}
						/>
						<RangeControl
							__nextHasNoMarginBottom
							label={ __( 'Zoom', 'flotille-manifest' ) }
							value={ zoom }
							min={ 3 }
							max={ 19 }
							onChange={ ( value ) =>
								setAttributes( { zoom: value } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'“View larger map” link',
								'flotille-manifest'
							) }
							checked={ showLink }
							onChange={ ( value ) =>
								setAttributes( { showLink: value } )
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
							'Add this inside a directory entry with an address to see the map.',
							'flotille-manifest'
						) }
					</Notice>
				) }
			</div>
		);
	},
	save: () => null,
} );

/**
 * Editor UI for `flotille-manifest/claim`. The block is server-rendered and
 * context-dependent, so the editor shows a static preview plus label controls.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './style.scss';
import { key as keyIcon } from '@wordpress/icons';

registerBlockType( metadata.name, {
	icon: keyIcon,
	edit: function Edit( { attributes, setAttributes } ) {
		const { claimLabel, headingText } = attributes;
		const blockProps = useBlockProps( {
			className: 'flotille-manifest-claim',
		} );

		return (
			<>
				<InspectorControls>
					<PanelBody
						title={ __( 'Claim block', 'flotille-manifest' ) }
					>
						<TextControl
							__nextHasNoMarginBottom
							label={ __( 'Heading', 'flotille-manifest' ) }
							value={ headingText }
							onChange={ ( value ) =>
								setAttributes( { headingText: value } )
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							label={ __( 'Button label', 'flotille-manifest' ) }
							placeholder={ __(
								'Claim this listing',
								'flotille-manifest'
							) }
							value={ claimLabel }
							onChange={ ( value ) =>
								setAttributes( { claimLabel: value } )
							}
						/>
					</PanelBody>
				</InspectorControls>

				<div { ...blockProps }>
					{ headingText && (
						<p className="flotille-manifest-claim__heading">
							{ headingText }
						</p>
					) }
					<button
						type="button"
						className="flotille-manifest-claim__btn is-primary"
						disabled
					>
						{ claimLabel ||
							__( 'Claim this listing', 'flotille-manifest' ) }
					</button>
					<p className="flotille-manifest-claim__note">
						{ __(
							'Shown to signed-in visitors on claimable entries only.',
							'flotille-manifest'
						) }
					</p>
				</div>
			</>
		);
	},
	save() {
		return null;
	},
} );

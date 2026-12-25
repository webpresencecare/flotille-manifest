/**
 * Editor UI for `flotille-manifest/join`. The block is server-rendered and depends on who views it, so the editor
 * shows a static preview plus the heading and button label.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import { PanelBody, TextControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { people as peopleIcon } from '@wordpress/icons';

import metadata from './block.json';
import './style.scss';

registerBlockType( metadata.name, {
	icon: peopleIcon,
	edit: function Edit( { attributes, setAttributes } ) {
		const { headingText, joinLabel } = attributes;
		const blockProps = useBlockProps( {
			className: 'flotille-manifest-join',
		} );

		return (
			<>
				<InspectorControls>
					<PanelBody
						title={ __( 'Join block', 'flotille-manifest' ) }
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
								'Ask to join',
								'flotille-manifest'
							) }
							value={ joinLabel }
							onChange={ ( value ) =>
								setAttributes( { joinLabel: value } )
							}
						/>
					</PanelBody>
				</InspectorControls>

				<div { ...blockProps }>
					{ headingText && (
						<p className="flotille-manifest-join__heading">
							{ headingText }
						</p>
					) }
					<button
						type="button"
						className="flotille-manifest-join__btn is-primary"
						disabled
					>
						{ joinLabel ||
							__( 'Ask to join', 'flotille-manifest' ) }
					</button>
					<p className="flotille-manifest-join__note">
						{ __(
							'Visitors see "Sign in" and "Register"; signed-in people ask to join; members get links to add their entry and to their entries.',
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

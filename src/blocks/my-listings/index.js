/**
 * Editor UI for `flotille-manifest/my-listings`. Server-rendered and user-scoped,
 * so the editor shows a static preview plus a couple of options.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	TextControl,
	RangeControl,
	ToggleControl,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './style.scss';
import { postAuthor as postAuthorIcon } from '@wordpress/icons';

registerBlockType( metadata.name, {
	icon: postAuthorIcon,
	edit: function Edit( { attributes, setAttributes } ) {
		const { headingText, headingLevel, showPendingClaims, emptyText } =
			attributes;
		const blockProps = useBlockProps( {
			className: 'flotille-manifest-my-listings',
		} );

		return (
			<>
				<InspectorControls>
					<PanelBody
						title={ __( 'My listings', 'flotille-manifest' ) }
					>
						<TextControl
							__nextHasNoMarginBottom
							label={ __( 'Heading', 'flotille-manifest' ) }
							placeholder={ __(
								'Listings you manage',
								'flotille-manifest'
							) }
							value={ headingText }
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
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Show claims awaiting review',
								'flotille-manifest'
							) }
							checked={ !! showPendingClaims }
							onChange={ ( value ) =>
								setAttributes( { showPendingClaims: value } )
							}
						/>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Text when there are none',
								'flotille-manifest'
							) }
							value={ emptyText }
							onChange={ ( value ) =>
								setAttributes( { emptyText: value } )
							}
						/>
					</PanelBody>
				</InspectorControls>

				<div { ...blockProps }>
					<p className="flotille-manifest-my-listings__heading">
						{ headingText ||
							__( 'Listings you manage', 'flotille-manifest' ) }
					</p>
					<ul className="flotille-manifest-my-listings__list">
						<li className="flotille-manifest-my-listings__item">
							<span className="flotille-manifest-my-listings__title">
								{ __( 'Example listing', 'flotille-manifest' ) }
							</span>
							<span className="flotille-manifest-my-listings__status is-publish">
								{ __( 'publish', 'flotille-manifest' ) }
							</span>
							<span className="flotille-manifest-my-listings__edit">
								{ __( 'Edit', 'flotille-manifest' ) }
							</span>
						</li>
					</ul>
					<p className="flotille-manifest-my-listings__note">
						{ __(
							'Shown to a signed-in member: the listings they own, plus pending claims.',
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

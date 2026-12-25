/**
 * Editor UI for the `flotille-manifest/related` block: pick a relationship (and
 * optionally force a direction), then preview the linked entries via server
 * render.
 */

import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps, InspectorControls } from '@wordpress/block-editor';
import {
	PanelBody,
	SelectControl,
	TextControl,
	RangeControl,
	ToggleControl,
	Notice,
	Spinner,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import ServerSideRender from '@wordpress/server-side-render';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import { fetchSchema, isSymmetric } from '../../directory/shared/api';
import { useEntryId } from '../../directory/shared/use-entry-id';
import './style.scss';
import { connection as connectionIcon } from '@wordpress/icons';

registerBlockType( metadata.name, {
	icon: connectionIcon,
	edit: function Edit( { attributes, setAttributes, context } ) {
		const blockProps = useBlockProps();
		const [ schema, setSchema ] = useState( null );

		useEffect( () => {
			fetchSchema()
				.then( ( { schema: s } ) => setSchema( s ) )
				.catch( () => setSchema( { types: {}, relations: [] } ) );
		}, [] );

		const postId = useEntryId( context?.postId );

		const {
			relationKey,
			direction,
			headingText,
			headingLevel,
			showImage,
			columns,
			steps,
			maxEntries,
		} = attributes;

		// Steps only mean something where one list follows links both ways.
		const canStep =
			direction === 'auto' &&
			( schema?.relations || [] ).some(
				( r ) =>
					( ! relationKey || r.key === relationKey ) &&
					isSymmetric( r )
			);

		const relationOptions = [
			{
				value: '',
				label: __(
					'All relationships for this entry',
					'flotille-manifest'
				),
			},
			...( schema?.relations || [] ).map( ( r ) => ( {
				value: r.key,
				label: `${ r.key } (${ r.from } → ${ r.to })`,
			} ) ),
		];

		return (
			<div { ...blockProps }>
				<InspectorControls>
					<PanelBody
						title={ __( 'Relationship', 'flotille-manifest' ) }
					>
						{ ! schema && <Spinner /> }
						{ schema && ( schema.relations || [] ).length === 0 && (
							<Notice status="warning" isDismissible={ false }>
								{ __(
									'No relationships defined. Add one under Flotille Manifest → Types & Fields.',
									'flotille-manifest'
								) }
							</Notice>
						) }
						{ schema && ( schema.relations || [] ).length > 0 && (
							<>
								<SelectControl
									__nextHasNoMarginBottom
									label={ __(
										'Relationship',
										'flotille-manifest'
									) }
									value={ relationKey }
									options={ relationOptions }
									onChange={ ( value ) =>
										setAttributes( { relationKey: value } )
									}
								/>
								<SelectControl
									__nextHasNoMarginBottom
									label={ __(
										'Direction',
										'flotille-manifest'
									) }
									value={ direction }
									help={ __(
										'Auto follows the relationship from whichever end this entry sits on.',
										'flotille-manifest'
									) }
									options={ [
										{
											value: 'auto',
											label: __(
												'Auto',
												'flotille-manifest'
											),
										},
										{
											value: 'to',
											label: __(
												'Forward (to)',
												'flotille-manifest'
											),
										},
										{
											value: 'from',
											label: __(
												'Reverse (from)',
												'flotille-manifest'
											),
										},
									] }
									onChange={ ( value ) =>
										setAttributes( { direction: value } )
									}
								/>
								{ canStep && (
									<SelectControl
										__nextHasNoMarginBottom
										label={ __(
											'Steps',
											'flotille-manifest'
										) }
										value={ String( steps ) }
										help={ __(
											'How far to follow a relationship that links a type to itself under one label. Other relationships always show linked entries only.',
											'flotille-manifest'
										) }
										options={ [
											{
												value: '1',
												label: __(
													'1: linked entries',
													'flotille-manifest'
												),
											},
											{
												value: '2',
												label: __(
													'2: and the entries linked to those',
													'flotille-manifest'
												),
											},
											{
												value: '3',
												label: __(
													'3: and one step further',
													'flotille-manifest'
												),
											},
										] }
										onChange={ ( value ) =>
											setAttributes( {
												steps: Number( value ),
											} )
										}
									/>
								) }
								{ canStep && steps > 1 && (
									<RangeControl
										__nextHasNoMarginBottom
										label={ __(
											'Maximum number of entries',
											'flotille-manifest'
										) }
										help={ __(
											'The nearest entries come first; the furthest are left out.',
											'flotille-manifest'
										) }
										value={ maxEntries }
										min={ 1 }
										max={ 200 }
										onChange={ ( value ) =>
											setAttributes( {
												maxEntries: value,
											} )
										}
									/>
								) }
							</>
						) }
					</PanelBody>
					<PanelBody
						title={ __( 'Display', 'flotille-manifest' ) }
						initialOpen={ false }
					>
						<TextControl
							__nextHasNoMarginBottom
							label={ __( 'Heading', 'flotille-manifest' ) }
							value={ headingText }
							help={ __(
								'Leave empty to use the relationship label.',
								'flotille-manifest'
							) }
							onChange={ ( value ) =>
								setAttributes( { headingText: value } )
							}
						/>
						<RangeControl
							__nextHasNoMarginBottom
							label={ __( 'Heading level', 'flotille-manifest' ) }
							value={ headingLevel }
							min={ 2 }
							max={ 6 }
							onChange={ ( value ) =>
								setAttributes( { headingLevel: value } )
							}
						/>
						<ToggleControl
							__nextHasNoMarginBottom
							label={ __(
								'Show featured image',
								'flotille-manifest'
							) }
							checked={ showImage }
							onChange={ ( value ) =>
								setAttributes( { showImage: value } )
							}
						/>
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
							'Add this inside a directory entry to preview its links.',
							'flotille-manifest'
						) }
					</Notice>
				) }
			</div>
		);
	},
	save: () => null,
} );

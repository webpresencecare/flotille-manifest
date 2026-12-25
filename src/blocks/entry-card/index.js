/**
 * Editor UI for `flotille-manifest/entry-card` — a thin wrapper, real editable
 * `InnerBlocks` (not a server-rendered preview): compose the card itself
 * from any blocks (a title, an image, a `flotille-manifest/field` bound to a
 * schema field…), same as building a `core/post-template` item by hand.
 */

import { registerBlockType } from '@wordpress/blocks';
import {
	useBlockProps,
	useInnerBlocksProps,
	InspectorControls,
} from '@wordpress/block-editor';
import { Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

import metadata from './block.json';
import './style.scss';
import { page as pageIcon } from '@wordpress/icons';

const TEMPLATE = [
	[ 'core/post-featured-image', { isLink: true, aspectRatio: '4/3' } ],
	[ 'core/post-title', { isLink: true, level: 3 } ],
	[ 'flotille-manifest/fields', { columns: 1 } ],
];

registerBlockType( metadata.name, {
	icon: pageIcon,
	edit: function Edit( { context } ) {
		const blockProps = useBlockProps();
		const innerBlocksProps = useInnerBlocksProps( blockProps, {
			template: TEMPLATE,
		} );

		return (
			<>
				<InspectorControls>
					{ ! context?.postId && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'Place this inside a Query Loop\'s post template (the "Directory entries" variation) — outside one it has no entry to show.',
								'flotille-manifest'
							) }
						</Notice>
					) }
				</InspectorControls>
				<div { ...innerBlocksProps } />
			</>
		);
	},
	// A dynamic block (render.php) that ALSO has real InnerBlocks needs
	// save() to serialize those children into post_content — render.php
	// then receives them, already rendered, as $content. Returning null
	// here (correct for an attributes-only dynamic block, e.g. every other
	// block in this plugin) would silently drop whatever's composed inside.
	save: () => {
		const blockProps = useBlockProps.save();
		const innerBlocksProps = useInnerBlocksProps.save( blockProps );
		return <div { ...innerBlocksProps } />;
	},
} );

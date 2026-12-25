/**
 * The Pixel Wall block in the editor: a placeholder (the wall itself is
 * rendered on the front end) and room for one Sponsor list, which becomes the
 * wall's List view.
 */
import './style.scss';
import { registerBlockType } from '@wordpress/blocks';
import {
	InnerBlocks,
	store as blockEditorStore,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import { useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import { blockTable as blockTableIcon } from '@wordpress/icons';

const placeholderStyle = {
	border: '1px dashed #c3c4c7',
	borderRadius: '4px',
	padding: '24px',
	textAlign: 'center',
	background: '#f6f7f7',
	color: '#50575e',
};

function Edit( { clientId } ) {
	const hasList = useSelect(
		( select ) => select( blockEditorStore ).getBlockCount( clientId ) > 0,
		[ clientId ]
	);
	const blockProps = useBlockProps();
	const innerProps = useInnerBlocksProps(
		{ className: 'flotille-manifest-wall-editor__list' },
		{
			allowedBlocks: [ 'flotille-manifest/pixel-wall-sponsors' ],
			renderAppender: hasList ? false : InnerBlocks.ButtonBlockAppender,
		}
	);

	return (
		<div { ...blockProps }>
			<div style={ placeholderStyle }>
				<strong style={ { display: 'block', fontSize: '15px' } }>
					{ __( 'Pixel Wall', 'flotille-manifest' ) }
				</strong>
				<p style={ { margin: '6px 0 0' } }>
					{ __(
						'Sponsor logos, the drag-to-select grid and the request form render here on the front end. Configure the wall under Flotille Manifest → Settings (Pixel Wall tab).',
						'flotille-manifest'
					) }
				</p>
				<p style={ { margin: '6px 0 0' } }>
					{ hasList
						? __(
								'Below: the wall’s List view. Visitors switch to it with the List tab.',
								'flotille-manifest'
							)
						: __(
								'Add a Pixel Wall Sponsor List block below to give the wall a List view.',
								'flotille-manifest'
							) }
				</p>
			</div>
			<div { ...innerProps } />
		</div>
	);
}

registerBlockType( 'flotille-manifest/pixel-wall', {
	icon: blockTableIcon,
	edit: Edit,
	save: () => <InnerBlocks.Content />,
	variations: [
		{
			name: 'with-list',
			title: __( 'Pixel Wall', 'flotille-manifest' ),
			isDefault: true,
			scope: [ 'inserter' ],
			innerBlocks: [ [ 'flotille-manifest/pixel-wall-sponsors', {} ] ],
		},
	],
} );

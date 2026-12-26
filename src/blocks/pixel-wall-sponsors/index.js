/**
 * Editor side of the sponsor list blocks.
 *
 * The Sponsor list fetches a preview of the live sponsors (same order and
 * groups as the front end, from flotille-manifest/v1/sponsors) and passes the
 * first group down as block context; the Sponsor template shows one editable
 * card and read-only previews of the others, like core's Post Template.
 */
import { registerBlockType } from '@wordpress/blocks';
import {
	BlockContextProvider,
	BlockControls,
	HeadingLevelDropdown,
	InnerBlocks,
	InspectorControls,
	store as blockEditorStore,
	useBlockProps,
	useInnerBlocksProps,
	// Core gap (7.2): no stable name yet; core's Post Template and Date blocks use these two the same way.
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalUseBlockPreview as useBlockPreview,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalDateFormatPicker as DateFormatPicker,
} from '@wordpress/block-editor';
import {
	Button,
	PanelBody,
	RangeControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { dateI18n, getSettings as getDateSettings } from '@wordpress/date';
import { memo, useMemo, useState } from '@wordpress/element';
import { __, _x } from '@wordpress/i18n';

import { STORE } from './store';
import './style.scss';
import {
	category as categoryIcon,
	close as closeIcon,
	heading as headingIcon,
	image as imageIcon,
	layout as layoutIcon,
	postDate as postDateIcon,
	postList as postListIcon,
	tag as tagIcon,
	title as titleIcon,
} from '@wordpress/icons';

const CTX = 'flotille-manifest/wallSponsorGroup';
const POST_TYPE = 'flotille_mani_spot';
const KEYS = [ 'name', 'date', 'category', 'price' ];
const MAX_LEVELS = 4;
const PREVIEW_MAX = 12;

/**
 * Same cleaning as Sponsor_List::levels().
 *
 * @param {Array} orderBy The orderBy attribute.
 * @return {Array} Up to four { key, dir } levels, never empty.
 */
function cleanLevels( orderBy ) {
	const out = [];
	const seen = {};
	( Array.isArray( orderBy ) ? orderBy : [] ).forEach( ( l ) => {
		if (
			! l ||
			! KEYS.includes( l.key ) ||
			seen[ l.key ] ||
			out.length >= MAX_LEVELS
		) {
			return;
		}
		seen[ l.key ] = true;
		out.push( { key: l.key, dir: 'desc' === l.dir ? 'desc' : 'asc' } );
	} );
	return out.length ? out : [ { key: 'name', dir: 'asc' } ];
}

function keyLabels() {
	return {
		name: __( 'Name', 'flotille-manifest' ),
		date: __( 'Date added', 'flotille-manifest' ),
		category: __( 'Category', 'flotille-manifest' ),
		price: __( 'Price paid', 'flotille-manifest' ),
	};
}

function useSponsor( context ) {
	const id = context && context.postId;
	return useSelect(
		( select ) => ( id ? select( STORE ).getSponsor( id ) : undefined ),
		[ id ]
	);
}

/**
 * Placeholder text, shown dimmed.
 *
 * @param {Object} props          Component props.
 * @param {string} props.children The text.
 */
function Dim( { children } ) {
	return (
		<span className="flotille-manifest-wall-sponsors__placeholder">
			{ children }
		</span>
	);
}

function noLink( event ) {
	event.preventDefault();
}

/* ---- Default design (the old built-in list card) ---- */

const CARD = [
	[
		'core/group',
		{
			className: 'flotille-manifest-wall-sponsor-card',
			layout: {
				type: 'flex',
				flexWrap: 'nowrap',
				verticalAlignment: 'center',
			},
			style: { spacing: { blockGap: '12px' } },
		},
		[
			[ 'flotille-manifest/pixel-wall-sponsor-logo', {} ],
			[
				'core/group',
				{
					layout: { type: 'flex', orientation: 'vertical' },
					style: { spacing: { blockGap: '0' } },
				},
				[
					[
						'flotille-manifest/pixel-wall-sponsor-name',
						{ style: { typography: { fontWeight: '600' } } },
					],
					[
						'flotille-manifest/pixel-wall-sponsor-categories',
						{ fontSize: 'small' },
					],
				],
			],
		],
	],
];

const LIST = [
	[ 'flotille-manifest/pixel-wall-sponsor-group-title', {} ],
	[ 'flotille-manifest/pixel-wall-sponsor-template', {}, CARD ],
];

/* ---- Sponsor list ---- */

function OrderPanel( { levels, onChange } ) {
	const labels = keyLabels();

	const update = ( i, patch ) =>
		onChange(
			levels.map( ( l, j ) => ( i === j ? { ...l, ...patch } : l ) )
		);
	const remove = ( i ) => onChange( levels.filter( ( l, j ) => i !== j ) );
	const unused = KEYS.filter(
		( k ) => ! levels.some( ( l ) => l.key === k )
	);

	return (
		<PanelBody title={ _x( 'Order', 'sort order', 'flotille-manifest' ) }>
			{ levels.map( ( l, i ) => (
				<div
					key={ l.key }
					style={ {
						display: 'grid',
						gridTemplateColumns: '1fr 1fr auto',
						gap: '8px',
						alignItems: 'start',
						marginBottom: '12px',
					} }
				>
					<SelectControl
						label={
							0 === i
								? __( 'Order by', 'flotille-manifest' )
								: __( 'Then by', 'flotille-manifest' )
						}
						value={ l.key }
						options={ KEYS.filter(
							( k ) => k === l.key || unused.includes( k )
						).map( ( k ) => ( { value: k, label: labels[ k ] } ) ) }
						onChange={ ( v ) => update( i, { key: v } ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					<SelectControl
						label={ __( 'Direction', 'flotille-manifest' ) }
						value={ l.dir }
						options={ [
							{
								value: 'asc',
								label: __( 'Ascending', 'flotille-manifest' ),
							},
							{
								value: 'desc',
								label: __( 'Descending', 'flotille-manifest' ),
							},
						] }
						onChange={ ( v ) => update( i, { dir: v } ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
					{ levels.length > 1 && (
						<Button
							icon={ closeIcon }
							label={ __(
								'Remove this sort level',
								'flotille-manifest'
							) }
							onClick={ () => remove( i ) }
							size="compact"
							style={ { marginTop: '24px' } }
						/>
					) }
				</div>
			) ) }
			{ levels.length < MAX_LEVELS && (
				<Button
					variant="secondary"
					onClick={ () =>
						onChange( [
							...levels,
							{ key: unused[ 0 ], dir: 'asc' },
						] )
					}
				>
					{ __( 'Add a sort level', 'flotille-manifest' ) }
				</Button>
			) }
			<p className="components-base-control__help">
				{ __(
					'Ascending = A to Z, oldest first, lowest price first. Sponsors without a value (no category, no price paid) always come last; equal values end in name order.',
					'flotille-manifest'
				) }
			</p>
		</PanelBody>
	);
}

function ListEdit( { attributes, setAttributes } ) {
	const levels = cleanLevels( attributes.orderBy );
	const grouped = !! attributes.groupByCategory;
	const key = JSON.stringify( {
		order: levels.map( ( l ) => l.key + ':' + l.dir ).join( ',' ),
		group: grouped,
	} );
	const groups = useSelect(
		( select ) => select( STORE ).getPreview( key ),
		[ key ]
	);

	// The first group drives the preview; placeholders while loading or
	// while there is no live sponsor yet.
	const group =
		groups && groups.length
			? groups[ 0 ]
			: {
					id: grouped ? -2 : -1,
					name: '',
					items: [ 0 ],
					placeholder: true,
				};
	const groupJson = JSON.stringify( group );
	const contextValue = useMemo(
		() => ( { [ CTX ]: JSON.parse( groupJson ) } ),
		[ groupJson ]
	);

	const blockProps = useBlockProps();
	const innerProps = useInnerBlocksProps( blockProps, {
		template: LIST,
		templateInsertUpdatesSelection: false,
	} );

	return (
		<>
			<InspectorControls>
				<OrderPanel
					levels={ levels }
					onChange={ ( v ) => setAttributes( { orderBy: v } ) }
				/>
				<PanelBody title={ __( 'Groups', 'flotille-manifest' ) }>
					<ToggleControl
						label={ __( 'Group by category', 'flotille-manifest' ) }
						help={ __(
							'One section per category, with the category name as its title. A sponsor in several categories appears in each; sponsors without a category come last. Everything inside this block repeats for each category; the editor shows the first one.',
							'flotille-manifest'
						) }
						checked={ grouped }
						onChange={ ( v ) =>
							setAttributes( { groupByCategory: v } )
						}
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>
			{ groups && ! groups.length && (
				<p className="flotille-manifest-wall-sponsors__notice">
					{ __(
						'No live sponsor yet: the cards below show sample text. Published placements appear here.',
						'flotille-manifest'
					) }
				</p>
			) }
			<BlockContextProvider value={ contextValue }>
				<div { ...innerProps } />
			</BlockContextProvider>
		</>
	);
}

/* ---- Sponsor template ---- */

function CardInner() {
	const innerProps = useInnerBlocksProps(
		{ className: 'flotille-manifest-wall-sponsor' },
		{
			template: CARD,
			templateInsertUpdatesSelection: false,
			__unstableDisableLayoutClassNames: true,
		}
	);
	return <li { ...innerProps } />;
}

const CardPreview = memo( function CardPreviewItem( {
	blocks,
	id,
	setActive,
	isHidden,
} ) {
	const previewProps = useBlockPreview( {
		blocks,
		props: { className: 'flotille-manifest-wall-sponsor' },
	} );
	const activate = () => setActive( id );
	return (
		<li
			{ ...previewProps }
			tabIndex={ 0 }
			// eslint-disable-next-line jsx-a11y/no-noninteractive-element-to-interactive-role -- same pattern as core's Post Template.
			role="button"
			onClick={ activate }
			onKeyPress={ activate }
			style={ { display: isHidden ? 'none' : undefined } }
		/>
	);
} );

function TemplateEdit( { clientId, context, __unstableLayoutClassNames } ) {
	const group = context[ CTX ] || { id: -1, items: [ 0 ] };
	const ids = (
		group.items && group.items.length ? group.items : [ 0 ]
	).slice( 0, PREVIEW_MAX );
	const [ chosenId, setChosenId ] = useState();
	const activeId = ids.includes( chosenId ) ? chosenId : ids[ 0 ];
	const blocks = useSelect(
		( select ) => select( blockEditorStore ).getBlocks( clientId ),
		[ clientId ]
	);
	const idList = ids.join( ',' );
	const contexts = useMemo(
		() =>
			idList
				.split( ',' )
				.map( Number )
				.map( ( id ) => ( { postId: id, postType: POST_TYPE } ) ),
		[ idList ]
	);
	const blockProps = useBlockProps( {
		className: __unstableLayoutClassNames,
	} );

	return (
		<ul { ...blockProps }>
			{ contexts.map( ( c ) => (
				<BlockContextProvider key={ c.postId } value={ c }>
					{ c.postId === activeId ? <CardInner /> : null }
					<CardPreview
						blocks={ blocks }
						id={ c.postId }
						setActive={ setChosenId }
						isHidden={ c.postId === activeId }
					/>
				</BlockContextProvider>
			) ) }
		</ul>
	);
}

/* ---- Group title ---- */

function GroupTitleEdit( { attributes, setAttributes, context } ) {
	const group = context[ CTX ];
	const level = Math.max( 1, Math.min( 6, attributes.level || 3 ) );
	const Tag = 'h' + level;
	const blockProps = useBlockProps();
	let text;
	if ( ! group || group.id < 0 ) {
		text = (
			<Dim>
				{ -1 === ( group && group.id )
					? __(
							'Category name (shown only when the list is grouped by category)',
							'flotille-manifest'
						)
					: __( 'Category name', 'flotille-manifest' ) }
			</Dim>
		);
	} else if ( 0 === group.id ) {
		text =
			attributes.otherLabel ||
			__( 'Other sponsors', 'flotille-manifest' );
	} else {
		text = group.name;
	}
	return (
		<>
			<BlockControls group="block">
				<HeadingLevelDropdown
					value={ level }
					onChange={ ( v ) => setAttributes( { level: v } ) }
				/>
			</BlockControls>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'flotille-manifest' ) }>
					<TextControl
						label={ __(
							'Title of the group without a category',
							'flotille-manifest'
						) }
						placeholder={ __(
							'Other sponsors',
							'flotille-manifest'
						) }
						value={ attributes.otherLabel }
						onChange={ ( v ) => setAttributes( { otherLabel: v } ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>
			<Tag { ...blockProps }>{ text }</Tag>
		</>
	);
}

/* ---- Card blocks ---- */

function LinkToggle( { checked, onChange, children } ) {
	return (
		<InspectorControls>
			<PanelBody title={ __( 'Settings', 'flotille-manifest' ) }>
				<ToggleControl
					label={ __(
						'Link to the sponsor’s website',
						'flotille-manifest'
					) }
					checked={ !! checked }
					onChange={ onChange }
					__nextHasNoMarginBottom
				/>
				{ children }
			</PanelBody>
		</InspectorControls>
	);
}

function LogoEdit( { attributes, setAttributes, context } ) {
	const sponsor = useSponsor( context );
	const blockProps = useBlockProps( {
		style: {
			width: attributes.width + 'px',
			height: attributes.height + 'px',
		},
	} );
	return (
		<>
			<LinkToggle
				checked={ attributes.isLink }
				onChange={ ( v ) => setAttributes( { isLink: v } ) }
			>
				<RangeControl
					label={ __( 'Box width (px)', 'flotille-manifest' ) }
					value={ attributes.width }
					min={ 16 }
					max={ 600 }
					onChange={ ( v ) => setAttributes( { width: v || 64 } ) }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
				<RangeControl
					label={ __( 'Box height (px)', 'flotille-manifest' ) }
					value={ attributes.height }
					min={ 16 }
					max={ 600 }
					onChange={ ( v ) => setAttributes( { height: v || 48 } ) }
					__next40pxDefaultSize
					__nextHasNoMarginBottom
				/>
			</LinkToggle>
			<div { ...blockProps }>
				{ sponsor && sponsor.img ? (
					<img src={ sponsor.img } alt={ sponsor.alt } />
				) : (
					<Dim>{ __( 'Logo', 'flotille-manifest' ) }</Dim>
				) }
			</div>
		</>
	);
}

function NameEdit( { attributes, setAttributes, context } ) {
	const sponsor = useSponsor( context );
	const Tag = attributes.level ? 'h' + attributes.level : 'p';
	const blockProps = useBlockProps();
	const text = sponsor ? (
		sponsor.label
	) : (
		<Dim>{ __( 'Sponsor name', 'flotille-manifest' ) }</Dim>
	);
	const linked = attributes.isLink && ( ! sponsor || sponsor.url );
	return (
		<>
			<BlockControls group="block">
				<HeadingLevelDropdown
					value={ attributes.level }
					options={ [ 0, 1, 2, 3, 4, 5, 6 ] }
					onChange={ ( v ) => setAttributes( { level: v } ) }
				/>
			</BlockControls>
			<LinkToggle
				checked={ attributes.isLink }
				onChange={ ( v ) => setAttributes( { isLink: v } ) }
			/>
			<Tag { ...blockProps }>
				{ linked ? (
					<a href="#sponsor" onClick={ noLink }>
						{ text }
					</a>
				) : (
					text
				) }
			</Tag>
		</>
	);
}

function CategoriesEdit( { attributes, setAttributes, context } ) {
	const sponsor = useSponsor( context );
	const group = context[ CTX ];
	const blockProps = useBlockProps();
	let text;
	if ( ! sponsor ) {
		text = <Dim>{ __( 'Category, Category', 'flotille-manifest' ) }</Dim>;
	} else {
		const names = sponsor.cats
			.filter(
				( c ) =>
					! (
						attributes.hideGroupCategory &&
						group &&
						group.id > 0 &&
						c.id === group.id
					)
			)
			.map( ( c ) => c.name );
		if ( names.length ) {
			text = names.join( attributes.separator );
		} else {
			text = (
				<Dim>
					{ sponsor.cats.length
						? __(
								'No other category (nothing is shown)',
								'flotille-manifest'
							)
						: __(
								'No category (nothing is shown)',
								'flotille-manifest'
							) }
				</Dim>
			);
		}
	}
	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'flotille-manifest' ) }>
					<ToggleControl
						label={ __(
							'Leave out the group’s own category',
							'flotille-manifest'
						) }
						help={ __(
							'When the list is grouped by category, the category is already the group title.',
							'flotille-manifest'
						) }
						checked={ !! attributes.hideGroupCategory }
						onChange={ ( v ) =>
							setAttributes( { hideGroupCategory: v } )
						}
						__nextHasNoMarginBottom
					/>
					<TextControl
						label={ __( 'Separator', 'flotille-manifest' ) }
						value={ attributes.separator }
						onChange={ ( v ) => setAttributes( { separator: v } ) }
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				</PanelBody>
			</InspectorControls>
			<p { ...blockProps }>{ text }</p>
		</>
	);
}

function DateEdit( { attributes, setAttributes, context } ) {
	const sponsor = useSponsor( context );
	const blockProps = useBlockProps();
	const siteFormat = getDateSettings().formats.date;
	const text = dateI18n(
		attributes.format || siteFormat,
		sponsor ? sponsor.date : new Date()
	);
	return (
		<>
			<InspectorControls>
				<PanelBody title={ __( 'Settings', 'flotille-manifest' ) }>
					{ DateFormatPicker ? (
						<DateFormatPicker
							format={ attributes.format }
							defaultFormat={ siteFormat }
							onChange={ ( v ) =>
								setAttributes( { format: v || '' } )
							}
						/>
					) : (
						<TextControl
							label={ __( 'Date format', 'flotille-manifest' ) }
							help={ __(
								'Empty = the site’s date format.',
								'flotille-manifest'
							) }
							value={ attributes.format }
							onChange={ ( v ) => setAttributes( { format: v } ) }
							__nextHasNoMarginBottom
						/>
					) }
				</PanelBody>
			</InspectorControls>
			<p { ...blockProps }>{ sponsor ? text : <Dim>{ text }</Dim> }</p>
		</>
	);
}

function PriceEdit( { context } ) {
	const sponsor = useSponsor( context );
	const blockProps = useBlockProps();
	let text;
	if ( sponsor && sponsor.price ) {
		text = sponsor.price;
	} else {
		text = (
			<Dim>
				{ sponsor
					? __(
							'No price paid set (nothing is shown)',
							'flotille-manifest'
						)
					: __( 'Price paid', 'flotille-manifest' ) }
			</Dim>
		);
	}
	return <p { ...blockProps }>{ text }</p>;
}

/* ---- Registration (metadata comes from each block.json) ---- */

const saveInner = () => <InnerBlocks.Content />;
const saveNothing = () => null;

registerBlockType( 'flotille-manifest/pixel-wall-sponsors', {
	icon: postListIcon,
	edit: ListEdit,
	save: saveInner,
} );
registerBlockType( 'flotille-manifest/pixel-wall-sponsor-template', {
	icon: layoutIcon,
	edit: TemplateEdit,
	save: saveInner,
} );
registerBlockType( 'flotille-manifest/pixel-wall-sponsor-group-title', {
	icon: headingIcon,
	edit: GroupTitleEdit,
	save: saveNothing,
} );
registerBlockType( 'flotille-manifest/pixel-wall-sponsor-logo', {
	icon: imageIcon,
	edit: LogoEdit,
	save: saveNothing,
} );
registerBlockType( 'flotille-manifest/pixel-wall-sponsor-name', {
	icon: titleIcon,
	edit: NameEdit,
	save: saveNothing,
} );
registerBlockType( 'flotille-manifest/pixel-wall-sponsor-categories', {
	icon: categoryIcon,
	edit: CategoriesEdit,
	save: saveNothing,
} );
registerBlockType( 'flotille-manifest/pixel-wall-sponsor-date', {
	icon: postDateIcon,
	edit: DateEdit,
	save: saveNothing,
} );
registerBlockType( 'flotille-manifest/pixel-wall-sponsor-price', {
	icon: tagIcon,
	edit: PriceEdit,
	save: saveNothing,
} );

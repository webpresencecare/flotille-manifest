/**
 * Placement screen in the block editor: the placement's fields as two sidebar
 * panels of the Placement tab, under the native Featured image (the logo),
 * status and categories. The fields are REST meta; the server snaps the area
 * and checks for conflicts on save. Settings come from
 * window.flotilleManifestWallPlacement (Post_Types::enqueue_editor()).
 */
import {
	BaseControl,
	Button,
	DateTimePicker,
	Dropdown,
	Notice,
	TextControl,
} from '@wordpress/components';
import { dispatch, select, useDispatch, useSelect } from '@wordpress/data';
import { dateI18n, getSettings as getDateSettings } from '@wordpress/date';
import {
	PluginDocumentSettingPanel,
	store as editorStore,
} from '@wordpress/editor';
import { RawHTML, useEffect } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { store as noticesStore } from '@wordpress/notices';
import { registerPlugin } from '@wordpress/plugins';
import { store as preferencesStore } from '@wordpress/preferences';

/** Panel contents, one below the other (as VStack, which 7.2's components only have as experimental). */
const STACK = { display: 'grid', gap: '16px' };

const cfg = window.flotilleManifestWallPlacement || {};

const M = {
	x: '_flotille_manifest_wall_x',
	y: '_flotille_manifest_wall_y',
	w: '_flotille_manifest_wall_w',
	h: '_flotille_manifest_wall_h',
	url: '_flotille_manifest_wall_url',
	linkName: '_flotille_manifest_wall_link_name',
	alt: '_flotille_manifest_wall_alt',
	end: '_flotille_manifest_wall_end',
	paid: '_flotille_manifest_wall_price_paid',
};

function usePlacement() {
	const { meta, info } = useSelect( ( sel ) => {
		const editor = sel( editorStore );
		return {
			meta: editor.getEditedPostAttribute( 'meta' ) || {},
			info:
				editor.getCurrentPostAttribute( 'flotille_manifest_wall' ) ||
				{},
		};
	}, [] );
	const { editPost } = useDispatch( editorStore );
	return {
		meta,
		info,
		set: ( key, value ) =>
			editPost( { meta: { ...meta, [ key ]: value } } ),
	};
}

function Help( { children } ) {
	return (
		<p className="components-base-control__help" style={ { margin: 0 } }>
			{ children }
		</p>
	);
}

function Text( { p, metaKey, label, help, type = 'text' } ) {
	return (
		<TextControl
			label={ label }
			help={ help }
			type={ type }
			value={ p.meta[ metaKey ] || '' }
			onChange={ ( v ) => p.set( metaKey, v ) }
			__next40pxDefaultSize
			__nextHasNoMarginBottom
		/>
	);
}

function Num( { p, metaKey, label } ) {
	return (
		<TextControl
			type="number"
			label={ label }
			value={ String( p.meta[ metaKey ] ?? 0 ) }
			min={ 0 }
			step={ cfg.snap || 1 }
			onChange={ ( v ) => p.set( metaKey, parseInt( v, 10 ) || 0 ) }
			__next40pxDefaultSize
		/>
	);
}

function formatPrice( amount ) {
	const whole = Math.floor( amount ) === amount;
	const n = amount.toLocaleString(
		document.documentElement.lang || undefined,
		{
			minimumFractionDigits: whole ? 0 : 2,
			maximumFractionDigits: whole ? 0 : 2,
		}
	);
	return ( cfg.currency ? cfg.currency + ' ' : '' ) + n;
}

/* ---- Panel 1: the area and the link ---- */

function AreaPanel() {
	const p = usePlacement();
	return (
		<PluginDocumentSettingPanel
			name="flotille-manifest-wall-area"
			title={ __( 'Placement on the wall', 'flotille-manifest' ) }
			className="flotille-manifest-wall-placement-area"
		>
			<div style={ STACK }>
				{ p.info.note && (
					<p style={ { margin: 0 } }>
						<strong>{ p.info.note }</strong>
					</p>
				) }
				{ p.info.conflict && (
					<Notice status="error" isDismissible={ false }>
						{ __(
							'This placement currently overlaps another placement or a reserved request (including the spacing buffer). Adjust the coordinates.',
							'flotille-manifest'
						) }
					</Notice>
				) }
				<div
					style={ {
						display: 'grid',
						gridTemplateColumns: '1fr 1fr',
						gap: '12px',
					} }
				>
					<Num
						p={ p }
						metaKey={ M.x }
						label={ __( 'X', 'flotille-manifest' ) }
					/>
					<Num
						p={ p }
						metaKey={ M.y }
						label={ __( 'Y', 'flotille-manifest' ) }
					/>
					<Num
						p={ p }
						metaKey={ M.w }
						label={ __( 'Width', 'flotille-manifest' ) }
					/>
					<Num
						p={ p }
						metaKey={ M.h }
						label={ __( 'Height', 'flotille-manifest' ) }
					/>
				</div>
				<Help>
					{ sprintf(
						/* translators: %d is the grid step in pixels. */
						__(
							'Coordinates are measured from the top-left of the wall, in wall pixels, and snap to a %d px grid on save.',
							'flotille-manifest'
						),
						cfg.snap
					) }
				</Help>
				<Text
					p={ p }
					metaKey={ M.url }
					label={ __( 'Target URL', 'flotille-manifest' ) }
					type="url"
				/>
				<Text
					p={ p }
					metaKey={ M.linkName }
					label={ __(
						'Link name (shown on hover)',
						'flotille-manifest'
					) }
					help={ __(
						'If left empty, the placement title is used.',
						'flotille-manifest'
					) }
				/>
				<Text
					p={ p }
					metaKey={ M.alt }
					label={ __( 'Image alt text', 'flotille-manifest' ) }
				/>
				<RawHTML className="components-base-control__help">
					{ cfg.statusHelp }
				</RawHTML>
			</div>
		</PluginDocumentSettingPanel>
	);
}

/* ---- Panel 2: end date and price ---- */

function EndDate( { p } ) {
	const value = p.meta[ M.end ] || '';
	const settings = getDateSettings();
	const label = value
		? dateI18n(
				settings.formats.datetime || 'F j, Y g:i a',
				value.replace( ' ', 'T' )
			)
		: __( 'No end date', 'flotille-manifest' );
	return (
		// eslint-disable-next-line @wordpress/no-base-control-with-label-without-id -- the toggle's own text is the date; a <label for> would replace it as the button's name.
		<BaseControl
			label={ __( 'End date & time (optional)', 'flotille-manifest' ) }
			help={ __(
				'The start date is the placement’s publish date. Once this end date passes, the placement is removed and the area is freed or kept reserved, as set in Flotille Manifest → Settings (Pixel Wall tab).',
				'flotille-manifest'
			) }
			__nextHasNoMarginBottom
		>
			<Dropdown
				popoverProps={ { placement: 'left-start', offset: 36 } }
				renderToggle={ ( { isOpen, onToggle } ) => (
					<Button
						variant="secondary"
						onClick={ onToggle }
						aria-expanded={ isOpen }
						__next40pxDefaultSize
					>
						{ label }
					</Button>
				) }
				renderContent={ ( { onClose } ) => (
					<div style={ { padding: '8px' } }>
						<DateTimePicker
							currentDate={
								value ? value.replace( ' ', 'T' ) : null
							}
							is12Hour={ /a/i.test(
								( settings.formats.time || '' ).replace(
									/\\./g,
									''
								)
							) }
							onChange={ ( v ) =>
								p.set(
									M.end,
									v
										? String( v )
												.slice( 0, 16 )
												.replace( 'T', ' ' )
										: ''
								)
							}
						/>
						<div
							style={ {
								display: 'flex',
								justifyContent: 'space-between',
								marginTop: '8px',
							} }
						>
							<Button
								variant="tertiary"
								isDestructive
								disabled={ ! value }
								onClick={ () => {
									p.set( M.end, '' );
									onClose();
								} }
							>
								{ __( 'No end date', 'flotille-manifest' ) }
							</Button>
							<Button variant="primary" onClick={ onClose }>
								{ __( 'Done', 'flotille-manifest' ) }
							</Button>
						</div>
					</div>
				) }
			/>
		</BaseControl>
	);
}

function DatePricePanel() {
	const p = usePlacement();
	const w = parseInt( p.meta[ M.w ], 10 ) || 0;
	const h = parseInt( p.meta[ M.h ], 10 ) || 0;
	const paidLabel = cfg.currency
		? sprintf(
				/* translators: %s: currency symbol or code. */
				__( 'Price paid, in %s (optional)', 'flotille-manifest' ),
				cfg.currency
			)
		: __( 'Price paid (optional)', 'flotille-manifest' );
	return (
		<PluginDocumentSettingPanel
			name="flotille-manifest-wall-dates"
			title={ __( 'End date and price', 'flotille-manifest' ) }
			className="flotille-manifest-wall-placement-dates"
		>
			<div style={ STACK }>
				<EndDate p={ p } />
				{ cfg.pricePerPixel > 0 && (
					<p style={ { margin: 0 } }>
						<strong>
							{ __(
								'Price at the current rate:',
								'flotille-manifest'
							) }
						</strong>{ ' ' }
						{ formatPrice( w * h * cfg.pricePerPixel ) }
					</p>
				) }
				<TextControl
					type="number"
					label={ paidLabel }
					value={ p.meta[ M.paid ] || '' }
					min={ 0 }
					step={ 0.01 }
					onChange={ ( v ) =>
						p.set(
							M.paid,
							undefined === v || null === v ? '' : String( v )
						)
					}
					__next40pxDefaultSize
				/>
				<Help>
					{ __(
						'What the sponsor actually paid, filled in when the area is paid. Used to sort the sponsor list; shown only where a Sponsor price block is added.',
						'flotille-manifest'
					) }
				</Help>
			</div>
		</PluginDocumentSettingPanel>
	);
}

/* ---- Setup: panels open the first time, the message of the last action ---- */

const PANELS = [
	'flotille-manifest-wall-placement/flotille-manifest-wall-area',
	'flotille-manifest-wall-placement/flotille-manifest-wall-dates',
];

function Setup() {
	const { createNotice } = useDispatch( noticesStore );

	useEffect( () => {
		// Plugin panels start closed: open ours once per user, then the editor
		// remembers whatever they do with them.
		if (
			select( preferencesStore ).get(
				'flotille-manifest',
				'placementPanelsOpened'
			)
		) {
			return;
		}
		PANELS.forEach( ( name ) => {
			if ( ! select( editorStore ).isEditorPanelOpened( name ) ) {
				dispatch( editorStore ).toggleEditorPanelOpened( name );
			}
		} );
		dispatch( preferencesStore ).set(
			'flotille-manifest',
			'placementPanelsOpened',
			true
		);
	}, [] );

	useEffect( () => {
		if ( cfg.notice && cfg.notice.message ) {
			createNotice(
				'error' === cfg.notice.type ? 'error' : 'success',
				cfg.notice.message,
				{ id: 'flotille-manifest-wall-action' }
			);
		}
	}, [ createNotice ] );

	return null;
}

registerPlugin( 'flotille-manifest-wall-placement', {
	render: () => (
		<>
			<Setup />
			<AreaPanel />
			<DatePricePanel />
		</>
	),
} );

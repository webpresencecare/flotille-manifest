/**
 * Directory settings: geocoding, map tiles, members (claims, joining, FluentCRM
 * rules) and import / export.
 */

import apiFetch from '@wordpress/api-fetch';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import {
	ExternalLink,
	Button,
	Card,
	CardBody,
	CardHeader,
	CheckboxControl,
	ComboboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';

// Keeps each control wide enough that its label never wraps, but still wraps
// the row on a narrow screen.
const COL = { flex: '1 1 220px', minWidth: 200, maxWidth: 340 };

/**
 * Settings screen.
 *
 * @return {Element} App.
 */
export default function App() {
	const [ settings, setSettings ] = useState( null );
	const [ groups, setGroups ] = useState( [] );
	const [ crm, setCrm ] = useState( { active: false, tags: [], modes: [] } );
	const [ saveState, setSaveState ] = useState( 'idle' );
	const [ error, setError ] = useState( '' );
	const ref = useRef( null );
	const timer = useRef( null );

	ref.current = settings;

	useEffect( () => {
		apiFetch( { path: '/flotille-manifest/v1/directory-settings' } )
			.then( ( s ) => {
				setSettings( s.settings );
				setGroups( s.groups || [] );
				setCrm( {
					active: !! s.fluentCrmActive,
					tags: s.fluentCrmTags || [],
					modes: s.claimModes || [ 'manual', 'auto_if_entitled' ],
				} );
			} )
			.catch( ( e ) =>
				setError(
					e.message ||
						/* translators: Error message on the Directory tab of the settings screen. */
						__( 'Could not load settings.', 'flotille-manifest' )
				)
			);
	}, [] );

	const scheduleSave = () => {
		setSaveState( 'dirty' );
		if ( timer.current ) {
			clearTimeout( timer.current );
		}
		timer.current = setTimeout( doSave, 800 );
	};

	const doSave = () => {
		if ( timer.current ) {
			clearTimeout( timer.current );
			timer.current = null;
		}
		if ( ! ref.current ) {
			return;
		}
		setSaveState( 'saving' );
		setError( '' );
		apiFetch( {
			path: '/flotille-manifest/v1/directory-settings',
			method: 'POST',
			data: ref.current,
		} )
			.then( ( r ) => {
				setSettings( r.settings );
				setSaveState( 'saved' );
			} )
			.catch( ( e ) => {
				setSaveState( 'error' );
				setError(
					e.message || __( 'Save failed.', 'flotille-manifest' )
				);
			} );
	};

	useEffect( () => {
		return () => {
			if ( timer.current ) {
				doSave();
			}
		};
	}, [] );

	const patch = ( updater ) => {
		setSettings( ( current ) => {
			const next = JSON.parse( JSON.stringify( current ) );
			updater( next );
			return next;
		} );
		scheduleSave();
	};

	if ( ! settings ) {
		return error ? (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		) : (
			<Spinner />
		);
	}

	return (
		<div style={ { maxWidth: 900 } }>
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }

			<p style={ { opacity: 0.7 } }>
				{ 'saving' === saveState &&
					__( 'Saving…', 'flotille-manifest' ) }
				{ 'saved' === saveState &&
					__( 'All changes saved', 'flotille-manifest' ) }
				{ 'dirty' === saveState &&
					__( 'Saving shortly…', 'flotille-manifest' ) }
				{ 'error' === saveState &&
					__( 'Save failed', 'flotille-manifest' ) }
			</p>

			<Card style={ { marginBottom: 24 } }>
				<CardHeader>
					<strong>{ __( 'Geocoding', 'flotille-manifest' ) }</strong>
				</CardHeader>
				<CardBody>
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Photon endpoint URL',
							'flotille-manifest'
						) }
						help={ __(
							'Leave empty for the public photon.komoot.io service. Set a self-hosted Photon URL for heavy use.',
							'flotille-manifest'
						) }
						value={ settings.photon_url || '' }
						onChange={ ( value ) =>
							patch( ( s ) => ( s.photon_url = value ) )
						}
					/>
				</CardBody>
			</Card>

			<Card style={ { marginBottom: 24 } }>
				<CardHeader>
					<strong>{ __( 'Maps', 'flotille-manifest' ) }</strong>
				</CardHeader>
				<CardBody>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Maps', 'flotille-manifest' ) }
						help={ __(
							'After a click: visitors first see where the map comes from and a "Show the map" button; nothing is loaded from the map service before. At once: the map loads with the page, so every visitor connects to the map service.',
							'flotille-manifest'
						) }
						value={ settings.map_loading || 'click' }
						options={ [
							{
								value: 'click',
								label: __(
									'Load after a click',
									'flotille-manifest'
								),
							},
							{
								value: 'load',
								label: __(
									'Load at once',
									'flotille-manifest'
								),
							},
						] }
						onChange={ ( value ) =>
							patch( ( s ) => ( s.map_loading = value ) )
						}
					/>
					<div style={ { height: 16 } } />
					<TextControl
						__nextHasNoMarginBottom
						label={ __( 'CARTO API key', 'flotille-manifest' ) }
						help={
							<>
								{ __(
									'Needed for the built-in map tiles: without a key, the interactive maps are replaced by the plain OpenStreetMap map (never a watermarked one). Free up to 5 million tiles a month. Ignored when a custom tile layer URL is set below.',
									'flotille-manifest'
								) }{ ' ' }
								<ExternalLink href="https://carto.com/basemaps/apikey/">
									{ __(
										'Request a free key',
										'flotille-manifest'
									) }
								</ExternalLink>
							</>
						}
						value={ settings.carto_api_key || '' }
						onChange={ ( value ) =>
							patch( ( s ) => ( s.carto_api_key = value ) )
						}
					/>
					<div style={ { height: 16 } } />
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Custom tile layer URL',
							'flotille-manifest'
						) }
						help={ __(
							'Optional. Tile URL template (https://…/{z}/{x}/{y}.png) of a self-hosted or third-party tile server, used instead of CARTO. Leave empty for the built-in CARTO tiles.',
							'flotille-manifest'
						) }
						value={ settings.map_tile_url || '' }
						onChange={ ( value ) =>
							patch( ( s ) => ( s.map_tile_url = value ) )
						}
					/>
					<div style={ { height: 16 } } />
					<TextControl
						__nextHasNoMarginBottom
						label={ __(
							'Custom attribution',
							'flotille-manifest'
						) }
						help={ __(
							'Optional. Plain-text credit shown on the maps, required by most tile servers. Leave empty for the built-in OpenStreetMap / CARTO credit.',
							'flotille-manifest'
						) }
						value={ settings.map_tile_attribution || '' }
						onChange={ ( value ) =>
							patch( ( s ) => ( s.map_tile_attribution = value ) )
						}
					/>
				</CardBody>
			</Card>

			<ClaimsCard settings={ settings } patch={ patch } crm={ crm } />

			<SponsorsCard settings={ settings } patch={ patch } />

			<p style={ { marginTop: 16 } }>
				<Button
					variant="secondary"
					onClick={ doSave }
					isBusy={ 'saving' === saveState }
				>
					{ __( 'Save now', 'flotille-manifest' ) }
				</Button>
			</p>

			<ToolsCard groups={ groups } />
		</div>
	);
}

/**
 * Sponsors and payments: the sponsor price, the period a paid sponsorship or wall area lasts, and the days to pay
 * after an approval.
 *
 * @param {Object}                                 props          Props.
 * @param {Object}                                 props.settings Settings.
 * @param {(updater: (s: Object) => void) => void} props.patch    Changes the settings (saved by the screen).
 * @return {Element} Card.
 */
function SponsorsCard( { settings, patch } ) {
	const number = ( key, value, parse ) =>
		patch( ( s ) => ( s[ key ] = parse( value ) ) );
	return (
		<Card style={ { marginTop: 24 } }>
			<CardHeader>
				<strong>
					{ __( 'Sponsors and payments', 'flotille-manifest' ) }
				</strong>
			</CardHeader>
			<CardBody>
				<p style={ { marginTop: 0 } }>
					{ __(
						'Members ask for the sponsor status on one of their entries (My listings block); you approve on Claims & edits; they pay through FluentCart when it is active, or you mark the payment as arranged. A sponsor is featured for the period. A paid Pixel Wall area includes it.',
						'flotille-manifest'
					) }
				</p>
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="number"
					min={ 0 }
					step={ 0.01 }
					label={ __( 'Sponsor price', 'flotille-manifest' ) }
					help={ __(
						'In the store currency. 0: free once approved. Also taken off the price of a wall area for an entry that is already a paid sponsor.',
						'flotille-manifest'
					) }
					value={ String( settings.sponsor_price ?? 0 ) }
					onChange={ ( value ) =>
						number( 'sponsor_price', value, ( v ) =>
							Math.max( 0, parseFloat( v ) || 0 )
						)
					}
				/>
				<div style={ { height: 16 } } />
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="number"
					min={ 1 }
					max={ 120 }
					label={ __( 'Period, in months', 'flotille-manifest' ) }
					help={ __(
						'How long a paid sponsorship or wall area lasts. Then the logo comes off and the entry is no longer featured, unless the member pays again.',
						'flotille-manifest'
					) }
					value={ String( settings.period_months ?? 12 ) }
					onChange={ ( value ) =>
						number(
							'period_months',
							value,
							( v ) => parseInt( v, 10 ) || 12
						)
					}
				/>
				<div style={ { height: 16 } } />
				<TextControl
					__nextHasNoMarginBottom
					__next40pxDefaultSize
					type="number"
					min={ 1 }
					max={ 365 }
					label={ __( 'Days to pay', 'flotille-manifest' ) }
					help={ __(
						'After an approval. An approval not paid in time expires and its wall area is freed.',
						'flotille-manifest'
					) }
					value={ String( settings.pay_days ?? 14 ) }
					onChange={ ( value ) =>
						number(
							'pay_days',
							value,
							( v ) => parseInt( v, 10 ) || 14
						)
					}
				/>
			</CardBody>
		</Card>
	);
}

/**
 * A searchable user picker (async, via the core `/wp/v2/users` REST route)
 * for the "directory owner" setting — avoids needing to know/type a numeric
 * user id by hand.
 *
 * @param {Object}               props          Props.
 * @param {number}               props.value    Current user id (0 = none set).
 * @param {(id: number) => void} props.onChange Called with the next user id.
 * @return {Element} Control.
 */
function MainUserPicker( { value, onChange } ) {
	const [ query, setQuery ] = useState( '' );
	const [ options, setOptions ] = useState( [] );
	const [ resolvedLabel, setResolvedLabel ] = useState( '' );

	// Resolve the currently-stored id's display name once, so the control
	// shows a real name immediately rather than a bare number.
	useEffect( () => {
		if ( ! value ) {
			setResolvedLabel( '' );
			return undefined;
		}
		let active = true;
		apiFetch( { path: `/wp/v2/users/${ value }?context=edit` } )
			.then( ( user ) => active && setResolvedLabel( user.name || '' ) )
			.catch( () => active && setResolvedLabel( '' ) );
		return () => {
			active = false;
		};
	}, [ value ] );

	useEffect( () => {
		let active = true;
		const path = query
			? `/wp/v2/users?context=edit&per_page=20&search=${ encodeURIComponent(
					query
				) }`
			: '/wp/v2/users?context=edit&per_page=20';
		apiFetch( { path } )
			.then(
				( users ) =>
					active &&
					setOptions(
						users.map( ( u ) => ( {
							value: String( u.id ),
							label: `${ u.name } (${ u.slug })`,
						} ) )
					)
			)
			.catch( () => active && setOptions( [] ) );
		return () => {
			active = false;
		};
	}, [ query ] );

	// The selected value needs a matching option to display correctly even
	// when it isn't (yet, or ever) part of the current search results.
	const knownValue = options.some( ( o ) => o.value === String( value ) );
	const allOptions =
		value && resolvedLabel && ! knownValue
			? [ { value: String( value ), label: resolvedLabel }, ...options ]
			: options;

	return (
		<ComboboxControl
			__nextHasNoMarginBottom
			label={ __( 'Directory owner (main user)', 'flotille-manifest' ) }
			help={ __(
				'Entries still authored by this account count as unclaimed — normally whichever account entered/imported the directory data.',
				'flotille-manifest'
			) }
			value={ value ? String( value ) : '' }
			options={ allOptions }
			onFilterValueChange={ setQuery }
			onChange={ ( next ) => onChange( next ? Number( next ) : 0 ) }
			allowReset
		/>
	);
}

/**
 * Ownership & claims: the directory-owner/managed-by display, the global
 * switch, approval mode and the FluentCRM tags that gate claiming / make
 * the claimed entry featured / are applied to a new owner.
 *
 * @param {Object}                                        props          Props.
 * @param {Object}                                        props.settings Settings object.
 * @param {(updater: (settings: Object) => void) => void} props.patch    Settings mutator.
 * @param {Object}                                        props.crm      `{ active, tags: [{value,label}], modes }`.
 * @return {Element} Card.
 */
function ClaimsCard( { settings, patch, crm } ) {
	const required = settings.claim_required_tags || [];
	const editTags = settings.claim_edit_tags || [];
	const featured = settings.claim_featured_tags || [];
	// Automatic approval needs a rule saying who (the server saves Manual otherwise).
	const hasRule =
		!! settings.fluentcrm_integration_enabled && required.length > 0;

	const toggleTag = ( key, id ) =>
		patch( ( s ) => {
			const list = new Set( s[ key ] || [] );
			if ( list.has( id ) ) {
				list.delete( id );
			} else {
				list.add( id );
			}
			s[ key ] = [ ...list ];
		} );

	const modeLabels = {
		manual: __(
			'Manual — every claim waits for review',
			'flotille-manifest'
		),
		auto_if_entitled: __(
			'Automatic when the account is entitled',
			'flotille-manifest'
		),
	};

	return (
		<Card style={ { marginTop: 24 } }>
			<CardHeader>
				<strong>
					{ __( 'Ownership & claims', 'flotille-manifest' ) }
				</strong>
			</CardHeader>
			<CardBody>
				<div style={ COL }>
					<MainUserPicker
						value={ Number( settings.main_user_id || 0 ) }
						onChange={ ( id ) =>
							patch( ( s ) => ( s.main_user_id = id ) )
						}
					/>
				</div>

				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Show "This entry is managed by…" on a listing',
						'flotille-manifest'
					) }
					checked={ !! settings.show_managed_by }
					onChange={ ( value ) =>
						patch( ( s ) => ( s.show_managed_by = value ) )
					}
				/>

				{ settings.show_managed_by && (
					<div style={ { marginLeft: 24, marginTop: 8 } }>
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __(
								'Also show it for listings not yet claimed by a member (still authored by the directory owner)',
								'flotille-manifest'
							) }
							checked={ !! settings.managed_by_include_main_user }
							onChange={ ( value ) =>
								patch(
									( s ) =>
										( s.managed_by_include_main_user =
											value )
								)
							}
						/>
						<div style={ { ...COL, marginTop: 8 } }>
							<SelectControl
								__nextHasNoMarginBottom
								label={ __(
									'Link the name to',
									'flotille-manifest'
								) }
								value={ settings.managed_by_link || 'none' }
								options={ [
									{
										value: 'none',
										label: __(
											'Nothing — plain text',
											'flotille-manifest'
										),
									},
									{
										value: 'author_archive',
										label: __(
											'Their author archive',
											'flotille-manifest'
										),
									},
								] }
								onChange={ ( value ) =>
									patch(
										( s ) => ( s.managed_by_link = value )
									)
								}
							/>
						</div>
					</div>
				) }

				<hr style={ { margin: '20px 0' } } />

				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Let members claim & manage listings',
						'flotille-manifest'
					) }
					help={ __(
						'Master switch. Each type still needs “Members can claim” ticked under Types & Fields.',
						'flotille-manifest'
					) }
					checked={ !! settings.claim_enabled }
					onChange={ ( value ) =>
						patch( ( s ) => ( s.claim_enabled = value ) )
					}
				/>

				<div style={ { ...COL, marginTop: 16 } }>
					<SelectControl
						__nextHasNoMarginBottom
						label={ __( 'Approval', 'flotille-manifest' ) }
						value={
							hasRule ? settings.claim_mode || 'manual' : 'manual'
						}
						options={ ( crm.modes || [ 'manual' ] ).map(
							( m ) => ( {
								value: m,
								label: modeLabels[ m ] || m,
								disabled: 'manual' !== m && ! hasRule,
							} )
						) }
						help={
							hasRule
								? undefined
								: __(
										'Automatic approval needs the FluentCRM integration and at least one tag a contact needs to claim. Without one, any signed-in account (on a network, any account of the network) would become a member without review.',
										'flotille-manifest'
									)
						}
						onChange={ ( value ) =>
							patch( ( s ) => ( s.claim_mode = value ) )
						}
					/>
				</div>

				<hr style={ { margin: '20px 0' } } />

				{ ! crm.active && (
					<Notice status="warning" isDismissible={ false }>
						{ __(
							'FluentCRM is not active — tag rules below are ignored, and any signed-in member may claim or edit.',
							'flotille-manifest'
						) }
					</Notice>
				) }

				{ crm.active && (
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __(
							'Integration with FluentCRM',
							'flotille-manifest'
						) }
						help={ __(
							'Gate claiming and editing by FluentCRM tag. Off: any signed-in member may claim or edit.',
							'flotille-manifest'
						) }
						checked={ !! settings.fluentcrm_integration_enabled }
						onChange={ ( value ) =>
							patch(
								( s ) =>
									( s.fluentcrm_integration_enabled = value )
							)
						}
					/>
				) }

				{ crm.active &&
					settings.fluentcrm_integration_enabled &&
					crm.tags.length === 0 && (
						<p style={ { opacity: 0.7 } }>
							{ __(
								'No FluentCRM tags found. Create tags in FluentCRM to gate claiming/editing.',
								'flotille-manifest'
							) }
						</p>
					) }

				{ crm.active &&
					settings.fluentcrm_integration_enabled &&
					crm.tags.length > 0 && (
						<>
							<p
								style={ {
									fontWeight: 600,
									marginTop: 16,
									marginBottom: 4,
								} }
							>
								{ __(
									'Tag(s) a contact needs to claim. If empty, any user can claim an entry',
									'flotille-manifest'
								) }
							</p>
							{ crm.tags.map( ( tag ) => (
								<CheckboxControl
									key={ `req-${ tag.value }` }
									__nextHasNoMarginBottom
									label={ tag.label }
									checked={ required.includes( tag.value ) }
									onChange={ () =>
										toggleTag(
											'claim_required_tags',
											tag.value
										)
									}
								/>
							) ) }

							<p
								style={ {
									fontWeight: 600,
									margin: '16px 0 4px',
								} }
							>
								{ __(
									'Tag(s) a contact needs to edit. If empty, any owner can edit their entry',
									'flotille-manifest'
								) }
							</p>
							{ crm.tags.map( ( tag ) => (
								<CheckboxControl
									key={ `edit-${ tag.value }` }
									__nextHasNoMarginBottom
									label={ tag.label }
									checked={ editTags.includes( tag.value ) }
									onChange={ () =>
										toggleTag(
											'claim_edit_tags',
											tag.value
										)
									}
								/>
							) ) }
							{ editTags.length > 0 && (
								<p
									style={ {
										opacity: 0.7,
										margin: '4px 0 0',
									} }
								>
									{ __(
										'A reviewer approving a claim sees a checkbox per tag above, checked by default, to add it to the new owner’s FluentCRM contact — nothing is applied automatically.',
										'flotille-manifest'
									) }
								</p>
							) }

							<p
								style={ {
									fontWeight: 600,
									margin: '16px 0 4px',
								} }
							>
								{ __(
									'Featured tags — an approved claim by someone with one of these makes the entry featured',
									'flotille-manifest'
								) }
							</p>
							{ crm.tags.map( ( tag ) => (
								<CheckboxControl
									key={ `feat-${ tag.value }` }
									__nextHasNoMarginBottom
									label={ tag.label }
									checked={ featured.includes( tag.value ) }
									onChange={ () =>
										toggleTag(
											'claim_featured_tags',
											tag.value
										)
									}
								/>
							) ) }
						</>
					) }

				<hr style={ { margin: '20px 0' } } />

				<p style={ { fontWeight: 600, marginBottom: 4 } }>
					{ __( 'Notification emails', 'flotille-manifest' ) }
				</p>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Email the member when their claim is approved or rejected',
						'flotille-manifest'
					) }
					checked={ settings.notify_claimant !== false }
					onChange={ ( value ) =>
						patch( ( s ) => ( s.notify_claimant = value ) )
					}
				/>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Email reviewers when a new claim comes in',
						'flotille-manifest'
					) }
					checked={ !! settings.notify_admins_on_claim }
					onChange={ ( value ) =>
						patch( ( s ) => ( s.notify_admins_on_claim = value ) )
					}
				/>
				{ settings.notify_admins_on_claim && (
					<div style={ { ...COL, marginTop: 8 } }>
						<TextControl
							__nextHasNoMarginBottom
							label={ __(
								'Reviewer address(es)',
								'flotille-manifest'
							) }
							help={ __(
								'Comma-separated. Leave blank to notify everyone who can review claims.',
								'flotille-manifest'
							) }
							value={ settings.notify_admins_email || '' }
							onChange={ ( value ) =>
								patch(
									( s ) => ( s.notify_admins_email = value )
								)
							}
						/>
					</div>
				) }
			</CardBody>
		</Card>
	);
}

/**
 * Import / export the directory schema, entries and relationships as a single
 * JSON bundle. Native WordPress export (WXR) misses the type definitions,
 * field sets and the many-to-many edges — this covers all of it.
 *
 * @param {Object}   props        Props.
 * @param {Object[]} props.groups Available groups: `{ slug, label }`.
 * @return {Element} Card.
 */
function ToolsCard( { groups } ) {
	const [ busy, setBusy ] = useState( 'idle' );
	const [ toolError, setToolError ] = useState( '' );
	const [ summary, setSummary ] = useState( null );

	const [ exportGroup, setExportGroup ] = useState( '' );
	const [ exportSettings, setExportSettings ] = useState( false );

	const [ importSchemaMode, setImportSchemaMode ] = useState( 'merge' );
	const [ importEntriesMode, setImportEntriesMode ] = useState( 'update' );
	const [ importSettings, setImportSettings ] = useState( false );
	const fileRef = useRef( null );

	const groupOptions = [
		{
			value: '',
			label: __( 'Whole directory (all groups)', 'flotille-manifest' ),
		},
		...groups.map( ( g ) => ( { value: g.slug, label: g.label } ) ),
	];

	const doExport = () => {
		setBusy( 'export' );
		setToolError( '' );
		const query = `group=${ encodeURIComponent( exportGroup ) }&settings=${
			exportSettings ? '1' : '0'
		}`;
		apiFetch( { path: `/flotille-manifest/v1/porter/export?${ query }` } )
			.then( ( bundle ) => {
				const blob = new Blob(
					[ JSON.stringify( bundle, null, '\t' ) ],
					{
						type: 'application/json',
					}
				);
				const url = URL.createObjectURL( blob );
				const link = document.createElement( 'a' );
				const stamp = new Date().toISOString().slice( 0, 10 );
				link.href = url;
				link.download = `flotille-manifest-${
					exportGroup || 'all'
				}-${ stamp }.json`;
				document.body.appendChild( link );
				link.click();
				link.remove();
				URL.revokeObjectURL( url );
				setBusy( 'idle' );
			} )
			.catch( ( e ) => {
				setToolError(
					e.message || __( 'Export failed.', 'flotille-manifest' )
				);
				setBusy( 'idle' );
			} );
	};

	const doImport = () => {
		const file = fileRef.current?.files?.[ 0 ];
		if ( ! file ) {
			setToolError(
				__( 'Choose a bundle file first.', 'flotille-manifest' )
			);
			return;
		}
		setBusy( 'import' );
		setToolError( '' );
		setSummary( null );

		const reader = new window.FileReader();
		reader.onload = () => {
			let bundle;
			try {
				bundle = JSON.parse( reader.result );
			} catch {
				setToolError(
					__( 'That file is not valid JSON.', 'flotille-manifest' )
				);
				setBusy( 'idle' );
				return;
			}
			apiFetch( {
				path: '/flotille-manifest/v1/porter/import',
				method: 'POST',
				data: {
					bundle,
					schema: importSchemaMode,
					entries: importEntriesMode,
					settings: importSettings,
				},
			} )
				.then( ( r ) => {
					setSummary( r.summary );
					setBusy( 'idle' );
				} )
				.catch( ( e ) => {
					setToolError(
						e.message || __( 'Import failed.', 'flotille-manifest' )
					);
					setBusy( 'idle' );
				} );
		};
		reader.readAsText( file );
	};

	return (
		<Card style={ { marginTop: 24 } }>
			<CardHeader>
				<strong>
					{ __( 'Import / Export', 'flotille-manifest' ) }
				</strong>
			</CardHeader>
			<CardBody>
				{ toolError && (
					<Notice
						status="error"
						onRemove={ () => setToolError( '' ) }
					>
						{ toolError }
					</Notice>
				) }

				<h3 style={ { marginTop: 0 } }>
					{ __( 'Export', 'flotille-manifest' ) }
				</h3>
				<p style={ { opacity: 0.7, marginTop: 0 } }>
					{ __(
						'Downloads the type definitions, field sets, entries, tags and relationships as one JSON file.',
						'flotille-manifest'
					) }
				</p>
				<div
					style={ {
						display: 'flex',
						gap: 16,
						flexWrap: 'wrap',
						alignItems: 'flex-end',
					} }
				>
					<div style={ COL }>
						<SelectControl
							__nextHasNoMarginBottom
							label={ __( 'Scope', 'flotille-manifest' ) }
							value={ exportGroup }
							options={ groupOptions }
							onChange={ setExportGroup }
						/>
					</div>
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ __( 'Include settings', 'flotille-manifest' ) }
						checked={ exportSettings }
						onChange={ setExportSettings }
					/>
					<Button
						variant="primary"
						onClick={ doExport }
						isBusy={ 'export' === busy }
						disabled={ 'idle' !== busy }
					>
						{ __( 'Download bundle', 'flotille-manifest' ) }
					</Button>
				</div>

				<hr style={ { margin: '24px 0' } } />

				<h3 style={ { marginTop: 0 } }>
					{ __( 'Import', 'flotille-manifest' ) }
				</h3>
				<p style={ { opacity: 0.7, marginTop: 0 } }>
					{ __(
						'Applies a bundle exported from this or another site. Entries are matched by slug.',
						'flotille-manifest'
					) }
				</p>
				<p>
					<input
						ref={ fileRef }
						type="file"
						accept="application/json,.json"
					/>
				</p>
				<div style={ { display: 'flex', gap: 16, flexWrap: 'wrap' } }>
					<div style={ COL }>
						<SelectControl
							__nextHasNoMarginBottom
							label={ __( 'Schema', 'flotille-manifest' ) }
							value={ importSchemaMode }
							options={ [
								{
									value: 'merge',
									label: __(
										'Merge — add missing types/fields/relations',
										'flotille-manifest'
									),
								},
								{
									value: 'replace',
									label: __(
										'Replace — overwrite the whole schema',
										'flotille-manifest'
									),
								},
							] }
							onChange={ setImportSchemaMode }
						/>
					</div>
					<div style={ COL }>
						<SelectControl
							__nextHasNoMarginBottom
							label={ __(
								'Existing entries',
								'flotille-manifest'
							) }
							value={ importEntriesMode }
							options={ [
								{
									value: 'update',
									label: __(
										'Update in place',
										'flotille-manifest'
									),
								},
								{
									value: 'skip',
									label: __(
										'Skip (keep as-is)',
										'flotille-manifest'
									),
								},
							] }
							onChange={ setImportEntriesMode }
						/>
					</div>
				</div>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Also import settings from the bundle',
						'flotille-manifest'
					) }
					checked={ importSettings }
					onChange={ setImportSettings }
				/>
				<p style={ { marginTop: 16 } }>
					<Button
						variant="primary"
						isDestructive={ 'replace' === importSchemaMode }
						onClick={ doImport }
						isBusy={ 'import' === busy }
						disabled={ 'idle' !== busy }
					>
						{ __( 'Import bundle', 'flotille-manifest' ) }
					</Button>
				</p>

				{ summary && (
					<Notice
						status="success"
						onRemove={ () => setSummary( null ) }
					>
						<strong>
							{ __( 'Import complete.', 'flotille-manifest' ) }
						</strong>
						<ul
							style={ {
								margin: '8px 0 0',
								listStyle: 'disc inside',
							} }
						>
							<li>
								{ sprintf(
									// translators: 1: number of types added, 2: number of groups added, 3: number of relationship types added.
									__(
										'Schema: %1$d type(s), %2$d group(s), %3$d relationship type(s) added.',
										'flotille-manifest'
									),
									summary.types_added || 0,
									summary.groups_added || 0,
									summary.relations_defs || 0
								) }
							</li>
							<li>
								{ sprintf(
									// translators: 1: entries created, 2: entries updated, 3: entries skipped.
									__(
										'Entries: %1$d created, %2$d updated, %3$d skipped.',
										'flotille-manifest'
									),
									summary.created || 0,
									summary.updated || 0,
									summary.skipped || 0
								) }
							</li>
							<li>
								{ sprintf(
									// translators: 1: relationship edges restored, 2: edges that could not be resolved.
									__(
										'Relationships: %1$d edge(s) linked, %2$d unresolved.',
										'flotille-manifest'
									),
									summary.edges || 0,
									summary.unresolved || 0
								) }
							</li>
						</ul>
					</Notice>
				) }
			</CardBody>
		</Card>
	);
}

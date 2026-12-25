/**
 * The settings screens, reading and saving through the plugin's REST routes; results are announced to screen readers.
 *
 * - Network screen (plugin activated for the whole network): delete the data on every site on uninstall.
 * - Site screen: tabs. General (which parts run on the site, delete this site's data on uninstall), then one tab per
 *   part that runs: Directory (the Directory's own settings screen) and Pixel Wall (a DataForm). The parts' menus open
 *   their tab (`&tab=directory`, `&tab=wall`).
 */
import apiFetch from '@wordpress/api-fetch';
import { speak } from '@wordpress/a11y';
import {
	Button,
	Card,
	CardBody,
	Notice,
	Spinner,
	TabPanel,
} from '@wordpress/components';
import { DataForm } from '@wordpress/dataviews/wp';
import { createRoot, useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

import DirectorySettings from '../../directory/settings/app';
import { wallFields, wallForm } from './wall-fields';
import './settings.scss';

const { scope = 'site', networkWide = false } =
	window.flotilleManifestSettings || {};

/**
 * A DataForm on a card with a Save button.
 *
 * @param {Object}                                   props
 * @param {string}                                   props.path    REST route.
 * @param {Array|((response: Object) => Array)}      props.fields  DataForm fields, or a function of the REST response that returns them.
 * @param {Object}                                   props.form    DataForm form (its `fields` are the ones saved).
 * @param {(response: Object) => Object}             props.read    Response to form values (default: the response itself).
 * @param {(values: Object, before: Object) => void} props.onSaved Called with the saved values and the previous ones.
 */
function SettingsForm( {
	path,
	fields,
	form,
	read = ( response ) => response,
	onSaved = () => {},
} ) {
	const [ response, setResponse ] = useState( null );
	const [ saved, setSaved ] = useState( null );
	const [ data, setData ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ notice, setNotice ] = useState( null );

	const notify = ( status, message ) => {
		setNotice( { status, message } );
		speak( message, 'error' === status ? 'assertive' : 'polite' );
	};

	useEffect( () => {
		apiFetch( { path } )
			.then( ( result ) => {
				setResponse( result );
				setSaved( read( result ) );
				setData( read( result ) );
			} )
			.catch( ( error ) => notify( 'error', error.message ) );
		// eslint-disable-next-line react-hooks/exhaustive-deps -- read once.
	}, [ path ] );

	if ( ! data ) {
		return notice ? (
			<Notice status="error" isDismissible={ false }>
				{ notice.message }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const allFields =
		'function' === typeof fields ? fields( response ) : fields;
	const ids = form.fields.flatMap( ( field ) =>
		'string' === typeof field ? [ field ] : field.children
	);
	const changed = ids.some( ( key ) => data[ key ] !== saved[ key ] );

	const save = async () => {
		setBusy( true );
		try {
			const result = await apiFetch( {
				path,
				method: 'POST',
				data: Object.fromEntries(
					ids.map( ( key ) => [ key, data[ key ] ] )
				),
			} );
			const values = read( result );
			const before = saved;
			setResponse( result );
			setSaved( values );
			setData( values );
			notify( 'success', __( 'Settings saved.', 'flotille-manifest' ) );
			onSaved( values, before );
		} catch ( error ) {
			notify( 'error', error.message );
		}
		setBusy( false );
	};

	return (
		<div className="flotille-manifest-settings">
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.message }
				</Notice>
			) }
			<Card>
				<CardBody>
					<DataForm
						data={ data }
						fields={ allFields }
						form={ form }
						onChange={ ( edits ) =>
							setData( ( current ) => ( {
								...current,
								...edits,
							} ) )
						}
					/>
					<div className="flotille-manifest-settings-actions">
						<Button
							__next40pxDefaultSize
							variant="primary"
							isBusy={ busy }
							disabled={ ! changed || busy }
							accessibleWhenDisabled
							onClick={ save }
						>
							{ __( 'Save changes', 'flotille-manifest' ) }
						</Button>
					</div>
				</CardBody>
			</Card>
		</div>
	);
}

const DELETE_DATA = {
	id: 'delete_data',
	type: 'boolean',
	Edit: 'toggle',
	label: __( 'Delete data on uninstall', 'flotille-manifest' ),
};

const NETWORK_FIELDS = [
	{
		...DELETE_DATA,
		description: __(
			'When the plugin is deleted, also delete its data on every site: directory entries, types and fields, links, claims, wall placements and requests, categories and settings. Pictures stay in the Media Library. Off: each site decides.',
			'flotille-manifest'
		),
	},
];

const GENERAL_FIELDS = [
	{
		id: 'directory',
		type: 'boolean',
		Edit: 'toggle',
		label: __( 'Directory', 'flotille-manifest' ),
		description: __(
			'Entry types with their own fields, links between entries, directory pages, filters and maps, member claims.',
			'flotille-manifest'
		),
	},
	{
		id: 'wall',
		type: 'boolean',
		Edit: 'toggle',
		label: __( 'Pixel Wall', 'flotille-manifest' ),
		description: __(
			'A sponsor wall: visitors request an area for their logo, you place it after review.',
			'flotille-manifest'
		),
	},
	{
		...DELETE_DATA,
		description: networkWide
			? __(
					'When the plugin is deleted, also delete this site’s data (both parts, even one switched off). The network’s setting can also delete it. Pictures stay in the Media Library.',
					'flotille-manifest'
				)
			: __(
					'When the plugin is deleted, also delete this site’s data (both parts, even one switched off). Pictures stay in the Media Library. Off: everything stays in the database.',
					'flotille-manifest'
				),
	},
];

/**
 * The tab to open first: the one named in the address, if shown.
 *
 * @param {Array} tabs Tabs shown.
 * @return {string} Tab name.
 */
function initialTab( tabs ) {
	const wanted = new window.URLSearchParams( window.location.search ).get(
		'tab'
	);
	return tabs.some( ( tab ) => tab.name === wanted ) ? wanted : 'general';
}

function SiteScreen() {
	const [ parts, setParts ] = useState( null );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		apiFetch( { path: '/flotille-manifest/v1/settings' } )
			.then( setParts )
			.catch( ( reason ) => {
				setError( reason.message );
				speak( reason.message, 'assertive' );
			} );
	}, [] );

	if ( error ) {
		return (
			<Notice status="error" isDismissible={ false }>
				{ error }
			</Notice>
		);
	}
	if ( ! parts ) {
		return <Spinner />;
	}

	const tabs = [
		{ name: 'general', title: __( 'General', 'flotille-manifest' ) },
	];
	if ( parts.directory ) {
		tabs.push( {
			name: 'directory',
			title: __( 'Directory', 'flotille-manifest' ),
		} );
	}
	if ( parts.wall ) {
		tabs.push( {
			name: 'wall',
			title: __( 'Pixel Wall', 'flotille-manifest' ),
		} );
	}

	// A part switched on or off changes the menus and tabs: reload the screen (the notice was announced).
	const onSaved = ( values, before ) => {
		if (
			values.directory !== before.directory ||
			values.wall !== before.wall
		) {
			window.setTimeout( () => window.location.reload(), 1200 );
		}
	};

	return (
		<TabPanel
			className="flotille-manifest-tabs"
			tabs={ tabs }
			initialTabName={ initialTab( tabs ) }
		>
			{ ( tab ) => {
				if ( 'directory' === tab.name ) {
					return <DirectorySettings />;
				}
				if ( 'wall' === tab.name ) {
					return (
						<>
							{ ! parts.directory && (
								<Notice
									status="warning"
									isDismissible={ false }
								>
									{ __(
										'The Pixel Wall needs the Directory: members choose areas through their own directory entry. Switch the Directory on in the General tab.',
										'flotille-manifest'
									) }
								</Notice>
							) }
							<SettingsForm
								path="/flotille-manifest/v1/wall-settings"
								fields={ wallFields }
								form={ wallForm }
								read={ ( response ) => response.values }
							/>
						</>
					);
				}
				return (
					<SettingsForm
						path="/flotille-manifest/v1/settings"
						fields={ GENERAL_FIELDS }
						form={ {
							layout: { type: 'regular' },
							fields: [ 'directory', 'wall', 'delete_data' ],
						} }
						onSaved={ onSaved }
					/>
				);
			} }
		</TabPanel>
	);
}

const root = document.getElementById( 'flotille-manifest-settings' );
if ( root ) {
	createRoot( root ).render(
		'network' === scope ? (
			<SettingsForm
				path="/flotille-manifest/v1/network-settings"
				fields={ NETWORK_FIELDS }
				form={ {
					layout: { type: 'regular' },
					fields: [ 'delete_data' ],
				} }
			/>
		) : (
			<SiteScreen />
		)
	);
}

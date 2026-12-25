/**
 * Relationships panel for the entry editor. One control per relationship that
 * touches the entry's type (one per end when a type is linked to itself under
 * two labels); each shows the currently linked entries, in an order chosen
 * here, and a type-scoped search to attach more. Edges persist immediately
 * over REST.
 *
 * The server also says how many links this side may hold (`max`, from the
 * relationship's cardinality), and whether the list shown is a member's change
 * waiting for review (`pending`).
 *
 * A relationship may also carry `edgeFields` — attributes of the *link
 * itself* (e.g. a membership's from/to years) — in which case each linked
 * item gets a small inline form for them, debounced into the same POST.
 */

import apiFetch from '@wordpress/api-fetch';
import { PluginDocumentSettingPanel } from '@wordpress/editor';
import {
	BaseControl,
	Button,
	Flex,
	FlexBlock,
	FlexItem,
	Notice,
	Spinner,
	TextControl,
} from '@wordpress/components';

const MUTED = { opacity: 0.65 };
import { useEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

import { SubfieldInput } from './fields';
import { isSymmetric } from '../shared/api';
import {
	chevronDown as chevronDownIcon,
	chevronUp as chevronUpIcon,
} from '@wordpress/icons';

/**
 * Which relationships apply to a type, and from which end.
 *
 * @param {Object} schema   Loaded schema.
 * @param {string} typeSlug The entry's type slug.
 * @return {Array<Object>} `{ key, direction, targetType, label }` entries.
 */
function relationsForType( schema, typeSlug ) {
	const out = [];
	( schema.relations || [] ).forEach( ( relation ) => {
		const symmetric = isSymmetric( relation );
		if ( relation.from === typeSlug ) {
			out.push( {
				key: relation.key,
				direction: symmetric ? 'both' : 'to',
				targetType: relation.to,
				label:
					relation.from_label ||
					sprintf(
						/* translators: %s: target type slug. */
						__( 'Linked %s', 'flotille-manifest' ),
						relation.to
					),
			} );
		}
		if ( relation.to === typeSlug && ! symmetric ) {
			out.push( {
				key: relation.key,
				direction: 'from',
				targetType: relation.from,
				label:
					relation.to_label ||
					sprintf(
						/* translators: %s: source type slug. */
						__( 'Linked from %s', 'flotille-manifest' ),
						relation.from
					),
			} );
		}
	} );
	return out;
}

/**
 * One relationship control.
 *
 * @param {Object}   props            Props.
 * @param {string}   props.relKey     Relationship key.
 * @param {string}   props.direction  'to' | 'from' | 'both'.
 * @param {string}   props.targetType Type slug of the entries being linked.
 * @param {string}   props.label      Display label.
 * @param {number}   props.postId     Current entry ID.
 * @param {string[]} props.countries  Country names (for `country` edge fields).
 * @return {Element} Control.
 */
function RelationField( {
	relKey,
	direction,
	targetType,
	label,
	postId,
	countries,
} ) {
	const [ items, setItems ] = useState( null );
	const [ edgeFields, setEdgeFields ] = useState( [] );
	const [ query, setQuery ] = useState( '' );
	const [ results, setResults ] = useState( [] );
	const [ busy, setBusy ] = useState( false );
	const [ max, setMax ] = useState( 0 );
	const [ pending, setPending ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ failed, setFailed ] = useState( false );
	const saves = useRef( 0 );
	// The linked entries this page knows of: a save removes none but these.
	const seen = useRef( [] );
	const searchTimer = useRef( null );
	const metaTimer = useRef( null );

	const path = `/flotille-manifest/v1/relations/${ relKey }`;

	useEffect( () => {
		if ( ! postId ) {
			return undefined;
		}
		let active = true;
		apiFetch( {
			path: `${ path }?entry=${ postId }&direction=${ direction }`,
		} )
			.then( ( res ) => {
				if ( ! active ) {
					return;
				}
				setItems( res.items || [] );
				seen.current = ( res.items || [] ).map( ( i ) => i.id );
				setEdgeFields( res.edgeFields || [] );
				setMax( Number( res.max ) || 0 );
				setPending( !! res.pending );
			} )
			.catch( () => {
				// Saving replaces the whole list: without it, nothing can be added.
				if ( active ) {
					setFailed( true );
				}
			} );
		return () => {
			active = false;
		};
	}, [ path, postId, direction ] );

	const excludeIds = useMemo(
		() => [ postId, ...( items || [] ).map( ( i ) => i.id ) ].join( ',' ),
		[ postId, items ]
	);

	useEffect( () => {
		if ( searchTimer.current ) {
			clearTimeout( searchTimer.current );
		}
		if ( query.trim().length < 1 ) {
			setResults( [] );
			return undefined;
		}
		searchTimer.current = setTimeout( () => {
			apiFetch( {
				path: `/flotille-manifest/v1/entries?type=${ encodeURIComponent(
					targetType
				) }&search=${ encodeURIComponent(
					query.trim()
				) }&exclude=${ encodeURIComponent( excludeIds ) }`,
			} )
				.then( ( res ) => setResults( res.items || [] ) )
				.catch( () => setResults( [] ) );
		}, 300 );
		return () => clearTimeout( searchTimer.current );
	}, [ query, targetType, excludeIds ] );

	const persist = ( nextItems, previous ) => {
		// This save has the typed text too: a delayed one would bring back an older list.
		const typed = metaTimer.current;
		clearTimeout( typed );
		metaTimer.current = null;
		const save = ++saves.current;
		const known = seen.current;
		seen.current = [ ...known, ...nextItems.map( ( i ) => i.id ) ];
		setBusy( true );
		// A delayed save of typed text leaves the message of a refusal in place.
		if ( previous ) {
			setError( '' );
		}
		apiFetch( {
			path,
			method: 'POST',
			data: {
				entry: postId,
				direction,
				seen: known,
				targets: nextItems.map( ( i ) => ( {
					id: i.id,
					meta: i.meta || {},
				} ) ),
			},
		} )
			.then( ( res ) => {
				// Text typed, or a save sent, meanwhile is newer than this answer.
				if ( ! metaTimer.current && save === saves.current ) {
					setItems( res.items || [] );
					seen.current = ( res.items || [] ).map( ( i ) => i.id );
				}
				setEdgeFields( res.edgeFields || edgeFields );
				setPending( !! res.pending );
			} )
			.catch( ( e ) => {
				// Refused (e.g. the relationship's cardinality): show why, and go back to the saved list, saving the
				// text typed just before.
				setError(
					e?.message || __( 'Save failed.', 'flotille-manifest' )
				);
				if ( previous ) {
					seen.current = known;
					setItems( previous );
					if ( typed ) {
						metaTimer.current = setTimeout(
							() => persist( previous ),
							600
						);
					}
				}
			} )
			.finally( () => setBusy( false ) );
	};

	const add = ( entry ) => {
		const previous = items || [];
		const next = [ ...previous, { ...entry, meta: {} } ];
		setItems( next );
		setQuery( '' );
		setResults( [] );
		persist( next, previous );
	};

	const remove = ( id ) => {
		const previous = items || [];
		const next = previous.filter( ( i ) => i.id !== id );
		setItems( next );
		persist( next, previous );
	};

	const move = ( index, delta ) => {
		const previous = items || [];
		const target = index + delta;
		if ( target < 0 || target >= previous.length ) {
			return;
		}
		const next = previous.slice();
		[ next[ index ], next[ target ] ] = [ next[ target ], next[ index ] ];
		setItems( next );
		persist( next, previous );
	};

	const full = max > 0 && ( items || [] ).length >= max;

	// Edge-attribute edits are debounced (they fire on every keystroke) rather
	// than posted immediately like add/remove.
	const updateMeta = ( id, key, value ) => {
		setError( '' );
		const next = ( items || [] ).map( ( i ) =>
			i.id === id
				? { ...i, meta: { ...( i.meta || {} ), [ key ]: value } }
				: i
		);
		setItems( next );
		if ( metaTimer.current ) {
			clearTimeout( metaTimer.current );
		}
		metaTimer.current = setTimeout( () => persist( next ), 600 );
	};

	if ( failed ) {
		return (
			<BaseControl __nextHasNoMarginBottom>
				<BaseControl.VisualLabel>{ label }</BaseControl.VisualLabel>
				<Notice status="error" isDismissible={ false }>
					{ __(
						'The linked entries could not be loaded. Reload the page to edit them.',
						'flotille-manifest'
					) }
				</Notice>
			</BaseControl>
		);
	}

	if ( ! postId ) {
		return (
			<BaseControl __nextHasNoMarginBottom>
				<BaseControl.VisualLabel>{ label }</BaseControl.VisualLabel>
				<span style={ MUTED }>
					{ __(
						'Save this entry once, then link others here.',
						'flotille-manifest'
					) }
				</span>
			</BaseControl>
		);
	}

	return (
		<BaseControl
			__nextHasNoMarginBottom
			label={ label }
			id={ `flotille-manifest-dir-rel-${ relKey }-${ direction }` }
		>
			{ pending && (
				<Notice status="info" isDismissible={ false }>
					{ __(
						'Your changes to this list wait for review.',
						'flotille-manifest'
					) }
				</Notice>
			) }
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			{ items === null ? (
				<Spinner />
			) : (
				<ul
					className="flotille-manifest-rel__list"
					style={ {
						margin: '0 0 8px',
						padding: 0,
						listStyle: 'none',
					} }
				>
					{ items.length === 0 && (
						<li>
							<span style={ MUTED }>
								{ __(
									'Nothing linked yet.',
									'flotille-manifest'
								) }
							</span>
						</li>
					) }
					{ items.map( ( item, index ) => (
						<li
							key={ item.id }
							style={ {
								marginBottom: edgeFields.length ? 10 : 0,
							} }
						>
							<Flex justify="space-between" align="center">
								<FlexBlock>
									{ item.title || `#${ item.id }` }
								</FlexBlock>
								{ items.length > 1 && (
									<FlexItem>
										<Button
											size="small"
											icon={ chevronUpIcon }
											label={ __(
												'Move up',
												'flotille-manifest'
											) }
											disabled={ busy || index === 0 }
											onClick={ () => move( index, -1 ) }
										/>
										<Button
											size="small"
											icon={ chevronDownIcon }
											label={ __(
												'Move down',
												'flotille-manifest'
											) }
											disabled={
												busy ||
												index === items.length - 1
											}
											onClick={ () => move( index, 1 ) }
										/>
									</FlexItem>
								) }
								<FlexItem>
									<Button
										size="small"
										variant="tertiary"
										isDestructive
										disabled={ busy }
										onClick={ () => remove( item.id ) }
									>
										{ __( 'Remove', 'flotille-manifest' ) }
									</Button>
								</FlexItem>
							</Flex>
							{ edgeFields.length > 0 && (
								<div
									style={ {
										display: 'grid',
										gap: 6,
										marginTop: 6,
										paddingLeft: 4,
										borderLeft: '2px solid #e0e0e0',
									} }
								>
									{ edgeFields.map( ( subfield ) => (
										<SubfieldInput
											key={ subfield.key }
											subfield={ subfield }
											countries={ countries }
											value={
												( item.meta || {} )[
													subfield.key
												]
											}
											onChange={ ( value ) =>
												updateMeta(
													item.id,
													subfield.key,
													value
												)
											}
										/>
									) ) }
								</div>
							) }
						</li>
					) ) }
				</ul>
			) }

			{ items !== null && full && (
				<span style={ MUTED }>
					{ __(
						'This relationship allows only one linked entry here. Remove it to link another.',
						'flotille-manifest'
					) }
				</span>
			) }
			{ items !== null && ! full && (
				<TextControl
					__nextHasNoMarginBottom
					placeholder={ __(
						'Search entries to link…',
						'flotille-manifest'
					) }
					value={ query }
					onChange={ setQuery }
				/>
			) }

			{ ! full && results.length > 0 && (
				<ul
					className="flotille-manifest-rel__results"
					style={ {
						margin: '4px 0 0',
						padding: 0,
						listStyle: 'none',
					} }
				>
					{ results.map( ( entry ) => (
						<li key={ entry.id }>
							<Button
								size="small"
								variant="link"
								disabled={ busy }
								onClick={ () => add( entry ) }
							>
								{ entry.title || `#${ entry.id }` }
								{ 'publish' !== entry.status && (
									<em> ({ entry.status })</em>
								) }
							</Button>
						</li>
					) ) }
				</ul>
			) }
		</BaseControl>
	);
}

/**
 * The panel: every applicable relationship for the entry's type.
 *
 * @param {Object}   props           Props.
 * @param {Object}   props.schema    Loaded schema.
 * @param {string}   props.typeSlug  Entry's type slug ('' if unset).
 * @param {number}   props.postId    Current entry ID.
 * @param {string[]} props.countries Country names (for `country` edge fields).
 * @return {Element|null} Panel.
 */
export default function RelationsPanel( {
	schema,
	typeSlug,
	postId,
	countries,
} ) {
	const relations = useMemo(
		() => ( typeSlug ? relationsForType( schema, typeSlug ) : [] ),
		[ schema, typeSlug ]
	);

	if ( ! typeSlug || relations.length === 0 ) {
		return null;
	}

	return (
		<PluginDocumentSettingPanel
			name="flotille-manifest-relations"
			title={ __( 'Relationships', 'flotille-manifest' ) }
		>
			{ relations.map( ( relation ) => (
				<RelationField
					key={ `${ relation.key }-${ relation.direction }` }
					relKey={ relation.key }
					direction={ relation.direction }
					targetType={ relation.targetType }
					label={ relation.label }
					postId={ postId }
					countries={ countries }
				/>
			) ) }
		</PluginDocumentSettingPanel>
	);
}

/**
 * "Directory filters" panel on a Query Loop of directory entries (the "Directory entries" variation): show only the
 * entries whose fields have some values, and/or only featured entries. Saved in the block's own `query` attribute as
 * `flotilleManifest` (see `includes/class-query-filters.php`, which applies it on the site and in this editor's preview).
 */

import apiFetch from '@wordpress/api-fetch';
import { InspectorControls } from '@wordpress/block-editor';
import {
	BaseControl,
	CheckboxControl,
	PanelBody,
	Spinner,
	ToggleControl,
} from '@wordpress/components';
import { createHigherOrderComponent } from '@wordpress/compose';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { useEffect, useState } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

const NAMESPACE = 'flotille-manifest/query';
const TAXONOMY = 'flotille_manifest_type';

/**
 * The type term ids a Query block is limited to (both shapes of core's taxQuery attribute).
 *
 * @param {Object} query The block's `query` attribute.
 * @return {number[]} Term ids.
 */
function typeTermIds( query ) {
	const tax = query?.taxQuery || {};
	return ( tax.include?.[ TAXONOMY ] || tax[ TAXONOMY ] || [] ).map( Number );
}

/**
 * The panel.
 *
 * @param {Object}                       props               Props.
 * @param {Object}                       props.attributes    Query block attributes.
 * @param {(attributes: Object) => void} props.setAttributes Setter.
 * @return {Element} Panel.
 */
function DirectoryQueryFilters( { attributes, setAttributes } ) {
	const query = attributes.query || {};
	const filters = query.flotilleManifest || {};
	const facetsValue = filters.facets || {};
	const termsKey = typeTermIds( query ).join( ',' );

	const slugs = useSelect(
		( select ) => {
			if ( ! termsKey ) {
				return [];
			}
			const terms =
				select( coreStore ).getEntityRecords( 'taxonomy', TAXONOMY, {
					include: termsKey.split( ',' ).map( Number ),
					per_page: -1,
				} ) || [];
			return terms.map( ( t ) => t.slug );
		},
		[ termsKey ]
	);
	const typesKey = slugs.join( ',' );

	const [ facets, setFacets ] = useState( null );
	useEffect( () => {
		let active = true;
		setFacets( null );
		const params = slugs
			.map( ( s ) => `types[]=${ encodeURIComponent( s ) }` )
			.join( '&' );
		apiFetch( {
			path: `/flotille-manifest/v1/facets${ params ? '?' + params : '' }`,
		} )
			.then( ( res ) => active && setFacets( res.facets || [] ) )
			.catch( () => active && setFacets( [] ) );
		return () => {
			active = false;
		};
		// eslint-disable-next-line react-hooks/exhaustive-deps
	}, [ typesKey ] );

	const update = ( next ) => {
		const clean = {
			...( next.featuredOnly ? { featuredOnly: true } : {} ),
		};
		const kept = Object.fromEntries(
			Object.entries( next.facets || {} ).filter(
				( [ , values ] ) => values.length
			)
		);
		if ( Object.keys( kept ).length ) {
			clean.facets = kept;
		}
		const nextQuery = { ...query };
		if ( Object.keys( clean ).length ) {
			nextQuery.flotilleManifest = clean;
		} else {
			delete nextQuery.flotilleManifest;
		}
		setAttributes( { query: nextQuery } );
	};

	const toggleValue = ( key, value, checked ) => {
		const current = facetsValue[ key ] || [];
		const values = checked
			? [ ...current, value ]
			: current.filter( ( v ) => v !== value );
		update( { ...filters, facets: { ...facetsValue, [ key ]: values } } );
	};

	const count =
		Object.values( facetsValue ).reduce( ( n, v ) => n + v.length, 0 ) +
		( filters.featuredOnly ? 1 : 0 );

	return (
		<InspectorControls>
			<PanelBody
				title={ __( 'Directory filters', 'flotille-manifest' ) }
				initialOpen={ count > 0 }
			>
				<p style={ { opacity: 0.75, marginTop: 0 } }>
					{ __(
						'Show only the entries that match. Within a field, any ticked value matches; across fields, all must match.',
						'flotille-manifest'
					) }
				</p>
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Featured entries only', 'flotille-manifest' ) }
					checked={ !! filters.featuredOnly }
					onChange={ ( featuredOnly ) =>
						update( { ...filters, featuredOnly } )
					}
				/>
				{ null === facets && <Spinner /> }
				{ facets && 0 === facets.length && (
					<p style={ { opacity: 0.75 } }>
						{ __(
							'No field of these types is marked "Filter" yet (Flotille Manifest → Types & Fields).',
							'flotille-manifest'
						) }
					</p>
				) }
				{ ( facets || [] ).map( ( facet ) => (
					<BaseControl
						key={ facet.key }
						__nextHasNoMarginBottom
						label={ facet.label }
						id={ `flotille-manifest-dir-qf-${ facet.key }` }
					>
						<div style={ { marginTop: 8 } }>
							{ facet.options.map( ( option ) => (
								<div
									key={ option.value }
									style={ {
										paddingLeft: option.depth * 16,
										marginBottom: 4,
									} }
								>
									{ option.selectable ? (
										<CheckboxControl
											__nextHasNoMarginBottom
											label={ option.label }
											checked={ (
												facetsValue[ facet.key ] || []
											).includes( option.value ) }
											onChange={ ( checked ) =>
												toggleValue(
													facet.key,
													option.value,
													checked
												)
											}
										/>
									) : (
										<strong>{ option.label }</strong>
									) }
								</div>
							) ) }
						</div>
					</BaseControl>
				) ) }
			</PanelBody>
		</InspectorControls>
	);
}

addFilter(
	'editor.BlockEdit',
	'flotille-manifest/query-filters',
	createHigherOrderComponent(
		( BlockEdit ) => ( props ) => {
			if (
				'core/query' !== props.name ||
				NAMESPACE !== props.attributes?.namespace
			) {
				return <BlockEdit { ...props } />;
			}
			return (
				<>
					<BlockEdit { ...props } />
					<DirectoryQueryFilters
						attributes={ props.attributes }
						setAttributes={ props.setAttributes }
					/>
				</>
			);
		},
		'withDirectoryQueryFilters'
	)
);

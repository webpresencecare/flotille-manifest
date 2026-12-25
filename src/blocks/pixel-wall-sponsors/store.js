/**
 * Data store for the editor preview of the live sponsors: one REST request
 * per order + grouping, cached; sponsors kept by ID for the card blocks.
 */
import apiFetch from '@wordpress/api-fetch';
import { createReduxStore, register } from '@wordpress/data';
import { addQueryArgs } from '@wordpress/url';

export const STORE = 'flotille-manifest/wall-sponsors';

const DEFAULT_STATE = { previews: {}, sponsors: {} };

const store = createReduxStore( STORE, {
	reducer( state = DEFAULT_STATE, action ) {
		if ( 'RECEIVE' === action.type ) {
			const sponsors = { ...state.sponsors };
			action.sponsors.forEach( ( sponsor ) => {
				sponsors[ sponsor.id ] = sponsor;
			} );
			return {
				previews: { ...state.previews, [ action.key ]: action.groups },
				sponsors,
			};
		}
		return state;
	},
	actions: {
		receive: ( key, groups, sponsors ) => ( {
			type: 'RECEIVE',
			key,
			groups,
			sponsors,
		} ),
	},
	selectors: {
		getPreview: ( state, key ) => state.previews[ key ],
		getSponsor: ( state, id ) => state.sponsors[ id ],
	},
	resolvers: {
		getPreview:
			( key ) =>
			( { dispatch } ) => {
				const query = JSON.parse( key );
				return apiFetch( {
					path: addQueryArgs( '/flotille-manifest/v1/wall/sponsors', {
						order: query.order,
						group: query.group ? 1 : 0,
					} ),
				} )
					.then( ( data ) =>
						dispatch.receive(
							key,
							data.groups || [],
							data.sponsors || []
						)
					)
					.catch( () => dispatch.receive( key, [], [] ) );
			},
	},
} );

register( store );

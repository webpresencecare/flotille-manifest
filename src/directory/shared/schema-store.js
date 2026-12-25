/**
 * A tiny data store holding the directory schema in the block editor, so synchronous editor APIs (the block-bindings
 * field list) can read it and re-render once it has loaded: `select( SCHEMA_STORE ).getSchema()` returns `null` until
 * the resolver's fetch completes.
 */

import { createReduxStore, register } from '@wordpress/data';
import { fetchSchema } from './api';

export const SCHEMA_STORE = 'flotille-manifest/schema';

const actions = {
	receive( schema ) {
		return { type: 'RECEIVE', schema };
	},
};

const store = createReduxStore( SCHEMA_STORE, {
	reducer( state = { schema: null }, action ) {
		return 'RECEIVE' === action.type ? { schema: action.schema } : state;
	},
	actions,
	selectors: {
		getSchema( state ) {
			return state.schema;
		},
	},
	resolvers: {
		getSchema:
			() =>
			async ( { dispatch } ) => {
				try {
					const { schema } = await fetchSchema();
					dispatch.receive( schema );
				} catch {
					dispatch.receive( { types: {}, relations: [] } );
				}
			},
	},
} );

// Imported by the variations bundle only (loaded once per block editor).
register( store );

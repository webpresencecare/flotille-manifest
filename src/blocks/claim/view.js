/**
 * The Claim block in the visitor's browser (Interactivity API, store `flotille-manifest/claim`): asks to manage the
 * entry, or releases it, through the plugin's REST routes. render.php writes the strings, the REST address and the
 * nonce as the store's state, each block's entry and status as its context.
 */
import { getContext, store } from '@wordpress/interactivity';

/**
 * Sends a POST request to one of the plugin's routes.
 *
 * @param {string} route Route, after the namespace.
 * @param {Object} body  JSON body.
 * @return {Promise<Object>} The answer (throws when the request failed).
 */
async function post( route, body ) {
	const response = await window.fetch( state.rest + route, {
		method: 'POST',
		credentials: 'same-origin',
		headers: {
			'Content-Type': 'application/json',
			'X-WP-Nonce': state.nonce,
		},
		body: JSON.stringify( body ),
	} );
	const data = await response.json().catch( () => ( {} ) );
	if ( ! response.ok ) {
		throw new Error( data && data.message ? data.message : state.error );
	}
	return data;
}

function say( ctx, message, isError ) {
	ctx.message = message;
	ctx.isError = !! isError;
}

const { state } = store( 'flotille-manifest/claim', {
	actions: {
		*claim() {
			const ctx = getContext();
			ctx.busy = true;
			say( ctx, state.working );
			try {
				const data = yield post( '/claims', { entry: ctx.entry } );
				const approved = data && 'approved' === data.status;
				ctx.done = true;
				ctx.claimable = false;
				ctx.owner = approved;
				ctx.pending = ! approved;
				say( ctx, approved ? state.claimAuto : state.claimOk );
			} catch ( error ) {
				say( ctx, error.message || state.error, true );
				ctx.busy = false;
			}
		},

		*release() {
			// eslint-disable-next-line no-alert -- a plain confirmation before giving the listing up.
			if ( ! window.confirm( state.confirmRelease ) ) {
				return;
			}
			const ctx = getContext();
			ctx.busy = true;
			say( ctx, state.working );
			try {
				yield post( '/claims/release', { entry: ctx.entry } );
				ctx.done = true;
				ctx.owner = false;
				say( ctx, state.released );
			} catch ( error ) {
				say( ctx, error.message || state.error, true );
				ctx.busy = false;
			}
		},
	},
} );

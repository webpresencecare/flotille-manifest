/**
 * My directory listings, in the member's browser (Interactivity API, store `flotille-manifest/my-listings`):
 * "Become a sponsor" sends the request for one entry to the REST route and shows the answer in place.
 */
import { getContext, store } from '@wordpress/interactivity';

const { state } = store( 'flotille-manifest/my-listings', {
	actions: {
		*ask() {
			const ctx = getContext();
			// One request at a time: a second click while sending does nothing (the button is disabled meanwhile).
			if ( ctx.sending ) {
				return;
			}
			ctx.sending = true;
			let message = state.failed;
			try {
				const response = yield window.fetch( state.restUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': state.restNonce,
					},
					body: JSON.stringify( { entry: ctx.entry } ),
				} );
				const body = yield response.json();
				if ( body && body.message ) {
					message = body.message;
				}
				ctx.sent = response.ok;
			} catch {}
			ctx.message = message;
			ctx.sending = false;
		},
	},
} );

/**
 * The Join block in the visitor's browser (Interactivity API, store `flotille-manifest/join`): sends the request to
 * join through the plugin's REST route and shows the answer, without reloading the page. render.php writes the
 * strings, the REST address and the nonce as the store's state, the block's status as its context.
 */
import { getContext, store } from '@wordpress/interactivity';

const { state } = store( 'flotille-manifest/join', {
	actions: {
		updateNote( event ) {
			getContext().note = event.target.value;
		},

		*join() {
			const ctx = getContext();
			ctx.busy = true;
			ctx.isError = false;
			ctx.message = state.working;
			try {
				const response = yield window.fetch( state.rest + '/join', {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': state.nonce,
					},
					body: JSON.stringify( { note: ctx.note } ),
				} );
				const data = yield response.json().catch( () => ( {} ) );
				if ( ! response.ok ) {
					throw new Error(
						data && data.message ? data.message : state.error
					);
				}
				ctx.done = true;
				ctx.message =
					data && 'member' === data.state
						? state.joinedNow
						: state.sent;
			} catch ( error ) {
				ctx.isError = true;
				ctx.message = error.message || state.error;
				ctx.busy = false;
			}
		},
	},
} );

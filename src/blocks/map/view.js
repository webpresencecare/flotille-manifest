/**
 * Interactivity API hydration for `flotille-manifest/map`.
 *
 * "Maps: Load at once": `render.php` outputs a real OpenStreetMap embed iframe
 * first, a working map with zero JS of ours. When this module runs, it swaps
 * that iframe for a full Leaflet map (custom marker, scroll/pinch zoom) using
 * the tile provider from `Address::tile_url()`.
 *
 * "Maps: Load after a click" (the default): `render.php` outputs a box saying
 * where the map comes from, and nothing from the map service. "Show the map"
 * (or a remembered choice for this site) adds the Leaflet map, or the
 * OpenStreetMap iframe when no tiles are set up.
 *
 * Leaflet is bundled with the plugin and dynamically imported: only the tiles
 * come from outside. Any failure leaves the page as it was.
 */

import { store, getContext, getElement } from '@wordpress/interactivity';
import {
	consentActions,
	loadLeaflet,
	remembered,
	showMap,
} from '../map-consent';

/**
 * Add the Leaflet map in front of the block's frame or box.
 *
 * @param {HTMLElement} root The block.
 * @param {Object}      ctx  The block's context.
 * @return {Promise<HTMLElement|null>} The map's element, or null when it could not be made.
 */
async function mountLeaflet( root, ctx ) {
	const lat = parseFloat( ctx.lat );
	const lng = parseFloat( ctx.lng );
	if ( Number.isNaN( lat ) || Number.isNaN( lng ) ) {
		return null;
	}
	const frame = root.querySelector( '.flotille-manifest-map__frame' );
	const mount = document.createElement( 'div' );
	mount.className = 'flotille-manifest-map__leaflet';
	mount.style.height = `${ parseInt( ctx.height, 10 ) || 320 }px`;

	try {
		const L = await loadLeaflet( ctx );
		root.prepend( mount );

		const map = L.map( mount, {
			center: [ lat, lng ],
			zoom: ctx.zoom,
		} );
		L.tileLayer( ctx.tileUrl, {
			attribution: ctx.attribution,
			maxZoom: 19,
		} ).addTo( map );
		// A plain text node — ctx.label is already tag-stripped
		// server-side, but avoid ever treating it as HTML.
		const popupLabel = document.createElement( 'span' );
		popupLabel.textContent = ctx.label;
		L.marker( [ lat, lng ] ).addTo( map ).bindPopup( popupLabel );

		if ( frame ) {
			frame.remove();
		}
		return mount;
	} catch {
		// Leaflet failed to load or init: remove the empty mount if it made it into the DOM.
		mount.remove();
		return null;
	}
}

/**
 * Add the plain OpenStreetMap map (used when no tile server is set up).
 *
 * @param {HTMLElement} root The block.
 * @param {Object}      ctx  The block's context.
 * @return {HTMLElement} The frame.
 */
function mountFrame( root, ctx ) {
	const frame = document.createElement( 'iframe' );
	frame.className = 'flotille-manifest-map__frame';
	frame.title = ctx.frameTitle;
	frame.src = ctx.embedUrl;
	frame.style.cssText = `width:100%;height:${
		parseInt( ctx.height, 10 ) || 320
	}px;border:0;`;
	frame.referrerPolicy = 'no-referrer-when-downgrade';
	root.prepend( frame );
	return frame;
}

/**
 * The map this block shows after the visitor's choice.
 *
 * @param {HTMLElement} root The block.
 * @param {Object}      ctx  The block's context.
 * @return {Promise<HTMLElement|null>} The map's element.
 */
const mountChosen = async ( root, ctx ) =>
	ctx.tilesReady ? mountLeaflet( root, ctx ) : mountFrame( root, ctx );

store( 'flotille-manifest/map', {
	actions: consentActions( '.flotille-manifest-map', mountChosen ),
	callbacks: {
		init: async () => {
			const { ref } = getElement();
			if ( ! ref || ref.dataset.mapMounted ) {
				return;
			}
			ref.dataset.mapMounted = 'true';

			const ctx = getContext();
			ctx.js = true;
			if ( ctx.consent ) {
				if ( remembered( ctx.rememberKey ) ) {
					showMap( ref, ctx, false, mountChosen );
				}
				return;
			}
			// Without a configured CARTO key (or a filtered-in
			// provider), the tile server itself returns a watermarked
			// "API KEY REQUIRED" placeholder — HTTP 200, a valid PNG, so
			// nothing here would ever throw. Leave the already-working
			// no-JS iframe in place instead of replacing it with that.
			if ( ctx.tilesReady ) {
				await mountLeaflet( ref, ctx );
			}
		},
	},
} );

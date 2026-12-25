/**
 * Interactivity API hydration for `flotille-manifest/list-map`.
 *
 * `render.php` always outputs a real linked list of the entries in scope —
 * a working fallback with zero JS of ours. This module replaces that list
 * with a Leaflet map carrying one marker per entry, fitted to their combined
 * bounds: at once with "Maps: Load at once", otherwise after the visitor's
 * click on "Show the map" (or a remembered choice for this site). Leaflet is
 * bundled and dynamically imported; only the tiles come from outside. Any
 * failure leaves the fallback list exactly as it was.
 */

import { store, getContext, getElement } from '@wordpress/interactivity';
import {
	consentActions,
	loadLeaflet,
	remembered,
	showMap,
} from '../map-consent';

/**
 * Replace the fallback list with the map.
 *
 * @param {HTMLElement} root The block.
 * @param {Object}      ctx  The block's context.
 * @return {Promise<HTMLElement|null>} The map's element, or null when it could not be made.
 */
async function mountMap( root, ctx ) {
	const points = ( ctx.points || [] )
		.map( ( p ) => ( {
			...p,
			lat: parseFloat( p.lat ),
			lng: parseFloat( p.lng ),
		} ) )
		.filter( ( p ) => ! Number.isNaN( p.lat ) && ! Number.isNaN( p.lng ) );
	if ( 0 === points.length ) {
		return null;
	}

	const fallback = root.querySelector(
		'.flotille-manifest-list-map__fallback'
	);
	const mount = document.createElement( 'div' );
	mount.className = 'flotille-manifest-list-map__leaflet';
	mount.style.height = `${ parseInt( ctx.height, 10 ) || 420 }px`;

	try {
		const L = await loadLeaflet( ctx );

		if ( fallback ) {
			fallback.insertAdjacentElement( 'beforebegin', mount );
		} else {
			root.prepend( mount );
		}

		const map = L.map( mount );
		L.tileLayer( ctx.tileUrl, {
			attribution: ctx.attribution,
			maxZoom: 19,
		} ).addTo( map );

		// Built as a real DOM node (not an HTML string) so a
		// member-submitted title can never be parsed as markup.
		const markers = points.map( ( p ) => {
			const popupLink = document.createElement( 'a' );
			popupLink.href = p.url;
			popupLink.textContent = p.title;
			return L.marker( [ p.lat, p.lng ] ).bindPopup( popupLink );
		} );
		const group = L.featureGroup( markers ).addTo( map );

		if ( 1 === points.length ) {
			map.setView( [ points[ 0 ].lat, points[ 0 ].lng ], 14 );
		} else {
			map.fitBounds( group.getBounds(), {
				padding: [ 24, 24 ],
			} );
		}

		if ( fallback ) {
			fallback.remove();
		}
		return mount;
	} catch {
		// Leaflet failed to load or init — leave the fallback list in
		// place, remove the empty mount if it made it into the DOM.
		mount.remove();
		return null;
	}
}

store( 'flotille-manifest/list-map', {
	actions: consentActions( '.flotille-manifest-list-map', mountMap ),
	callbacks: {
		init: async () => {
			const { ref } = getElement();
			if ( ! ref || ref.dataset.mapMounted ) {
				return;
			}
			ref.dataset.mapMounted = 'true';

			const ctx = getContext();
			ctx.js = true;
			// See flotille-manifest/map's view.js for why this guard exists —
			// same reasoning, same fallback (leave the working no-JS list
			// in place rather than replace it with a broken, watermarked
			// map).
			if ( ! ctx.tilesReady ) {
				return;
			}
			if ( ctx.consent && ! remembered( ctx.rememberKey ) ) {
				return;
			}
			await showMap( ref, ctx, false, mountMap );
		},
	},
} );

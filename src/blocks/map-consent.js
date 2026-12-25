/**
 * Shared by the two map blocks' view modules: loading Leaflet (bundled with the plugin), showing the map after the
 * visitor's click, and "Remember for this site" (the browser's local storage, written only after the visitor ticked
 * the box and clicked "Show the map"; no cookie).
 */

import { getContext, getElement } from '@wordpress/interactivity';

/**
 * A block's own function making its map: the map's element, or null when it could not be made.
 *
 * @typedef {(root: HTMLElement, ctx: Object) => Promise<HTMLElement|null>|HTMLElement|null} MountMap
 */

/**
 * Ensure Leaflet's stylesheet is on the page, once.
 *
 * @param {string} href The stylesheet URL.
 */
function ensureLeafletCss( href ) {
	if (
		document.querySelector( `link[data-flotille-manifest-leaflet-css]` )
	) {
		return;
	}
	const link = document.createElement( 'link' );
	link.rel = 'stylesheet';
	link.href = href;
	link.setAttribute( 'data-flotille-manifest-leaflet-css', '1' );
	document.head.appendChild( link );
}

/**
 * Load Leaflet, with its stylesheet and the block's marker pictures.
 *
 * @param {Object} ctx The block's context (`cssUrl`, `iconBaseUrl`).
 * @return {Promise<Object>} Leaflet.
 */
export async function loadLeaflet( ctx ) {
	ensureLeafletCss( ctx.cssUrl );

	const leafletModule = await import( 'leaflet' );
	const L = leafletModule.default || leafletModule;

	// L.Icon.Default._getIconUrl() prepends its own CSS-auto-detected imagePath in front of whatever iconUrl we give
	// it, even an already-absolute one, producing a doubled, broken URL. Dropping back to the base Icon's _getIconUrl
	// (no prepending) is Leaflet's own documented fix for bundler setups.
	delete L.Icon.Default.prototype._getIconUrl;
	L.Icon.Default.mergeOptions( {
		iconRetinaUrl: `${ ctx.iconBaseUrl }marker-icon-2x.png`,
		iconUrl: `${ ctx.iconBaseUrl }marker-icon.png`,
		shadowUrl: `${ ctx.iconBaseUrl }marker-shadow.png`,
	} );
	return L;
}

/**
 * Show the map after the visitor's choice; when it cannot be made, the box and its button come back.
 *
 * @param {HTMLElement} root  The block.
 * @param {Object}      ctx   The block's context.
 * @param {boolean}     focus Whether to move the focus to the map (after a click on the button, which goes away).
 * @param {MountMap}    mount The block's own function making the map.
 */
export async function showMap( root, ctx, focus, mount ) {
	ctx.shown = true;
	const map = await mount( root, ctx );
	if ( ! map ) {
		ctx.shown = false;
		return;
	}
	if ( focus ) {
		map.focus();
	}
}

/**
 * The "Show the map" and "Remember for this site" actions of a map block.
 *
 * @param {string}   selector The block's class selector.
 * @param {MountMap} mount    The block's own function making the map.
 * @return {Object} Actions.
 */
export function consentActions( selector, mount ) {
	return {
		show: () => {
			const ctx = getContext();
			const { ref } = getElement();
			if ( ctx.remember ) {
				remember( ctx.rememberKey );
			}
			showMap( ref.closest( selector ), ctx, true, mount );
		},
		remember: ( event ) => {
			getContext().remember = event.target.checked;
		},
	};
}

/**
 * Whether the visitor asked this site to show maps at once.
 *
 * @param {string} key Storage key of the site.
 * @return {boolean} Remembered.
 */
export function remembered( key ) {
	try {
		return '1' === window.localStorage.getItem( key );
	} catch {
		return false;
	}
}

/**
 * Remember that the visitor wants maps shown at once on this site.
 *
 * @param {string} key Storage key of the site.
 */
function remember( key ) {
	try {
		window.localStorage.setItem( key, '1' );
	} catch {
		// Storage refused (private mode, full): the choice is simply not kept.
	}
}
